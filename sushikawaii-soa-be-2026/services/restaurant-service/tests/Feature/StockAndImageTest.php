<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dish;
use App\Models\Image;
use Illuminate\Http\UploadedFile;

class StockAndImageTest extends MenuTestCase
{
    // ===== SỐ SUẤT =====

    public function test_every_seeded_dish_has_1_to_10_portions(): void
    {
        $this->assertSame(0, Dish::where('stock', '<', 1)->orWhere('stock', '>', 10)->count());
        $this->as(null, 'GET', '/api/menu/dishes/1')->assertJsonPath('data.stock', 2);
    }

    public function test_stock_zero_auto_sold_out_and_back(): void
    {
        $this->as('kitchen', 'PATCH', '/api/menu/dishes/1/stock', ['stock' => 0])
            ->assertOk()
            ->assertJsonPath('data.stock', 0)
            ->assertJsonPath('data.status', 'sold_out');

        // hết suất thì không mở bán lại bằng tay được
        $this->as('manager', 'PATCH', '/api/menu/dishes/1/status', ['status' => 'available'])->assertStatus(409);

        $this->as('manager', 'PATCH', '/api/menu/dishes/1/stock', ['stock' => 5])
            ->assertOk()
            ->assertJsonPath('data.status', 'available');
    }

    public function test_manual_sold_out_is_kept_when_stock_changes(): void
    {
        $this->as('kitchen', 'PATCH', '/api/menu/dishes/1/status', ['status' => 'sold_out'])->assertOk();
        $this->as('kitchen', 'PATCH', '/api/menu/dishes/1/stock', ['stock' => 9])->assertJsonPath('data.status', 'sold_out');
    }

    public function test_stock_validation_and_permission(): void
    {
        $this->as('manager', 'PATCH', '/api/menu/dishes/1/stock', [])->assertStatus(422)->assertJsonValidationErrors('stock');
        $this->as('manager', 'PATCH', '/api/menu/dishes/1/stock', ['stock' => -1])->assertStatus(422);
        $this->as('customer', 'PATCH', '/api/menu/dishes/1/stock', ['stock' => 5])->assertStatus(403);
        $this->as('manager', 'POST', '/api/menu/dishes', ['category_id' => 1, 'name' => 'Món mới', 'price' => 50000])
            ->assertStatus(422)->assertJsonValidationErrors('stock'); // thêm món bắt buộc nhập số suất
    }

    // ===== GIỮ / TRẢ SUẤT (order-service gọi) =====

    public function test_reserve_and_release(): void
    {
        // Món 5 (Tamago Sushi) có 10 suất; 2 dòng cùng món được gộp lại = 3
        $this->postJson('/internal/dishes/reserve', ['items' => [['id' => 5, 'qty' => 2], ['id' => 5, 'qty' => 1]]])
            ->assertOk();
        $this->assertSame(7, Dish::find(5)->stock);

        $this->postJson('/internal/dishes/release', ['items' => [['id' => 5, 'qty' => 3]]])->assertOk();
        $this->assertSame(10, Dish::find(5)->stock);
    }

    public function test_reserve_is_all_or_nothing(): void
    {
        // Món 1 còn 2 suất, đặt 5 → lỗi; món 5 KHÔNG bị trừ
        $this->postJson('/internal/dishes/reserve', ['items' => [['id' => 5, 'qty' => 1], ['id' => 1, 'qty' => 5]]])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Không đặt được: '.Dish::find(1)->name.' (không đủ suất)');
        $this->assertSame(10, Dish::find(5)->stock);
    }

    public function test_last_portion_goes_to_only_one_customer(): void
    {
        Dish::find(1)->update(['stock' => 1]);

        $this->postJson('/internal/dishes/reserve', ['items' => [['id' => 1, 'qty' => 1]]])->assertOk();   // khách A
        $this->postJson('/internal/dishes/reserve', ['items' => [['id' => 1, 'qty' => 1]]])->assertStatus(409); // khách B

        $this->assertSame('sold_out', Dish::find(1)->status); // hết suất → tự hết hàng
    }

