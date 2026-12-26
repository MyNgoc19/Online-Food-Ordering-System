<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dish;

class ManageMenuTest extends MenuTestCase
{
    // ===== Phân quyền =====

    public function test_guest_and_customer_cannot_manage(): void
    {
        $this->as(null, 'POST', '/api/menu/dishes', [])->assertStatus(401);
        $this->as('customer', 'POST', '/api/menu/dishes', [])->assertStatus(403);
        $this->as('kitchen', 'POST', '/api/menu/dishes', [])->assertStatus(403);
        $this->as('shipper', 'PUT', '/api/menu/restaurant', [])->assertStatus(403);
    }

    // ===== Nhà hàng =====

    public function test_manager_updates_restaurant(): void
    {
        $this->as('manager', 'PUT', '/api/menu/restaurant', [
            'opening_hours' => '09:00 - 23:00',
            'status' => 'closed',
        ])->assertOk()
            ->assertJsonPath('data.opening_hours', '09:00 - 23:00')
            ->assertJsonPath('data.status', 'closed');

        $this->as('manager', 'PUT', '/api/menu/restaurant', ['status' => 'abc'])->assertStatus(422);
    }

    // ===== Danh mục =====

    public function test_manager_crud_category(): void
    {
        $id = $this->as('manager', 'POST', '/api/menu/categories', ['name' => 'Tráng miệng'])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'trang-mieng')
            ->json('data.id');

        $this->as('manager', 'POST', '/api/menu/categories', ['name' => 'Tráng miệng'])->assertStatus(422);

        $this->as('admin', 'PUT', "/api/menu/categories/{$id}", ['sort_order' => 9])
            ->assertOk()
            ->assertJsonPath('data.sort_order', 9);

