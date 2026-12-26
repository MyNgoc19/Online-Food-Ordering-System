# SushiZen – Backend (Online Food Ordering System)

Backend của hệ thống đặt món trực tuyến SushiZen, xây dựng theo **kiến trúc hướng dịch vụ (SOA / microservices)**.
Mỗi nghiệp vụ là một service Laravel độc lập, có database riêng. Mọi request từ frontend đi qua **API Gateway**.

| Thành phần | Công nghệ |
|---|---|
| Service | Laravel 12 + Octane (Swoole), PHP 8.3 |
| Database | PostgreSQL 17 (mỗi service một database) |
| Cache | Redis |
| Reverse proxy | Nginx |
| Thanh toán | VNPAY Sandbox |
| Giao hàng | GHN (Giao Hàng Nhanh) – môi trường dev |
| Đóng gói | Docker Compose |

---

## 1. Kiến trúc

```
Frontend (React, :5173)
        │
        ▼
Nginx (:8080) ──► API Gateway ──► kiểm tra JWT (auth-service)
                       │
     ┌─────────┬───────┼─────────┬──────────┬───────────┐
     ▼         ▼       ▼         ▼          ▼           ▼
   auth   restaurant  order   payment   delivery   inventory
     │         │       │         │          │           │
  auth_db  restaurant_db order_db payment_db delivery_db inventory_db
                                  │          │
                               VNPAY        GHN
```

| Service | Chức năng | Database |
|---|---|---|
| `api-gateway` | Định tuyến `/api/{prefix}/...`, xác thực token, gắn `X-User-Id`, `X-User-Role` | – |
| `auth-service` | Đăng ký, đăng nhập JWT, hồ sơ, quản lý người dùng và vai trò | `auth_db` |
| `restaurant-service` | Thông tin nhà hàng, danh mục, món ăn, giá, lịch sử giá, ảnh | `restaurant_db` |
| `order-service` | Giỏ hàng, địa chỉ, mã giảm giá, đơn hàng, điều phối saga | `order_db` |
| `payment-service` | Thanh toán và hoàn tiền VNPAY | `payment_db` |
| `delivery-service` | Phí ship, tạo vận đơn GHN, nhận webhook GHN | `delivery_db` |
| `inventory-service` | Nguyên liệu, nhà cung cấp, công thức, lô hàng (FEFO), xuất/nhập/kiểm kho, cảnh báo | `inventory_db` |

**Bảng định tuyến của Gateway** (`api-gateway/config/gateway.php`):

| Prefix | Service |
|---|---|
| `/api/auth`, `/api/users`, `/api/roles` | auth-service |
| `/api/menu` | restaurant-service |
| `/api/orders`, `/api/cart`, `/api/addresses`, `/api/coupons` | order-service |
| `/api/payments` | payment-service |
| `/api/deliveries` | delivery-service |
| `/api/ingredients` | inventory-service |

---

## 2. Cấu trúc thư mục

```
sushikawaii-soa-be-2026/
├── api-gateway/              # Laravel – cổng API
├── services/
│   ├── auth-service/
│   ├── restaurant-service/
│   ├── order-service/
│   ├── payment-service/
│   ├── delivery-service/
│   └── inventory-service/
├── docker/
│   ├── nginx/                # cấu hình Nginx
│   ├── php/                  # Dockerfile PHP 8.3 + Swoole
│   └── postgres/init.sql     # tạo 6 database
├── docker-compose.yml
├── setup.ps1                 # cài đặt tự động (Windows)
└── setup.sh                  # cài đặt tự động (Linux / macOS / Git Bash)
```

---

## 3. Yêu cầu

- **Docker Desktop** (Windows cần bật WSL2), RAM trống khoảng 4 GB
- **Git**
- Các cổng còn trống: `8080`, `5433`, `6379`, `18001`, `18002`, `18005`

---

## 4. Cài đặt và chạy

### Bước 1 – Tải mã nguồn

```bash
git clone https://github.com/MyNgoc19/Online-Food-Ordering-System.git
cd Online-Food-Ordering-System/sushikawaii-soa-be-2026
```

Hoặc trên GitHub chọn **Code → Download ZIP**, giải nén rồi mở terminal tại thư mục `sushikawaii-soa-be-2026`.

### Bước 2 – Chạy script cài đặt

**Windows (PowerShell):**

```powershell
powershell -ExecutionPolicy Bypass -File .\setup.ps1
```

