<?php

namespace Database\Seeders;

use App\Enums\MovementTypeEnum;
use App\Models\Item;
use App\Models\Lot;
use App\Models\Recipe;
use App\Models\Supplier;
use App\Services\Stock\StockCommandService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * DỮ LIỆU KHO THẬT TỪ THỰC ĐƠN
 *   php artisan db:seed --class=InventorySeeder
 *
 * 1. Tạo nhà cung cấp + danh mục nguyên liệu (bảng NGUYEN_LIEU bên dưới)
 * 2. Lấy thực đơn THẬT từ restaurant-service (GET /api/menu) → đọc TÊN + MÔ TẢ từng món
 *    → món nhắc tới "cá hồi" thì định mức có cá hồi, "rong biển" thì có rong biển… (dò theo từ khóa)
 *    + nguyên liệu nền theo danh mục: sushi có cơm, maki có cơm + rong biển, ramen có mì + nước dùng
 * 3. Nhập lô đầu kỳ cho mọi nguyên liệu (qua StockCommandService → sổ kho đúng như nhập tay)
 *    + vài tình huống để màn kho có cái xem: lô sắp hết hạn, hàng sắp hết, 1 lần hủy hàng
 *
 * Chạy lại nhiều lần được: nguyên liệu / định mức cập nhật đè, lô chỉ nhập khi kho còn trống.
 */
