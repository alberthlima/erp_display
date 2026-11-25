<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\VariantService;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(VariantService $variants): void
    {
        $brands = collect(['Lenovo', 'Dell', 'HP', 'Apple'])->mapWithKeys(fn ($name) => [
            $name => Brand::firstOrCreate(['name' => $name], ['slug' => strtolower($name), 'is_active' => true]),
        ]);

        $categories = Category::all()->keyBy('code');

        $catalog = [
            [
                'brand' => 'Lenovo', 'category' => 'LAPTOPS', 'model_name' => 'ThinkPad T490', 'sku_base' => 'LEN-T490',
                'form_factor' => 'Laptop',
                'specs' => ['screen_size' => '14.0"', 'screen_resolution' => 'FHD (1920x1080)', 'is_touch' => false, 'keyboard_type' => 'Retroiluminado', 'has_webcam' => true, 'ports' => 'HDMI, USB-C Thunderbolt 3, 2x USB 3.1, Jack 3.5mm'],
                'description' => 'Laptop empresarial ThinkPad T490 con chasis reforzado y durabilidad MIL-STD-810G.',
                'variants' => [
                    ['cpu' => 'Intel Core i5-8365U', 'ram_gb' => 16, 'storage_capacity' => '256GB', 'storage_type' => 'SSD NVMe', 'gpu' => 'Integrada', 'prices' => ['A' => 3800, 'B' => 3400, 'C' => 3000]],
                    ['cpu' => 'Intel Core i7-8665U', 'ram_gb' => 16, 'storage_capacity' => '512GB', 'storage_type' => 'SSD NVMe', 'gpu' => 'Integrada', 'prices' => ['A' => 4400, 'B' => 4000]],
                ],
            ],
            [
                'brand' => 'Dell', 'category' => 'LAPTOPS', 'model_name' => 'Latitude 5420', 'sku_base' => 'DEL-LAT5420',
                'form_factor' => 'Laptop',
                'specs' => ['screen_size' => '14.0"', 'screen_resolution' => 'FHD (1920x1080)', 'is_touch' => false, 'keyboard_type' => 'Retroiluminado', 'has_webcam' => true, 'ports' => 'HDMI 2.0, 2x Thunderbolt 4, 2x USB 3.2, RJ-45'],
                'description' => 'Dell Latitude 5420 con procesadores Intel Core de 11va generación.',
                'variants' => [
                    ['cpu' => 'Intel Core i5-1145G7', 'ram_gb' => 16, 'storage_capacity' => '256GB', 'storage_type' => 'SSD NVMe', 'gpu' => 'Intel Iris Xe Graphics', 'prices' => ['A' => 4200, 'B' => 3800]],
                ],
            ],
            [
                'brand' => 'Dell', 'category' => 'PCS', 'model_name' => 'OptiPlex 7070 Micro', 'sku_base' => 'DEL-OPT7070M',
                'form_factor' => 'Tiny / Micro',
                'specs' => ['form_factor' => 'Micro / Tiny / Mini PC', 'video_outputs' => ['DisplayPort', 'HDMI'], 'connectivity' => 'Opcional / Wi-Fi USB', 'power_supply' => 'Adaptador original'],
                'description' => 'Computadora ultra compacta empresarial para puestos de espacio reducido.',
                'variants' => [
                    ['cpu' => 'Intel Core i5-9500T', 'ram_gb' => 16, 'storage_capacity' => '256GB', 'storage_type' => 'SSD NVMe', 'gpu' => 'Integrada', 'prices' => ['A' => 2800, 'B' => 2400]],
                ],
            ],
            [
                'brand' => 'Dell', 'category' => 'MONITORES', 'model_name' => 'Monitor Dell P2419H', 'sku_base' => 'DEL-P2419H',
                'form_factor' => 'Monitor',
                'specs' => ['screen_size' => '24.0"', 'screen_resolution' => 'FHD (1920x1080)', 'panel_type' => 'IPS', 'refresh_rate' => '60 Hz', 'video_inputs' => ['HDMI', 'DisplayPort', 'VGA'], 'base_type' => 'Ajustable en altura, giro y pivot', 'vesa_compatible' => true],
                'description' => 'Monitor profesional de 24 pulgadas con bordes ultra delgados.',
                // Monitores: sin ejes de variación → una única variante "Configuración única"
                'variants' => [
                    ['prices' => ['A' => 1200, 'B' => 1050, 'C' => 900]],
                ],
            ],
        ];

        foreach ($catalog as $row) {
            $product = Product::updateOrCreate(
                ['model_name' => $row['model_name']],
                [
                    'brand_id' => $brands[$row['brand']]->id,
                    'category_id' => $categories[$row['category']]->id,
                    'slug' => \Illuminate\Support\Str::slug($row['model_name']),
                    'sku_base' => $row['sku_base'],
                    'commercial_tier' => 'Media / Corporativa',
                    'form_factor' => $row['form_factor'],
                    'specs' => $row['specs'],
                    'commercial_description' => $row['description'],
                    'is_active' => true,
                ]
            );

            foreach ($row['variants'] as $variantData) {
                $prices = $variantData['prices'];
                unset($variantData['prices']);

                [$variant] = $variants->findOrCreate($product, $variantData);
                $variants->syncPrices($variant, collect($prices)->map(
                    fn ($price, $grade) => ['grade' => $grade, 'price' => $price]
                )->values()->all());
            }
        }
    }
}
