<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\WarrantyClaim;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CustomerController extends Controller
{
    private const DOC_TYPES = ['CI', 'NIT', 'DNI', 'RUC', 'PASAPORTE', 'CEX'];
    private const BOLIVIA_EXTENSIONS = ['LP', 'CB', 'SC', 'OR', 'PT', 'TJ', 'CH', 'BE', 'PD'];
    private const CUSTOMER_TYPES = ['PERSONA', 'EMPRESA', 'REVENDEDOR'];

    /**
     * Búsqueda rápida en vivo para el POS (mín. 2 caracteres).
     */
    public function lookup(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $customers = Customer::query()
            ->active()
            ->search($q)
            ->orderByDesc('id')
            ->limit(15)
            ->get([
                'id',
                'document_type',
                'document_number',
                'document_complement',
                'document_extension',
                'full_name',
                'phone',
                'email',
                'country',
                'city',
                'address',
                'customer_type',
                'requires_invoice',
                'tax_id',
                'business_name',
                'tax_email',
            ]);

        return response()->json([
            'data' => $customers,
        ]);
    }

    /**
     * Listado paginado de clientes con filtros y resumen de compras.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'customer_type' => ['sometimes', 'nullable', 'string', 'in:' . implode(',', self::CUSTOMER_TYPES)],
            'country' => ['sometimes', 'nullable', 'string', 'in:BO,PE'],
            'requires_invoice' => ['sometimes', 'nullable', 'in:true,false,1,0'],
            'is_active' => ['sometimes', 'nullable', 'in:true,false,1,0'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Customer::query()
            ->withCount([
                'sales' => fn ($q) => $q->where('status', '!=', 'ANULADO'),
            ])
            ->withSum(
                ['sales as total_spent_bob' => fn ($q) => $q->where('status', '!=', 'ANULADO')->where('currency', 'BOB')],
                'total'
            )
            ->withSum(
                ['sales as total_spent_pen' => fn ($q) => $q->where('status', '!=', 'ANULADO')->where('currency', 'PEN')],
                'total'
            )
            ->when(! empty($filters['search']), fn ($q) => $q->search($filters['search']))
            ->when(! empty($filters['customer_type']), fn ($q) => $q->where('customer_type', $filters['customer_type']))
            ->when(! empty($filters['country']), fn ($q) => $q->where('country', $filters['country']))
            ->when(array_key_exists('requires_invoice', $filters) && $filters['requires_invoice'] !== null && $filters['requires_invoice'] !== '', function ($q) use ($filters) {
                $val = filter_var($filters['requires_invoice'], FILTER_VALIDATE_BOOLEAN);
                $q->where('requires_invoice', $val);
            })
            ->when(array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '', function ($q) use ($filters) {
                $val = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN);
                $q->where('is_active', $val);
            })
            ->latest('id');

        return response()->json([
            'data' => $query->paginate($filters['per_page'] ?? 20),
        ]);
    }

    /**
     * Crear ficha de cliente.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validateCustomer($request);
        $this->assertUniqueDocument($data['document_number'], $data['document_complement']);

        $customer = Customer::create(array_merge($data, [
            'created_by' => auth()->id(),
        ]));

        return response()->json([
            'message' => "Cliente {$customer->full_name} registrado correctamente.",
            'data' => $customer,
        ], 201);
    }

    /**
     * Ver detalle completo del cliente + historial de compras, devoluciones y garantías.
     */
    public function show(Customer $customer): JsonResponse
    {
        $docRaw = trim((string) $customer->document_number);
        $docFormatted = trim((string) $customer->formatted_document);

        $sales = Sale::query()
            ->with([
                'branch:id,code,name,currency',
                'seller:id,name,surname',
                'user:id,name,surname',
                'items.inventoryUnit.product.brand',
                'items.inventoryUnit.variant',
            ])
            ->where(function ($q) use ($customer, $docRaw, $docFormatted) {
                $q->where('customer_id', $customer->id);
                if ($docRaw !== '') {
                    $q->orWhere('customer_document', $docRaw);
                    if ($docFormatted !== '' && $docFormatted !== $docRaw) {
                        $q->orWhere('customer_document', $docFormatted);
                    }
                }
            })
            ->latest('id')
            ->limit(30)
            ->get();

        $saleIds = $sales->pluck('id')->all();

        $returns = SaleReturn::query()
            ->with(['branch:id,code,name', 'items.inventoryUnit.product.brand'])
            ->where(function ($q) use ($saleIds, $docRaw, $docFormatted) {
                if (! empty($saleIds)) {
                    $q->whereIn('sale_id', $saleIds);
                }
                if ($docRaw !== '') {
                    $method = ! empty($saleIds) ? 'orWhere' : 'where';
                    $q->{$method}('customer_document', $docRaw);
                    if ($docFormatted !== '' && $docFormatted !== $docRaw) {
                        $q->orWhere('customer_document', $docFormatted);
                    }
                }
            })
            ->latest('id')
            ->limit(20)
            ->get();

        $warranties = WarrantyClaim::query()
            ->with(['inventoryUnit.product.brand', 'receivedBranch:id,code,name', 'currentBranch:id,code,name'])
            ->where(function ($q) use ($saleIds, $docRaw, $docFormatted) {
                if (! empty($saleIds)) {
                    $q->whereIn('sale_id', $saleIds);
                }
                if ($docRaw !== '') {
                    $method = ! empty($saleIds) ? 'orWhere' : 'where';
                    $q->{$method}('customer_document', $docRaw);
                    if ($docFormatted !== '' && $docFormatted !== $docRaw) {
                        $q->orWhere('customer_document', $docFormatted);
                    }
                }
            })
            ->latest('id')
            ->limit(20)
            ->get();

        return response()->json([
            'data' => array_merge($customer->toArray(), [
                'sales' => $sales,
                'returns' => $returns,
                'warranties' => $warranties,
            ]),
        ]);
    }

    /**
     * Actualizar ficha de cliente.
     */
    public function update(Request $request, Customer $customer): JsonResponse
    {
        $data = $this->validateCustomer($request);
        $this->assertUniqueDocument($data['document_number'], $data['document_complement'], $customer->id);

        $customer->update($data);

        return response()->json([
            'message' => "Cliente {$customer->full_name} actualizado correctamente.",
            'data' => $customer->fresh(),
        ]);
    }

    /**
     * Eliminar cliente (soft delete).
     */
    public function destroy(Customer $customer): JsonResponse
    {
        $customer->delete();

        return response()->json([
            'message' => "Cliente {$customer->full_name} eliminado correctamente.",
        ]);
    }

    private function validateCustomer(Request $request): array
    {
        $data = $request->validate([
            'document_type' => ['sometimes', 'nullable', 'string', 'in:' . implode(',', self::DOC_TYPES)],
            'document_number' => ['required', 'string', 'max:40'],
            'document_complement' => ['sometimes', 'nullable', 'string', 'max:10'],
            'document_extension' => ['sometimes', 'nullable', 'string', 'in:' . implode(',', self::BOLIVIA_EXTENSIONS)],
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'email' => ['sometimes', 'nullable', 'email', 'max:150'],
            'country' => ['sometimes', 'nullable', 'string', 'in:BO,PE'],
            'city' => ['sometimes', 'nullable', 'string', 'max:80'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'customer_type' => ['sometimes', 'nullable', 'string', 'in:' . implode(',', self::CUSTOMER_TYPES)],
            'requires_invoice' => ['sometimes', 'boolean'],
            'tax_id' => ['required_if:requires_invoice,true,1', 'nullable', 'string', 'max:40'],
            'business_name' => ['required_if:requires_invoice,true,1', 'nullable', 'string', 'max:180'],
            'tax_email' => ['sometimes', 'nullable', 'email', 'max:150'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $docNum = Customer::normalizeDocumentNumber($data['document_number']);
        if ($docNum === '') {
            throw ValidationException::withMessages([
                'document_number' => 'El número de documento es obligatorio.',
            ]);
        }

        return [
            'document_type' => strtoupper((string) ($data['document_type'] ?? 'CI')),
            'document_number' => $docNum,
            'document_complement' => Customer::normalizeComplement($data['document_complement'] ?? null),
            'document_extension' => Customer::normalizeExtension($data['document_extension'] ?? null),
            'full_name' => trim($data['full_name']),
            'phone' => isset($data['phone']) && trim((string) $data['phone']) !== '' ? trim((string) $data['phone']) : null,
            'email' => isset($data['email']) && trim((string) $data['email']) !== '' ? trim((string) $data['email']) : null,
            'country' => strtoupper((string) ($data['country'] ?? 'BO')),
            'city' => isset($data['city']) && trim((string) $data['city']) !== '' ? trim((string) $data['city']) : null,
            'address' => isset($data['address']) && trim((string) $data['address']) !== '' ? trim((string) $data['address']) : null,
            'customer_type' => strtoupper((string) ($data['customer_type'] ?? 'PERSONA')),
            'requires_invoice' => (bool) ($data['requires_invoice'] ?? false),
            'tax_id' => isset($data['tax_id']) && trim((string) $data['tax_id']) !== '' ? trim((string) $data['tax_id']) : null,
            'business_name' => isset($data['business_name']) && trim((string) $data['business_name']) !== '' ? trim((string) $data['business_name']) : null,
            'tax_email' => isset($data['tax_email']) && trim((string) $data['tax_email']) !== '' ? trim((string) $data['tax_email']) : null,
            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ];
    }

    private function assertUniqueDocument(string $docNumber, ?string $complement, ?int $ignoreId = null): void
    {
        $normDoc = strtolower($docNumber);
        $normComp = strtolower((string) ($complement ?? ''));

        $exists = Customer::query()
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->whereRaw('LOWER(document_number) = ?', [$normDoc])
            ->whereRaw("COALESCE(LOWER(document_complement), '') = ?", [$normComp])
            ->exists();

        if ($exists) {
            $label = $complement ? "{$docNumber}-{$complement}" : $docNumber;
            throw ValidationException::withMessages([
                'document_number' => "Ya existe un cliente registrado con el documento {$label}.",
            ]);
        }
    }
}