class InventorySeeder extends Seeder
{
    /**
     * [mã, tên, đơn vị, loại, từ khóa trong tên/mô tả, giá vốn / đơn vị, hạn dùng (ngày), nhập đầu kỳ, tồn tối thiểu, định mức cố định?]
     * Loại quyết định lượng / suất (bảng PHAN_AN): main = nguyên liệu chính, side = phụ, sauce = sốt/gia vị, piece = tính theo cái
     * Đặt cụm DÀI trước cụm ngắn ("trứng cá hồi" trước "cá hồi") – từ đã khớp bị xóa khỏi câu để không khớp 2 lần.
     */
    private const NGUYEN_LIEU = [
        // ----- Hải sản / thịt -----
        ['IKURA', 'Trứng cá hồi', 'g', 'main', ['trứng cá hồi', 'ikura'], 2500, 5, 1000, 200],
        ['CA-HOI', 'Cá hồi Na Uy', 'g', 'main', ['cá hồi', 'salmon'], 650, 3, 8000, 1500],
        ['CA-NGU', 'Cá ngừ đại dương', 'g', 'main', ['cá ngừ', 'tuna'], 550, 3, 5000, 1000],
        ['TOM-NGOT', 'Tôm ngọt Nhật (amaebi)', 'g', 'main', ['tôm ngọt', 'amaebi'], 1200, 3, 1500, 300],
        ['TOM', 'Tôm sú', 'g', 'main', ['tôm', 'ebi'], 400, 4, 5000, 1000],
        ['LUON', 'Lươn Nhật nướng', 'g', 'main', ['lươn', 'unagi'], 900, 7, 3000, 500],
        ['BACH-TUOC', 'Bạch tuộc', 'g', 'main', ['bạch tuộc', 'tako'], 450, 4, 3000, 500],
        ['SO-DIEP', 'Sò điệp Nhật', 'g', 'main', ['sò điệp', 'hotate'], 1100, 3, 2000, 400],
        ['THANH-CUA', 'Thanh cua', 'g', 'main', ['thanh cua', 'thịt cua', 'kani'], 250, 10, 3000, 500],
        ['CA-CAM', 'Cá cam Nhật (hamachi)', 'g', 'main', ['cá cam', 'hamachi'], 950, 3, 2000, 400],
        ['CA-THU', 'Cá thu Nhật (saba)', 'g', 'main', ['cá thu', 'saba'], 400, 3, 2000, 400],
        ['CA-TRAP', 'Cá tráp (tai)', 'g', 'main', ['cá tráp', 'tai sashimi'], 850, 3, 2000, 400],
        ['MUC', 'Mực ống', 'g', 'side', ['mực'], 300, 3, 2000, 400],
        ['CHASHU', 'Thịt heo chashu', 'g', 'main', ['chashu', 'xương heo'], 280, 5, 5000, 1000],
        ['THIT-BO', 'Thịt bò Mỹ', 'g', 'main', ['thịt bò', 'beef'], 600, 4, 3000, 500],
        ['THIT-GA', 'Thịt gà', 'g', 'main', ['thịt gà', 'nước dùng gà', 'chicken'], 150, 3, 3000, 500],
        // ----- Rau củ / phụ liệu -----
        ['TRUNG', 'Trứng gà', 'cai', 'piece', ['trứng'], 3500, 14, 300, 30],
        ['BO-QUA', 'Bơ sáp', 'g', 'side', ['bơ'], 90, 5, 3000, 500],
        ['DUA-LEO', 'Dưa leo', 'g', 'side', ['dưa leo', 'cucumber'], 25, 5, 3000, 500],
        ['NAM', 'Nấm', 'g', 'side', ['nấm'], 80, 5, 2000, 300],
        ['BAP', 'Bắp ngọt', 'g', 'side', ['bắp'], 40, 7, 2000, 300],
        ['CAI-XANH', 'Cải xanh / rau củ', 'g', 'side', ['cải xanh', 'rau củ', 'rau tươi'], 30, 4, 4000, 500],
        ['BOT-TEMPURA', 'Bột tempura', 'g', 'side', ['tempura'], 60, 180, 3000, 500],
        // ----- Gia vị / sốt -----
        ['ME-RANG', 'Mè rang', 'g', 'sauce', ['mè rang', 'mè'], 120, 180, 1000, 100, 3],
        ['SOT-NHAT', 'Sốt Nhật (teriyaki / mayo)', 'ml', 'sauce', ['sốt'], 90, 60, 3000, 300],
        ['MISO', 'Tương miso', 'g', 'sauce', ['miso'], 120, 180, 3000, 300],
        ['SHOYU', 'Nước tương shoyu', 'ml', 'sauce', ['shoyu'], 60, 365, 3000, 300],
        ['TUONG-OT', 'Sốt cay', 'ml', 'sauce', ['cay'], 70, 90, 1000, 100, 10],
        // ----- Đồ uống -----
        ['MATCHA', 'Bột matcha', 'g', 'sauce', ['matcha'], 1500, 180, 1000, 100, 5],
        ['HOJICHA', 'Trà hojicha', 'g', 'sauce', ['hojicha'], 900, 180, 500, 50, 5],
        ['TRA-XANH', 'Trà xanh Nhật (sencha / genmaicha)', 'g', 'sauce', ['sencha', 'genmaicha'], 700, 365, 1000, 100, 5],
        ['GAO-RANG', 'Gạo rang', 'g', 'sauce', ['gạo rang'], 80, 180, 500, 50, 5],
        ['LUA-MACH', 'Lúa mạch rang', 'g', 'sauce', ['lúa mạch'], 100, 180, 500, 50, 8],
        ['SUA-TUOI', 'Sữa tươi', 'ml', 'main', ['sữa'], 35, 7, 10000, 1000],
        ['YUZU', 'Siro yuzu', 'ml', 'sauce', ['yuzu'], 300, 120, 1000, 100, 30],
        ['DUA-LUOI', 'Siro dưa lưới', 'ml', 'sauce', ['dưa lưới'], 250, 120, 1000, 100, 30],
        ['SODA', 'Nước soda', 'ml', 'main', ['soda'], 10, 180, 10000, 1000, 200],
        ['KEM-VANI', 'Kem vanilla', 'g', 'side', ['kem vanilla', 'kem'], 150, 30, 2000, 200, 50],
        ['RAMUNE', 'Chai Ramune', 'cai', 'piece', ['ramune'], 25000, 365, 4, 6],   // cố tình ít → báo sắp hết
        ['CALPIS', 'Siro Calpis', 'ml', 'sauce', ['calpis'], 200, 120, 2000, 200, 40],
        ['DA-VIEN', 'Đá viên', 'g', 'side', ['đá', 'dùng lạnh'], 5, 2, 20000, 2000, 150],
    ];

