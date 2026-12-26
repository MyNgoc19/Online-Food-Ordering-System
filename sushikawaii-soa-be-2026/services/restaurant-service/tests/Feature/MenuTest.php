<?php

namespace Tests\Feature;

use App\Models\Dish;

class MenuTest extends MenuTestCase
{
    public function test_guest_can_view_menu_without_hidden_dishes(): void
    {
        Dish::where('name', 'Ebi Sushi')->update(['status' => 'hidden']);

        $this->as(null, 'GET', '/api/menu/dishes')
            ->assertOk()
            ->assertJsonCount(49, 'data')
            ->assertJsonMissing(['name' => 'Ebi Sushi']);

        $this->as(null, 'GET', '/api/menu')->assertOk()->assertJsonCount(49, 'data');
    }

    public function test_staff_can_see_hidden_dishes(): void
    {
        Dish::where('name', 'Ebi Sushi')->update(['status' => 'hidden']);

        $this->as('kitchen', 'GET', '/api/menu/dishes?include_hidden=1')->assertOk()->assertJsonCount(50, 'data');
        $this->as('customer', 'GET', '/api/menu/dishes?include_hidden=1')->assertOk()->assertJsonCount(49, 'data');
    }

    public function test_search_and_filter(): void
    {
        Dish::where('name', 'Tamago Sushi')->update(['status' => 'sold_out']);

        $this->as(null, 'GET', '/api/menu/dishes?q=ramen')->assertOk()->assertJsonCount(10, 'data');
        // Tìm trong mô tả. Test chạy sqlite nên dùng từ có dấu; trên Postgres gõ "ca hoi" không dấu cũng ra (unaccent)
        $this->as(null, 'GET', '/api/menu/dishes?q=Cá Hồi')->assertOk()->assertJsonFragment(['name' => 'Salmon Sushi']);
        $this->as(null, 'GET', '/api/menu/dishes?category=drink')->assertOk()->assertJsonCount(10, 'data');
        $this->as(null, 'GET', '/api/menu/dishes?category=4')->assertOk()->assertJsonCount(10, 'data');
        $this->as(null, 'GET', '/api/menu/dishes?featured=1')->assertOk()->assertJsonCount(29, 'data');
        $this->as(null, 'GET', '/api/menu/dishes?status=sold_out')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Tamago Sushi');
    }

    public function test_show_dish(): void
    {
        $this->as(null, 'GET', '/api/menu/dishes/1')
            ->assertOk()
            ->assertJsonPath('data.name', 'Salmon Sushi')
            ->assertJsonPath('data.price', 89000)
            ->assertJsonPath('data.category.slug', 'sushi');

        $this->as(null, 'GET', '/api/menu/dishes/999999')->assertNotFound();
        $this->as(null, 'GET', '/api/menu/dishes/abc')->assertNotFound();
    }

    public function test_hidden_dish_detail_is_404_for_guest(): void
    {
        $dish = Dish::first();
        $dish->update(['status' => 'hidden']);

        $this->as(null, 'GET', "/api/menu/dishes/{$dish->id}")->assertNotFound();
        $this->as('manager', 'GET', "/api/menu/dishes/{$dish->id}")->assertOk();
    }

    public function test_categories_and_restaurant(): void
    {
        $this->as(null, 'GET', '/api/menu/categories')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.slug', 'sushi')
            ->assertJsonPath('data.0.dishes_count', 10);

        $this->as(null, 'GET', '/api/menu/restaurant')
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.dishes_count', 50);
    }
}
