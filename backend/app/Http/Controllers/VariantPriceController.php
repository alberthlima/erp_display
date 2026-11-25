<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\CategoryGradeRule;
use App\Models\Product;
use App\Services\VariantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Matriz de precios de Vania: variante técnica × CAT (A, B, C, D).
 * El precio de una unidad física se resuelve dinámicamente desde esta matriz,
 * por lo que al fijar un precio se actualizan todas las unidades que coinciden.
 */
class VariantPriceController extends Controller
{
    public function __construct(private readonly VariantService $variants)
    {
    }

    public function show(Product $product): JsonResponse
    {
        return response()->json(['data' => $this->matrix($product)]);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate([
            'prices' => ['required', 'array', 'min:1'],
            'prices.*.variant_id' => ['required', 'integer'],
            'prices.*.grade' => ['required', Rule::in(CategoryGradeRule::GRADES)],
            'prices.*.price' => ['required', 'numeric', 'min:0'],
        ]);

        $variantIds = $product->variants()->pluck('id')->all();

        foreach ($data['prices'] as $i => $row) {
            if (! in_array($row['variant_id'], $variantIds, true)) {
                throw ValidationException::withMessages([
                    "prices.$i.variant_id" => 'La variante no pertenece a este producto.',
                ]);
            }
        }

        DB::transaction(function () use ($product, $data) {
            $product->variants()->whereIn('id', collect($data['prices'])->pluck('variant_id'))->get()
                ->each(function ($variant) use ($data) {
                    $rows = collect($data['prices'])->where('variant_id', $variant->id)->values()->all();
                    $this->variants->syncPrices($variant, $rows);
                });
        });

        return response()->json([
            'message' => 'Precios actualizados correctamente.',
            'data' => $this->matrix($product),
        ]);
    }

    private function matrix(Product $product): array
    {
        $product->load(['category.gradeRules', 'variants.prices']);
        $category = $product->category;

        $grades = collect(CategoryGradeRule::GRADES)->map(fn ($grade) => [
            'grade' => $grade,
            'name' => $category?->gradeRules->firstWhere('grade', $grade)?->name ?? Category::DEFAULT_GRADE_RULES[$grade]['name'],
            'warranty_months' => $product->calculateWarrantyForGrade($grade),
            'publish_web' => $category?->publishesGrade($grade) ?? false,
        ])->values();

        return [
            'product' => [
                'id' => $product->id,
                'model_name' => $product->model_name,
                'category_name' => $category?->name,
            ],
            'grades' => $grades,
            'variants' => $product->variants->sortBy('sku')->values()->map(fn ($v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'label' => $this->variants->label($v),
                'prices' => collect(CategoryGradeRule::GRADES)->mapWithKeys(
                    fn ($g) => [$g => $v->priceForGrade($g)]
                ),
            ]),
        ];
    }
}