    // Nguyên liệu NỀN theo danh mục (slug danh mục bên restaurant-service) – món nào trong danh mục cũng có
    private const NEN = [
        'sushi' => ['COM-SUSHI' => 40],
        'maki' => ['COM-SUSHI' => 120, 'RONG-BIEN' => 1],
        'ramen' => ['MI-RAMEN' => 150, 'NUOC-DUNG' => 400],
        'sashimi' => ['GUNG-HONG' => 10],
    ];

    // Nguyên liệu nền (không dò theo mô tả)
    private const NGUYEN_LIEU_NEN = [
        ['COM-SUSHI', 'Cơm sushi (gạo Nhật đã trộn giấm)', 'g', 35, 2, 30000, 5000],
        ['RONG-BIEN', 'Rong biển nori', 'cai', 1500, 365, 500, 50],
        ['MI-RAMEN', 'Mì ramen tươi', 'g', 60, 5, 10000, 1500],
        ['NUOC-DUNG', 'Nước dùng ramen', 'ml', 20, 2, 20000, 4000],
        ['GUNG-HONG', 'Gừng hồng ngâm', 'g', 90, 90, 2000, 200],
    ];

    // Món mà MÔ TẢ không nêu tên nguyên liệu (vd "set tổng hợp nhiều loại hải sản") → khai sẵn ở đây, theo TÊN món
    private const CONG_THUC_RIENG = [
        'sashimi moriawase' => ['CA-HOI' => 40, 'CA-NGU' => 40, 'CA-CAM' => 30, 'SO-DIEP' => 30, 'TOM-NGOT' => 30],
    ];

    // Lượng / 1 suất theo danh mục × loại nguyên liệu
    private const PHAN_AN = [
        'sushi' => ['main' => 30, 'side' => 10, 'sauce' => 5, 'piece' => 1],
        'sashimi' => ['main' => 120, 'side' => 20, 'sauce' => 10, 'piece' => 1],
        'maki' => ['main' => 40, 'side' => 20, 'sauce' => 10, 'piece' => 1],
        'ramen' => ['main' => 80, 'side' => 40, 'sauce' => 30, 'piece' => 1],
        'drink' => ['main' => 150, 'side' => 30, 'sauce' => 20, 'piece' => 1],
    ];

    public function __construct(private StockCommandService $stock) {}

    public function run(): void
    {
        $supplier = Supplier::updateOrCreate(['code' => 'NCC-HAISAN'], [
            'name' => 'Công ty Hải sản Sài Gòn', 'phone' => '02838123456', 'address' => 'Chợ Bình Điền, Quận 8, TP.HCM', 'is_active' => true,
        ]);
        $supplierKho = Supplier::updateOrCreate(['code' => 'NCC-KHO'], [
            'name' => 'Nhà phân phối thực phẩm Nhật', 'phone' => '02839876543', 'address' => 'Quận 7, TP.HCM', 'is_active' => true,
        ]);

        // 1. Danh mục nguyên liệu
        $items = [];
        foreach (self::NGUYEN_LIEU as $r) {
            $items[$r[0]] = Item::updateOrCreate(['code' => $r[0]], ['name' => $r[1], 'unit' => $r[2], 'min_stock' => $r[8], 'is_active' => true]);
        }
        foreach (self::NGUYEN_LIEU_NEN as $r) {
            $items[$r[0]] = Item::updateOrCreate(['code' => $r[0]], ['name' => $r[1], 'unit' => $r[2], 'min_stock' => $r[6], 'is_active' => true]);
        }
        $this->command?->info('Nguyên liệu: '.count($items));

        // 2. Định mức từ mô tả món
        $this->seedRecipes($items);

        // 3. Lô đầu kỳ – chỉ khi kho chưa có lô nào (tránh nhập trùng khi chạy lại)
        if (Lot::query()->exists()) {
            $this->command?->warn('Kho đã có lô → bỏ qua nhập đầu kỳ.');
        } else {
            $this->seedStock($items, $supplier->id, $supplierKho->id);
        }

        Cache::flush(); // ghi thẳng DB → xóa cache Redis của CatalogCacheRepository
    }

