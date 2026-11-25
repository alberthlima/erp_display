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

    public function test_can_list_categories_with_grade_rules(): void
    {
        $admin = $this->createAdminUser();

        $category = Category::create(['code' => 'LAPTOP', 'name' => 'Laptops', 'slug' => 'laptops']);
        $category->syncGradeRules();

        $response = $this->actingAs($admin, 'api')->getJson('/api/categories');

        $response->assertOk()
            ->assertJsonPath('data.data.0.code', 'LAPTOP')
            ->assertJsonPath('data.data.0.warranties.A', 24)
            ->assertJsonPath('data.data.0.grade_rules.0.grade', 'A')
            ->assertJsonPath('data.data.0.grade_rules.0.publish_web', true);
    }

    public function test_can_create_a_category_with_custom_grade_rules_and_templates(): void
    {
        $admin = $this->createAdminUser();

        $response = $this->actingAs($admin, 'api')->postJson('/api/categories', [
            'code' => 'MONITOR',
            'name' => 'Monitores',
            'requires_specs' => false,
            'grade_rules' => [
                ['grade' => 'A', 'warranty_months' => 3, 'publish_web' => true],
                ['grade' => 'D', 'warranty_months' => 1, 'publish_web' => false],
            ],
            'attributes_schema' => [
                ['key' => 'screen_size', 'label' => 'Pulgadas', 'type' => 'select', 'options' => ['24"', '27"'], 'required' => true],
            ],
            'variant_schema' => [],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.requires_specs', false)
            ->assertJsonPath('data.warranties.A', 3)
            ->assertJsonPath('data.warranties.B', 12) // CAT sin regla enviada toma el valor por defecto
            ->assertJsonPath('data.warranties.D', 1);

        $category = Category::where('code', 'MONITOR')->first();
        $this->assertEquals(4, $category->gradeRules()->count());
        $this->assertEquals('screen_size', $category->attributes_schema[0]['key']);
    }

    public function test_rejects_invalid_template_definition(): void
    {
        $admin = $this->createAdminUser();

        $this->actingAs($admin, 'api')->postJson('/api/categories', [
            'code' => 'BAD',
            'name' => 'Mala',
            'attributes_schema' => [
                ['key' => 'Bad Key', 'label' => 'X', 'type' => 'select'],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['attributes_schema.0.key', 'attributes_schema.0.options']);
    }

    public function test_can_update_a_category_and_its_grade_rules(): void
    {
        $admin = $this->createAdminUser();

        $category = Category::create(['code' => 'TABLET', 'name' => 'Tablets', 'slug' => 'tablets']);
        $category->syncGradeRules();

        $response = $this->actingAs($admin, 'api')->postJson('/api/categories/'.$category->id, [
            'name' => 'Tablets y iPads',
            'grade_rules' => [['grade' => 'A', 'warranty_months' => 12, 'publish_web' => false]],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.name', 'Tablets y iPads')
            ->assertJsonPath('data.warranties.A', 12)
            ->assertJsonPath('data.warranties.B', 12);

        $this->assertDatabaseHas('category_grade_rules', [
            'category_id' => $category->id,
            'grade' => 'A',
            'warranty_months' => 12,
            'publish_web' => false,
        ]);
    }

    public function test_can_soft_delete_a_category(): void
    {
        $admin = $this->createAdminUser();

        $category = Category::create(['code' => 'OLD', 'name' => 'Obsolescentes', 'slug' => 'obsolescentes', 'is_active' => false]);

        $this->actingAs($admin, 'api')->deleteJson('/api/categories/'.$category->id)->assertOk();
        $this->assertSoftDeleted('categories', ['id' => $category->id]);
    }

    private function createAdminUser(): User
    {
        $user = User::factory()->create(['email' => 'admin@test.local', 'state' => 1]);
        $user->assignRole('Super-Admin');

        return $user;
    }
}