**Linux / macOS / Git Bash:**

```bash
bash setup.sh
```

Script sẽ tự động:

1. Kiểm tra Docker đang chạy.
2. Tạo file `.env` từ `.env.example` cho gateway và 6 service.
3. Sinh `APP_KEY`, `JWT_SECRET` và một `SERVICE_INTERNAL_TOKEN` dùng chung giữa các service.
4. Build và khởi động 10 container (`docker compose up -d --build`).
5. Đợi `composer install` hoàn tất trong từng container.
6. Chạy migrate cho 6 database và seed dữ liệu mẫu (tài khoản, thực đơn, nguyên liệu).
7. Khởi động lại Nginx và in ra địa chỉ truy cập.

Lần đầu mất khoảng **5–10 phút** (tải image và cài thư viện). Kiểm tra trạng thái:

```bash
docker compose ps
```

Tất cả container phải ở trạng thái `Up`.

### Bước 3 – Điền khóa VNPAY và GHN

Các khóa này **không được đưa lên GitHub** vì lý do bảo mật; nhóm sẽ gửi riêng.

| File | Khóa |
|---|---|
| `services/payment-service/.env` | `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET` |
| `services/delivery-service/.env` | `GHN_TOKEN`, `GHN_SHOP_ID`, `GHN_FROM_DISTRICT_ID`, `GHN_FROM_WARD_CODE` |

Sau khi điền, nạp lại cấu hình:

```bash
docker compose up -d --force-recreate payment-service delivery-service
```

> Thiếu các khóa này hệ thống vẫn chạy; chỉ phần thanh toán VNPAY và tạo vận đơn GHN sẽ báo lỗi.

### Bước 4 – Chạy frontend

Xem `../sushikawaii-soa-fe-2026/README.md`. Tóm tắt:

```bash
cd ../sushikawaii-soa-fe-2026
npm install
npm run dev
```

Mở trình duyệt tại **http://localhost:5173**.

---

## 5. Địa chỉ truy cập

| Thành phần | Địa chỉ |
|---|---|
| API Gateway (qua Nginx) | http://localhost:8080/api |
| auth-service (trực tiếp) | http://localhost:18001 |
| restaurant-service (trực tiếp) | http://localhost:18002 |
| delivery-service (trực tiếp) | http://localhost:18005 |
| PostgreSQL | `localhost:5433` – user `sushikawaii` / password `local_password` |
| Redis | `localhost:6379` |

---

## 6. Tài khoản dùng thử

Mật khẩu chung: **`123456`**

| Vai trò | Email |
|---|---|
| Khách hàng | `customer@gmail.com` |
| Quản lý | `manager@gmail.com` |
| Bếp | `kitchen@gmail.com` |
| Nhân viên kho | `inventory@gmail.com` |
| Shipper | `shipper@gmail.com` |
| Quản trị | `admin@gmail.com` |

**Thẻ test VNPAY Sandbox:**

| Trường | Giá trị |
|---|---|
| Ngân hàng | NCB |
| Số thẻ | `9704198526191432198` |
| Tên chủ thẻ | `NGUYEN VAN A` |
| Ngày phát hành | `07/15` |
| OTP | `123456` |

---

## 7. Gọi API bằng Postman

**Đăng nhập lấy token:**

```http
POST http://localhost:8080/api/auth/login
Content-Type: application/json

{ "email": "customer@gmail.com", "password": "123456" }
```

Lấy `access_token` trong kết quả, gắn vào các request sau:

```
Authorization: Bearer <access_token>
Accept: application/json
```

**Một số API tiêu biểu:**

| Method | Endpoint | Mô tả |
|---|---|---|
| GET | `/api/menu` | Xem thực đơn (không cần đăng nhập) |
| GET | `/api/cart` | Xem giỏ hàng |
| POST | `/api/cart/items` | Thêm món vào giỏ |
| POST | `/api/orders` | Đặt hàng |
| GET | `/api/orders/{id}` | Chi tiết đơn |
| POST | `/api/orders/{id}/cancel` | Hủy đơn (tự hoàn tiền nếu đã thanh toán) |
| POST | `/api/deliveries/fee` | Tính phí ship GHN |
| GET | `/api/ingredients/items` | Danh sách nguyên liệu và tồn kho |
| POST | `/api/ingredients/lots` | Nhập kho theo lô |
| GET | `/api/ingredients/movements` | Lịch sử xuất/nhập kho |
| GET | `/api/ingredients/alerts` | Cảnh báo sắp hết / sắp hết hạn |

