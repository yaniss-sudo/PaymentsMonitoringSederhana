# AXEN Pay — Payment Gateway Simulator & OCR Proof Verifier

Aplikasi Laravel **independen** (berjalan privat di `127.0.0.1:8090`) yang mensimulasikan layanan *Payment Gateway* otomatis untuk ekosistem **WIDS Shop (`:8080`)** dan **OVERSEE (`:8000`)**.  
Aplikasi ini mengelola pembuatan transaksi tagihan, memverifikasi gambar bukti transfer/QRIS menggunakan **Tesseract OCR** (memeriksa keunikan hash SHA-256, kata kunci transaksi berhasil, kecocokan nominal, dan akun kasir resmi), lalu mengirimkan *webhook* pelunasan bertanda tangan **HMAC-SHA256** ke toko.

> **Prasyarat Ekosistem Terkait:** Sebelum menggunakan layanan ini dalam alur penuh, pastikan dua proyek berikut telah diinstal dan dikonfigurasi:
> 1. **OVERSEE (Pusat WIDS, Voucher Terkunci Node & Buku Besar Master):** https://github.com/yaniss-sudo/monitoringsederhana
> 2. **WIDS Shop (Etalase Pelanggan, Mitra Kasir & Stok Voucher):** https://github.com/yaniss-sudo/monitoringsederhanaLink

```text
  [ WIDS Shop :8080 ]  ──(1. POST /api/transactions, Bearer GATEWAY_API_KEY)──►  [ AXEN Pay :8090 ] (Privat)
           │                                                                      • Simpan tagihan (TRX-...)
           ├──(2. POST /api/transactions/{trxId}/submit-proof + file gambar)────► • Cek anti-duplikat SHA-256
           │                                                                      • Tesseract OCR (ind+eng)
           │                                                                      • Validasi nominal & akun kasir
           │                                                                      • Tandai SETTLED / REJECTED
           │                                                                             │
           └◄───────────────(3. POST /api/payment/webhook + HMAC Signature)──────────────┘
                    │
                    ├──► Potong 1 stok kuota mitra kasir node terkait (WIDS Shop :8080)
                    ├──► Terbitkan voucher terkunci node (OVERSEE :8000)
                    └──► Catat salinan nota ritel ke Buku Besar Master (OVERSEE :8000)
```

## Pembagian Peran Sistem

| Komponen | Tanggung Jawab |
|---|---|
| **AXEN Pay (`127.0.0.1:8090`)** | Pembuatan ID transaksi (`TRX-...`), penyimpanan bukti transfer, pemindaian OCR (`ProofOcrVerifier`), validasi akun kasir penerima, anti-duplikat hash, dan pengiriman *webhook* pelunasan |
| **WIDS Shop (`:8080`)** | Etalase pelanggan & cek stok per node, pengelolaan mitra kasir (`1 Kasir = 1 Node`) & kuota stok voucher, penerimaan unggahan bukti bayar, penerima *webhook* pelunasan, pemotongan stok kasir otomatis, dan pemicu penerbitan voucher ke OVERSEE |
| **OVERSEE (`:8000`)** | Pusat kendali WIDS, pembuatan akun Admin Pengelola WIDS Shop, sumber kebenaran kode voucher terkunci node (`node_id`), buku besar seluruh nota transaksi (grosir & ritel), serta kebijakan akses jaringan pada router ESP32 |

---

## 1. Fitur Utama

- **API Pembuatan Tagihan (`POST /api/transactions`):** Menerima data pesanan (`order_code`, `amount`, `customer_name`, `package_name`, `callback_url`) dari WIDS Shop dan menerbitkan nomor transaksi unik berawalan `TRX-`.
- **Verifikasi Bukti Pembayaran Berbasis OCR (`ProofOcrVerifier`):** Memindai foto/screenshot struk menggunakan **Tesseract OCR** lokal (bahasa Indonesia & Inggris) dengan 4 lapis validasi:
  1. **Anti-Duplikat (`SHA-256`):** Menolak file gambar yang sudah pernah digunakan pada transaksi lain.
  2. **Deteksi Struk Sah:** Memastikan terbaca minimal 2 indikator transaksi pembayaran (`berhasil`, `sukses`, `lunas`, `selesai`, `qris`, `transfer`, `pembayaran`, `nominal`, dll.).
  3. **Kecocokan Nominal:** Memastikan angka nominal pada struk sama persis dengan nilai tagihan pesanan (mendukung format `2.000`, `2,000`, maupun `2000`).
  4. **Validasi Akun Kasir Resmi (`GATEWAY_RECIPIENT_ACCOUNTS`):** Memastikan nama merchant, nama penerima, atau nomor rekening/e-wallet tujuan pada struk cocok dengan daftar akun kasir resmi.