        $this->as('manager', 'DELETE', "/api/menu/categories/{$id}")->assertOk();
        $this->assertDatabaseMissing('categories', ['id' => $id]);
    }

    public function test_cannot_delete_category_with_dishes(): void
    {
        $sushi = Category::where('slug', 'sushi')->first();

        $this->as('manager', 'DELETE', "/api/menu/categories/{$sushi->id}")->assertStatus(409);
    }

    // ===== Món ăn =====

    public function test_manager_crud_dish(): void
    {
        $categoryId = Category::where('slug', 'sushi')->value('id');

        $id = $this->as('manager', 'POST', '/api/menu/dishes', [
            'category_id' => $categoryId,
            'name' => 'Sushi Sò Điệp',
            'price' => 99000,
            'stock' => 8,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'available')
            ->json('data.id');

        $this->as('manager', 'PUT', "/api/menu/dishes/{$id}", ['description' => 'Sò điệp Hokkaido'])
            ->assertOk()
            ->assertJsonPath('data.description', 'Sò điệp Hokkaido');

        $this->as('manager', 'DELETE', "/api/menu/dishes/{$id}")->assertOk();
        $this->assertDatabaseMissing('dishes', ['id' => $id]);
    }

    public function test_rating_is_1_to_5(): void
    {
        $this->as(null, 'GET', '/api/menu/dishes/1')->assertJsonPath('data.rating', 4.9); // dữ liệu mẫu

        $this->as('manager', 'PUT', '/api/menu/dishes/1', ['rating' => 4.5])->assertOk()->assertJsonPath('data.rating', 4.5);
        $this->as('manager', 'PUT', '/api/menu/dishes/1', ['rating' => 0])->assertStatus(422)->assertJsonValidationErrors('rating');
        $this->as('manager', 'PUT', '/api/menu/dishes/1', ['rating' => 5.5])->assertStatus(422)->assertJsonValidationErrors('rating');
    }

    public function test_dish_validation(): void
    {
        $this->as('manager', 'POST', '/api/menu/dishes', ['price' => 500, 'category_id' => 999])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'price', 'category_id']);
    }

    // ===== Giá + lịch sử giá =====

    public function test_update_price_writes_history(): void
    {
        $dish = Dish::find(1); // Salmon Sushi – 89000

        $this->as('manager', 'PATCH', "/api/menu/dishes/{$dish->id}/price", ['price' => 95000])
            ->assertOk()
            ->assertJsonPath('data.price', 95000);

        // Giá không đổi → không ghi thêm
        $this->as('manager', 'PATCH', "/api/menu/dishes/{$dish->id}/price", ['price' => 95000])->assertOk();

        // Đổi giá qua API sửa món → vẫn được ghi lịch sử
        $this->as('admin', 'PUT', "/api/menu/dishes/{$dish->id}", ['price' => 99000])->assertOk();

        $this->as('manager', 'GET', "/api/menu/dishes/{$dish->id}/price-history")
            ->assertOk()
            ->assertJsonPath('data.current_price', 99000)
            ->assertJsonCount(2, 'data.histories')
            ->assertJsonPath('data.histories.0.old_price', 95000)   // mới nhất lên đầu
            ->assertJsonPath('data.histories.0.new_price', 99000)
            ->assertJsonPath('data.histories.0.changed_by_role', 'admin')
            ->assertJsonPath('data.histories.1.old_price', 89000)
            ->assertJsonPath('data.histories.1.changed_by', 'user-manager');
    }

    public function test_price_history_is_manager_only(): void
    {
        $dish = Dish::first();

        $this->as(null, 'GET', "/api/menu/dishes/{$dish->id}/price-history")->assertStatus(401);
        $this->as('kitchen', 'GET', "/api/menu/dishes/{$dish->id}/price-history")->assertStatus(403);
    }

    // ===== Trạng thái món =====

    public function test_kitchen_updates_dish_status(): void
    {
        $dish = Dish::find(1); // Salmon Sushi

        $this->as('kitchen', 'PATCH', "/api/menu/dishes/{$dish->id}/status", ['status' => 'sold_out'])
            ->assertOk()
            ->assertJsonPath('data.status', 'sold_out');

        $this->as('kitchen', 'PATCH', "/api/menu/dishes/{$dish->id}/status", ['status' => 'abc'])->assertStatus(422);
        $this->as('customer', 'PATCH', "/api/menu/dishes/{$dish->id}/status", ['status' => 'available'])->assertStatus(403);
    }

    // ===== Hình ảnh (chỉ lưu đường dẫn, file nằm trong public của FE) =====

    public function test_seeded_images_point_to_fe_public(): void
    {
        $dish = Dish::find(1); // Salmon Sushi

        $this->as(null, 'GET', "/api/menu/dishes/{$dish->id}")
            ->assertOk()
            ->assertJsonPath('data.image_url', '/images/dishes/sushi/sushi_1.jpg')
            ->assertJsonPath('data.has_own_image', true);

        $this->as(null, 'GET', '/api/menu/categories')
            ->assertJsonPath('data.0.image_url', '/images/categories/list_sushi.png');
    }

    public function test_manager_sets_and_clears_dish_image(): void
    {
        $dish = Dish::find(1); // Salmon Sushi

        $this->as('manager', 'PUT', "/api/menu/dishes/{$dish->id}", ['image' => '/images/dishes/moi.webp'])
            ->assertOk()
            ->assertJsonPath('data.image_url', '/images/dishes/moi.webp');

        // Xóa ảnh riêng (gửi null) → quay về dùng ảnh danh mục
        $this->as('manager', 'PUT', "/api/menu/dishes/{$dish->id}", ['image' => null])
            ->assertOk()
            ->assertJsonPath('data.has_own_image', false)
            ->assertJsonPath('data.image_url', '/images/categories/list_sushi.png');
    }

    public function test_image_accepts_jpg_jpeg_png_webp(): void
    {
        $dish = Dish::find(1);

        foreach (['/images/dishes/a.jpg', '/images/dishes/b.jpeg', '/images/dishes/c.png', '/images/dishes/d.webp', '/images/dishes/E.PNG'] as $path) {
            $this->as('manager', 'PUT', "/api/menu/dishes/{$dish->id}", ['image' => $path])
                ->assertOk()
                ->assertJsonPath('data.image_url', $path);
        }

        $this->as('manager', 'POST', '/api/menu/categories', ['name' => 'Tráng miệng', 'image' => '/images/categories/dessert.png'])
            ->assertCreated()
            ->assertJsonPath('data.image_url', '/images/categories/dessert.png');
    }

    public function test_image_rejects_other_types(): void
    {
        $dish = Dish::find(1);

        foreach (['/images/dishes/a.gif', '/images/dishes/a.pdf', '/images/dishes/khong-co-duoi', '/images/../../.env.jpg'] as $path) {
            $this->as('manager', 'PUT', "/api/menu/dishes/{$dish->id}", ['image' => $path])
                ->assertStatus(422)
                ->assertJsonValidationErrors('image');
        }
    }

    public function test_image_must_be_a_path(): void
    {
        $dish = Dish::first();

        $this->as('manager', 'PUT', "/api/menu/dishes/{$dish->id}", ['image' => 'http://evil.com/a.png'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('image');
    }
}
