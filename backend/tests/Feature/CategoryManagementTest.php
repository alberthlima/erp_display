<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Database\Seeders\PermissionsDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(PermissionsDemoSeeder::class);
    }

    public function test_can_list_categories(): void
    {
        $admin = $this->createAdminUser();

        Category::create([
            'code' => 'LAPTOP',
            'name' => 'Laptops',
            'slug' => 'laptops',
            'warranty_a_months' => 24,
            'warranty_b_months' => 12,
            'warranty_c_months' => 6,
            'warranty_d_months' => 3,
            'requires_specs' => true,
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin, 'api')->getJson('/api/categories');

        $response->assertOk()
            ->assertJsonStructure(['data'])
            ->assertJsonPath('data.data.0.code', 'LAPTOP')
            ->assertJsonPath('data.data.0.warranty_a_months', 24);
    }

    public function test_can_create_a_category_with_custom_warranties(): void
    {
        $admin = $this->createAdminUser();

        $response = $this->actingAs($admin, 'api')->postJson('/api/categories', [
            'code' => 'MONITOR',
            'name' => 'Monitores',
            'slug' => 'monitores',
            'warranty_a_months' => 3,
            'warranty_b_months' => 3,
            'warranty_c_months' => 3,
            'warranty_d_months' => 1,
            'requires_specs' => false,
            'is_active' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.code', 'MONITOR')
            ->assertJsonPath('data.requires_specs', false)
            ->assertJsonPath('data.warranty_a_months', 3);

        $this->assertDatabaseHas('categories', [
            'code' => 'MONITOR',
            'name' => 'Monitores',
            'warranty_a_months' => 3,
        ]);
    }

    public function test_can_update_a_category(): void
    {
        $admin = $this->createAdminUser();

        $category = Category::create([
            'code' => 'TABLET',
            'name' => 'Tablets',
            'slug' => 'tablets',
            'warranty_a_months' => 6,
            'warranty_b_months' => 6,
            'warranty_c_months' => 3,
            'warranty_d_months' => 1,
            'requires_specs' => false,
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin, 'api')->postJson('/api/categories/' . $category->id, [
            'code' => 'TABLET',
            'name' => 'Tablets y iPads',
            'warranty_a_months' => 12,
            'warranty_b_months' => 6,
            'warranty_c_months' => 3,
            'warranty_d_months' => 1,
            'requires_specs' => false,
            'is_active' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.name', 'Tablets y iPads')
            ->assertJsonPath('data.warranty_a_months', 12);

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Tablets y iPads',
            'warranty_a_months' => 12,
        ]);
    }

    public function test_can_soft_delete_a_category(): void
    {
        $admin = $this->createAdminUser();

        $category = Category::create([
            'code' => 'OLD',
            'name' => 'Obsolescentes',
            'slug' => 'obsolescentes',
            'warranty_a_months' => 0,
            'warranty_b_months' => 0,
            'warranty_c_months' => 0,
            'warranty_d_months' => 0,
            'requires_specs' => false,
            'is_active' => false,
        ]);

        $response = $this->actingAs($admin, 'api')->deleteJson('/api/categories/' . $category->id);

        $response->assertOk();
        $this->assertSoftDeleted('categories', ['id' => $category->id]);
    }

    private function createAdminUser(): User
    {
        $user = User::factory()->create([
            'email' => 'admin@test.local',
            'state' => 1,
        ]);

        $user->assignRole('Super-Admin');

        return $user;
    }
}