    // ---------- Định mức: đọc tên + mô tả món ----------
    private function seedRecipes(array $items): void
    {
        $url = rtrim((string) config('services.restaurant.url'), '/').'/api/menu';
        $dishes = Http::acceptJson()->timeout(10)->get($url)->throw()->json('data') ?? [];

        $chuaNhanRa = [];
        foreach ($dishes as $dish) {
            $category = $dish['category']['slug'] ?? 'sushi';
            $portion = self::PHAN_AN[$category] ?? self::PHAN_AN['sushi'];
            $need = self::NEN[$category] ?? [];

            // chữ thường để so từ khóa; từ nào khớp rồi thì xóa đi để "trứng cá hồi" không khớp thêm "cá hồi", "trứng"
            $text = mb_strtolower($dish['name'].' '.($dish['description'] ?? ''));
            $found = false;
            foreach (self::NGUYEN_LIEU as $r) {
                [$code, , , $kind, $keywords] = $r;
                foreach ($keywords as $kw) {
                    if (str_contains($text, $kw)) {
                        $need[$code] = $r[9] ?? $portion[$kind];
                        $text = str_replace($kw, ' ', $text);
                        $found = true;
                        break;
                    }
                }
            }

            // Món có công thức khai sẵn → cộng thêm vào
            $special = self::CONG_THUC_RIENG[mb_strtolower(trim($dish['name']))] ?? [];
            $need = [...$need, ...$special];

            // Vẫn không nhận ra nguyên liệu nào → để quản lý khai tay
            if (! $found && ! $special) {
                $chuaNhanRa[] = "#{$dish['id']} {$dish['name']}";
            }

            // Ghi đè định mức của món: xóa dòng cũ không còn dùng, cập nhật / thêm dòng mới
            Recipe::where('dish_id', (string) $dish['id'])->whereNotIn('item_id', array_map(fn ($c) => $items[$c]->id, array_keys($need)))->delete();
            foreach ($need as $code => $qty) {
                Recipe::updateOrCreate(['dish_id' => (string) $dish['id'], 'item_id' => $items[$code]->id], ['quantity' => $qty]);
            }
        }

        $this->command?->info('Định mức: '.count($dishes).' món');
        if ($chuaNhanRa) {
            $this->command?->warn('Chưa nhận ra nguyên liệu chính (khai tay trên màn Kho → Định mức): '.implode(', ', $chuaNhanRa));
        }
    }

    // ---------- Lô đầu kỳ + vài tình huống mẫu ----------
    private function seedStock(array $items, int $haiSan, int $kho): void
    {
        $rows = [...array_map(fn ($r) => [$r[0], $r[5], $r[6], $r[7], $r[3] === 'main' && $r[2] === 'g'], self::NGUYEN_LIEU),
                 ...array_map(fn ($r) => [$r[0], $r[3], $r[4], $r[5], false], self::NGUYEN_LIEU_NEN)];

        foreach ($rows as [$code, $cost, $days, $qty, $isSeafood]) {
            $this->stock->receive([
                'item_id' => $items[$code]->id,
                'supplier_id' => $isSeafood ? $haiSan : $kho,
                'quantity' => $qty,
                'unit_cost' => $cost,
                'received_at' => now()->subDay(),
                'expiry_at' => now()->addDays($days),
                'supplier_lot_code' => 'DK-'.now()->format('Ymd'),
            ], null);
        }

        // Lô cá hồi cũ sắp hết hạn (ngày mai) → FEFO sẽ lấy lô này trước + hiện cảnh báo "sắp hết hạn"
        $old = $this->stock->receive([
            'item_id' => $items['CA-HOI']->id, 'supplier_id' => $haiSan, 'quantity' => 1500, 'unit_cost' => 620,
            'received_at' => now()->subDays(2), 'expiry_at' => now()->addDay(), 'supplier_lot_code' => 'DK-CU',
        ], null);

        // 1 lần hủy hàng → có số liệu cho báo cáo hao hụt
        $this->stock->remove($old->id, MovementTypeEnum::WASTE, 300, 'Cá bị dập khi vận chuyển', null);

        $this->command?->info('Đã nhập '.(count($rows) + 1).' lô đầu kỳ (Ramune cố tình còn 4 chai → báo sắp hết).');
    }
}