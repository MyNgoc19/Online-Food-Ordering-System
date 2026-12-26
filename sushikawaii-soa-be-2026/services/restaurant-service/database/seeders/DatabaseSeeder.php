<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Dish;
use App\Models\Restaurant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * php artisan migrate:fresh --seed → 1 nhà hàng, 5 danh mục, 50 món
 *
 * - Giữ đúng id (1..50) như dữ liệu gốc: order-service lưu dish_id nên id phải cố định.
 * - updateOrCreate theo id → chạy lại nhiều lần không bị nhân đôi.
 */
class DatabaseSeeder extends Seeder
{
    // Ảnh nằm trong public của FE:
    //   public/images/dishes/<danh mục>/<file>   vd: "sushi/sushi_1.jpg" → /images/dishes/sushi/sushi_1.jpg
    //   public/images/categories/<file>          vd: "list_sushi.png"    → /images/categories/list_sushi.png
    // Ghi TÊN FILE ĐẦY ĐỦ kèm đuôi (.jpg / .png / .webp) đúng như file thật bên FE.
    private const DISH_IMAGE = '/images/dishes/%s';
    private const CATEGORY_IMAGE = '/images/categories/%s';

    public function run(): void
    {
        // ===== 1. Nhà hàng duy nhất =====
        Restaurant::firstOrCreate([], [
            'name' => 'SushiZen Quận 7',
            'address' => '19 Nguyễn Hữu Thọ, Phường Tân Hưng, TP. Hồ Chí Minh',
            'phone' => '0281234567',
            'opening_hours' => '10:00 - 22:00',
            'description' => 'Tinh hoa ẩm thực Nhật Bản.',
            'status' => 'open',
        ]);

        // ===== 2. Danh mục: [id, tên, slug, file ảnh] =====
        // File ảnh trong FE/public/images/categories
        $categories = [
            [1, 'Sushi', 'sushi', 'list_sushi.png'],
            [2, 'Sashimi', 'sashimi', 'list_sashimi.png'],
            [3, 'Maki', 'maki', 'list_maki.png'],
            [4, 'Ramen', 'ramen', 'list_ramen.png'],
            [5, 'Đồ uống', 'drink', 'list_drink.png'],
        ];

        foreach ($categories as [$id, $name, $slug, $image]) {
            Category::updateOrCreate(['id' => $id], [
                'name' => $name,
                'slug' => $slug,
                'sort_order' => $id,
                'image' => sprintf(self::CATEGORY_IMAGE, $image),
            ]);
        }

        // ===== 3. Món ăn: [id, category_id, tên, giá, mô tả, file ảnh, nổi bật, đánh giá (1–5 sao), số suất (1–10), ngày tạo] =====
        // Cột "file ảnh": <thư mục danh mục>/<tên file> đúng như trong FE/public/images/dishes
        $dishes = [
            // ===== Sushi =====
            [1, 1, 'Salmon Sushi', 89000, 'Cơm sushi kết hợp cá hồi tươi, vị béo nhẹ', 'sushi/sushi_1.jpg', true, 4.9, 2, '2026-09-19 06:59:15'],
            [2, 1, 'Tuna Sushi', 95000, 'Sushi cá ngừ tươi mềm, hương vị thanh nhẹ', 'sushi/sushi_2.jpg', false, 4.5, 3, '2026-09-19 06:59:15'],
            [3, 1, 'Ebi Sushi', 79000, 'Sushi tôm luộc ngọt tự nhiên, ăn kèm cơm giấm', 'sushi/sushi_3.jpg', true, 4.8, 1, '2026-09-19 06:59:15'],
            [4, 1, 'Unagi Sushi', 119000, 'Sushi lươn Nhật nướng phủ sốt đậm đà', 'sushi/sushi_4.jpg', false, 4.3, 9, '2026-09-19 06:59:15'],
            [5, 1, 'Tamago Sushi', 59000, 'Sushi trứng cuộn Nhật mềm, vị ngọt nhẹ', 'sushi/sushi_5.jpg', false, 4.6, 10, '2026-09-19 06:59:15'],
            [6, 1, 'Tako Sushi', 99000, 'Sushi bạch tuộc dai giòn, hương vị đặc trưng', 'sushi/sushi_6.jpg', true, 4.7, 5, '2026-09-19 06:59:15'],
            [7, 1, 'Hotate Sushi', 129000, 'Sushi sò điệp tươi mềm, vị ngọt tự nhiên', 'sushi/sushi_7.jpg', false, 4.2, 4, '2026-09-19 06:59:15'],
            [8, 1, 'Aburi Salmon Sushi', 109000, 'Sushi cá hồi khò lửa thơm béo', 'sushi/sushi_8.jpg', true, 4.9, 6, '2026-09-19 06:59:15'],
            [9, 1, 'Ikura Sushi', 139000, 'Sushi trứng cá hồi với vị mặn nhẹ và béo đặc trưng', 'sushi/sushi_9.jpg', true, 4.8, 8, '2026-09-19 06:59:15'],
            [10, 1, 'Kani Sushi', 85000, 'Sushi thịt cua mềm ngọt kết hợp cơm giấm Nhật', 'sushi/sushi_10.jpg', false, 4.4, 7, '2026-09-19 06:59:15'],
            // ===== Sashimi =====
            [11, 2, 'Salmon Sashimi', 129000, 'Cá hồi tươi thái lát, mềm béo và có vị ngọt tự nhiên', 'sashimi/sashimi_1.jpg', true, 4.6, 2, '2026-09-19 07:00:09'],
            [12, 2, 'Tuna Sashimi', 139000, 'Cá ngừ tươi thái lát dày, thịt mềm và hương vị thanh nhẹ', 'sashimi/sashimi_2.jpg', true, 4.7, 3, '2026-09-19 07:00:09'],
            [13, 2, 'Hamachi Sashimi', 149000, 'Cá cam Nhật tươi với thịt mềm, béo nhẹ và hậu vị ngọt', 'sashimi/sashimi_3.jpg', false, 4.0, 1, '2026-09-19 07:00:09'],
            [14, 2, 'Hotate Sashimi', 159000, 'Sò điệp Nhật tươi mềm, mọng nước và có vị ngọt tự nhiên', 'sashimi/sashimi_4.jpg', true, 4.8, 9, '2026-09-19 07:00:09'],
            [15, 2, 'Tako Sashimi', 119000, 'Bạch tuộc Nhật thái lát, dai giòn và có vị ngọt nhẹ', 'sashimi/sashimi_5.jpg', false, 4.5, 10, '2026-09-19 07:00:09'],
            [16, 2, 'Ebi Sashimi', 109000, 'Tôm tươi chế biến kiểu sashimi, thịt chắc và ngọt tự nhiên', 'sashimi/sashimi_6.jpg', false, 3.9, 5, '2026-09-19 07:00:09'],
            [17, 2, 'Amaebi Sashimi', 169000, 'Tôm ngọt Nhật Bản với thịt mềm mịn và vị ngọt đặc trưng', 'sashimi/sashimi_7.jpg', true, 5.0, 4, '2026-09-19 07:00:09'],
            [18, 2, 'Saba Sashimi', 115000, 'Cá thu Nhật thái lát với vị béo đặc trưng và hương vị đậm đà', 'sashimi/sashimi_8.jpg', false, 4.3, 6, '2026-09-19 07:00:09'],
            [19, 2, 'Tai Sashimi', 145000, 'Cá tráp Nhật tươi, thịt chắc nhẹ và hương vị thanh ngọt', 'sashimi/sashimi_9.jpg', true, 4.7, 8, '2026-09-19 07:00:09'],
            [20, 2, 'Sashimi Moriawase', 259000, 'Set sashimi tổng hợp gồm nhiều loại hải sản tươi tuyển chọn', 'sashimi/sashimi_10.png', true, 4.9, 7, '2026-09-19 07:00:09'],
            // ===== Maki =====
            [21, 3, 'California Maki', 99000, 'Cơm cuộn Nhật kết hợp thanh cua, bơ và dưa leo, phủ mè rang', 'maki/maki_1.jpg', true, 4.8, 2, '2026-09-19 07:01:25'],
            [22, 3, 'Salmon Avocado Maki', 109000, 'Cơm cuộn cá hồi tươi kết hợp bơ béo và rong biển Nhật', 'maki/maki_2.jpg', true, 4.7, 3, '2026-09-19 07:01:25'],
            [23, 3, 'Tuna Maki', 95000, 'Cơm cuộn cá ngừ tươi với rong biển, hương vị thanh nhẹ', 'maki/maki_3.png', false, 4.1, 1, '2026-09-19 07:01:25'],
            [24, 3, 'Ebi Tempura Maki', 119000, 'Cơm cuộn tôm tempura giòn kết hợp rau củ và sốt đặc biệt', 'maki/maki_4.jpg', true, 4.9, 9, '2026-09-19 07:01:25'],
            [25, 3, 'Kani Maki', 89000, 'Cơm cuộn thanh cua mềm ngọt kết hợp dưa leo và rong biển', 'maki/maki_5.jpg', false, 4.6, 10, '2026-09-19 07:01:25'],
            [26, 3, 'Unagi Maki', 129000, 'Cơm cuộn lươn Nhật nướng kết hợp sốt ngọt đậm đà', 'maki/maki_6.jpg', true, 4.8, 5, '2026-09-19 07:01:25'],
            [27, 3, 'Spicy Salmon Maki', 115000, 'Cơm cuộn cá hồi tươi kết hợp sốt cay nhẹ và mè rang', 'maki/maki_7.jpg', true, 4.6, 4, '2026-09-19 07:01:25'],
            [28, 3, 'Cucumber Maki', 59000, 'Cơm cuộn dưa leo giòn mát với rong biển, phù hợp món chay', 'maki/maki_8.jpg', false, 3.8, 6, '2026-09-19 07:01:25'],
            [29, 3, 'Tamago Maki', 69000, 'Cơm cuộn trứng Nhật mềm ngọt kết hợp rong biển truyền thống', 'maki/maki_9.png', false, 4.5, 8, '2026-09-19 07:01:25'],
            [30, 3, 'Dragon Maki', 149000, 'Cơm cuộn đặc biệt với tôm tempura, bơ và sốt Nhật đậm đà', 'maki/maki_10.png', true, 4.7, 7, '2026-09-19 07:01:25'],
            // ===== Ramen =====
            [31, 4, 'Shoyu Ramen', 99000, 'Mì ramen Nhật với nước dùng tương shoyu thanh nhẹ, ăn kèm thịt và trứng', 'ramen/ramen_1.jpg', true, 4.8, 2, '2026-09-19 07:03:13'],
            [32, 4, 'Miso Ramen', 109000, 'Mì ramen với nước dùng miso đậm đà, thịt chashu và rau củ', 'ramen/ramen_2.jpg', true, 5.0, 3, '2026-09-19 07:03:13'],
            [33, 4, 'Tonkotsu Ramen', 129000, 'Mì ramen nước dùng xương heo hầm béo thơm, ăn kèm chashu và trứng', 'ramen/ramen_3.jpg', true, 4.7, 1, '2026-09-19 07:03:13'],
            [34, 4, 'Shio Ramen', 95000, 'Mì ramen nước dùng muối kiểu Nhật thanh trong và hương vị nhẹ nhàng', 'ramen/ramen_4.jpg', false, 4.3, 9, '2026-09-19 07:03:13'],
            [35, 4, 'Spicy Miso Ramen', 119000, 'Mì ramen miso cay nhẹ kết hợp thịt chashu, trứng và rau củ', 'ramen/ramen_5.jpg', true, 4.9, 10, '2026-09-19 07:03:13'],
            [36, 4, 'Chicken Ramen', 105000, 'Mì ramen nước dùng gà thanh ngọt với thịt gà mềm và rau tươi', 'ramen/ramen_6.jpg', false, 4.6, 5, '2026-09-19 07:03:13'],
            [37, 4, 'Seafood Ramen', 139000, 'Mì ramen hải sản với tôm, mực và nước dùng đậm vị Nhật Bản', 'ramen/ramen_7.jpg', true, 4.8, 4, '2026-09-19 07:03:13'],
            [38, 4, 'Beef Ramen', 125000, 'Mì ramen kết hợp thịt bò mềm, nước dùng đậm đà và rau củ', 'ramen/ramen_8.jpg', false, 4.2, 6, '2026-09-19 07:03:13'],
            [39, 4, 'Chashu Ramen', 135000, 'Mì ramen đặc biệt với nhiều lát thịt chashu mềm béo và trứng lòng đào', 'ramen/ramen_9.jpg', true, 4.7, 8, '2026-09-19 07:03:13'],
            [40, 4, 'Vegetable Ramen', 89000, 'Mì ramen rau củ với nấm, bắp, cải xanh và nước dùng thanh nhẹ', 'ramen/ramen_10.jpg', false, 4.4, 7, '2026-09-19 07:03:13'],
            // ===== Đồ uống =====
            [41, 5, 'Matcha Latte', 59000, 'Matcha Nhật Bản kết hợp sữa tươi, vị trà đậm nhẹ và béo thơm', 'drink/drink_1.jpg', true, 4.9, 2, '2026-09-19 07:04:34'],
            [42, 5, 'Iced Matcha Latte', 65000, 'Matcha Nhật Bản pha cùng sữa tươi và đá, thanh mát và thơm béo', 'drink/drink_2.jpg', true, 4.8, 3, '2026-09-19 07:04:34'],
            [43, 5, 'Hojicha Latte', 59000, 'Trà xanh rang Hojicha Nhật Bản kết hợp sữa, thơm dịu và ít đắng', 'drink/drink_3.jpg', true, 4.6, 1, '2026-09-19 07:04:34'],
            [44, 5, 'Genmaicha', 45000, 'Trà xanh Nhật Bản kết hợp gạo rang, mang hương thơm nhẹ đặc trưng', 'drink/drink_4.png', false, 4.0, 9, '2026-09-19 07:04:34'],
            [45, 5, 'Sencha', 45000, 'Trà xanh Sencha truyền thống Nhật Bản với vị thanh và hậu vị dịu', 'drink/drink_5.jpg', false, 4.5, 10, '2026-09-19 07:04:34'],
            [46, 5, 'Mugicha', 39000, 'Trà lúa mạch rang Nhật Bản có hương thơm nhẹ, thích hợp dùng lạnh', 'drink/drink_6.jpg', false, 3.9, 5, '2026-09-19 07:04:34'],
            [47, 5, 'Yuzu Soda', 55000, 'Soda kết hợp hương quả yuzu Nhật Bản, vị chua ngọt và sảng khoái', 'drink/drink_7.jpg', true, 4.7, 4, '2026-09-19 07:04:34'],
            [48, 5, 'Ramune', 49000, 'Nước ngọt có ga Ramune nổi tiếng của Nhật Bản với hương vị thanh mát', 'drink/drink_8.jpg', true, 4.8, 6, '2026-09-19 07:04:34'],
            [49, 5, 'Calpis', 49000, 'Thức uống Nhật Bản vị chua ngọt nhẹ, thơm dịu và dễ uống', 'drink/drink_9.jpg', false, 4.3, 8, '2026-09-19 07:04:34'],
            [50, 5, 'Melon Cream Soda', 69000, 'Soda dưa lưới phong cách Nhật Bản kết hợp kem vanilla béo ngọt', 'drink/drink_10.jpg', true, 5.0, 7, '2026-09-19 07:04:34'],
        ];

        foreach ($dishes as [$id, $categoryId, $name, $price, $description, $image, $featured, $rating, $stock, $createdAt]) {
            Dish::updateOrCreate(['id' => $id], [
                'category_id' => $categoryId,
                'name' => $name,
                'price' => $price,
                'description' => $description,
                'image' => sprintf(self::DISH_IMAGE, $image),
                'is_featured' => $featured,
                'rating' => $rating,
                'stock' => $stock,
                'status' => 'available',
                'created_at' => $createdAt,
            ]);
        }

        // ===== 4. Postgres: chỉnh lại bộ đếm id =====
        // Vì ta tự gán id 1..50, bộ đếm tự tăng của Postgres vẫn đứng ở 1.
        // Không chỉnh thì lần thêm món tiếp theo (qua API) sẽ lấy id = 1 → lỗi trùng khóa.
        if (DB::getDriverName() === 'pgsql') {
            foreach (['categories', 'dishes'] as $table) {
                DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), (SELECT MAX(id) FROM {$table}))");
            }
        }
    }
}