    public function test_cannot_order_more_than_remaining_stock(): void
    {
        Dish::find(1)->update(['stock' => 1]);

        // "stock > 0" sẽ cho qua và làm stock = -2; "stock >= qty" chặn đúng
        $this->postJson('/internal/dishes/reserve', ['items' => [['id' => 1, 'qty' => 3]]])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Không đặt được: '.Dish::find(1)->name.' (không đủ suất)');
        $this->assertSame(1, Dish::find(1)->stock);
    }

    public function test_reserve_multiple_portions_subtracts_exact_qty(): void
    {
        Dish::find(1)->update(['stock' => 5]);

        $this->postJson('/internal/dishes/reserve', ['items' => [['id' => 1, 'qty' => 3]]])->assertOk();
        $this->assertSame(2, Dish::find(1)->stock);                  // 5 - 3 = 2, còn hàng
        $this->assertSame('available', Dish::find(1)->status);

        $this->postJson('/internal/dishes/reserve', ['items' => [['id' => 1, 'qty' => 2]]])->assertOk();
        $this->assertSame(0, Dish::find(1)->stock);                  // 2 - 2 = 0 → tự hết hàng
        $this->assertSame('sold_out', Dish::find(1)->status);
    }

    public function test_release_reopens_sold_out_dish(): void
    {
        Dish::find(1)->update(['stock' => 1]);
        $this->postJson('/internal/dishes/reserve', ['items' => [['id' => 1, 'qty' => 1]]])->assertOk();
        $this->assertSame('sold_out', Dish::find(1)->status);

        $this->postJson('/internal/dishes/release', ['items' => [['id' => 1, 'qty' => 1]]])->assertOk();
        $this->assertSame(1, Dish::find(1)->stock);
        $this->assertSame('available', Dish::find(1)->status);
    }

    // ===== UPLOAD ẢNH =====

    public function test_upload_jpg_png_webp_saved_as_base64_and_old_one_deleted(): void
    {
        $urls = [];
        foreach (['a.jpg', 'b.png', 'c.webp'] as $name) {
            $urls[] = $this->as('manager', 'POST', '/api/menu/dishes/1/image', ['image' => $this->fakeImage($name)])
                ->assertOk()
                ->assertJsonPath('data.has_own_image', true)
                ->json('data.image_url');
        }

        // Đổi ảnh 3 lần → chỉ còn 1 dòng trong bảng images (2 ảnh cũ đã bị xóa)
        $this->assertDatabaseCount('images', 1);
        $image = Image::first();
        $this->assertSame('image/webp', $image->mime_type);
        $this->assertSame(base64_encode(base64_decode(self::IMAGE_BYTES['webp'])), $image->data); // lưu đúng base64
        $this->assertSame('/api/menu/images/dishes/'.$image->id.'.webp', $urls[2]);

        // Ai cũng xem được: giải mã base64 → trả đúng bytes ảnh + Content-Type
        $this->get($urls[2])->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertContent(base64_decode(self::IMAGE_BYTES['webp']));
        $this->get($urls[0])->assertNotFound(); // ảnh cũ không còn

        // Bỏ ảnh riêng → ảnh upload bị xóa, quay về ảnh danh mục
        $this->as('manager', 'PUT', '/api/menu/dishes/1', ['image' => null])
            ->assertJsonPath('data.image_url', '/images/categories/list_sushi.png');
        $this->assertDatabaseCount('images', 0);
    }

    public function test_static_fe_image_is_never_deleted(): void
    {
        // ảnh cũ là "/images/dishes/sushi/sushi_1.jpg" (của FE) → không đụng tới, không lỗi
        $this->as('manager', 'POST', '/api/menu/dishes/1/image', ['image' => $this->fakeImage('x.jpg')])->assertOk();
        $this->assertDatabaseCount('images', 1);
    }

