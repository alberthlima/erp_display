<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\PriceAuditLog;
use App\Models\Product;
use App\Models\VariantPrice;
use App\Services\VariantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Matriz de precios: variante técnica × CAT (A, B, C, D).
 * El precio de una unidad física se resuelve dinámicamente desde esta matriz,
 * por lo que al fijar un precio se actualizan todas las unidades que coinciden.
 */
class VariantPriceController extends Controller
{
    public function __construct(private readonly VariantService $variants) {}

    public function show(Request $request, Product $product): JsonResponse
    {
        $currency = strtoupper((string) $request->query('currency', 'BOB'));
        if (! in_array($currency, VariantPrice::CURRENCIES, true)) {
            $currency = 'BOB';
        }

        return response()->json(['data' => $this->matrix($product, $currency)]);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate([
            'currency' => ['sometimes', Rule::in(VariantPrice::CURRENCIES)],
            'prices' => ['required', 'array', 'min:1'],
            'prices.*.variant_id' => ['required', 'integer'],
            'prices.*.grade' => ['required', Rule::in(VariantPrice::GRADES)],
            'prices.*.currency' => ['sometimes', Rule::in(VariantPrice::CURRENCIES)],
            'prices.*.price' => ['required', 'numeric', 'min:0'],
        ]);

        $currency = strtoupper((string) ($data['currency'] ?? 'BOB'));
        $variantIds = $product->variants()->pluck('id')->all();

        foreach ($data['prices'] as $i => $row) {
            if (! in_array($row['variant_id'], $variantIds, true)) {
                throw ValidationException::withMessages([
                    "prices.$i.variant_id" => 'La variante no pertenece a este producto.',
                ]);
            }
        }

        DB::transaction(function () use ($product, $data, $currency) {
            $product->variants()->with('prices')->whereIn('id', collect($data['prices'])->pluck('variant_id'))->get()
                ->each(function ($variant) use ($product, $data, $currency) {
                    $rows = collect($data['prices'])->where('variant_id', $variant->id)->values()->all();
                    foreach ($rows as $row) {
                        $rowCurrency = strtoupper((string) ($row['currency'] ?? $currency));
                        $oldPrice = $variant->priceForGrade($row['grade'], $rowCurrency);
                        $newPrice = round((float) $row['price'], 2);
                        if ($oldPrice === null || abs((float) $oldPrice - $newPrice) > 0.001) {
                            PriceAuditLog::create([
                                'product_id' => $product->id,
                                'variant_id' => $variant->id,
                                'grade' => $row['grade'],
                                'currency' => $rowCurrency,
                                'old_price' => $oldPrice,
                                'new_price' => $newPrice,
                                'user_id' => auth()->id(),
                                'reason' => 'Actualización de tarifario',
                            ]);
                        }
                    }
                    $this->variants->syncPrices($variant, $rows, $currency);
                });
        });

        return response()->json([
            'message' => 'Precios actualizados correctamente.',
            'data' => $this->matrix($product, $currency),
        ]);
    }

    private function matrix(Product $product, string $currency = 'BOB'): array
    {
        $currency = strtoupper($currency ?: 'BOB');
        $product->load(['category', 'variants.prices']);
        $category = $product->category;

        // Conteo real de unidades físicas activas (no vendidas ni dadas de baja) agrupadas por moneda, variante y CAT
        $rawCounts = DB::table('inventory_units as u')
            ->join('branches as b', 'b.id', '=', 'u.branch_id')
            ->where('u.product_id', $product->id)
            ->whereNull('u.deleted_at')
            ->whereNotIn('u.status', ['VENDIDO', 'BAJA'])
            ->select('b.currency', 'u.variant_id', 'u.condition_grade', DB::raw('COUNT(*) as total'))
            ->groupBy('b.currency', 'u.variant_id', 'u.condition_grade')
            ->get();

        $stockByCurrency = array_fill_keys(VariantPrice::CURRENCIES, 0);
        $stockByVariantGrade = [];
        $stockByGrade = array_fill_keys(VariantPrice::GRADES, 0);

        foreach ($rawCounts as $row) {
            $rowCurrency = strtoupper((string) ($row->currency ?: 'BOB'));
            $count = (int) $row->total;
            if (isset($stockByCurrency[$rowCurrency])) {
                $stockByCurrency[$rowCurrency] += $count;
            }
            if ($rowCurrency !== $currency || ! $row->variant_id) {
                continue;
            }
            $gradeKey = strtoupper((string) $row->condition_grade);
            if ($gradeKey === 'C+') {
                $gradeKey = 'C';
            }
            if (! in_array($gradeKey, VariantPrice::GRADES, true)) {
                continue;
            }
            $vid = (int) $row->variant_id;
            $stockByVariantGrade[$vid][$gradeKey] = ($stockByVariantGrade[$vid][$gradeKey] ?? 0) + $count;
            $stockByGrade[$gradeKey] += $count;
        }

        $grades = collect(VariantPrice::GRADES)->map(fn($grade) => [
            'grade' => $grade,
            'name' => Category::DEFAULT_GRADE_RULES[$grade]['name'] ?? "CAT $grade",
            'warranty_months' => $product->calculateWarrantyForGrade($grade),
            'publish_web' => $category?->publishesGrade($grade) ?? false,
            'stock_total' => $stockByGrade[$grade] ?? 0,
        ])->values();

        return [
            'currency' => $currency,
            'currency_symbol' => $currency === 'PEN' ? 'S/' : 'Bs.',
            'currencies' => VariantPrice::CURRENCIES,
            'stock_by_currency' => $stockByCurrency,
            'product' => [
                'id' => $product->id,
                'model_name' => $product->model_name,
                'category_name' => $category?->name,
            ],
            'grades' => $grades,
            'variants' => $product->variants->sortBy('sku')->values()->map(function ($v) use ($currency, $stockByVariantGrade) {
                $perGrade = collect(VariantPrice::GRADES)->mapWithKeys(
                    fn($g) => [$g => $stockByVariantGrade[$v->id][$g] ?? 0]
                );

                return [
                    'id' => $v->id,
                    'sku' => $v->sku,
                    'label' => $this->variants->label($v),
                    'stock_total' => (int) $perGrade->sum(),
                    'stock_by_grade' => $perGrade,
                    'prices' => collect(VariantPrice::GRADES)->mapWithKeys(
                        fn($g) => [$g => $v->priceForGrade($g, $currency)]
                    ),
                ];
            }),
            'recent_audit' => PriceAuditLog::query()
                ->with(['user:id,name,surname', 'variant:id,sku'])
                ->where('product_id', $product->id)
                ->where('currency', $currency)
                ->latest('id')
                ->limit(15)
                ->get()
                ->map(fn (PriceAuditLog $log) => [
                    'id' => $log->id,
                    'variant_sku' => $log->variant?->sku,
                    'grade' => $log->grade,
                    'currency' => $log->currency,
                    'old_price' => $log->old_price,
                    'new_price' => $log->new_price,
                    'user_name' => $log->user ? trim($log->user->name . ' ' . ($log->user->surname ?? '')) : 'Sistema',
                    'created_at' => $log->created_at?->format('d/m/Y H:i'),
                ]),
        ];
    }
}
