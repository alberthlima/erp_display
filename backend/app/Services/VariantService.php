<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Str;

/**
 * Lógica del Nivel 2 (variante técnica): normalización, detección de duplicados
 * por huella (signature), creación "al vuelo", SKU y matriz de precios.
 */
class VariantService
{
    /**
     * Extrae y limpia solo los ejes técnicos (columnas + variant_attrs).
     */
    public function normalize(array $data): array
    {
        $clean = [];

        foreach (ProductVariant::COLUMN_KEYS as $key) {
            $value = $data[$key] ?? null;
            $value = is_string($value) ? trim(preg_replace('/\s+/', ' ', $value)) : $value;
            if ($key === 'cpu' && is_string($value) && $value !== '') {
                $value = $this->normalizeCpu($value);
            }
            if ($key === 'gpu' && is_string($value) && $value !== '') {
                if (in_array(mb_strtolower($value), ['integrado', 'integrada'], true)) {
                    $value = 'Integrada';
                }
            }
            $clean[$key] = ($value === '' || $value === null) ? null : $value;
        }

        $attrs = collect($data['variant_attrs'] ?? [])
            ->map(fn ($v) => is_string($v) ? trim($v) : $v)
            ->filter(fn ($v) => $v !== null && $v !== '' && $v !== [])
            ->all();

        $clean['variant_attrs'] = $attrs ?: null;

        return $clean;
    }

    /**
     * Devuelve la variante con esa combinación técnica; la crea si no existe.
     *
     * @return array{0: ProductVariant, 1: bool} [variante, creada_o_restaurada]
     */
    public function findOrCreate(Product $product, array $data, ?string $sku = null, bool $isActive = true): array
    {
        $attrs = $this->normalize($data);
        $signature = ProductVariant::makeSignature($attrs);

        $existing = ProductVariant::withTrashed()
            ->where('product_id', $product->id)
            ->where('signature', $signature)
            ->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();

                return [$existing, true];
            }

            return [$existing, false];
        }

        $variant = ProductVariant::create($attrs + [
            'product_id' => $product->id,
            'sku' => $sku ?: $this->generateSku($product, $attrs),
            'is_active' => $isActive,
        ]);

        return [$variant, true];
    }

    public function generateSku(Product $product, array $attrs): string
    {
        $extra = collect($attrs['variant_attrs'] ?? [])
            ->map(fn ($v) => is_array($v) ? implode('-', $v) : (is_bool($v) ? ($v ? 'SI' : 'NO') : $v))
            ->map(fn ($v) => Str::slug((string) $v))
            ->values()
            ->all();

        $parts = array_merge([
            $product->sku_base ?: Str::slug($product->model_name),
            ! empty($attrs['cpu']) ? Str::slug($attrs['cpu']) : null,
            ! empty($attrs['ram_gb']) ? $attrs['ram_gb'].'GB' : null,
            ! empty($attrs['storage_capacity']) ? Str::slug($attrs['storage_capacity']) : null,
        ], $extra);

        $base = strtoupper(implode('-', array_filter($parts))) ?: 'VAR';
        $sku = $base;
        $suffix = 2;

        while (ProductVariant::withTrashed()->where('sku', $sku)->exists()) {
            $sku = $base.'-'.$suffix++;
        }

        return $sku;
    }

    /**
     * Fija precios (variante × CAT × moneda). Acepta [['grade'=>'A','price'=>3800,'currency'=>'BOB'], ...].
     */
    public function syncPrices(ProductVariant $variant, array $prices, string $defaultCurrency = 'BOB'): void
    {
        $defaultCurrency = strtoupper($defaultCurrency ?: 'BOB');

        foreach ($prices as $row) {
            $currency = strtoupper((string) ($row['currency'] ?? $defaultCurrency));
            $variant->prices()->updateOrCreate(
                [
                    'grade' => strtoupper($row['grade']),
                    'currency' => $currency,
                ],
                ['price' => $row['price']]
            );
        }

        $variant->unsetRelation('prices');
    }

    /**
     * Normaliza nomenclaturas equivalentes de CPU (ej. "Core i7 11va" -> "I7 11VA")
     * para evitar variantes duplicadas por diferencias de escritura en testing.
     */
    private function normalizeCpu(string $cpu): string
    {
        if (preg_match('/^(?:intel\s+)?(?:core\s+)?(i[3579])\s+(\d{1,2}(?:ta|va|ma|da|ra|na|vo|mo|to)?)$/i', $cpu, $m)) {
            return strtoupper($m[1].' '.$m[2]);
        }

        return $cpu;
    }

    /**
     * Etiqueta legible de la combinación técnica.
     */
    public function label(ProductVariant $variant): string
    {
        $extra = collect($variant->variant_attrs ?? [])
            ->map(fn ($v) => is_array($v) ? implode('/', $v) : (is_bool($v) ? ($v ? 'Sí' : 'No') : $v))
            ->values()
            ->all();

        return implode(' / ', array_filter(array_merge([
            $variant->cpu,
            $variant->ram_gb ? $variant->ram_gb.'GB' : null,
            $variant->storage_capacity,
            $variant->gpu,
        ], $extra))) ?: 'Configuración única';
    }
}
