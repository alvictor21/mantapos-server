# MantaPOS — Backend API

REST API MantaPOS berbasis **Laravel 12**. Backend ini melayani tiga peran autentikasi:

- **Supreme Admin** — tenant, subscription, billing, dan monitoring.
- **Supervisor** — cabang, akun kasir, billing, dan pengaturan bisnis.
- **Kasir** — produk, transaksi POS, dan riwayat orders.

Autentikasi menggunakan **JWT HS256** yang disimpan sebagai **HttpOnly cookie**.

## Tech Stack

- PHP 8.2+
- Laravel 12
- MySQL 8 (default project) atau SQLite
- Eloquent ORM
- Laravel Pint

## Prasyarat

- PHP 8.2 atau lebih baru
- Composer
- MySQL 8 / MariaDB (disarankan) atau SQLite
- Ekstensi PHP umum Laravel: `pdo`, `mbstring`, `openssl`, `fileinfo`, `gd`/`imagick` untuk upload gambar

## Instalasi

```bash
cd backend
composer install
```

Salin environment example:

```bash
# Windows
copy .env.example .env

# macOS / Linux
cp .env.example .env
```

Generate application key:

```bash
php artisan key:generate
```

## Konfigurasi Database

### MySQL (sesuai environment project)

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=mantapos_db
DB_USERNAME=root
DB_PASSWORD=
```

Buat database terlebih dahulu:

```sql
CREATE DATABASE mantapos_db;
```

### SQLite (alternatif)

```env
DB_CONNECTION=sqlite
```

Pastikan file `database/database.sqlite` tersedia.

## Migrasi, Seeder, dan Storage

```bash
php artisan migrate
php artisan db:seed
php artisan storage:link
```

- `migrate` membuat seluruh tabel, termasuk `products`, `orders`, dan `order_items`.
- `db:seed` membuat akun Supreme Admin bawaan.
- `storage:link` diperlukan agar gambar produk di `storage/app/public/products` bisa diakses lewat URL publik.

## Menjalankan Server

```bash
php artisan serve
```

API tersedia di:

```text
http://localhost:8000/api
```

Health check Laravel:

```text
http://localhost:8000/up
```

## Akun Seeder

Seeder `SupremeUserSeeder` membuat akun development berikut:

| Nama | Email | Password |
| --- | --- | --- |
| Super Owner MantaPOS | `owner@mantapos.id` | `mantap123` |
| Adnan Supreme Ops | `adnan.supreme@mantapos.id` | `mantap123` |

> Ganti password akun seeder sebelum dipakai di production.

## Struktur Folder Penting

```text
app/
├─ Http/
│  ├─ Controllers/
│  │  ├─ Auth/             # Login & profil 3 role
│  │  ├─ Cashier/          # ProductsController, PosController
│  │  ├─ Supervisor/
│  │  └─ Supreme/
│  └─ Middleware/          # Middleware JWT per role
├─ Models/                 # User, Tenant, Product, Order, OrderItem, dll.
└─ Services/JwtService.php # Encode/decode JWT HS256

config/                    # Konfigurasi Laravel, termasuk CORS
database/
├─ migrations/             # Skema tabel
└─ seeders/                # SupremeUserSeeder, DatabaseSeeder

