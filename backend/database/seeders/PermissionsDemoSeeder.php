<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionsDemoSeeder extends Seeder
{
    /**
     * Create the initial roles and permissions.
     *
     * @return void
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissionNames = [
            'escritorio',
            'listar_usuario',
            'registrar_usuario',
            'editar_usuario',
            'eliminar_usuario',
            'listar_rol',
            'registrar_rol',
            'editar_rol',
            'eliminar_rol',
            'listar_marca',
            'registrar_marca',
            'editar_marca',
            'eliminar_marca',
            'listar_categoria',
            'registrar_categoria',
            'editar_categoria',
            'eliminar_categoria',
            'listar_ficha_tecnica',
            'registrar_ficha_tecnica',
            'editar_ficha_tecnica',
            'eliminar_ficha_tecnica',
            'listar_sucursal',
            'registrar_sucursal',
            'editar_sucursal',
            'eliminar_sucursal',
            'listar_almacen',
            'registrar_almacen',
            'editar_almacen',
            'eliminar_almacen',
            'listar_lotes',
            'registrar_lotes',
            'editar_lotes',
            'listar_testing',
            'registrar_testing',
            'aprobar_testing',
            'listar_inventario',
            'listar_traspasos',
            'registrar_traspasos',
            'recibir_traspasos',
            'listar_salidas',
            'registrar_salidas',
            'listar_ventas',
            'registrar_ventas',
            'anular_ventas',
            'listar_garantias',
            'gestionar_garantias',
            'solicitar_correcciones',
            'aprobar_correcciones',
            'ver_costos',
            'reportes',
        ];

        // Eliminar permisos obsoletos que no pertenezcan al ERP
        Permission::where('guard_name', 'api')->whereNotIn('name', $permissionNames)->delete();

        $permissions = collect($permissionNames)->map(
            fn (string $name) => Permission::firstOrCreate([
                'guard_name' => 'api',
                'name' => $name,
            ]),
        );

        $role = Role::firstOrCreate([
            'guard_name' => 'api',
            'name' => 'Super-Admin',
        ]);
        $role->syncPermissions($permissions);

        $email = config('app.initial_admin_email');
        $password = config('app.initial_admin_password');

        if (blank($email) && blank($password)) {
            return;
        }

        if (blank($email) || blank($password)) {
            throw new InvalidArgumentException(
                'Set both INITIAL_ADMIN_EMAIL and INITIAL_ADMIN_PASSWORD to seed the initial administrator.',
            );
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password) < 12) {
            throw new InvalidArgumentException(
                'The initial administrator email must be valid and the password must contain at least 12 characters.',
            );
        }

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => config('app.initial_admin_name') ?: 'System Administrator',
                'surname' => '',
                'password' => $password,
                'state' => 1,
            ],
        );
        $user->syncRoles([$role]);
    }
}