- **Webhook Bertanda Tangan Kriptografi (HMAC-SHA256):** Setelah transaksi berstatus `SETTLED`, gateway menghitung *signature* `hash_hmac('sha256', "{trx_id}|{order_code}|{amount}|SETTLED", GATEWAY_WEBHOOK_SECRET)` dan mengirimkannya ke `callback_url` WIDS Shop, yang kemudian otomatis memotong stok kuota kasir node terkait dan menerbitkan voucher di OVERSEE.
- **Dasbor Audit & Simulator Web (`/` dan `/pay/{trxId}`):** Menampilkan riwayat transaksi gateway beserta status (`PENDING`, `SETTLED`, `REJECTED`), catatan hasil pemeriksaan OCR, dan tombol simulasi pelunasan manual bila diperlukan.

---

## 2. Kebutuhan

- **PHP ^8.3** dan **Composer**
- Ekstensi **`pdo_sqlite`**, **`fileinfo`**, dan **`curl`**
- **Tesseract OCR** beserta paket bahasa Indonesia dan Inggris terpasang di sistem operasi:
  - Arch / EndeavourOS:
    ```bash
    sudo pacman -S tesseract tesseract-data-ind tesseract-data-eng
    ```
  - Ubuntu / Debian:
    ```bash
    sudo apt install tesseract-ocr tesseract-ocr-ind tesseract-ocr-eng
    ```
- **Database:** SQLite (bawaan, terpisah dari database OVERSEE maupun WIDS Shop)

---

## 3. Struktur Proyek

```text
app/
  Http/Controllers/
    GatewayController.php     API transaksi, penerimaan bukti OCR, simulator web, & pengirim webhook
  Models/
    GatewayTransaction.php    Model transaksi gateway (trx_id, status, proof_path, proof_hash, notes, dll.)
  Services/
    ProofOcrVerifier.php      Mesin pembaca teks Tesseract OCR & validasi nominal + akun kasir
database/migrations/
  ..._create_gateway_transactions_table.php
  ..._add_proof_fields_to_gateway_transactions_table.php
resources/views/
  gateway-index.blade.php     Dasbor riwayat transaksi payment gateway
  simulator.blade.php         Halaman simulasi pembayaran per transaksi
routes/
  api.php                     Endpoint API privat (/api/transactions, /submit-proof, /confirm)
  web.php                     Dasbor audit gateway & simulator web
```

---

## 4. Instalasi

```bash
# 1. Masuk ke direktori proyek Payment Gateway
cd Payment-simulator

# 2. Pasang dependensi PHP
composer install

# 3. Siapkan file .env
cp .env.example .env
php artisan key:generate

# 4. Siapkan database SQLite, jalankan migrasi, dan aktifkan storage link
touch database/database.sqlite
php artisan migrate
php artisan storage:link

# 5. Bersihkan cache konfigurasi
php artisan config:clear

# 6. Jalankan server secara privat di localhost port 8090
php artisan serve --host=127.0.0.1 --port=8090
```

> **Isolasi Jaringan:** Server ini cukup dijalankan pada `127.0.0.1:8090` (tidak perlu diekspos ke internet/Cloudflare Tunnel) karena seluruh interaksi dilakukan secara *backend-to-backend* oleh WIDS Shop (`:8080`).

---

## 5. Konfigurasi `.env`

Setelah mengubah `.env`, jalankan `php artisan config:clear`.

| Variabel | Keterangan |
|---|---|
| `APP_NAME` | Nama layanan gateway, mis. `"AXEN Pay"` |
| `APP_URL` | `http://127.0.0.1:8090` |
| `APP_TIMEZONE` | Setel ke `Asia/Jakarta` agar stempel waktu selaras dengan WIDS Shop dan OVERSEE |
| `DB_CONNECTION` | `sqlite` |
| `GATEWAY_API_KEY` | Token autentikasi Bearer dari WIDS Shop, **wajib sama persis** dengan `GATEWAY_API_KEY` di `.env` WIDS Shop |
| `GATEWAY_WEBHOOK_SECRET` | Kunci rahasia penandatanganan HMAC-SHA256, **wajib sama persis** dengan `GATEWAY_WEBHOOK_SECRET` di `.env` WIDS Shop |
| `GATEWAY_RECIPIENT_ACCOUNTS` | Daftar nama merchant, nama pemegang rekening, dan nomor rekening/e-wallet kasir resmi yang sah (dipisahkan tanda koma), contoh: `"AXEN,AXEN WIFI,AXEN HOTSPOT,456789012345678,081234567890"` |

