<?php

namespace Tests\Feature;

use App\Models\Dish;
use App\Models\Restaurant;

class InternalTest extends MenuTestCase
{
    public function test_closed_restaurant_cannot_reserve(): void
    {
        Restaurant::first()->update(['status' => 'closed']);
        $before = Dish::find(1)->stock;

        $this->postJson('/internal/dishes/reserve', ['items' => [['id' => 1, 'qty' => 1]]])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Nhà hàng đang tạm đóng cửa.');

        $this->assertSame($before, Dish::find(1)->stock); // không bị trừ suất
    }

    public function test_sold_out_dish_cannot_reserve(): void
    {
        Dish::find(1)->update(['status' => 'sold_out']);

        $this->postJson('/internal/dishes/reserve', ['items' => [['id' => 1, 'qty' => 1]]])->assertStatus(409);
    }

    public function test_items_required(): void
    {
        $this->postJson('/internal/dishes/reserve', [])->assertStatus(422);
    }
}
