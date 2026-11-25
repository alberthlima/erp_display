<?php

namespace App\Services;

use App\Models\Product;
use App\Models\WarrantyRule;

class WarrantyCalculatorService
{
    /**
     * Calcula la garantía de hardware y batería en base a:
     * - Categoría del producto
     * - Grado de condición (A, B, C+, C, D)
     * - Precio comercial en Bs (para umbrales)
     * - Modelo específico (para excepciones como L13 Yoga o MacBook Air)
     *
     * @return array{
     *   hardware_months: int,
     *   battery_months: int|null,
     *   battery_label: string,
     *   observations: string|null,
     *   rule_id: int|null,
     *   summary: string
     * }
     */
    public function calculate(
        ?int $categoryId,
        string $grade,
        ?float $price = null,
        ?int $productId = null
    ): array {
        $normalizedGrade = strtoupper(trim($grade));

        // 1. Verificar si existe override manual en el producto (garantía de chasis excepcional)
        $productOverride = null;
        if ($productId) {
            $product = Product::find($productId);
            if ($product && $product->warranty_override_months !== null) {
                $productOverride = (int) $product->warranty_override_months;
            }
            if ($product && ! $categoryId) {
                $categoryId = $product->category_id;
            }
        }

        // 2. Buscar excepciones de Modelo Específico (ej. L13 Yoga G1, MacBook Air 11)
        $modelRule = null;
        if ($productId) {
            $modelRule = WarrantyRule::active()
                ->where('product_id', $productId)
                ->orderByDesc('priority')
                ->first();
        }

        // 3. Buscar regla aplicable por Categoría + Grado + Umbral de Precio
        $categoryRule = null;
        if ($categoryId) {
            $query = WarrantyRule::active()
                ->where('category_id', $categoryId)
                ->whereNull('product_id')
                ->where(function ($q) use ($normalizedGrade) {
                    $q->where('condition_grade', $normalizedGrade)
                      ->orWhere('condition_grade', 'ALL');

                    // Grados agrupados como CAT. A y B o CAT. C y D
                    if (in_array($normalizedGrade, ['A', 'B'], true)) {
                        $q->orWhere('condition_grade', 'A_B')
                          ->orWhere('condition_grade', 'A,B');
                    }
                    if (in_array($normalizedGrade, ['C', 'C+', 'D'], true)) {
                        $q->orWhere('condition_grade', 'C_D')
                          ->orWhere('condition_grade', 'C,D');
                    }
                });

            // Filtrado por umbral de precio si se dispone del valor
            if ($price !== null) {
                $query->where(function ($q) use ($price) {
                    $q->where(function ($sub) use ($price) {
                        $sub->whereNull('min_price')->orWhere('min_price', '<=', $price);
                    })->where(function ($sub) use ($price) {
                        $sub->whereNull('max_price')->orWhere('max_price', '>=', $price);
                    });
                });
            }

            $categoryRule = $query->orderByDesc('priority')->first();
        }

        // 4. Si no se encontró regla por categoría pero hay reglas generales (category_id null)
        if (! $categoryRule && ! $modelRule) {
            $categoryRule = WarrantyRule::active()
                ->whereNull('category_id')
                ->whereNull('product_id')
                ->where(function ($q) use ($normalizedGrade) {
                    $q->where('condition_grade', $normalizedGrade)
                      ->orWhere('condition_grade', 'ALL');
                })
                ->orderByDesc('priority')
                ->first();
        }

        // Determinar hardware_months
        $hardwareMonths = null;
        $batteryMonths = null;
        $observations = null;
        $appliedRuleId = null;

        if ($productOverride !== null) {
            $hardwareMonths = $productOverride;
            $observations = 'Garantía excepcional fijada en la Ficha Técnica';
        } elseif ($categoryRule) {
            $hardwareMonths = $categoryRule->hardware_months;
            $batteryMonths = $categoryRule->battery_months;
            $observations = $categoryRule->observations;
            $appliedRuleId = $categoryRule->id;
        }

        // Si aún no hay regla específica en warranty_rules, consultar compatibilidad con category_grade_rules o default
        if ($hardwareMonths === null && $categoryId) {
            $category = \App\Models\Category::find($categoryId);
            if ($category) {
                $hardwareMonths = $category->warrantyForGrade($normalizedGrade);
            }
        }

        if ($hardwareMonths === null) {
            $hardwareMonths = match ($normalizedGrade) {
                'A' => 24,
                'B' => 12,
                'C', 'C+' => 6,
                'D' => 3,
                default => 12,
            };
        }

        // Si hay regla de modelo específica:
        if ($modelRule) {
            $appliedRuleId = $modelRule->id;
            if ($modelRule->battery_override_only) {
                // Solo pisa la batería (ej: 0 meses de batería), conservando el hardware del CAT/precio
                $batteryMonths = $modelRule->battery_months;
                $observations = ($observations ? $observations . ' | ' : '') . ($modelRule->observations ?: 'Excepción de lote en batería');
            } else {
                if ($productOverride === null) {
                    $hardwareMonths = $modelRule->hardware_months;
                }
                $batteryMonths = $modelRule->battery_months;
                $observations = $modelRule->observations;
            }
        }

        // Formatear etiqueta de batería
        $batteryLabel = match ($batteryMonths) {
            null => 'No aplica',
            0 => '0 meses (Sin cobertura)',
            1 => '1 mes de batería',
            default => $batteryMonths . ' meses de batería',
        };

        $summary = "{$hardwareMonths}m Hardware";
        if ($batteryMonths !== null) {
            $summary .= " / " . ($batteryMonths === 0 ? "0m Bat" : "{$batteryMonths}m Bat");
        }

        return [
            'hardware_months' => $hardwareMonths,
            'battery_months' => $batteryMonths,
            'battery_label' => $batteryLabel,
            'observations' => $observations,
            'rule_id' => $appliedRuleId,
            'summary' => $summary,
        ];
    }
}