    public function test_legacy_image_path_is_ignored_not_error(): void
    {
        // Ảnh upload kiểu cũ (file trong storage, tên ngẫu nhiên, không phải UUID)
        Dish::find(1)->update(['image' => 'dishes/VB6jENGuYLoXI0ClmSQYT4LmNn7Xbvff5OUWJjyi.png']);

        $this->get('/api/menu/images/dishes/VB6jENGuYLoXI0ClmSQYT4LmNn7Xbvff5OUWJjyi.png')->assertNotFound(); // không lỗi 500
        $this->as('manager', 'POST', '/api/menu/dishes/1/image', ['image' => $this->fakeImage('new.png')])->assertOk(); // đổi ảnh được
        $this->assertDatabaseCount('images', 1);
    }

    public function test_delete_dish_deletes_its_image(): void
    {
        $this->as('manager', 'POST', '/api/menu/dishes/1/image', ['image' => $this->fakeImage('x.png')])->assertOk();
        $this->as('manager', 'DELETE', '/api/menu/dishes/1')->assertOk();
        $this->assertDatabaseCount('images', 0);
    }

    public function test_upload_rejects_bad_files(): void
    {
        $bad = [
            $this->fakeImage('a.gif'),
            UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf'),
            $this->fakeImage('big.jpg')->size(3000), // 3MB
        ];
        foreach ($bad as $file) {
            $this->as('manager', 'POST', '/api/menu/dishes/1/image', ['image' => $file])
                ->assertStatus(422)->assertJsonValidationErrors('image');
        }
        $this->as('manager', 'POST', '/api/menu/dishes/1/image', [])->assertStatus(422);
        $this->as('kitchen', 'POST', '/api/menu/dishes/1/image', ['image' => $this->fakeImage('a.jpg')])->assertStatus(403);
        $this->assertDatabaseCount('images', 0);
    }

    public function test_upload_category_image(): void
    {
        $url = $this->as('manager', 'POST', '/api/menu/categories/1/image', ['image' => $this->fakeImage('cat.png')])
            ->assertOk()
            ->json('data.image_url');

        $this->assertStringStartsWith('/api/menu/images/categories/', $url);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        // món không có ảnh riêng dùng ảnh danh mục mới
        Dish::find(1)->update(['image' => null]);
        $this->as(null, 'GET', '/api/menu/dishes/1')->assertJsonPath('data.image_url', $url);
    }

    // ===== DishRequest dùng chung: mỗi API chỉ bắt buộc trường của nó =====

    public function test_shared_request_requires_right_field_per_api(): void
    {
        $this->as('manager', 'PATCH', '/api/menu/dishes/1/price', [])->assertStatus(422)->assertJsonValidationErrors('price');
        $this->as('manager', 'PATCH', '/api/menu/dishes/1/status', [])->assertStatus(422)->assertJsonValidationErrors('status');
        $this->as('manager', 'PUT', '/api/menu/dishes/1', [])->assertOk(); // sửa: không bắt buộc gì
        $this->as('manager', 'PATCH', '/api/menu/categories/1/visibility', [])->assertStatus(422)->assertJsonValidationErrors('hidden');
        $this->assertNull(Category::find(1)->fresh()->getAttribute('deleted_at'));
    }

    // Ảnh giả 1x1 pixel có NỘI DUNG THẬT (không cần extension GD như UploadedFile::fake()->image())
    private const IMAGE_BYTES = [
        'png' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4XmP4z8AAAAMBAQAwOwdeAAAAAElFTkSuQmCC',
        'jpg' => '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAABAAEDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDi6KKK+ZP3E//Z',
        'webp' => 'UklGRjwAAABXRUJQVlA4IDAAAADQAQCdASoBAAEAAUAmJaACdLoB+AADsAD+8ut//NgVzXPv9//S4P0uD9Lg/9KQAAA=',
        'gif' => 'R0lGODdhAQABAIEAAP8AAAAAAAAAAAAAACwAAAAAAQABAAAIBAABBAQAOw==',
    ];

    private function fakeImage(string $name): \Illuminate\Http\Testing\File
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;

        return UploadedFile::fake()->createWithContent($name, base64_decode(self::IMAGE_BYTES[$ext]));
    }
}