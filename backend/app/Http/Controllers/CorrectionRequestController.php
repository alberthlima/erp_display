<?php

namespace App\Http\Controllers;

use App\Models\CorrectionRequest;
use App\Models\InventoryExit;
use App\Models\InventoryUnit;
use App\Models\Sale;
use App\Services\StockMovementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CorrectionRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'nullable', 'string', 'in:PENDIENTE,APROBADO,RECHAZADO'],
            'type' => ['sometimes', 'nullable', 'string', 'in:CORRECCION_SERIAL,ANULACION_VENTA,ANULACION_SALIDA,AJUSTE_INVENTARIO,EXCEPCION_GARANTIA'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $user = auth()->user();
        $canApprove = $user && $user->can('aprobar_correcciones');

        $query = CorrectionRequest::query()
            ->with([
                'unit.product.brand',
                'unit.branch',
                'requester:id,name,surname,email',
                'reviewer:id,name,surname,email',
            ])
            // Si no es Gerencia, solo ve sus propias solicitudes
            ->when(! $canApprove, fn ($q) => $q->where('requested_by', auth()->id()))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['type']), fn ($q) => $q->where('type', $filters['type']))
            ->when(! empty($filters['search']), function ($q) use ($filters) {
                $term = '%'.mb_strtolower(trim($filters['search'])).'%';
                $q->where(function ($sq) use ($term) {
                    $sq->whereRaw('LOWER(code) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(old_value) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(new_value) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(reason) LIKE ?', [$term]);
                });
            })
            ->latest('id');

        $paginated = $query->paginate($filters['per_page'] ?? 20);

        $statsQuery = CorrectionRequest::query()
            ->when(! $canApprove, fn ($q) => $q->where('requested_by', auth()->id()));

        return response()->json([
            'data' => $paginated,
            'stats' => [
                'pendientes' => (clone $statsQuery)->where('status', 'PENDIENTE')->count(),
                'aprobadas' => (clone $statsQuery)->where('status', 'APROBADO')->count(),
                'rechazadas' => (clone $statsQuery)->where('status', 'RECHAZADO')->count(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'string', 'in:CORRECCION_SERIAL,ANULACION_VENTA,ANULACION_SALIDA,AJUSTE_INVENTARIO,EXCEPCION_GARANTIA'],
            'inventory_unit_id' => ['sometimes', 'nullable', 'integer', 'exists:inventory_units,id'],
            'reference_type' => ['sometimes', 'nullable', 'string', 'max:120'],
            'reference_id' => ['sometimes', 'nullable', 'integer'],
            'old_value' => ['sometimes', 'nullable', 'string', 'max:255'],
            'new_value' => ['sometimes', 'nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        if ($data['type'] === 'CORRECCION_SERIAL') {
            if (empty($data['inventory_unit_id']) || empty($data['new_value'])) {
                throw ValidationException::withMessages([
                    'new_value' => 'Para solicitar corrección de serial debe indicar la unidad y el nuevo serial.',
                ]);
            }

            $unit = InventoryUnit::findOrFail($data['inventory_unit_id']);
            $newSerial = strtoupper(trim($data['new_value']));

            if ($newSerial === strtoupper(trim((string) $unit->serial))) {
                throw ValidationException::withMessages([
                    'new_value' => 'El nuevo serial es idéntico al serial actual.',
                ]);
            }

            if (InventoryUnit::where('serial', $newSerial)->where('id', '!=', $unit->id)->exists()) {
                throw ValidationException::withMessages([
                    'new_value' => "Ya existe otro equipo registrado con el serial {$newSerial}.",
                ]);
            }

            $data['old_value'] = $unit->serial;
            $data['new_value'] = $newSerial;
        }

        $year = now()->format('Y');
        $seq = CorrectionRequest::where('code', 'like', "COR-{$year}-%")->count() + 1;
        $code = sprintf('COR-%s-%04d', $year, $seq);
        while (CorrectionRequest::where('code', $code)->exists()) {
            $seq++;
            $code = sprintf('COR-%s-%04d', $year, $seq);
        }

        $req = CorrectionRequest::create([
            'code' => $code,
            'type' => $data['type'],
            'inventory_unit_id' => $data['inventory_unit_id'] ?? null,
            'reference_type' => $data['reference_type'] ?? null,
            'reference_id' => $data['reference_id'] ?? null,
            'old_value' => $data['old_value'] ?? null,
            'new_value' => $data['new_value'] ?? null,
            'reason' => trim($data['reason']),
            'status' => 'PENDIENTE',
            'requested_by' => auth()->id(),
        ]);

        $req->load(['unit.product.brand', 'requester:id,name,surname,email']);

        return response()->json([
            'message' => "Solicitud {$req->code} enviada a Gerencia General para autorización.",
            'data' => $req,
        ], 201);
    }

    /**
     * Aprobar y ejecutar atómicamente (EXCLUSIVO Gerencia General).
     */
    public function approve(Request $request, CorrectionRequest $correction_request): JsonResponse
    {
        if ($correction_request->status !== 'PENDIENTE') {
            throw ValidationException::withMessages([
                'status' => 'Esta solicitud ya fue atendida anteriormente.',
            ]);
        }

        $data = $request->validate([
            'review_notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        return DB::transaction(function () use ($correction_request, $data) {
            $movementService = app(StockMovementService::class);

            if ($correction_request->type === 'CORRECCION_SERIAL' && $correction_request->inventory_unit_id) {
                $unit = InventoryUnit::lockForUpdate()->findOrFail($correction_request->inventory_unit_id);
                $newSerial = strtoupper(trim((string) $correction_request->new_value));

                if (InventoryUnit::where('serial', $newSerial)->where('id', '!=', $unit->id)->exists()) {
                    throw ValidationException::withMessages([
                        'new_value' => "No se puede aprobar: ya existe otro equipo con el serial {$newSerial}.",
                    ]);
                }

                $oldSerial = $unit->serial;
                $unit->update([
                    'serial' => $newSerial,
                    'serial_alias' => $unit->serial_alias ?: $oldSerial,
                ]);

                $requesterName = $correction_request->requester?->name ?? 'Usuario';
                $movementService->recordMovement(
                    unit: $unit,
                    movementType: 'CORRECCION_SERIAL',
                    toStatus: $unit->status,
                    fromStatus: $unit->status,
                    fromBranchId: $unit->branch_id,
                    toBranchId: $unit->branch_id,
                    userId: auth()->id(),
                    reference: $correction_request,
                    notes: "Corrección autorizada ({$correction_request->code}): {$oldSerial} → {$newSerial} | Solicitó: {$requesterName} | Motivo: {$correction_request->reason}"
                );
            } elseif ($correction_request->type === 'ANULACION_VENTA' && $correction_request->reference_id) {
                $sale = Sale::with('items.inventoryUnit')->find($correction_request->reference_id);
                if ($sale && $sale->status !== 'ANULADO') {
                    $sale->update([
                        'status' => 'ANULADO',
                        'cancelled_at' => now(),
                        'cancelled_by' => auth()->id(),
                        'cancel_reason' => "Aprobado ({$correction_request->code}): {$correction_request->reason}",
                    ]);
                    foreach ($sale->items as $item) {
                        if ($item->inventoryUnit) {
                            $prev = $item->inventoryUnit->status;
                            $restored = in_array($item->previous_status, ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'], true)
                                ? $item->previous_status
                                : 'DISPONIBLE';
                            $item->inventoryUnit->update(['status' => $restored]);
                            $movementService->recordMovement(
                                unit: $item->inventoryUnit,
                                movementType: 'VENTA_ANULADA',
                                toStatus: $restored,
                                fromStatus: $prev,
                                fromBranchId: $sale->branch_id,
                                toBranchId: $sale->branch_id,
                                userId: auth()->id(),
                                reference: $sale,
                                notes: "Anulación autorizada por Gerencia ({$correction_request->code})"
                            );
                        }
                    }
                }
            } elseif ($correction_request->type === 'ANULACION_SALIDA' && $correction_request->reference_id) {
                $exit = InventoryExit::with('items.inventoryUnit')->find($correction_request->reference_id);
                if ($exit && $exit->status !== 'ANULADO') {
                    $exit->update(['status' => 'ANULADO']);
                    foreach ($exit->items as $item) {
                        if ($item->inventoryUnit) {
                            $prev = $item->inventoryUnit->status;
                            $restored = $item->previous_status ?: 'DISPONIBLE';
                            $item->inventoryUnit->update(['status' => $restored]);
                            $movementService->recordMovement(
                                unit: $item->inventoryUnit,
                                movementType: 'SALIDA_ANULADA',
                                toStatus: $restored,
                                fromStatus: $prev,
                                fromBranchId: $exit->branch_id,
                                toBranchId: $exit->branch_id,
                                userId: auth()->id(),
                                reference: $exit,
                                notes: "Salida anulada por Gerencia ({$correction_request->code})"
                            );
                        }
                    }
                }
            }

            $correction_request->update([
                'status' => 'APROBADO',
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
                'review_notes' => $data['review_notes'] ?? 'Aprobado y ejecutado por Gerencia General.',
            ]);

            $correction_request->load(['unit.product.brand', 'requester:id,name,surname,email', 'reviewer:id,name,surname,email']);

            return response()->json([
                'message' => "Solicitud {$correction_request->code} aprobada y ejecutada correctamente.",
                'data' => $correction_request,
            ]);
        });
    }

    /**
     * Rechazar solicitud (EXCLUSIVO Gerencia General).
     */
    public function reject(Request $request, CorrectionRequest $correction_request): JsonResponse
    {
        if ($correction_request->status !== 'PENDIENTE') {
            throw ValidationException::withMessages([
                'status' => 'Esta solicitud ya fue atendida anteriormente.',
            ]);
        }

        $data = $request->validate([
            'review_notes' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $correction_request->update([
            'status' => 'RECHAZADO',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'review_notes' => trim($data['review_notes']),
        ]);

        $correction_request->load(['unit.product.brand', 'requester:id,name,surname,email', 'reviewer:id,name,surname,email']);

        return response()->json([
            'message' => "Solicitud {$correction_request->code} rechazada.",
            'data' => $correction_request,
        ]);
    }
}