---

## 6. Referensi Rute & API

### API Privat (Header `Authorization: Bearer <GATEWAY_API_KEY>`)

| Metode | Endpoint | Fungsi |
|---|---|---|
| `POST` | `/api/transactions` | Mendaftarkan tagihan baru dari WIDS Shop (`order_code`, `amount`, `callback_url`, `customer_name`, `package_name`) |
| `POST` | `/api/transactions/{trxId}/submit-proof` | Menerima unggahan gambar bukti bayar (`proof`), memvalidasi hash SHA-256 + Tesseract OCR + akun kasir, lalu mengirim *webhook* ke `callback_url` jika valid |
| `POST` | `/api/transactions/{trxId}/confirm` | Konfirmasi pelunasan langsung via API (tanpa OCR, untuk pengujian internal) |

### Web Dasbor & Simulator (`http://127.0.0.1:8090`)

| Metode | URL | Fungsi |
|---|---|---|
| `GET` | `/` | Daftar seluruh transaksi gateway beserta status, waktu bayar, dan catatan hasil OCR |
| `GET` | `/pay/{trxId}` | Halaman detail transaksi dan simulator pembayaran manual |
| `POST` | `/pay/{trxId}/confirm` | Simulasi konfirmasi pembayaran dari antarmuka web gateway |

---

## 7. Format Payload Webhook ke WIDS Shop

Saat transaksi dinyatakan valid (`SETTLED`), AXEN Pay mengirimkan permintaan `POST` JSON ke `callback_url` milik WIDS Shop (`http://127.0.0.1:8080/api/payment/webhook`):

```json
{
  "trx_id": "TRX-ABCD1234EF",
  "order_code": "JY0R6VV2RYTX",
  "amount": 2000,
  "status": "SETTLED",
  "signature": "<hmac_sha256_dari_trx_id|order_code|amount|SETTLED>"
}
```

---

## 8. Troubleshooting

| Gejala | Penyebab & Solusi |
|---|---|
| `Mesin OCR gagal membaca gambar bukti pembayaran` | Paket `tesseract` belum terinstal atau tidak berada di `PATH`. Jalankan `tesseract --version` untuk memastikan instalasi. |
| `Penerima pada bukti transfer tidak cocok dengan akun kasir resmi` | Nama merchant atau nomor rekening yang tercetak pada struk belum terdaftar di `GATEWAY_RECIPIENT_ACCOUNTS` pada `.env`. Tambahkan nilainya lalu jalankan `php artisan config:clear`. |
| `Nominal Rp X tidak ditemukan pada bukti pembayaran` | Angka nominal pada gambar struk buram atau berbeda dari harga paket yang dipesan. |
| `Bukti pembayaran ini sudah pernah digunakan pada transaksi lain` | File gambar yang sama persis (`proof_hash` SHA-256 identik) sudah pernah dipakai sebelumnya. Gunakan bukti transfer baru. |
| `Unauthorized Gateway Key` (HTTP `401`) | Nilai `GATEWAY_API_KEY` di `.env` AXEN Pay dan WIDS Shop tidak sama. |
| `Status lunas tersimpan, tetapi Webhook ke Toko gagal` | Server WIDS Shop (`:8080`) belum aktif atau `GATEWAY_WEBHOOK_SECRET` di kedua aplikasi tidak cocok. |
| `attempt to write a readonly database` | Beri izin tulis pada folder database dan storage: `chmod -R ug+rw database storage bootstrap/cache`. |

---

## 9. Keamanan & Batasan

- **Keamanan:**
  - Seluruh endpoint API dilindungi Bearer token (`GATEWAY_API_KEY`).
  - *Webhook* dilindungi tanda tangan kriptografi **HMAC-SHA256** sehingga hanya permintaan sah dari AXEN Pay yang dapat melunaskan pesanan di WIDS Shop.
  - Pemeriksaan sidik jari file **SHA-256** mencegah serangan pemakaian ulang (*replay*) bukti transfer yang sama pada pesanan berbeda.
  - Pemeriksaan penerima (`GATEWAY_RECIPIENT_ACCOUNTS`) mencegah lolosnya bukti transfer yang ditujukan ke rekening pihak lain.
- **Batasan:**
  - Proyek ini merupakan simulator *payment gateway* untuk keperluan pengembangan dan pengujian akademik; untuk transaksi finansial nyata, integrasikan dengan penyedia *payment gateway* berizin (seperti Midtrans atau Xendit) menggunakan struktur *webhook* yang serupa.
