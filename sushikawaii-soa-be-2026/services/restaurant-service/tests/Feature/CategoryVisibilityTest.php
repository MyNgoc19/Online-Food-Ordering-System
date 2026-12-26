<?php

namespace Tests\Feature;

use App\Models\Category;

class CategoryVisibilityTest extends MenuTestCase
{
    private function hideDrinks(): Category
    {
        $drink = Category::where('slug', 'drink')->first();
        $this->as('manager', 'PATCH', "/api/menu/categories/{$drink->id}/visibility", ['hidden' => true])
            ->assertOk()
            ->assertJsonPath('data.hidden', true);

        return $drink;
    }

    public function test_hidden_category_and_its_dishes_are_hidden_from_customers(): void
    {
        $drink = $this->hideDrinks();

        // Khách: còn 4 danh mục, 40 món (mất 10 món đồ uống)
        $this->as(null, 'GET', '/api/menu/categories')->assertOk()->assertJsonCount(4, 'data');
        $this->as(null, 'GET', '/api/menu/dishes')->assertOk()->assertJsonCount(40, 'data');
        $this->as(null, 'GET', '/api/menu/dishes?category=drink')->assertOk()->assertJsonCount(0, 'data');
        $this->as(null, 'GET', '/api/menu/dishes/41')->assertNotFound(); // Matcha Latte

        // Nhân viên vẫn thấy khi xin include_hidden
        $this->as('manager', 'GET', '/api/menu/categories?include_hidden=1')->assertOk()->assertJsonCount(5, 'data');
        $this->as('manager', 'GET', '/api/menu/dishes?include_hidden=1')->assertOk()->assertJsonCount(50, 'data');
        $this->as('kitchen', 'GET', '/api/menu/dishes/41')->assertOk()->assertJsonPath('data.category.hidden', true);

        // Không đặt được món trong danh mục ẩn
        $this->postJson('/internal/dishes/reserve', ['items' => [['id' => 41, 'qty' => 1]]])->assertStatus(409);

        // Hiện lại
        $this->as('admin', 'PATCH', "/api/menu/categories/{$drink->id}/visibility", ['hidden' => false])
            ->assertOk()
            ->assertJsonPath('data.hidden', false);
        $this->as(null, 'GET', '/api/menu/dishes')->assertJsonCount(50, 'data');
    }

    public function test_only_manager_or_admin_can_change_visibility(): void
    {
        $this->as(null, 'PATCH', '/api/menu/categories/1/visibility', ['hidden' => true])->assertStatus(401);
        $this->as('kitchen', 'PATCH', '/api/menu/categories/1/visibility', ['hidden' => true])->assertStatus(403);
        $this->as('customer', 'PATCH', '/api/menu/categories/1/visibility', ['hidden' => true])->assertStatus(403);
    }

    public function test_validation(): void
    {
        $this->as('manager', 'PATCH', '/api/menu/categories/1/visibility', [])->assertStatus(422)->assertJsonValidationErrors('hidden');
        $this->as('manager', 'PATCH', '/api/menu/categories/1/visibility', ['hidden' => 'abc'])->assertStatus(422);
        $this->as('manager', 'PATCH', '/api/menu/categories/999/visibility', ['hidden' => true])->assertNotFound();
    }
}
