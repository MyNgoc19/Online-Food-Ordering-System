<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Lot;
use App\Models\Recipe;
use Database\Seeders\InventorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InventorySeederTest extends TestCase
{
    use RefreshDatabase;

    private function menu(): array
    {
        return [
            ['id' => 1, 'name' => 'Salmon Sushi', 'description' => 'Cơm sushi kết hợp cá hồi tươi, vị béo nhẹ', 'category' => ['slug' => 'sushi']],
            ['id' => 2, 'name' => 'Tuna Sushi', 'description' => 'Sushi cá ngừ tươi mềm, hương vị thanh nhẹ', 'category' => ['slug' => 'sushi']],
            ['id' => 3, 'name' => 'Ebi Sushi', 'description' => 'Sushi tôm luộc ngọt tự nhiên, ăn kèm cơm giấm', 'category' => ['slug' => 'sushi']],
            ['id' => 4, 'name' => 'Unagi Sushi', 'description' => 'Sushi lươn Nhật nướng phủ sốt đậm đà', 'category' => ['slug' => 'sushi']],
            ['id' => 5, 'name' => 'Tamago Sushi', 'description' => 'Sushi trứng cuộn Nhật mềm, vị ngọt nhẹ', 'category' => ['slug' => 'sushi']],
            ['id' => 6, 'name' => 'Tako Sushi', 'description' => 'Sushi bạch tuộc dai giòn, hương vị đặc trưng', 'category' => ['slug' => 'sushi']],
            ['id' => 7, 'name' => 'Hotate Sushi', 'description' => 'Sushi sò điệp tươi mềm, vị ngọt tự nhiên', 'category' => ['slug' => 'sushi']],
            ['id' => 8, 'name' => 'Aburi Salmon Sushi', 'description' => 'Sushi cá hồi khò lửa thơm béo', 'category' => ['slug' => 'sushi']],
            ['id' => 9, 'name' => 'Ikura Sushi', 'description' => 'Sushi trứng cá hồi với vị mặn nhẹ và béo đặc trưng', 'category' => ['slug' => 'sushi']],
            ['id' => 10, 'name' => 'Kani Sushi', 'description' => 'Sushi thịt cua mềm ngọt kết hợp cơm giấm Nhật', 'category' => ['slug' => 'sushi']],
            ['id' => 11, 'name' => 'Salmon Sashimi', 'description' => 'Cá hồi tươi thái lát, mềm béo và có vị ngọt tự nhiên', 'category' => ['slug' => 'sashimi']],
            ['id' => 12, 'name' => 'Tuna Sashimi', 'description' => 'Cá ngừ tươi thái lát dày, thịt mềm và hương vị thanh nhẹ', 'category' => ['slug' => 'sashimi']],
            ['id' => 13, 'name' => 'Hamachi Sashimi', 'description' => 'Cá cam Nhật tươi với thịt mềm, béo nhẹ và hậu vị ngọt', 'category' => ['slug' => 'sashimi']],
            ['id' => 14, 'name' => 'Hotate Sashimi', 'description' => 'Sò điệp Nhật tươi mềm, mọng nước và có vị ngọt tự nhiên', 'category' => ['slug' => 'sashimi']],
            ['id' => 15, 'name' => 'Tako Sashimi', 'description' => 'Bạch tuộc Nhật thái lát, dai giòn và có vị ngọt nhẹ', 'category' => ['slug' => 'sashimi']],
            ['id' => 16, 'name' => 'Ebi Sashimi', 'description' => 'Tôm tươi chế biến kiểu sashimi, thịt chắc và ngọt tự nhiên', 'category' => ['slug' => 'sashimi']],
            ['id' => 17, 'name' => 'Amaebi Sashimi', 'description' => 'Tôm ngọt Nhật Bản với thịt mềm mịn và vị ngọt đặc trưng', 'category' => ['slug' => 'sashimi']],
            ['id' => 18, 'name' => 'Saba Sashimi', 'description' => 'Cá thu Nhật thái lát với vị béo đặc trưng và hương vị đậm đà', 'category' => ['slug' => 'sashimi']],
            ['id' => 19, 'name' => 'Tai Sashimi', 'description' => 'Cá tráp Nhật tươi, thịt chắc nhẹ và hương vị thanh ngọt', 'category' => ['slug' => 'sashimi']],
            ['id' => 20, 'name' => 'Sashimi Moriawase', 'description' => 'Set sashimi tổng hợp gồm nhiều loại hải sản tươi tuyển chọn', 'category' => ['slug' => 'sashimi']],
            ['id' => 21, 'name' => 'California Maki', 'description' => 'Cơm cuộn Nhật kết hợp thanh cua, bơ và dưa leo, phủ mè rang', 'category' => ['slug' => 'maki']],
            ['id' => 22, 'name' => 'Salmon Avocado Maki', 'description' => 'Cơm cuộn cá hồi tươi kết hợp bơ béo và rong biển Nhật', 'category' => ['slug' => 'maki']],
            ['id' => 23, 'name' => 'Tuna Maki', 'description' => 'Cơm cuộn cá ngừ tươi với rong biển, hương vị thanh nhẹ', 'category' => ['slug' => 'maki']],
            ['id' => 24, 'name' => 'Ebi Tempura Maki', 'description' => 'Cơm cuộn tôm tempura giòn kết hợp rau củ và sốt đặc biệt', 'category' => ['slug' => 'maki']],
            ['id' => 25, 'name' => 'Kani Maki', 'description' => 'Cơm cuộn thanh cua mềm ngọt kết hợp dưa leo và rong biển', 'category' => ['slug' => 'maki']],
            ['id' => 26, 'name' => 'Unagi Maki', 'description' => 'Cơm cuộn lươn Nhật nướng kết hợp sốt ngọt đậm đà', 'category' => ['slug' => 'maki']],
            ['id' => 27, 'name' => 'Spicy Salmon Maki', 'description' => 'Cơm cuộn cá hồi tươi kết hợp sốt cay nhẹ và mè rang', 'category' => ['slug' => 'maki']],
            ['id' => 28, 'name' => 'Cucumber Maki', 'description' => 'Cơm cuộn dưa leo giòn mát với rong biển, phù hợp món chay', 'category' => ['slug' => 'maki']],
            ['id' => 29, 'name' => 'Tamago Maki', 'description' => 'Cơm cuộn trứng Nhật mềm ngọt kết hợp rong biển truyền thống', 'category' => ['slug' => 'maki']],
            ['id' => 30, 'name' => 'Dragon Maki', 'description' => 'Cơm cuộn đặc biệt với tôm tempura, bơ và sốt Nhật đậm đà', 'category' => ['slug' => 'maki']],
            ['id' => 31, 'name' => 'Shoyu Ramen', 'description' => 'Mì ramen Nhật với nước dùng tương shoyu thanh nhẹ, ăn kèm thịt và trứng', 'category' => ['slug' => 'ramen']],
            ['id' => 32, 'name' => 'Miso Ramen', 'description' => 'Mì ramen với nước dùng miso đậm đà, thịt chashu và rau củ', 'category' => ['slug' => 'ramen']],
            ['id' => 33, 'name' => 'Tonkotsu Ramen', 'description' => 'Mì ramen nước dùng xương heo hầm béo thơm, ăn kèm chashu và trứng', 'category' => ['slug' => 'ramen']],
            ['id' => 34, 'name' => 'Shio Ramen', 'description' => 'Mì ramen nước dùng muối kiểu Nhật thanh trong và hương vị nhẹ nhàng', 'category' => ['slug' => 'ramen']],
            ['id' => 35, 'name' => 'Spicy Miso Ramen', 'description' => 'Mì ramen miso cay nhẹ kết hợp thịt chashu, trứng và rau củ', 'category' => ['slug' => 'ramen']],
            ['id' => 36, 'name' => 'Chicken Ramen', 'description' => 'Mì ramen nước dùng gà thanh ngọt với thịt gà mềm và rau tươi', 'category' => ['slug' => 'ramen']],
            ['id' => 37, 'name' => 'Seafood Ramen', 'description' => 'Mì ramen hải sản với tôm, mực và nước dùng đậm vị Nhật Bản', 'category' => ['slug' => 'ramen']],
            ['id' => 38, 'name' => 'Beef Ramen', 'description' => 'Mì ramen kết hợp thịt bò mềm, nước dùng đậm đà và rau củ', 'category' => ['slug' => 'ramen']],
            ['id' => 39, 'name' => 'Chashu Ramen', 'description' => 'Mì ramen đặc biệt với nhiều lát thịt chashu mềm béo và trứng lòng đào', 'category' => ['slug' => 'ramen']],
            ['id' => 40, 'name' => 'Vegetable Ramen', 'description' => 'Mì ramen rau củ với nấm, bắp, cải xanh và nước dùng thanh nhẹ', 'category' => ['slug' => 'ramen']],
            ['id' => 41, 'name' => 'Matcha Latte', 'description' => 'Matcha Nhật Bản kết hợp sữa tươi, vị trà đậm nhẹ và béo thơm', 'category' => ['slug' => 'drink']],
            ['id' => 42, 'name' => 'Iced Matcha Latte', 'description' => 'Matcha Nhật Bản pha cùng sữa tươi và đá, thanh mát và thơm béo', 'category' => ['slug' => 'drink']],
            ['id' => 43, 'name' => 'Hojicha Latte', 'description' => 'Trà xanh rang Hojicha Nhật Bản kết hợp sữa, thơm dịu và ít đắng', 'category' => ['slug' => 'drink']],
            ['id' => 44, 'name' => 'Genmaicha', 'description' => 'Trà xanh Nhật Bản kết hợp gạo rang, mang hương thơm nhẹ đặc trưng', 'category' => ['slug' => 'drink']],
            ['id' => 45, 'name' => 'Sencha', 'description' => 'Trà xanh Sencha truyền thống Nhật Bản với vị thanh và hậu vị dịu', 'category' => ['slug' => 'drink']],
            ['id' => 46, 'name' => 'Mugicha', 'description' => 'Trà lúa mạch rang Nhật Bản có hương thơm nhẹ, thích hợp dùng lạnh', 'category' => ['slug' => 'drink']],
            ['id' => 47, 'name' => 'Yuzu Soda', 'description' => 'Soda kết hợp hương quả yuzu Nhật Bản, vị chua ngọt và sảng khoái', 'category' => ['slug' => 'drink']],
            ['id' => 48, 'name' => 'Ramune', 'description' => 'Nước ngọt có ga Ramune nổi tiếng của Nhật Bản với hương vị thanh mát', 'category' => ['slug' => 'drink']],
            ['id' => 49, 'name' => 'Calpis', 'description' => 'Thức uống Nhật Bản vị chua ngọt nhẹ, thơm dịu và dễ uống', 'category' => ['slug' => 'drink']],
            ['id' => 50, 'name' => 'Melon Cream Soda', 'description' => 'Soda dưa lưới phong cách Nhật Bản kết hợp kem vanilla béo ngọt', 'category' => ['slug' => 'drink']],
        ];
    }

    private function recipe(int $dishId): array
    {
        return Recipe::with('item')->where('dish_id', (string) $dishId)->get()
            ->mapWithKeys(fn ($r) => [$r->item->code => $r->quantity])->sort()->all();
    }

    public function test_recipes_are_built_from_dish_descriptions(): void
    {
        Http::fake(['*/api/menu' => Http::response(['success' => true, 'data' => $this->menu()])]);

        $this->seed(InventorySeeder::class);

        // Aburi Salmon Sushi: "Sushi cá hồi khò lửa" → cơm + cá hồi
        $this->assertEquals(['COM-SUSHI' => 40, 'CA-HOI' => 30], $this->recipe(8));
        // Ikura: "trứng cá hồi" KHÔNG bị tính thêm cá hồi / trứng gà
        $this->assertEquals(['COM-SUSHI' => 40, 'IKURA' => 30], $this->recipe(9));
        // California Maki: thanh cua, bơ, dưa leo, mè rang + cơm + rong biển
        $this->assertEquals(['RONG-BIEN' => 1, 'ME-RANG' => 3, 'BO-QUA' => 20, 'DUA-LEO' => 20, 'THANH-CUA' => 40, 'COM-SUSHI' => 120], $this->recipe(21));
        // Tonkotsu: xương heo/chashu + trứng + mì + nước dùng
        $this->assertEquals(['TRUNG' => 1, 'CHASHU' => 80, 'MI-RAMEN' => 150, 'NUOC-DUNG' => 400], $this->recipe(33));
        // Matcha Latte: matcha 5g + sữa
        $this->assertEquals(['MATCHA' => 5, 'SUA-TUOI' => 150], $this->recipe(41));
        // Set tổng hợp không đoán được → chỉ có nguyên liệu nền
        $this->assertEquals(['GUNG-HONG' => 10], $this->recipe(20));

        $this->assertSame(50, Recipe::distinct('dish_id')->count('dish_id'));
        $this->assertGreaterThan(40, Lot::count());
    }

    public function test_stock_alerts_and_rerun_is_safe(): void
    {
        Http::fake(['*/api/menu' => Http::response(['success' => true, 'data' => $this->menu()])]);
        $this->seed(InventorySeeder::class);
        $lots = Lot::count();
        $recipes = Recipe::count();

        $this->seed(InventorySeeder::class); // chạy lại: không nhập lô trùng, định mức giữ nguyên
        $this->assertSame($lots, Lot::count());
        $this->assertSame($recipes, Recipe::count());

        $headers = ['X-User-Role' => 'manager', 'X-User-Id' => '1'];
        $alerts = $this->getJson('/api/ingredients/alerts', $headers)->assertOk()->json('data');
        $this->assertContains('RAMUNE', array_column($alerts['low_stock'] ?? [], 'code'));
    }
}