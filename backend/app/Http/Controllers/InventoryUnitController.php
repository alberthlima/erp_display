<?php

namespace App\Http\Controllers;

use App\Models\InventoryUnit;
use App\Services\VariantService;
use App\Services\WarrantyCalculatorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryUnitController extends Controller
{
    public function __construct(
        private readonly WarrantyCalculatorService $warrantyCalculator,
        private readonly VariantService $variantService
    ) {}

    /**
     * Métricas y estadísticas de inventario físico por estado y grado.
     */
    public function stats(Request $request): JsonResponse
    {
        $branchId = $request->query('branch_id');

        $base = InventoryUnit::query()
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId));

        $total = (clone $base)->count();
        $disponibles = (clone $base)
            ->whereIn('status', ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'])
            ->where('is_approved', true)
            ->count();
        $pendientes = (clone $base)
            ->whereIn('status', ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'])
            ->where('is_approved', false)
            ->count();
        $taller = (clone $base)->whereIn('status', ['EN_ESPERA_REPUESTO', 'EN_TESTEO', 'EN_REPARACION', 'FALLA_SISTEMA'])->count();
        $baja = (clone $base)->whereIn('status', ['PARA_REPUESTO', 'SIN_SOLUCION'])->count();
        $transito = (clone $base)->where('status', 'EN_TRANSITO')->count();
        $vendidos = (clone $base)->where('status', 'VENDIDO')->count();

        return response()->json([
            'total' => $total,
            'disponibles' => $disponibles,
            'pendientes_aprobacion' => $pendientes,
            'taller' => $taller,
            'baja' => $baja,
            'transito' => $transito,
            'vendidos' => $vendidos,
        ]);
    }

    /**
     * Listado general de unidades serializadas en inventario con filtros de almacén, modelo, CAT y estados.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $this->validateFilters($request);

        $units = $this->buildFilteredQuery($filters)
            ->latest('id')
            ->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => $units->through(fn(InventoryUnit $unit) => $this->formatUnit($unit)),
        ]);
    }

    /**
     * Exporta el inventario filtrado actual a Excel (.xlsx) con 2 hojas:
     * STOCK_SERIALIZADO (detalle fila por fila) y RESUMEN_STOCK (totales por sucursal y estado).
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        $filters = $this->validateFilters($request);

        $units = $this->buildFilteredQuery($filters)
            ->orderBy('branch_id')
            ->orderBy('product_id')
            ->orderBy('id')
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('STOCK_SERIALIZADO');

        $headers = [
            'SERIAL',
            'SERIAL_ALIAS',
            'SUCURSAL',
            'CATEGORIA',
            'MARCA',
            'MODELO',
            'CPU',
            'RAM_GB',
            'DISCO',
            'VIDEO',
            'CAT',
            'ESTADO',
            'GARANTIA_HARD',
            'GARANTIA_BAT',
            'MONEDA',
            'PRECIO',
            'PRECIO_ESPECIAL',
            'DETALLES',
            'FECHA_INGRESO',
        ];
        $sheet->fromArray($headers, null, 'A1');
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F4E78']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $statusColors = [
            'DISPONIBLE' => 'E2EFDA',
            'DISPONIBLE_CON_DETALLE' => 'FFF2CC',
            'EN_ESPERA_REPUESTO' => 'C6EFCE',
            'EN_TESTEO' => 'FCE4D6',
            'EN_REPARACION' => 'E1D5E7',
            'FALLA_SISTEMA' => 'DAE8FC',
            'EN_GARANTIA' => 'D9E1F2',
            'PARA_REPUESTO' => 'F8CBAD',
            'USADO_POR_GARANTIA' => 'D9E1F2',
            'SIN_SOLUCION' => 'FFC7CE',
            'EN_TRANSITO' => 'E4DFEC',
            'USO_INTERNO' => 'EDEDED',
            'VENDIDO' => 'D9D9D9',
        ];

        $byBranch = [];
        $byStatus = [];
        $totalsByCurrency = [];
        $rowNum = 2;

        foreach ($units as $unit) {
            $product = $unit->product;
            $variant = $unit->variant;
            $branchName = $unit->branch?->name ?? 'Sin Sucursal';
            $currency = $unit->currency();
            $effectivePrice = $unit->effectivePrice();
            $priceFloat = $effectivePrice !== null ? (float) $effectivePrice : 0.0;
            $totalsByCurrency[$currency] = ($totalsByCurrency[$currency] ?? 0.0) + $priceFloat;

            $warranty = $this->warrantyCalculator->calculate(
                categoryId: $product?->category_id,
                grade: $unit->condition_grade,
                price: $effectivePrice,
                productId: $unit->product_id
            );

            $diskText = trim(($variant?->storage_capacity ?? '') . ' ' . ($variant?->storage_type ?? ''));

            $sheet->fromArray([
                $unit->serial,
                $unit->serial_alias ?? '',
                $branchName,
                $product?->category?->name ?? '',
                $product?->brand?->name ?? '',
                $product?->model_name ?? '',
                $variant?->cpu ?? '',
                $variant?->ram_gb ?? '',
                $diskText,
                $variant?->gpu ?? '',
                $unit->condition_grade,
                $unit->status,
                $warranty ? ($warranty['hardware_months'] . 'm') : '',
                $warranty ? ($warranty['battery_label'] ?? ($warranty['battery_months'] . 'm')) : '',
                $currency,
                $effectivePrice !== null ? (float) $effectivePrice : '',
                $unit->price_override !== null ? 'SI' : 'NO',
                $unit->details ?? '',
                $unit->created_at?->format('Y-m-d') ?? '',
            ], null, "A{$rowNum}");

            if (isset($statusColors[$unit->status])) {
                $sheet->getStyle("L{$rowNum}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $statusColors[$unit->status]]],
                ]);
            }
            if ($effectivePrice !== null) {
                $sheet->getStyle("P{$rowNum}")->getNumberFormat()->setFormatCode('#,##0.00');
            }

            $branchKey = "{$branchName}|{$currency}";
            $byBranch[$branchKey]['branch'] = $branchName;
            $byBranch[$branchKey]['currency'] = $currency;
            $byBranch[$branchKey]['count'] = ($byBranch[$branchKey]['count'] ?? 0) + 1;
            $byBranch[$branchKey]['value'] = ($byBranch[$branchKey]['value'] ?? 0.0) + $priceFloat;

            $statusKey = "{$unit->status}|{$currency}";
            $byStatus[$statusKey]['status'] = $unit->status;
            $byStatus[$statusKey]['currency'] = $currency;
            $byStatus[$statusKey]['count'] = ($byStatus[$statusKey]['count'] ?? 0) + 1;
            $byStatus[$statusKey]['value'] = ($byStatus[$statusKey]['value'] ?? 0.0) + $priceFloat;

            $rowNum++;
        }

        $lastRow = max(2, $rowNum - 1);
        $sheet->setAutoFilter("A1:{$lastCol}{$lastRow}");
        $sheet->freezePane('A2');
        foreach (
            [
                'A' => 18,
                'B' => 18,
                'C' => 22,
                'D' => 20,
                'E' => 14,
                'F' => 26,
                'G' => 18,
                'H' => 9,
                'I' => 16,
                'J' => 16,
                'K' => 7,
                'L' => 24,
                'M' => 14,
                'N' => 14,
                'O' => 10,
                'P' => 14,
                'Q' => 15,
                'R' => 38,
                'S' => 14,
            ] as $col => $w
        ) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        // Hoja 2: Resumen ejecutivo por Sucursal y por Estado (separado por moneda para nunca mezclar Bs. y S/)
        $summary = $spreadsheet->createSheet();
        $summary->setTitle('RESUMEN_STOCK');
        $summaryHeaderRows = [
            ['REPORTE DE INVENTARIO SERIALIZADO', '', '', ''],
            ['Fecha de generación', now()->format('Y-m-d H:i'), '', ''],
            ['Total unidades exportadas', $units->count(), '', ''],
        ];
        foreach ($totalsByCurrency as $curr => $val) {
            $label = $curr === 'PEN' ? 'Valorizado Perú (PEN / S/)' : 'Valorizado Bolivia (BOB / Bs.)';
            $summaryHeaderRows[] = [$label, round($val, 2), $curr, ''];
        }
        $summaryHeaderRows[] = ['', '', '', ''];
        $branchHeaderRow = count($summaryHeaderRows) + 1;
        $summaryHeaderRows[] = ['RESUMEN POR SUCURSAL / ALMACÉN', 'MONEDA', 'UNIDADES', 'VALORIZADO'];
        $summary->fromArray($summaryHeaderRows, null, 'A1');

        $summary->getStyle('A1:D1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F4E78']],
        ]);
        $summary->getStyle("A{$branchHeaderRow}:D{$branchHeaderRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F4E78']],
        ]);
        for ($r = 4; $r < $branchHeaderRow - 1; $r++) {
            $summary->getStyle("B{$r}")->getNumberFormat()->setFormatCode('#,##0.00');
        }

        $sRow = $branchHeaderRow + 1;
        foreach ($byBranch as $agg) {
            $summary->fromArray([$agg['branch'], $agg['currency'], $agg['count'], round($agg['value'], 2)], null, "A{$sRow}");
            $summary->getStyle("D{$sRow}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sRow++;
        }

        $sRow += 2;
        $summary->fromArray(['RESUMEN POR ESTADO OPERATIVO', 'MONEDA', 'UNIDADES', 'VALORIZADO'], null, "A{$sRow}");
        $summary->getStyle("A{$sRow}:D{$sRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F4E78']],
        ]);
        $sRow++;
        foreach ($byStatus as $agg) {
            $st = $agg['status'];
            $summary->fromArray([$st, $agg['currency'], $agg['count'], round($agg['value'], 2)], null, "A{$sRow}");
            $summary->getStyle("D{$sRow}")->getNumberFormat()->setFormatCode('#,##0.00');
            if (isset($statusColors[$st])) {
                $summary->getStyle("A{$sRow}:D{$sRow}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $statusColors[$st]]],
                    'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D9D9D9']]],
                ]);
            }
            $sRow++;
        }

        $summary->getColumnDimension('A')->setWidth(34);
        $summary->getColumnDimension('B')->setWidth(14);
        $summary->getColumnDimension('C')->setWidth(14);
        $summary->getColumnDimension('D')->setWidth(20);
        $spreadsheet->setActiveSheetIndex(0);

        $fileName = 'inventario_stock_' . now()->format('Y-m-d') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function validateFilters(Request $request): array
    {
        return $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'batch_id' => ['sometimes', 'nullable', 'integer', 'exists:inventory_batches,id'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['sometimes', 'nullable', 'integer', 'exists:brands,id'],
            'product_id' => ['sometimes', 'nullable', 'integer', 'exists:products,id'],
            'status' => ['sometimes', 'nullable', 'string'],
            'condition_grade' => ['sometimes', 'nullable', 'string', 'in:A,B,C+,C,D'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:2000'],
        ]);
    }

    private function buildFilteredQuery(array $filters): Builder
    {
        return InventoryUnit::query()
            ->with(['product.brand', 'product.category', 'variant.prices', 'branch', 'tester', 'approver'])
            ->when(! empty($filters['search']), function ($query) use ($filters) {
                $search = trim($filters['search']);
                $query->where(function ($q) use ($search) {
                    $q->where('serial', 'ilike', "%{$search}%")
                        ->orWhere('serial_tapa', 'ilike', "%{$search}%")
                        ->orWhere('serial_alias', 'ilike', "%{$search}%")
                        ->orWhere('details', 'ilike', "%{$search}%")
                        ->orWhereHas('product', fn($p) => $p->where('model_name', 'ilike', "%{$search}%")->orWhere('sku_base', 'ilike', "%{$search}%"))
                        ->orWhereHas('variant', fn($v) => $v->where('sku', 'ilike', "%{$search}%")->orWhere('cpu', 'ilike', "%{$search}%"));
                });
            })
            ->when(! empty($filters['branch_id']), fn($q) => $q->where('branch_id', $filters['branch_id']))
            ->when(! empty($filters['batch_id']), fn($q) => $q->where('batch_id', $filters['batch_id']))
            ->when(! empty($filters['product_id']), fn($q) => $q->where('product_id', $filters['product_id']))
            ->when(! empty($filters['category_id']), fn($q) => $q->whereHas('product', fn($p) => $p->where('category_id', $filters['category_id'])))
            ->when(! empty($filters['brand_id']), fn($q) => $q->whereHas('product', fn($p) => $p->where('brand_id', $filters['brand_id'])))
            ->when(! empty($filters['status']), fn($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['condition_grade']), fn($q) => $q->where('condition_grade', $filters['condition_grade']));
    }

    /**
     * Ver ficha de una unidad serializada específica.
     */
    public function show(InventoryUnit $inventory_unit): JsonResponse
    {
        $inventory_unit->load(['product.brand', 'product.category', 'variant.prices', 'branch', 'tester', 'approver']);

        return response()->json([
            'data' => $this->formatUnit($inventory_unit, true),
        ]);
    }

    /**
     * Historial unificado de movimientos y reclasificaciones de grado de una unidad.
     */
    public function movements(InventoryUnit $inventory_unit): JsonResponse
    {
        $movements = $inventory_unit->movements()
            ->with(['user:id,name,email', 'fromBranch:id,name,code', 'toBranch:id,name,code'])
            ->get();

        $gradeHistory = $inventory_unit->gradeHistory()
            ->with('user:id,name,email')
            ->get();

        return response()->json([
            'data' => [
                'movements' => $movements,
                'grade_history' => $gradeHistory,
            ],
        ]);
    }

    /**
     * Corrección auditada de número de serie (ej. serial del manifiesto distinto al BIOS/etiqueta).
     * Conserva el serial anterior en serial_alias para trazabilidad y búsquedas futuras.
     */
    public function correctSerial(Request $request, InventoryUnit $inventory_unit): JsonResponse
    {
        $data = $request->validate([
            'new_serial' => ['required', 'string', 'min:3', 'max:120'],
            'reason' => ['required', 'string', 'min:4', 'max:300'],
            'save_old_as_alias' => ['sometimes', 'boolean'],
        ]);

        $oldSerial = strtoupper(trim((string) $inventory_unit->serial));
        $newSerial = strtoupper(trim((string) $data['new_serial']));
        $reason = trim((string) $data['reason']);
        $saveAlias = (bool) ($data['save_old_as_alias'] ?? true);

        if ($newSerial === $oldSerial) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'new_serial' => 'El nuevo serial debe ser distinto al serial actual.',
            ]);
        }

        $collision = InventoryUnit::withTrashed()
            ->where('serial', $newSerial)
            ->where('id', '!=', $inventory_unit->id)
            ->exists();

        if ($collision) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'new_serial' => "El serial {$newSerial} ya está registrado en otra unidad del inventario.",
            ]);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($inventory_unit, $oldSerial, $newSerial, $reason, $saveAlias) {
            $alias = $inventory_unit->serial_alias;
            if ($saveAlias && $oldSerial !== '') {
                $existingAliases = array_filter(array_map('trim', explode(' / ', (string) $alias)));
                if (! in_array($oldSerial, $existingAliases, true)) {
                    $existingAliases[] = $oldSerial;
                }
                $alias = mb_substr(implode(' / ', $existingAliases), 0, 250);
            }

            $inventory_unit->update([
                'serial' => $newSerial,
                'serial_alias' => $alias,
            ]);

            app(\App\Services\StockMovementService::class)->recordMovement(
                unit: $inventory_unit,
                movementType: 'CORRECCION_SERIAL',
                toStatus: $inventory_unit->status,
                fromStatus: $inventory_unit->status,
                fromBranchId: $inventory_unit->branch_id,
                toBranchId: $inventory_unit->branch_id,
                userId: auth()->id(),
                notes: "Serial corregido: {$oldSerial} → {$newSerial}. Motivo: {$reason}"
            );
        });

        $inventory_unit->refresh()->load(['product.brand', 'product.category', 'variant.prices', 'branch', 'tester', 'approver']);

        return response()->json([
            'message' => "Serial corregido exitosamente ({$oldSerial} → {$newSerial}).",
            'data' => $this->formatUnit($inventory_unit, true),
        ]);
    }

    /**
     * Formateador enriquecido con cálculo automático de garantía y precio vigente.
     */
    private function formatUnit(InventoryUnit $unit, bool $detailed = false): array
    {
        $product = $unit->product;
        $variant = $unit->variant;
        $effectivePrice = $unit->effectivePrice();

        // Cálculo dinámico de garantía
        $warrantyInfo = $this->warrantyCalculator->calculate(
            categoryId: $product?->category_id,
            grade: $unit->condition_grade,
            price: $effectivePrice,
            productId: $unit->product_id
        );

        $data = [
            'id' => $unit->id,
            'serial' => $unit->serial,
            'serial_tapa' => $unit->serial_tapa,
            'serial_alias' => $unit->serial_alias,
            'condition_grade' => $unit->condition_grade,
            'status' => $unit->status,
            'defects' => $unit->defects ?: [],
            'details' => $unit->details,
            'battery_health' => $unit->battery_health,
            'battery_cycles' => $unit->battery_cycles,
            'price' => $effectivePrice,
            'currency' => $unit->currency(),
            'currency_symbol' => $unit->currencySymbol(),
            'price_override' => $unit->price_override,
            'cost' => $unit->cost,
            'is_approved' => (bool) $unit->is_approved,
            'tested_at' => $unit->tested_at?->format('d/m/Y H:i'),
            'testing_started_at' => $unit->testing_started_at?->format('d/m/Y H:i:s'),
            'testing_duration_seconds' => $unit->testing_duration_seconds,
            'approved_at' => $unit->approved_at?->format('d/m/Y H:i'),

            // Coberturas de garantía calculadas
            'warranty' => [
                'hardware_months' => $warrantyInfo['hardware_months'],
                'battery_months' => $warrantyInfo['battery_months'],
                'battery_label' => $warrantyInfo['battery_label'],
                'summary' => $warrantyInfo['summary'],
                'observations' => $warrantyInfo['observations'],
            ],

            // Sucursal / Almacén actual
            'branch' => $unit->branch ? [
                'id' => $unit->branch->id,
                'name' => $unit->branch->name,
                'code' => $unit->branch->code,
                'city' => $unit->branch->city,
                'type' => $unit->branch->type,
                'currency' => $unit->branch->currency ?? 'BOB',
                'currency_symbol' => $unit->branch->currencySymbol(),
            ] : null,

            // Producto Master (Ficha Técnica)
            'product' => $product ? [
                'id' => $product->id,
                'model_name' => $product->model_name,
                'sku_base' => $product->sku_base,
                'commercial_tier' => $product->commercial_tier,
                'form_factor' => $product->form_factor,
                'brand_name' => $product->brand?->name,
                'category_name' => $product->category?->name,
                'cover_image_url' => $product->cover_image_path ? $this->publicDisk()->url($product->cover_image_path) : null,
                'specs' => $product->specs ?? (object) [],
            ] : null,

            // Variante Técnica (Hardware)
            'variant' => $variant ? [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'label' => $this->variantService->label($variant),
                'cpu' => $variant->cpu,
                'ram_gb' => $variant->ram_gb,
                'storage_capacity' => $variant->storage_capacity,
                'storage_type' => $variant->storage_type,
                'gpu' => $variant->gpu,
                'variant_attrs' => $variant->variant_attrs ?? (object) [],
            ] : null,

            // Trazabilidad humana
            'tester' => $unit->tester ? [
                'id' => $unit->tester->id,
                'name' => $unit->tester->name,
                'email' => $unit->tester->email,
            ] : null,
            'approver' => $unit->approver ? [
                'id' => $unit->approver->id,
                'name' => $unit->approver->name,
                'email' => $unit->approver->email,
            ] : null,
        ];

        return $data;
    }
}
