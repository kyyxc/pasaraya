# Pasaraya

Pasaraya adalah marketplace multi-vendor berbasis Laravel 13, Inertia.js, React, dan PostgreSQL. Buyer berbelanja dari beberapa toko, seller mengelola katalog dan pesanan, sementara admin mengelola marketplace dan keuangan.

## Persiapan lokal

Persyaratan: PHP 8.3+, Composer, Node.js/npm, PostgreSQL, dan ekstensi `pdo_pgsql`. `.env.example` menggunakan SQLite untuk setup sederhana; konfigurasi PostgreSQL lokal pada `.env` untuk lingkungan aplikasi.

```bash
composer install
cp .env.example .env
php artisan key:generate
npm install
php artisan migrate --seed
php artisan storage:link
```

Jalankan aplikasi pada dua terminal:

```bash
php artisan serve
```

```bash
npm run dev
```

Jika `.env` sudah ada, jangan menimpanya dengan `.env.example`; pastikan `APP_KEY` dan koneksi database benar. Jalankan `php artisan optimize:clear` setelah mengubah konfigurasi environment yang pernah di-cache.

## Akun demo lokal

`php artisan migrate --seed` membuat akun berikut melalui seeder:

| Peran | Email | Password lokal |
| --- | --- | --- |
| Admin | `admin@pasaraya.local` | `password123` |
| Buyer | `buyer@pasaraya.local` | `password123` |
| Buyer | `buyer2@pasaraya.local` | `password123` |
| Buyer | `buyer3@pasaraya.local` | `password123` |
| Buyer | `buyer4@pasaraya.local` | `password123` |
| Seller | `seller@pasaraya.local` | `password123` |
| Seller | `seller.batik@pasaraya.local` | `password123` |
| Seller | `seller.kopi@pasaraya.local` | `password123` |
| Seller | `seller.pending@pasaraya.local` | `password123` |

Akun ini hanya untuk database lokal atau Sandbox yang aksesnya dibatasi. Ganti password sebelum membagikan aplikasi melalui tunnel atau jaringan publik. Jalankan ulang data demo dengan `php artisan db:seed`; seeder menggunakan data tetap dan tidak menghapus data yang sudah ada.

Seeder membuat 4 toko (3 aktif, 1 menunggu verifikasi), 6 kategori, 13 produk, 4 alamat buyer, favorit, dan skenario 8 pesanan dari pembayaran tertunda hingga selesai/dibatalkan. Data terkait mencakup pembayaran manual lokal, 4 pengiriman/pickup, ulasan pesanan selesai, chat, notifikasi, serta ledger wallet untuk pesanan yang dibayar. Status pembayaran `paid` pada data demo hanyalah fixture lokal untuk menampilkan alur dan saldo; seeder tidak membuat PaymentEvent, Snap token, maupun callback Midtrans dan bukan bukti transaksi sungguhan. Jangan jalankan seeder demo di production.

## Demo checkout dan pembayaran Midtrans Sandbox

Pembayaran demo dibuat lewat alur aplikasi dan diselesaikan di Sandbox Midtrans. Keranjang disimpan pada browser buyer, jadi langkah tambah produk perlu dilakukan setelah login di browser yang sama.

1. Pastikan migration sudah selesai dan produk demo tampil pada `/products`.
2. Login sebagai `buyer@pasaraya.local`, buka katalog, lalu tambahkan produk ke keranjang.
3. Buka keranjang dan checkout. Periksa alamat, nama penerima, dan nomor telepon; backend menghitung ulang harga, diskon, ongkir, dan komisi.
4. Buka `/orders`, pilih pesanan yang menunggu pembayaran, lalu mulai pembayaran Snap.
5. Selesaikan pembayaran menggunakan metode dan instruksi uji yang disediakan dashboard Midtrans Sandbox.
6. Tunggu notifikasi server Midtrans. Status order hanya berubah setelah backend memverifikasi signature notifikasi; redirect buyer saja tidak menandai pembayaran berhasil.
7. Login sebagai seller untuk memproses pesanan dan memperbarui informasi pengiriman. Buyer mengonfirmasi pesanan diterima agar saldo seller berpindah dari pending ke available.
8. Login admin untuk melihat riwayat pembayaran, ledger, dan komisi pada menu Pendapatan.

Untuk notifikasi dari Midtrans saat aplikasi berjalan lokal, sediakan URL HTTPS publik melalui tunnel, misalnya `ngrok http 8000`. Atur Payment Notification URL pada dashboard Midtrans ke:

```text
https://<domain-tunnel-anda>/midtrans/notification
```

Set `APP_URL` ke URL aplikasi yang digunakan browser buyer. URL notifikasi harus menunjuk ke aplikasi yang sama dan dapat diakses Midtrans.

## Environment Midtrans

Isi `.env` dengan credential **Sandbox**:

```env
MIDTRANS_SERVER_KEY=SB-Mid-server-...
MIDTRANS_CLIENT_KEY=SB-Mid-client-...
MIDTRANS_SIGNATURE_KEY=<Signature Secret Key dari konfigurasi Midtrans>
MIDTRANS_IS_PRODUCTION=false
```

`MIDTRANS_SERVER_KEY` hanya digunakan backend. `MIDTRANS_CLIENT_KEY` digunakan oleh Snap.js pada browser. `MIDTRANS_SIGNATURE_KEY` adalah Signature Secret Key untuk memvalidasi notifikasi; jangan menggantinya dengan Client Key. Jangan commit `.env` atau membagikan secret di tangkapan layar/log. Pastikan mode Sandbox tetap aktif selama demo.

## Wallet seller dan payout

Pendapatan seller dicatat melalui ledger. Pembayaran buyer masuk ke pending balance setelah notifikasi pembayaran valid. Saldo menjadi available setelah pesanan selesai. Verifikasi rekening saat ini merupakan pemeriksaan admin manual.

Mode payout simulasi aktif secara default di environment `local` dan `testing` (`PAYOUT_DEMO_ENABLED=true`). Admin dapat memproses pengajuan untuk menampilkan status selesai dan memperbarui ledger demo; sistem tidak mengirim uang sungguhan. Set `PAYOUT_DEMO_ENABLED=false` untuk menonaktifkannya. Payout simulasi diblokir di production. Untuk transfer nyata, konfigurasi provider disbursement sungguhan melalui `PAYOUT_PROVIDER_CLASS`; jangan menyebut payout simulasi sebagai transfer bank berhasil. Lihat [FINANCE_WALLET_PAYOUTS.md](FINANCE_WALLET_PAYOUTS.md) untuk rincian ledger, komisi, refund, dan batas provider.

## Pemeriksaan

```bash
php artisan route:list
php artisan test
npm run build
```

Feature test memakai database SQLite in-memory. Pastikan ekstensi `pdo_sqlite` tersedia sebelum menjalankan `php artisan test`; jangan arahkan test ke database PostgreSQL berisi data penting. Gambar katalog demo menggunakan file lokal di `public/images/producs`.

## Batas fitur untuk demo

- Pembayaran yang benar-benar diuji harus dibuat dan diselesaikan melalui Midtrans Sandbox; status `paid` pada fixture lokal bukan transaksi Midtrans.
- Payout pada local/testing hanya simulasi; transfer bank nyata belum terhubung ke provider.
- Pesan chat buyer–seller disimpan di database; pengiriman real-time/push tidak dikonfigurasi.
- Refund otomatis hanya berlaku untuk jenis transaksi Midtrans yang didukung; jenis lain perlu ditinjau dan diproses melalui dashboard/provider.
