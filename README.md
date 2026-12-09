# KosAudit

Aplikasi web audit kondisi kamar kos dan pengembalian deposit yang transparan antara **Pemilik Kos (Owner)** dan **Penghuni (Tenant)**. Kondisi setiap barang dicatat dengan foto saat Check-in dan Check-out, dibandingkan otomatis, lalu setiap potongan deposit harus punya alasan dan bukti yang bisa diperiksa serta disanggah penghuni.

Proyek kelompok mata kuliah (UAS) — Pendidikan Teknik Informatika dan Komputer, FKIP Universitas Sebelas Maret.

## Fitur Utama

**Owner**
- Dashboard ringkasan kamar, penghuni, inspeksi, dan deposit yang perlu tindakan.
- Profil Saya (Owner & Penghuni): ubah nama, nomor HP, dan ganti password; sesi di perangkat lain otomatis keluar.
- Data Kamar (tambah, lihat, ubah, hapus/arsip) beserta daftar barang per kamar.
- Barang Inventaris (master barang yang diperiksa saat inspeksi).
- Penghuni: undangan aktivasi akun, ubah data, rekening pengembalian, arsip.
- Kontrak Sewa: buat, ubah, batalkan, kebijakan deposit yang disetujui penghuni.
- Inspeksi Check-in dan Check-out berfoto, BAST siap cetak, koreksi inspeksi beralasan.
- Komparasi kondisi Check-in vs Check-out per barang.
- Audit Deposit: keputusan per temuan (dipotong, keausan wajar, dibebaskan, verifikasi barang hilang), terbitkan rincian, tanggapi keberatan, catat transfer dengan bukti.
- Laporan deposit per periode (PDF dan CSV/Excel), notifikasi, riwayat aktivitas, pengaturan kebijakan.

**Penghuni** (tampilan mobile otomatis di HP)
- Beranda kontrak, persetujuan kebijakan deposit, kondisi kamar beserta foto.
- Rincian deposit: setujui atau ajukan keberatan per barang, diskusi per item.
- Konfirmasi dana diterima atau laporkan belum diterima, unduh laporan PDF dan BAST.

**Aturan penting**
- Batas waktu respons penghuni, pengingat otomatis, dan persetujuan otomatis (bisa diatur).
- Kamar yang punya riwayat kontrak tidak bisa dihapus; data inspeksi dan deposit bersifat jejak audit (versi lama tidak terhapus).
- Foto bukti disimpan privat dan hanya bisa dibuka pemilik kasus.

## Teknologi

Laravel 13 (PHP 8.3+), MySQL/MariaDB, Blade + Tailwind CSS v4 (Vite), Laravel Sanctum untuk API.

## Instalasi Lokal

```bash
composer install
cp .env.example .env
php artisan key:generate
# atur DB_DATABASE, DB_USERNAME, DB_PASSWORD di .env (MySQL)
php artisan migrate --seed
npm install
npm run build
php artisan serve
```

Buka `http://localhost:8000`. Untuk mencoba dari HP di jaringan Wi-Fi yang sama: `php artisan serve --host=0.0.0.0 --port=8000`, lalu buka `http://IP-LAPTOP:8000` di HP.

Setelah `git pull` versi baru: `composer install`, `php artisan migrate`, `php artisan optimize:clear`, `npm install`, `npm run build`.

Untuk demo publik, set `APP_DEBUG=false` di `.env` agar pesan error teknis tidak tampil (halaman error ramah tetap muncul).

## Akun Demo (dari seeder)

| Peran | Email | Password |
|---|---|---|
| Owner | owner@kosaudit.test | password |
| Penghuni | tenant@kosaudit.test | password |

## Pengujian

Tes memakai database MySQL terpisah `kosaudit_test` (bukan database development):

```bash
DB_CONNECTION=mysql DB_DATABASE=kosaudit_test php artisan test
```

## ERD

```mermaid
erDiagram
    users ||--o{ rentals : "owner_id / tenant_id"
    users ||--o{ tenant_invitations : "tenant_id"
    rooms ||--o{ rentals : "room_id"
    rooms ||--o{ room_master_item : ""
    master_items ||--o{ room_master_item : ""
    master_items ||--o{ inspection_items : "master_item_id"
    rentals ||--o{ inspections : "check_in / check_out"
    inspections ||--o{ inspection_items : ""
    inspection_items ||--o{ inspection_photos : ""
    inspections ||--o{ inspection_corrections : ""
    rentals ||--o| deposit_cases : ""
    deposit_cases ||--o{ deposit_findings : ""
    deposit_cases ||--o{ deposit_versions : "revisi"
    deposit_cases ||--o{ deposit_disputes : "keberatan"
    deposit_disputes ||--o{ deposit_dispute_photos : ""
    deposit_cases ||--o{ deposit_finding_comments : "diskusi"
    inspection_items ||--o{ deposit_findings : "checkin_item / checkout_item"
    users ||--o{ activity_logs : ""

    users {
        bigint id PK
        string name
        string email
        string phone
        string role "owner | tenant"
        string bank_name
        string bank_account_number
        timestamp activated_at
        timestamp deleted_at
    }
    rooms {
        bigint id PK
        string room_number
        string type
        int monthly_price
        string status "kosong | terisi | butuh_perbaikan"
        timestamp deleted_at
    }
    master_items {
        bigint id PK
        string name
        string description
        timestamp deleted_at
    }
    room_master_item {
        bigint room_id FK
        bigint master_item_id FK
        int quantity
    }
    rentals {
        bigint id PK
        string rental_code
        bigint owner_id FK
        bigint tenant_id FK
        bigint room_id FK
        date start_date
        date end_date
        bigint deposit_amount
        string status "scheduled | active | checkout_done | completed | cancelled"
        text policy_snapshot
        timestamp policy_accepted_at
    }
    inspections {
        bigint id PK
        bigint rental_id FK
        bigint inspected_by FK
        string type "check_in | check_out"
        string status "draft | completed"
    }
    inspection_items {
        bigint id PK
        bigint inspection_id FK
        bigint master_item_id FK
        string item_name_snapshot
        string condition "baik | lecet | rusak | tidak_ada"
    }
    deposit_cases {
        bigint id PK
        bigint rental_id FK
        bigint checkin_id FK
        bigint checkout_id FK
        string status
        int revision_no
        bigint deduction_total
        bigint refund_amount
        timestamp response_due_at
        string transfer_proof_path
        timestamp tenant_received_at
    }
    deposit_findings {
        bigint id PK
        bigint deposit_case_id FK
        string decision "pending | charged | wear | waived"
        bigint amount
        string reason
        string missing_verification
    }
```

Tabel pendukung: `deposit_versions` (salinan tiap revisi yang diterbitkan), `deposit_disputes` dan `deposit_dispute_photos` (keberatan penghuni), `deposit_finding_comments` (diskusi per item), `inspection_corrections` (koreksi inspeksi beralasan), `inspection_photos`, `tenant_invitations`, `notifications`, `activity_logs`, `app_settings`.
