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
            'registrar_documento',
            'listar_documento',
            'editar_documento',
            'eliminar_documento',
            'registrar_plan',
            'listar_plan',
            'editar_plan',
            'eliminar_plan',
            'registrar_cliente',
            'listar_cliente',
            'editar_cliente',
            'eliminar_cliente',
            'suscripciones',
            'reportes',
            'registrar_rol',
            'listar_rol',
            'editar_rol',
            'eliminar_rol',
            'registrar_usuario',
            'listar_usuario',
            'editar_usuario',
            'eliminar_usuario',
            'registrar_marca',
            'listar_marca',
            'editar_marca',
            'eliminar_marca',
            'registrar_sucursal',
            'listar_sucursal',
            'editar_sucursal',
            'eliminar_sucursal',
            'registrar_almacen',
            'listar_almacen',
            'editar_almacen',
            'eliminar_almacen',
            'registrar_categoria',
            'listar_categoria',
            'editar_categoria',
            'eliminar_categoria',
            'registrar_ficha_tecnica',
            'listar_ficha_tecnica',
            'editar_ficha_tecnica',
            'eliminar_ficha_tecnica',
            'registrar_testing',
            'listar_testing',
            'aprobar_testing',
            'listar_inventario',
            'listar_lotes',
            'registrar_lotes',
            'editar_lotes',
            'listar_traspasos',
            'registrar_traspasos',
            'recibir_traspasos',
            'listar_salidas',
            'registrar_salidas',
            'listar_garantias',
            'gestionar_garantias',
        ];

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
        $role->givePermissionTo($permissions);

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