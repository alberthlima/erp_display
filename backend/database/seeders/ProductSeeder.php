<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Asegurar marcas base
        $lenovo = Brand::firstOrCreate(['name' => 'Lenovo'], ['slug' => 'lenovo', 'is_active' => true]);
        $dell   = Brand::firstOrCreate(['name' => 'Dell'], ['slug' => 'dell', 'is_active' => true]);
        $hp     = Brand::firstOrCreate(['name' => 'HP'], ['slug' => 'hp', 'is_active' => true]);
        $apple  = Brand::firstOrCreate(['name' => 'Apple'], ['slug' => 'apple', 'is_active' => true]);

        // Categorías
        $catLaptop  = Category::where('code', 'LAPTOP')->first();
        $catDesktop = Category::where('code', 'DESKTOP')->first();
        $catMonitor = Category::where('code', 'MONITOR')->first();

        // 1. Lenovo ThinkPad T490 (Laptop)
        if ($catLaptop) {
            $t490 = Product::updateOrCreate(
                ['model_name' => 'ThinkPad T490'],
                [
                    'brand_id' => $lenovo->id,
                    'category_id' => $catLaptop->id,
                    'slug' => 'thinkpad-t490',
                    'sku_base' => 'LEN-T490',
                    'commercial_tier' => 'Media / Corporativa',
                    'form_factor' => 'Laptop',
                    'screen_size' => '14.0"',
                    'screen_resolution' => 'FHD (1920x1080)',
                    'screen_type' => 'IPS',
                    'is_touch' => false,
                    'keyboard_type' => 'Retroiluminado',
                    'has_webcam' => true,
                    'connectivity_ports' => 'HDMI, USB-C Thunderbolt 3, 2x USB 3.1, Jack 3.5mm, Lector MicroSD',
                    'commercial_description' => 'Laptop empresarial legendaria ThinkPad T490 con chasis reforzado de fibra de vidrio y durabilidad militar MIL-STD-810G.',
                    'is_active' => true,
                ]
            );

            // Variantes CAT A, B, C para i5 / 16GB / 256GB SSD
            $this->createVariantIfNotExists($t490, [
                'sku' => 'LEN-T490-I5-16-256-A',
                'cpu' => 'Intel Core i5-8365U',
                'ram_gb' => 16,
                'storage_capacity' => '256GB',
                'storage_type' => 'SSD NVMe',
                'gpu' => 'Intel UHD Graphics 620',
                'condition_grade' => 'A',
                'price' => 3800.00,
                'warranty_months' => 24,
            ]);

            $this->createVariantIfNotExists($t490, [
                'sku' => 'LEN-T490-I5-16-256-B',
                'cpu' => 'Intel Core i5-8365U',
                'ram_gb' => 16,
                'storage_capacity' => '256GB',
                'storage_type' => 'SSD NVMe',
                'gpu' => 'Intel UHD Graphics 620',
                'condition_grade' => 'B',
                'price' => 3400.00,
                'warranty_months' => 12,
            ]);

            $this->createVariantIfNotExists($t490, [
                'sku' => 'LEN-T490-I5-16-256-C',
                'cpu' => 'Intel Core i5-8365U',
                'ram_gb' => 16,
                'storage_capacity' => '256GB',
                'storage_type' => 'SSD NVMe',
                'gpu' => 'Intel UHD Graphics 620',
                'condition_grade' => 'C',
                'price' => 3000.00,
                'warranty_months' => 6,
            ]);

            // 2. Dell Latitude 5420 (Laptop)
            $lat5420 = Product::updateOrCreate(
                ['model_name' => 'Latitude 5420'],
                [
                    'brand_id' => $dell->id,
                    'category_id' => $catLaptop->id,
                    'slug' => 'latitude-5420',
                    'sku_base' => 'DEL-LAT5420',
                    'commercial_tier' => 'Media / Corporativa',
                    'form_factor' => 'Laptop',
                    'screen_size' => '14.0"',
                    'screen_resolution' => 'FHD (1920x1080)',
                    'screen_type' => 'WVA',
                    'is_touch' => false,
                    'keyboard_type' => 'Retroiluminado',
                    'has_webcam' => true,
                    'connectivity_ports' => 'HDMI 2.0, 2x Thunderbolt 4 USB-C, 2x USB 3.2, RJ-45, Jack 3.5mm',
                    'commercial_description' => 'Dell Latitude 5420 con procesadores Intel Core de 11va generación y tecnología Dell Optimizer.',
                    'is_active' => true,
                ]
            );

            $this->createVariantIfNotExists($lat5420, [
                'sku' => 'DEL-LAT5420-I5-16-256-A',
                'cpu' => 'Intel Core i5-1145G7',
                'ram_gb' => 16,
                'storage_capacity' => '256GB',
                'storage_type' => 'SSD NVMe',
                'gpu' => 'Intel Iris Xe',
                'condition_grade' => 'A',
                'price' => 4200.00,
                'warranty_months' => 24,
            ]);

            $this->createVariantIfNotExists($lat5420, [
                'sku' => 'DEL-LAT5420-I5-16-256-B',
                'cpu' => 'Intel Core i5-1145G7',
                'ram_gb' => 16,
                'storage_capacity' => '256GB',
                'storage_type' => 'SSD NVMe',
                'gpu' => 'Intel Iris Xe',
                'condition_grade' => 'B',
                'price' => 3800.00,
                'warranty_months' => 12,
            ]);

            // 3. HP EliteBook 840 G6 (Laptop)
            $eb840 = Product::updateOrCreate(
                ['model_name' => 'EliteBook 840 G6'],
                [
                    'brand_id' => $hp->id,
                    'category_id' => $catLaptop->id,
                    'slug' => 'elitebook-840-g6',
                    'sku_base' => 'HP-EB840G6',
                    'commercial_tier' => 'Media / Corporativa',
                    'form_factor' => 'Laptop',
                    'screen_size' => '14.0"',
                    'screen_resolution' => 'FHD (1920x1080)',
                    'screen_type' => 'IPS',
                    'is_touch' => false,
                    'keyboard_type' => 'Retroiluminado',
                    'has_webcam' => true,
                    'connectivity_ports' => 'HDMI 1.4b, Thunderbolt USB-C, 2x USB 3.1, RJ-45, Conector Docking',
                    'commercial_description' => 'HP EliteBook 840 G6 ultraliviano con acabado en aluminio pulido y audio Bang & Olufsen.',
                    'is_active' => true,
                ]
            );

            $this->createVariantIfNotExists($eb840, [
                'sku' => 'HP-EB840G6-I5-16-256-A',
                'cpu' => 'Intel Core i5-8265U',
                'ram_gb' => 16,
                'storage_capacity' => '256GB',
                'storage_type' => 'SSD NVMe',
                'gpu' => 'Intel UHD Graphics 620',
                'condition_grade' => 'A',
                'price' => 3600.00,
                'warranty_months' => 24,
            ]);

            $this->createVariantIfNotExists($eb840, [
                'sku' => 'HP-EB840G6-I5-16-256-B',
                'cpu' => 'Intel Core i5-8265U',
                'ram_gb' => 16,
                'storage_capacity' => '256GB',
                'storage_type' => 'SSD NVMe',
                'gpu' => 'Intel UHD Graphics 620',
                'condition_grade' => 'B',
                'price' => 3200.00,
                'warranty_months' => 12,
            ]);
        }

        // 4. Dell OptiPlex 7070 Micro (Desktop / Tiny)
        if ($catDesktop) {
            $opti7070 = Product::updateOrCreate(
                ['model_name' => 'OptiPlex 7070 Micro'],
                [
                    'brand_id' => $dell->id,
                    'category_id' => $catDesktop->id,
                    'slug' => 'optiplex-7070-micro',
                    'sku_base' => 'DEL-OPT7070M',
                    'commercial_tier' => 'Media / Corporativa',
                    'form_factor' => 'Tiny / Micro',
                    'screen_size' => null,
                    'screen_resolution' => null,
                    'screen_type' => null,
                    'is_touch' => false,
                    'keyboard_type' => null,
                    'has_webcam' => false,
                    'connectivity_ports' => '2x DisplayPort, 5x USB 3.1, USB-C frontal, RJ-45 Gigabit',
                    'commercial_description' => 'Computadora ultra compacta empresarial de alto rendimiento para puestos de trabajo de espacio reducido.',
                    'is_active' => true,
                ]
            );

            $this->createVariantIfNotExists($opti7070, [
                'sku' => 'DEL-OPT7070M-I5-16-256-A',
                'cpu' => 'Intel Core i5-9500T',
                'ram_gb' => 16,
                'storage_capacity' => '256GB',
                'storage_type' => 'SSD NVMe',
                'gpu' => 'Intel UHD Graphics 630',
                'condition_grade' => 'A',
                'price' => 2800.00,
                'warranty_months' => 24,
            ]);

            $this->createVariantIfNotExists($opti7070, [
                'sku' => 'DEL-OPT7070M-I5-16-256-B',
                'cpu' => 'Intel Core i5-9500T',
                'ram_gb' => 16,
                'storage_capacity' => '256GB',
                'storage_type' => 'SSD NVMe',
                'gpu' => 'Intel UHD Graphics 630',
                'condition_grade' => 'B',
                'price' => 2400.00,
                'warranty_months' => 12,
            ]);
        }

        // 5. Monitor Dell P2419H (Monitor 24")
        if ($catMonitor) {
            $p2419h = Product::updateOrCreate(
                ['model_name' => 'Monitor Dell P2419H'],
                [
                    'brand_id' => $dell->id,
                    'category_id' => $catMonitor->id,
                    'slug' => 'monitor-dell-p2419h',
                    'sku_base' => 'DEL-P2419H',
                    'commercial_tier' => 'Media / Corporativa',
                    'form_factor' => 'Monitor',
                    'screen_size' => '24.0"',
                    'screen_resolution' => 'FHD (1920x1080)',
                    'screen_type' => 'IPS',
                    'is_touch' => false,
                    'keyboard_type' => null,
                    'has_webcam' => false,
                    'connectivity_ports' => 'DisplayPort 1.2, HDMI 1.4, VGA, Hub USB 3.0',
                    'commercial_description' => 'Monitor profesional de 24 pulgadas con bordes ultra delgados y base con ajuste de altura, inclinación y rotación a 90 grados.',
                    'is_active' => true,
                ]
            );

            // Garantía fijada a 3 meses para monitores según política
            $this->createVariantIfNotExists($p2419h, [
                'sku' => 'DEL-P2419H-CAT-A',
                'cpu' => null,
                'ram_gb' => null,
                'storage_capacity' => null,
                'storage_type' => null,
                'gpu' => null,
                'condition_grade' => 'A',
                'price' => 1200.00,
                'warranty_months' => 3,
            ]);

            $this->createVariantIfNotExists($p2419h, [
                'sku' => 'DEL-P2419H-CAT-B',
                'cpu' => null,
                'ram_gb' => null,
                'storage_capacity' => null,
                'storage_type' => null,
                'gpu' => null,
                'condition_grade' => 'B',
                'price' => 1050.00,
                'warranty_months' => 3,
            ]);
        }
    }

    private function createVariantIfNotExists(Product $product, array $data): void
    {
        ProductVariant::updateOrCreate(
            ['sku' => $data['sku']],
            array_merge(['product_id' => $product->id, 'is_active' => true], $data)
        );
    }
}
