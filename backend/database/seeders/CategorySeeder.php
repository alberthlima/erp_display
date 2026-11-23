<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            [
                'code' => 'LAPTOP',
                'name' => 'Laptops / Portátiles',
                'slug' => 'laptops-portatiles',
                'description' => 'Equipos portátiles corporativos (ThinkPad, EliteBook, Latitude, etc.).',
                'requires_specs' => true,
                'warranty_a_months' => 24, // 2 años
                'warranty_b_months' => 12, // 1 año
                'warranty_c_months' => 6,  // 6 meses
                'warranty_d_months' => 3,  // 3 meses
                'is_active' => true,
            ],
            [
                'code' => 'DESKTOP',
                'name' => 'PCs de Escritorio / Tiny',
                'slug' => 'pcs-escritorio-tiny',
                'description' => 'Computadoras de torre, mini PCs, tiny desktops y estaciones de trabajo.',
                'requires_specs' => true,
                'warranty_a_months' => 24,
                'warranty_b_months' => 12,
                'warranty_c_months' => 6,
                'warranty_d_months' => 3,
                'is_active' => true,
            ],
            [
                'code' => 'AIO',
                'name' => 'All-in-One (Todo en Uno)',
                'slug' => 'all-in-one-aio',
                'description' => 'Computadoras todo en uno con pantalla integrada.',
                'requires_specs' => true,
                'warranty_a_months' => 12,
                'warranty_b_months' => 12,
                'warranty_c_months' => 6,
                'warranty_d_months' => 3,
                'is_active' => true,
            ],
            [
                'code' => 'MONITOR',
                'name' => 'Monitores',
                'slug' => 'monitores',
                'description' => 'Monitores corporativos y profesionales. Garantía estándar de 3 meses.',
                'requires_specs' => false,
                'warranty_a_months' => 3,
                'warranty_b_months' => 3,
                'warranty_c_months' => 3,
                'warranty_d_months' => 1,
                'is_active' => true,
            ],
            [
                'code' => 'TABLET',
                'name' => 'Tablets',
                'slug' => 'tablets',
                'description' => 'Tablets comerciales y corporativas (iPad, Samsung Galaxy Tab, Surface).',
                'requires_specs' => false,
                'warranty_a_months' => 6,
                'warranty_b_months' => 6,
                'warranty_c_months' => 3,
                'warranty_d_months' => 1,
                'is_active' => true,
            ],
            [
                'code' => 'PHONE',
                'name' => 'Celulares / Smartphones',
                'slug' => 'celulares-smartphones',
                'description' => 'Smartphones corporativos y comerciales.',
                'requires_specs' => false,
                'warranty_a_months' => 6,
                'warranty_b_months' => 6,
                'warranty_c_months' => 3,
                'warranty_d_months' => 1,
                'is_active' => true,
            ],
            [
                'code' => 'ACCESSORY',
                'name' => 'Accesorios / Periféricos',
                'slug' => 'accesorios-perifericos',
                'description' => 'Docks, cargadores, teclados, mouse y repuestos.',
                'requires_specs' => false,
                'warranty_a_months' => 1,
                'warranty_b_months' => 1,
                'warranty_c_months' => 1,
                'warranty_d_months' => 0,
                'is_active' => true,
            ],
        ];

        foreach ($categories as $data) {
            Category::updateOrCreate(
                ['code' => $data['code']],
                $data
            );
        }
    }
}