**Các route không cần token:** `POST auth/register`, `POST auth/login`, `POST auth/refresh`, `GET menu*`, `GET payments/vnpay*`, `GET deliveries/provinces|districts|wards`, `POST deliveries/fee`, `POST deliveries/ghn/webhook`.

---

## 8. Giả lập GHN giao hàng thành công

Môi trường dev của GHN không tự chuyển trạng thái đơn, nên có thể gọi webhook thủ công. Thay `ORDER_CODE` bằng mã đơn hiển thị trên web (PowerShell):

```powershell
$code = "ORDER_CODE"
$oid = (docker compose exec -T postgres psql -U sushikawaii -d order_db -tAc "SELECT id FROM orders WHERE order_code='$code'").Trim()
$ghn = (docker compose exec -T postgres psql -U sushikawaii -d delivery_db -tAc "SELECT ghn_order_code FROM deliveries WHERE order_id='$oid'").Trim()
foreach ($s in "picking","delivering","delivered") {
  $body = @{ OrderCode = $ghn; Status = $s; Time = (Get-Date).ToString("o"); CODAmount = 0 } | ConvertTo-Json
  Invoke-RestMethod -Method Post -Uri "http://localhost:18005/api/deliveries/ghn/webhook" `
    -Headers @{ "X-Webhook-Token" = "sushikawaii-ghn-2026" } -ContentType "application/json" -Body $body
  Start-Sleep 2
}
```

Tải lại trang web, đơn chuyển sang **Đã giao hàng**.

---

## 9. Kiểm thử tự động

```bash
docker compose exec order-service php artisan test
docker compose exec inventory-service php artisan test
docker compose exec restaurant-service php artisan test
```

---

## 10. Kỹ thuật nổi bật

- **Database per service**: mỗi service chỉ đọc/ghi database của mình; liên lạc qua HTTP nội bộ có `SERVICE_INTERNAL_TOKEN`.
- **API Gateway**: một cửa vào duy nhất, xác thực JWT tập trung.
- **Saga (orchestration)**: `order-service` điều phối thanh toán → trừ kho → tạo vận đơn; bước sau lỗi thì bù trừ (hoàn tiền, hoàn kho).
- **Pessimistic locking** (`SELECT … FOR UPDATE`) + cập nhật có điều kiện: chống hai khách cùng mua suất cuối.
- **FEFO**: trừ kho theo lô hết hạn trước; lô đã hết hạn không được tính vào tồn kho khả dụng.
- **Idempotent webhook**: nhận lại cùng một sự kiện VNPAY/GHN không xử lý trùng.

---

## 11. Xử lý sự cố

| Hiện tượng | Cách khắc phục |
|---|---|
| `502 Bad Gateway` | Container còn đang cài thư viện, đợi 1 phút rồi chạy `docker compose restart nginx` |
| `Service ... đang không hoạt động` (503) | Xem log: `docker compose logs -f <tên-service>` rồi `docker compose restart <tên-service>` |
| `MissingAppKeyException` | Chạy lại `setup.ps1` / `setup.sh` (script chỉ điền khóa còn trống) |
| `database "..._db" does not exist` | `docker compose down -v` rồi chạy lại script cài đặt |
| VNPAY báo sai chữ ký | Kiểm tra `VNPAY_HASH_SECRET`, sau đó force-recreate `payment-service` |
| GHN báo lỗi địa chỉ cửa hàng | Kiểm tra `GHN_SHOP_ID`, `GHN_FROM_DISTRICT_ID`, `GHN_FROM_WARD_CODE` |
| Cổng bị chiếm | Tắt chương trình đang dùng cổng hoặc đổi cổng trong `docker-compose.yml` |

---

## 12. Dừng hệ thống

```bash
docker compose down        # dừng, giữ dữ liệu
docker compose down -v     # dừng và xóa toàn bộ dữ liệu database
```

---

## Nhóm thực hiện

| Họ tên | MSSV |
|---|---|
| Phan Thụy Mỹ Ngọc | 524H0113 |
| Hoàng Thái An | 524H0076 |
| Lê Ngọc Bảo Trân | 524H0036 |

Giảng viên hướng dẫn: **TS. Dương Hữu Phúc** – Môn Kiến trúc hướng dịch vụ.