routes/api.php             # Seluruh endpoint API
storage/app/public/        # File upload (gambar produk)
```

## Autentikasi & Role

| Role | Middleware | Login | Cookie |
| --- | --- | --- | --- |
| Supreme Admin | `supreme.auth` | `POST /api/login/supreme` | `supreme_token` |
| Supervisor | `supervisor.auth` | `POST /api/login/supervisor` | `supervisor_token` |
| Kasir | `cashier.auth` | `POST /api/login/cashier` | `cashier_token` |

Setiap role juga memiliki endpoint:

- `GET /api/{role}/me`
- `POST /api/{role}/logout`

## Ringkasan Endpoint API

### Login & Register

| Method | Endpoint |
| --- | --- |
| `POST` | `/api/login/supreme` |
| `POST` | `/api/login/supervisor` |
| `POST` | `/api/login/cashier` |
| `POST` | `/api/register/supervisor` |

### Supervisor

| Method | Endpoint |
| --- | --- |
| `GET` | `/api/supervisor/me` |
| `POST` | `/api/supervisor/logout` |
| `GET` | `/api/supervisor/dashboard` |
| `PATCH` | `/api/supervisor/settings` |
| `GET` | `/api/supervisor/billing` |
| `POST` | `/api/supervisor/billing/upgrade` |
| `GET` | `/api/supervisor/cashiers` |
| `POST` | `/api/supervisor/cashiers` |
| `PATCH` | `/api/supervisor/cashiers/{cashier}` |
| `DELETE` | `/api/supervisor/cashiers/{cashier}` |
| `GET` | `/api/supervisor/outlets` |

### Kasir

| Method | Endpoint | Deskripsi |
| --- | --- | --- |
| `GET` | `/api/cashier/me` | Profil kasir & outlet |
| `POST` | `/api/cashier/logout` | Logout |
| `GET` | `/api/cashier/products` | Daftar produk outlet |
| `POST` | `/api/cashier/products` | Tambah produk + upload gambar |
| `GET` | `/api/cashier/customers` | Daftar pelanggan outlet (mendukung `search` & `limit`) |
| `POST` | `/api/cashier/customers` | Tambah pelanggan |
| `PATCH` | `/api/cashier/customers/{customer}` | Edit pelanggan |
| `DELETE` | `/api/cashier/customers/{customer}` | Hapus pelanggan |
| `GET` | `/api/cashier/orders` | Riwayat orders outlet |
| `POST` | `/api/cashier/orders` | Simpan transaksi POS |

### Supreme Admin

| Method | Endpoint |
| --- | --- |
| `GET` | `/api/supreme/me` |
| `POST` | `/api/supreme/logout` |
| `GET` | `/api/supreme/dashboard/stats` |
| `GET` | `/api/supreme/tenants` |
| `GET` | `/api/supreme/tenants/{id}` |
| `PATCH` | `/api/supreme/tenants/{id}/status` |
| `GET` | `/api/supreme/subscriptions` |
| `GET` | `/api/supreme/invoices` |
| `POST` | `/api/supreme/subscriptions/{id}/renew` |

## Transaksi POS / Orders

### Request `POST /api/cashier/orders`

```json
{
  "customer_id": "CUST-0001",
  "customer_name": "Budi",
  "payment_method": "cash",
  "items": [
    {
      "product_id": "PRD-0001",
      "quantity": 2
    }
  ]
}
```

- `customer_id` opsional; jika diisi harus pelanggan milik outlet kasir yang login.
- `customer_name` opsional. Bila `customer_id` dikirim, nama diambil dari data pelanggan.
- Setiap transaksi dengan `customer_id` menambah `visits` pelanggan.
- `payment_method` wajib: `cash`, `qris`, atau `transfer`.
- Harga, subtotal, PPN 12%, dan total dihitung ulang oleh backend.
- Stok dan kepemilikan produk divalidasi terhadap outlet kasir yang login.
- Order dan order items disimpan dalam satu database transaction.

### Format Order ID

```text
ORD-{outlet_id}-{Ymd}-{His}
```

Contoh:

```text
ORD-OUT-OA9B-20261204-153045
```

Jika terjadi bentrok pada detik yang sama, backend menambahkan nomor urut.

### Contoh Response

```json
{
  "success": true,
  "message": "Pesanan berhasil disimpan.",
  "data": {
    "id": 1,
    "order_id": "ORD-OUT-OA9B-20261204-153045",
    "order_time": "2026-12-04T15:30:45+00:00",
    "customer_name": "Budi",
    "payment_method": "cash",
    "total_amount": 24640,
    "status": "success",
    "items_count": 1,
    "subtotal": 22000,
    "tax_amount": 2640
  }
}
```

## CORS

Konfigurasi CORS berada di `config/cors.php`. Origin frontend yang diizinkan saat development:

- `http://localhost:5173`
- `http://127.0.0.1:5173`
- `http://localhost:3000`

`supports_credentials` harus `true` karena autentikasi memakai cookie.

## Testing & Code Style

```bash
php artisan test
vendor/bin/pint
```

Untuk mengecek style tanpa mengubah file:

```bash
vendor/bin/pint --test
```

## Troubleshooting

- **401 Unauthenticated** — pastikan cookie JWT terkirim; cek `withCredentials` di frontend dan konfigurasi CORS.
- **Gambar produk 404** — jalankan `php artisan storage:link`.
- **Database connection error** — cek kredensial `DB_*` di `.env`, lalu `php artisan config:clear`.
- **CORS error** — pastikan origin frontend terdaftar di `config/cors.php`.
- **Perubahan `.env` tidak terbaca** — jalankan `php artisan config:clear`.
