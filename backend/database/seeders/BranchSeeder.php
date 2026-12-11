<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $branches = [
            // ==========================================
            // 1. LOS 3 ALMACENES OPERATIVOS INTERNOS
            // ==========================================
            [
                'code' => 'DEP-C',
                'name' => 'Depósito Calatayud (C)',
                'type' => 'warehouse',
                'is_active' => true,
                'allows_sales' => false,
                'is_public' => false,
                'city' => 'La Paz',
                'country' => 'Bolivia',
                'zone' => 'Callampaya',
                'address' => 'Calle Calatayud N° 660 (Área de Depósito y Testeo)',
                'google_maps_url' => null,
                'map_embed' => null,
                'phone' => null,
                'email' => null,
                'facebook_url' => null,
                'schedule_weekdays' => null,
                'schedule_saturday' => null,
                'schedule_sunday' => null,
            ],
            [
                'code' => 'DEP-K',
                'name' => 'Depósito Kollasuyo (K)',
                'type' => 'warehouse',
                'is_active' => true,
                'allows_sales' => false,
                'is_public' => false,
                'city' => 'La Paz',
                'country' => 'Bolivia',
                'zone' => 'Kollasuyo',
                'address' => 'Av. Kollasuyo (Recepción Carga Marítima / Monitores / AIOs)',
                'google_maps_url' => null,
                'map_embed' => null,
                'phone' => null,
                'email' => null,
                'facebook_url' => null,
                'schedule_weekdays' => null,
                'schedule_saturday' => null,
                'schedule_sunday' => null,
            ],
            [
                'code' => 'DEP-3',
                'name' => 'Depósito Eyzaguirre (3)',
                'type' => 'warehouse',
                'is_active' => true,
                'allows_sales' => false,
                'is_public' => false,
                'city' => 'La Paz',
                'country' => 'Bolivia',
                'zone' => 'Eyzaguirre',
                'address' => 'Calle Eyzaguirre (Equipos Donantes y Espera de Repuestos)',
                'google_maps_url' => null,
                'map_embed' => null,
                'phone' => null,
                'email' => null,
                'facebook_url' => null,
                'schedule_weekdays' => null,
                'schedule_saturday' => null,
                'schedule_sunday' => null,
            ],

            // ==========================================
            // 2. LAS 4 SUCURSALES COMERCIALES (TIENDAS)
            // ==========================================
            [
                'code' => 'LPZ-1',
                'name' => 'La Paz 1',
                'type' => 'store',
                'is_active' => true,
                'allows_sales' => true,
                'is_public' => true,
                'city' => 'La Paz',
                'country' => 'Bolivia',
                'zone' => 'Callampaya',
                'address' => 'Calle Calatayud N° 660',
                'google_maps_url' => 'https://maps.app.goo.gl/nGfQkonWhtWSYNrY6',
                'map_embed' => '<iframe src="https://www.google.com/maps/embed?pb=!1m14!1m8!1m3!1d1912.8100317712451!2d-68.148095!3d-16.494765!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x915edf8b6ec0d459%3A0x948482aea6eedef9!2sDisplay%20Importadora!5e0!3m2!1ses!2sbo!4v1771512561824!5m2!1ses!2sbo" width="600" height="450" style="border:0;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>',
                'phone' => '77716081',
                'email' => 'ventas.lpz@displayimportador.com',
                'facebook_url' => 'https://www.facebook.com/DISPLAYIMPORTADORA',
                'schedule_weekdays' => '10:00 - 20:00',
                'schedule_saturday' => '10:00 - 20:00',
                'schedule_sunday' => 'Cerrado',
            ],
            [
                'code' => 'LPZ-2',
                'name' => 'La Paz 2',
                'type' => 'store',
                'is_active' => true,
                'allows_sales' => true,
                'is_public' => true,
                'city' => 'La Paz',
                'country' => 'Bolivia',
                'zone' => 'Callampaya',
                'address' => 'Calle Calatayud N° 673',
                'google_maps_url' => 'https://maps.app.goo.gl/vLisKRnKisfVBEPY8',
                'map_embed' => '<iframe src="https://www.google.com/maps/embed?pb=!1m17!1m12!1m3!1d3825.620997064615!2d-68.15062732485501!3d-16.494717784248188!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m2!1m1!2zMTbCsDI5JzQxLjAiUyA2OMKwMDgnNTMuMCJX!5e0!3m2!1ses!2sbo!4v1783351567857!5m2!1ses!2sbo" width="600" height="450" style="border:0;" allowfullscreen="" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>',
                'phone' => '64039541',
                'email' => 'ventas.lpz@displayimportador.com',
                'facebook_url' => 'https://www.facebook.com/DISPLAYIMPORTADORA',
                'schedule_weekdays' => '10:00 - 20:00',
                'schedule_saturday' => '10:00 - 20:00',
                'schedule_sunday' => 'Cerrado',
            ],
            [
                'code' => 'CBBA-1',
                'name' => 'Cochabamba',
                'type' => 'store',
                'is_active' => true,
                'allows_sales' => true,
                'is_public' => true,
                'city' => 'Cochabamba',
                'country' => 'Bolivia',
                'zone' => 'Central',
                'address' => 'Av. Esteban Arce esq. Totora galeria florita local 1',
                'google_maps_url' => 'https://maps.app.goo.gl/KANLN3PSCgBEaEBX8',
                'map_embed' => '<iframe src="https://www.google.com/maps/embed?pb=!1m14!1m8!1m3!1d3807.144160505608!2d-66.155861!3d-17.404868!3m2!1i1024!2i768!4f13.1!3m2!1s0x93e373de4ce5a7ed%3A0xf71b41c10dd96876!2sDisplay%20Importadora!5e0!3m2!1ses!2sbo!4v1771513287274!5m2!1ses!2sbo" width="600" height="450" style="border:0;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>',
                'phone' => '68626689',
                'email' => 'ventas.cbba@displayimportador.com',
                'facebook_url' => 'https://www.facebook.com/DISPLAYIMPORTADORA',
                'schedule_weekdays' => '09:00 - 19:00',
                'schedule_saturday' => '09:00 - 19:00',
                'schedule_sunday' => 'Cerrado',
            ],
            [
                'code' => 'SCZ-1',
                'name' => 'Santa Cruz',
                'type' => 'store',
                'is_active' => true,
                'allows_sales' => true,
                'is_public' => true,
                'city' => 'Santa Cruz',
                'country' => 'Bolivia',
                'zone' => '3er anillo interno - comercial chiriguano',
                'address' => 'Av/ Palmar',
                'google_maps_url' => 'https://maps.app.goo.gl/o8QATYphkcp3yHTv8',
                'map_embed' => '<iframe src="https://www.google.com/maps/embed?pb=!1m14!1m8!1m3!1d3799.0288539218905!2d-63.205779!3d-17.790341!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x93f1c3bca72ea881%3A0xcf7cba51af596ff9!2sDisplay%20Importadora!5e0!3m2!1ses!2sbo!4v1771513389369!5m2!1ses!2sbo" width="600" height="450" style="border:0;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>',
                'phone' => '63438366',
                'email' => 'santacruzdisplay@gmail.com',
                'facebook_url' => 'https://www.facebook.com/DISPLAYIMPORTADORA',
                'schedule_weekdays' => '09:00 - 19:00',
                'schedule_saturday' => '09:00 - 19:00',
                'schedule_sunday' => 'Cerrado',
            ],
            [
                'code' => 'PER-1',
                'name' => 'Display Perú',
                'type' => 'store',
                'is_active' => true,
                'allows_sales' => true,
                'is_public' => false,
                'city' => 'Lima',
                'country' => 'Perú',
                'currency' => 'PEN',
                'zone' => 'Perú',
                'address' => 'Sucursal Display Perú',
                'google_maps_url' => null,
                'map_embed' => null,
                'phone' => null,
                'email' => null,
                'facebook_url' => null,
                'schedule_weekdays' => null,
                'schedule_saturday' => null,
                'schedule_sunday' => null,
            ],
        ];

        foreach ($branches as $branchData) {
            Branch::updateOrCreate(
                ['code' => $branchData['code']],
                $branchData
            );
        }
    }
}
