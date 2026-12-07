-- ============================================================
-- Database: mini_crm
-- Studi Kasus: Pengembangan Mini CRM (Customer Relationship Management)
-- Standar Struktur Data: users, contacts, leads, followups (Tanpa Redundansi)
-- ============================================================

CREATE DATABASE IF NOT EXISTS `mini_crm`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `mini_crm`;

-- ------------------------------------------------------------
-- 1. Tabel users (Akun pengguna aplikasi: Admin & Sales)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `user_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `full_name` VARCHAR(100) NOT NULL,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `email` VARCHAR(120) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('Admin', 'Sales') NOT NULL DEFAULT 'Sales',
  `phone` VARCHAR(25) DEFAULT NULL,
  `account_status` ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif',
  `last_login` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 2. Tabel contacts (Data master prospect & customer - 1x simpan)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `contacts` (
  `contact_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `contact_code` VARCHAR(30) NOT NULL UNIQUE,
  `contact_type` ENUM('Individual', 'Company') NOT NULL DEFAULT 'Company',
  `company_name` VARCHAR(150) DEFAULT NULL,
  `contact_person` VARCHAR(100) NOT NULL,
  `job_title` VARCHAR(100) DEFAULT NULL,
  `email` VARCHAR(120) DEFAULT NULL,
  `phone` VARCHAR(25) NOT NULL,
  `whatsapp` VARCHAR(25) DEFAULT NULL,
  `address` TEXT DEFAULT NULL,
  `city` VARCHAR(80) DEFAULT NULL,
  `province` VARCHAR(80) DEFAULT NULL,
  `postal_code` VARCHAR(20) DEFAULT NULL,
  `country` VARCHAR(80) DEFAULT 'Indonesia',
  `website` VARCHAR(150) DEFAULT NULL,
  `industry` VARCHAR(100) DEFAULT NULL,
  `source` VARCHAR(80) DEFAULT NULL,
  `lifecycle_status` ENUM('Prospect', 'Customer') NOT NULL DEFAULT 'Prospect',
  `assigned_sales_id` INT UNSIGNED DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_contacts_sales` FOREIGN KEY (`assigned_sales_id`) REFERENCES `users`(`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 3. Tabel leads (Peluang penjualan / sales opportunity)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `leads` (
  `lead_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `lead_code` VARCHAR(30) NOT NULL UNIQUE,
  `contact_id` INT UNSIGNED NOT NULL,
  `lead_title` VARCHAR(150) NOT NULL,
  `product_or_service` VARCHAR(150) NOT NULL,
  `requirement` TEXT DEFAULT NULL,
  `lead_source` VARCHAR(80) DEFAULT NULL,
  `estimated_value` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `priority` ENUM('Low', 'Medium', 'High') NOT NULL DEFAULT 'Medium',
  `pipeline_status` ENUM('New', 'Contacted', 'Qualified', 'Won', 'Lost') NOT NULL DEFAULT 'New',
  `assigned_sales_id` INT UNSIGNED DEFAULT NULL,
  `expected_close_date` DATE DEFAULT NULL,
  `lost_reason` TEXT DEFAULT NULL,
  `closed_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_leads_contact` FOREIGN KEY (`contact_id`) REFERENCES `contacts`(`contact_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_leads_sales` FOREIGN KEY (`assigned_sales_id`) REFERENCES `users`(`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 4. Tabel followups (Riwayat aktivitas tindak lanjut)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `followups` (
  `followup_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `lead_id` INT UNSIGNED NOT NULL,
  `activity_datetime` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `channel` ENUM('Phone', 'WhatsApp', 'Email', 'Meeting') NOT NULL DEFAULT 'WhatsApp',
  `activity_summary` TEXT NOT NULL,
  `followup_result` TEXT DEFAULT NULL,
  `next_action` VARCHAR(200) DEFAULT NULL,
  `next_followup_at` DATETIME DEFAULT NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_followups_lead` FOREIGN KEY (`lead_id`) REFERENCES `leads`(`lead_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_followups_user` FOREIGN KEY (`created_by`) REFERENCES `users`(`user_id`) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Seed Data Awal (Jalankan setup.php untuk hash password123)
-- ------------------------------------------------------------
INSERT INTO `users` (`user_id`, `full_name`, `username`, `email`, `password_hash`, `role`, `phone`, `account_status`) VALUES
(1, 'Budi Santoso', 'admin', 'admin@minicrm.id', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Admin', '0811-2233-4401', 'aktif'),
(2, 'Andi Pratama', 'sales1', 'andi.sales@minicrm.id', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Sales', '0812-3456-7801', 'aktif'),
(3, 'Dewi Lestari', 'sales2', 'dewi.sales@minicrm.id', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Sales', '0812-3456-7802', 'aktif')
ON DUPLICATE KEY UPDATE username = VALUES(username);

INSERT INTO `contacts` (
  `contact_id`, `contact_code`, `contact_type`, `company_name`, `contact_person`, `job_title`,
  `email`, `phone`, `whatsapp`, `address`, `city`, `province`, `postal_code`, `country`,
  `website`, `industry`, `source`, `lifecycle_status`, `assigned_sales_id`, `notes`
) VALUES
(1, 'CNT-001', 'Company', 'PT Maju Bersama', 'Hendra Gunawan', 'Procurement Manager', 'hendra@majubersama.co.id', '0812-1111-2201', '6281211112201', 'Jl. Pemuda No. 45', 'Semarang', 'Jawa Tengah', '50132', 'Indonesia', 'https://majubersama.co.id', 'Manufaktur', 'Referral', 'Customer', 2, 'Klien prioritas dengan kebutuhan rutin tahunan.'),
(2, 'CNT-002', 'Company', 'CV Sukses Abadi', 'Sri Wahyuni', 'Operations Director', 'sri@suksesabadi.id', '0813-2222-3302', '6281322223302', 'Jl. Kaligawe Raya No. 112', 'Semarang', 'Jawa Tengah', '50118', 'Indonesia', 'https://suksesabadi.id', 'Distribusi & Logistik', 'Website', 'Prospect', 2, 'Tertarik dengan paket langganan tahunan.'),
(3, 'CNT-003', 'Company', 'PT Nusantara Digital', 'Yohanes Tan', 'IT Manager', 'yohanes@nusantaradigital.id', '0811-4444-5504', '6281144445504', 'Jl. Slamet Riyadi No. 210', 'Surakarta', 'Jawa Tengah', '57141', 'Indonesia', 'https://nusantaradigital.id', 'Teknologi Informasi', 'LinkedIn', 'Customer', 3, 'Sudah tanda tangan kontrak implementasi fase 1.'),
(4, 'CNT-004', 'Company', 'Kafe & Resto Kopi Nusantara', 'Fajar Nugroho', 'Owner', 'fajar@kopinusantara.id', '0878-6666-7706', '6287866667706', 'Jl. Adi Sucipto No. 19', 'Surakarta', 'Jawa Tengah', '57143', 'Indonesia', NULL, 'Food & Beverage', 'Instagram Ads', 'Prospect', 3, 'Membutuhkan sistem POS & CRM cabang.'),
(5, 'CNT-005', 'Individual', NULL, 'Rudi Hartono', 'Konsultan Independen', 'rudi.hartono@gmail.com', '0856-3333-4403', '6285633334403', 'Jl. Pandanaran No. 88', 'Semarang', 'Jawa Tengah', '50241', 'Indonesia', NULL, 'Jasa Konsultasi', 'WhatsApp Inbound', 'Prospect', 2, 'Mencari paket starter untuk tim kecil.'),
(6, 'CNT-006', 'Company', 'PT Sinar Makmur Jaya', 'Darmanto', 'General Manager', 'darmanto@sinarmakmur.co.id', '0812-5555-6605', '6281255556605', 'Jl. Veteran No. 88', 'Surakarta', 'Jawa Tengah', '57154', 'Indonesia', 'https://sinarmakmur.co.id', 'Retail', 'Event / Pameran', 'Prospect', 3, 'Budget sedang dievaluasi untuk kuartal depan.')
ON DUPLICATE KEY UPDATE contact_code = VALUES(contact_code);

INSERT INTO `leads` (
  `lead_id`, `lead_code`, `contact_id`, `lead_title`, `product_or_service`, `requirement`,
  `lead_source`, `estimated_value`, `priority`, `pipeline_status`, `assigned_sales_id`,
  `expected_close_date`, `lost_reason`, `closed_at`
) VALUES
(1, 'LED-001', 1, 'Implementasi ERP & CRM Cabang', 'Paket Enterprise CRM', 'Integrasi database pelanggan 5 cabang dengan dashboard manajemen.', 'Referral', 75000000.00, 'High', 'Won', 2, '2026-12-02', NULL, '2026-12-01 16:30:00'),
(2, 'LED-002', 2, 'Upgrade Sistem Tracking Prospek', 'Paket Business CRM', 'Kebutuhan 15 lisensi sales dan laporan pipeline otomatis.', 'Website', 32000000.00, 'High', 'Qualified', 2, '2026-12-18', NULL, NULL),
(3, 'LED-003', 3, 'Lisensi CRM Tim Sales Regional', 'Paket Enterprise CRM', 'Migrasi data prospek lama dan pelatihan tim sales.', 'LinkedIn', 54000000.00, 'High', 'Won', 3, '2026-12-05', NULL, '2026-12-04 14:15:00'),
(4, 'LED-004', 4, 'Sistem Loyalitas & Follow-up Member', 'Paket Growth CRM', 'Integrasi follow-up WhatsApp untuk 3 outlet kafe.', 'Instagram Ads', 18500000.00, 'Medium', 'Contacted', 3, '2026-12-22', NULL, NULL),
(5, 'LED-005', 5, 'Langganan Mini CRM Tim Konsultan', 'Paket Starter CRM', 'Manajemen 200 kontak klien dan jadwal follow-up.', 'WhatsApp Inbound', 9000000.00, 'Low', 'New', 2, '2026-12-28', NULL, NULL),
(6, 'LED-006', 6, 'Digitalisasi Pipeline Penjualan Retail', 'Paket Business CRM', 'Pemantauan target sales dan konversi pelanggan B2B.', 'Event / Pameran', 28000000.00, 'Medium', 'Lost', 3, '2026-12-03', 'Klien menunda pengadaan karena penyesuaian anggaran Q4.', '2026-12-03 11:00:00')
ON DUPLICATE KEY UPDATE lead_code = VALUES(lead_code);

INSERT INTO `followups` (
  `followup_id`, `lead_id`, `activity_datetime`, `channel`, `activity_summary`,
  `followup_result`, `next_action`, `next_followup_at`, `created_by`
) VALUES
(1, 1, '2026-12-01 10:00:00', 'Meeting', 'Presentasi final penawaran dan penandatanganan kontrak kerja sama.', 'Deal disetujui (Won), kontak resmi menjadi Customer.', 'Kick-off onboarding tim', '2026-12-08 10:00:00', 2),
(2, 2, '2026-12-05 14:00:00', 'Meeting', 'Demo fitur Sales Pipeline dan laporan konversi kepada Ibu Sri Wahyuni.', 'Klien cocok dengan alur sistem, meminta revisi penawaran harga 15 user.', 'Kirim proposal harga final', '2026-12-08 14:00:00', 2),
(3, 4, '2026-12-06 11:30:00', 'WhatsApp', 'Menghubungi Pak Fajar untuk menggali kebutuhan fitur follow-up pelanggan.', 'Respons positif, dijadwalkan meeting demo produk minggu depan.', 'Demo online via Zoom/Meeting', '2026-12-09 10:30:00', 3),
(4, 5, '2026-12-06 16:00:00', 'Phone', 'Perkenalan awal dan konfirmasi kebutuhan paket Starter.', 'Belum sempat berdiskusi panjang, minta dikirimkan brosur via email.', 'Kirim brosur & rincian paket via Email', '2026-12-10 09:00:00', 2),
(5, 6, '2026-12-03 10:30:00', 'Email', 'Follow-up keputusan proposal pengadaan sistem CRM.', 'Klien menginformasikan pengadaan ditunda hingga tahun depan (Lost).', 'Arsipkan sebagai riwayat & hubungi lagi Q1', NULL, 3)
ON DUPLICATE KEY UPDATE activity_summary = VALUES(activity_summary);
