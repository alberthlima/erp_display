<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

/**
 * Plantillas por tipo de producto, basadas en FICHAS_TECNICAS_CATALOGO_MASTER.xlsx:
 *  - attributes_schema: NIVEL 1, atributos fijos del chasis (ficha técnica).
 *  - variant_schema:    NIVEL 2, ejes de variación de hardware.
 *  - grade rules:       NIVEL 3, garantía / publicación por CAT.
 *
 * NOTA: las garantías por CAT usan los valores documentados (A=24, B=12, C=6, D=3).
 * Pendiente de confirmar con ventas si cambian por tipo de equipo (monitores, tablets, etc.).
 */
class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $standardGrades = [
            ['grade' => 'A', 'name' => 'CAT A', 'warranty_months' => 24, 'publish_web' => true],
            ['grade' => 'B', 'name' => 'CAT B', 'warranty_months' => 12, 'publish_web' => true],
            ['grade' => 'C', 'name' => 'CAT C', 'warranty_months' => 6, 'publish_web' => false],
            ['grade' => 'D', 'name' => 'CAT D', 'warranty_months' => 3, 'publish_web' => false],
        ];

        $categories = [
            [
                'code' => 'LAPTOPS',
                'name' => 'Laptops / Portátiles',
                'description' => 'Equipos portátiles corporativos (ThinkPad, EliteBook, Latitude, MacBook, etc.).',
                'requires_specs' => true,
                'attributes_schema' => [
                    self::select('screen_size', 'Pulgadas de pantalla', ['11.6"', '12.5"', '13.3"', '14.0"', '15.6"', '16.0"', '17.3"'], 'Pantalla', true),
                    self::select('screen_resolution', 'Resolución', ['HD (1366x768)', 'HD+ (1366x768)', 'FHD (1920x1080)', '4K UHD (3840x2160)', 'Retina (2560x1600)', 'Retina (2880x1800)', 'Retina (3072x1920 / 3456x2234)'], 'Pantalla'),
                    self::bool('is_touch', 'Pantalla táctil', 'Pantalla'),
                    self::select('keyboard_type', 'Teclado', ['Retroiluminado', 'Estándar'], 'Periféricos'),
                    self::bool('has_webcam', 'Cámara web', 'Periféricos'),
                    self::bool('has_fingerprint', 'Lector de huella', 'Periféricos'),
                    self::text('ports', 'Puertos base', 'Conectividad'),
                    self::select('connectivity', 'Conectividad inalámbrica', ['Wi-Fi Dual Band + Bluetooth', 'Wi-Fi + Bluetooth + 4G'], 'Conectividad'),
                ],
                'variant_schema' => $this->computerVariantSchema(),
            ],
            [
                'code' => 'PCS',
                'name' => 'PCs de Escritorio',
                'description' => 'CPUs, Mini PCs (Tiny / Micro / SFF) y estaciones de trabajo.',
                'requires_specs' => true,
                'attributes_schema' => [
                    self::select('form_factor', 'Factor de forma', ['Micro / Tiny / Mini PC', 'SFF', 'Torre', 'Estación de Trabajo (Cilindro / Torre)'], 'Chasis', true),
                    self::multiselect('video_outputs', 'Salidas de video', ['DisplayPort', 'HDMI', 'VGA', 'USB-C'], 'Conectividad'),
                    self::select('connectivity', 'Conectividad inalámbrica', ['Opcional / Wi-Fi USB', 'Wi-Fi 802.11ac + Bluetooth', 'Wi-Fi Dual Band + Bluetooth'], 'Conectividad'),
                    self::select('power_supply', 'Fuente de poder', ['Adaptador original', 'Fuente interna certificada'], 'Chasis'),
                ],
                'variant_schema' => $this->computerVariantSchema(),
            ],
            [
                'code' => 'AIO',
                'name' => 'All-in-One (Todo en Uno)',
                'description' => 'Equipos todo en uno con pantalla integrada.',
                'requires_specs' => true,
                'attributes_schema' => [
                    self::select('screen_size', 'Pulgadas de pantalla', ['21.5"', '23.8"', '24.0"', '27.0"'], 'Pantalla', true),
                    self::select('screen_resolution', 'Resolución', ['FHD (1920x1080)', '4K UHD (3840x2160)', '4K Retina', '5K Retina'], 'Pantalla'),
                    self::bool('is_touch', 'Pantalla táctil', 'Pantalla'),
                    self::select('camera', 'Cámara', ['Webcam retráctil FHD', 'Webcam HD integrada'], 'Periféricos'),
                    self::bool('has_integrated_speakers', 'Parlantes integrados', 'Periféricos'),
                ],
                'variant_schema' => $this->computerVariantSchema(),
            ],
            [
                'code' => 'MONITORES',
                'name' => 'Monitores',
                'description' => 'Pantallas de escritorio. No manejan CPU, RAM ni disco.',
                'requires_specs' => false,
                'attributes_schema' => [
                    self::select('screen_size', 'Pulgadas', ['12.0"', '19.0"', '20.0"', '21.5"', '23.0"', '23.8"', '24.0"', '27.0"', '48.5"'], 'Pantalla', true),
                    self::select('screen_resolution', 'Resolución', ['SXGA (1280x1024)', 'FHD (1920x1080)', '2K QHD (2560x1440)', '4K UHD (3840x2160)'], 'Pantalla', true),
                    self::select('panel_type', 'Tipo de panel', ['IPS', 'IPS (Bordes finos)', 'VA', 'TN', 'LED'], 'Pantalla'),
                    self::select('refresh_rate', 'Tasa de refresco', ['60 Hz', '75 Hz', '144 Hz'], 'Pantalla'),
                    self::multiselect('video_inputs', 'Entradas de video', ['HDMI', 'DisplayPort', 'VGA', 'DVI', 'USB-C'], 'Conectividad'),
                    self::select('base_type', 'Base', ['Inclinable Estándar', 'Ajustable en altura, giro y pivot'], 'Chasis'),
                    self::bool('has_integrated_speakers', 'Parlantes integrados', 'Chasis'),
                    self::bool('vesa_compatible', 'Compatible VESA', 'Chasis'),
                ],
                'variant_schema' => [],
            ],
            [
                'code' => 'TABLETS',
                'name' => 'Tablets',
                'description' => 'Tablets e iPads.',
                'requires_specs' => true,
                'attributes_schema' => [
                    self::select('screen_size', 'Pulgadas', ['7.9"', '8.3"', '9.7"', '10.1"', '10.2"', '10.9"', '11.0"', '12.9"'], 'Pantalla', true),
                    self::select('camera', 'Cámara', ['Frontal y Trasera HD', 'Solo frontal'], 'Periféricos'),
                    self::select('biometrics', 'Biometría', ['Ninguna', 'Touch ID', 'Face ID'], 'Periféricos'),
                    self::bool('stylus_support', 'Soporta lápiz', 'Periféricos'),
                ],
                'variant_schema' => $this->mobileVariantSchema(),
            ],
            [
                'code' => 'CELULARES',
                'name' => 'Celulares / Smartphones',
                'description' => 'Teléfonos inteligentes.',
                'requires_specs' => true,
                'attributes_schema' => [
                    self::select('screen_size', 'Pulgadas', ['4.7"', '5.4"', '6.1"', '6.7"'], 'Pantalla', true),
                    self::select('biometrics', 'Biometría', ['Touch ID', 'Face ID', 'Huella lateral', 'Ninguna'], 'Periféricos'),
                    self::select('camera', 'Cámara', ['Frontal y Trasera HD', 'Frontal y doble trasera'], 'Periféricos'),
                ],
                'variant_schema' => $this->mobileVariantSchema(),
            ],
            [
                'code' => 'ACCESORIOS',
                'name' => 'Accesorios / Periféricos',
                'description' => 'Cargadores, mouse, teclados, docks y otros.',
                'requires_specs' => false,
                'attributes_schema' => [
                    self::select('accessory_type', 'Tipo de accesorio', ['Cargador', 'Mouse', 'Teclado', 'Dock', 'Cable', 'Otro'], 'General', true),
                    self::text('compatibility', 'Compatibilidad', 'General'),
                ],
                'variant_schema' => [],
            ],
        ];

        foreach ($categories as $data) {
            $code = $data['code'];
            $category = Category::updateOrCreate(
                ['code' => $code],
                $data + [
                    'slug' => \Illuminate\Support\Str::slug($data['name']),
                    'is_active' => true,
                ]
            );

            $category->syncGradeRules($standardGrades);
        }
    }

    private function computerVariantSchema(): array
    {
        return [
            self::combobox('cpu', 'Procesador', [
                'Intel Core i5-8250U', 'Intel Core i5-8350U', 'Intel Core i5-8365U', 'Intel Core i7-8550U', 'Intel Core i7-8650U',
                'Intel Core i5-10210U', 'Intel Core i5-10310U', 'Intel Core i7-10610U', 'Intel Core i5-1135G7', 'Intel Core i5-1145G7',
                'Intel Core i7-1165G7', 'AMD Ryzen 5 PRO 4650U', 'Apple M1', 'Apple M2',
            ]),
            self::select('ram_gb', 'Memoria RAM (GB)', ['4', '8', '16', '32', '64']),
            self::combobox('storage_capacity', 'Almacenamiento', ['64GB', '128GB', '256GB', '500GB', '512GB', '1TB', '2TB']),
            self::select('storage_type', 'Tipo de disco', ['SSD NVMe', 'SSD SATA', 'HDD', 'eMMC']),
            self::combobox('gpu', 'Tarjeta de video', ['Integrada', 'Intel Iris Xe Graphics', '2GB AMD', '4GB AMD', '6GB AMD', '2GB NVIDIA', '4GB NVIDIA']),
        ];
    }

    private function mobileVariantSchema(): array
    {
        return [
            self::select('ram_gb', 'Memoria RAM (GB)', ['2', '3', '4', '6', '8']),
            self::combobox('storage_capacity', 'Almacenamiento', ['16GB', '32GB', '64GB', '128GB', '256GB', '512GB']),
            self::select('network', 'Red', ['Solo Wi-Fi', 'Wi-Fi + 4G/5G']),
        ];
    }

    private static function field(string $key, string $label, string $type, ?string $group, bool $required = false, array $extra = []): array
    {
        return array_filter([
            'key' => $key,
            'label' => $label,
            'type' => $type,
            'required' => $required,
            'group' => $group,
        ] + $extra, fn ($v) => $v !== null);
    }

    private static function select(string $key, string $label, array $options, ?string $group = null, bool $required = false): array
    {
        return self::field($key, $label, 'select', $group, $required, ['options' => $options, 'filterable' => true]);
    }

    private static function combobox(string $key, string $label, array $options, ?string $group = null): array
    {
        return self::field($key, $label, 'combobox', $group, false, ['options' => $options]);
    }

    private static function multiselect(string $key, string $label, array $options, ?string $group = null): array
    {
        return self::field($key, $label, 'multiselect', $group, false, ['options' => $options]);
    }

    private static function bool(string $key, string $label, ?string $group = null): array
    {
        return self::field($key, $label, 'boolean', $group, false, ['filterable' => true]);
    }

    private static function text(string $key, string $label, ?string $group = null): array
    {
        return self::field($key, $label, 'text', $group);
    }
}
