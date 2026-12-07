# Mini CRM (Customer Relationship Management) — PHP Native & MySQL

Aplikasi web **Mini CRM** berbasis **PHP Native (PDO)** dan **MySQL** yang disesuaikan dengan standar proyek semester: manajemen pelanggan (Contacts), peluang penjualan (Leads), aktivitas tindak lanjut (Follow-up), Sales Pipeline, Dashboard, Laporan, serta autentikasi Multi-Role (**Admin & Sales**).

## Modul Utama & Hak Akses (2 Role)

| Role | Hak Akses & Fitur |
| :--- | :--- |
| **Admin** | Mengelola seluruh data master (`Contacts`, `Leads`, `Follow-ups`), mengelola akun pengguna (`Admin` & `Sales`, status `aktif`/`nonaktif`), memantau performa seluruh tim Sales pada Dashboard & Laporan, serta Export CSV. |
| **Sales** | Mengelola `Contacts` dan `Leads` yang ditugaskan kepadanya, mencatat aktivitas `Follow-up` (`Phone`, `WhatsApp`, `Email`, `Meeting`), memperbarui tahapan `Sales Pipeline`, serta melihat Dashboard & Laporan pribadi. |

## Struktur Data Standar (Tanpa Redundansi Data)

Database: `mini_crm` ([database/mini_crm.sql](database/mini_crm.sql))

1. **`users`** — Akun pengguna (`user_id`, `full_name`, `username`, `email`, `password_hash`, `role` [`Admin`/`Sales`], `phone`, `account_status` [`aktif`/`nonaktif`], `last_login`, `created_at`, `updated_at`).
2. **`contacts`** — Data master Prospect & Customer, disimpan satu kali tanpa duplikasi (`contact_id`, `contact_code`, `contact_type` [`Individual`/`Company`], `company_name`, `contact_person`, `job_title`, `email`, `phone`, `whatsapp`, `address`, `city`, `province`, `postal_code`, `country`, `website`, `industry`, `source`, `lifecycle_status` [`Prospect`/`Customer`], `assigned_sales_id`, `notes`, `created_at`, `updated_at`).
3. **`leads`** — Peluang penjualan yang berelasi ke `contacts` (`lead_id`, `lead_code`, `contact_id`, `lead_title`, `product_or_service`, `requirement`, `lead_source`, `estimated_value`, `priority` [`Low`/`Medium`/`High`], `pipeline_status` [`New`/`Contacted`/`Qualified`/`Won`/`Lost`], `assigned_sales_id`, `expected_close_date`, `lost_reason`, `closed_at`, `created_at`, `updated_at`).
4. **`followups`** — Riwayat aktivitas tindak lanjut per Lead (`followup_id`, `lead_id`, `activity_datetime`, `channel` [`Phone`/`WhatsApp`/`Email`/`Meeting`], `activity_summary`, `followup_result`, `next_action`, `next_followup_at`, `created_by`, `created_at`).

### Relasi & Logika Otomatis
- **1 Sales** menangani banyak **Contacts** & **Leads**.
- **1 Contact** dapat memiliki banyak **Leads** (tanpa duplikasi data kontak).
- **1 Lead** dapat memiliki banyak **Follow-ups**.
- **Konversi Otomatis**: Saat status Lead diubah menjadi **`Won`**, sistem otomatis mengisi `closed_at` dan mengubah `contacts.lifecycle_status` menjadi **`Customer`**.
- **Riwayat Lost**: Saat status Lead diubah menjadi **`Lost`**, sistem menyimpan `lost_reason` dan `closed_at` sebagai riwayat.
- **Auto Contacted**: Saat aktivitas follow-up pertama dicatat pada Lead berstatus `New`, status pipeline otomatis naik ke `Contacted`.

## Cara Menjalankan

1. Pastikan layanan MySQL aktif pada port `3306` dan sesuaikan kredensial di `config/database.php` jika diperlukan.
2. Jalankan auto-setup melalui browser:
   - `http://localhost/.../setup.php` (atau `http://mini-crm.test/setup.php` di Laravel Herd)
   - Atau import manual file `database/mini_crm.sql` di phpMyAdmin / TablePlus.
3. Login di `login.php` menggunakan akun demo:

| Role | Nama | Username | Password |
| :--- | :--- | :--- | :--- |
| Admin | Budi Santoso | `admin` | `password123` |
| Sales | Andi Pratama | `sales1` | `password123` |
| Sales | Dewi Lestari | `sales2` | `password123` |
