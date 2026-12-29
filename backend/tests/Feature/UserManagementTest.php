<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PermissionsDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_user_role_is_stored_in_spatie_pivot_and_returned_for_the_existing_ui(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $role = $this->createRole('Operator');

        $response = $this->actingAs($admin, 'api')->postJson('/api/user', [
            'name' => 'Taylor',
            'surname' => 'Example',
            'email' => 'taylor@example.test',
            'password' => 'secure-password',
            'role_id' => $role->id,
            'state' => 1,
        ]);

        $response->assertOk()
            ->assertJsonPath('user.role_id', $role->id)
            ->assertJsonPath('user.role.name', 'Operator');

        $user = User::query()->where('email', 'taylor@example.test')->firstOrFail();

        $this->assertTrue($user->hasRole($role));
        $this->assertFalse(Schema::hasColumn('users', 'role_id'));
    }

    public function test_updating_a_user_replaces_the_spatie_role(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $previousRole = $this->createRole('Previous');
        $nextRole = $this->createRole('Next');
        $user = User::factory()->create([
            'name' => 'Casey',
            'email' => 'casey@example.test',
        ]);
        $user->assignRole($previousRole);

        $this->actingAs($admin, 'api')
            ->postJson("/api/user/{$user->id}", [
                'name' => 'Casey',
                'surname' => '',
                'email' => 'casey@example.test',
                'role_id' => $nextRole->id,
                'state' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('user.role_id', $nextRole->id);

        $user->refresh();
        $this->assertTrue($user->hasRole($nextRole));
        $this->assertFalse($user->hasRole($previousRole));
    }

    public function test_user_creation_rejects_invalid_email_and_role(): void
    {
        $admin = $this->createUserWithRole('Admin');

        $this->actingAs($admin, 'api')
            ->postJson('/api/user', [
                'name' => 'Taylor',
                'email' => 'not-an-email',
                'password' => 'secure-password',
                'role_id' => 999,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'role_id']);
    }

    public function test_user_creation_returns_422_json_even_without_accept_json_header(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $role = $this->createRole('Operator');

        $this->actingAs($admin, 'api')
            ->post('/api/user', [
                'name' => 'Taylor',
                'surname' => 'Example',
                'email' => 'taylor-short-pass@example.test',
                'password' => '123456',
                'role_id' => $role->id,
                'state' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    }

    public function test_permission_seeder_is_repeatable_without_a_configured_admin(): void
    {
        config([
            'app.initial_admin_email' => null,
            'app.initial_admin_password' => null,
        ]);

        $this->seed(PermissionsDemoSeeder::class);
        $permissionCount = Permission::query()->count();

        $this->seed(PermissionsDemoSeeder::class);

        $this->assertSame($permissionCount, Permission::query()->count());
        $this->assertDatabaseCount('roles', 1);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_permission_seeder_creates_the_configured_admin_idempotently(): void
    {
        config([
            'app.initial_admin_name' => 'Initial Admin',
            'app.initial_admin_email' => 'admin@example.test',
            'app.initial_admin_password' => 'a-unique-password-2026',
        ]);

        $this->seed(PermissionsDemoSeeder::class);
        $this->seed(PermissionsDemoSeeder::class);

        $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();

        $this->assertSame('Initial Admin', $admin->name);
        $this->assertTrue(Hash::check('a-unique-password-2026', $admin->password));
        $this->assertTrue($admin->hasRole('Super-Admin'));
        $this->assertDatabaseCount('users', 1);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = $this->createUserWithRole('QA-Disabled', [
            'email' => 'disabled@example.test',
            'password' => Hash::make('secret1234'),
            'state' => 0,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'secret1234',
        ])->assertForbidden()
            ->assertJsonPath('error', 'Account disabled');
    }

    private function createRole(string $name): Role
    {
        return Role::query()->create([
            'name' => $name,
            'guard_name' => 'api',
        ]);
    }

    private function createUserWithRole(string $roleName, array $attributes = []): User
    {
        $this->ensurePermissionsSeeded();

        $role = $this->createRole($roleName);
        $role->syncPermissions(Permission::all());

        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function ensurePermissionsSeeded(): void
    {
        if (Permission::query()->where('name', 'registrar_usuario')->exists()) {
            return;
        }

        $email = config('app.initial_admin_email');
        $password = config('app.initial_admin_password');

        config([
            'app.initial_admin_email' => null,
            'app.initial_admin_password' => null,
        ]);

        $this->seed(PermissionsDemoSeeder::class);

        config([
            'app.initial_admin_email' => $email,
            'app.initial_admin_password' => $password,
        ]);
    }
}
