<?php
/**
 * Konfigurasi Aplikasi & Helper Umum
 * Mini CRM - Customer Relationship Management
 */

date_default_timezone_set('Asia/Jakarta');

define('APP_NAME', 'Mini CRM');
define('COMPANY_NAME', 'Mini CRM System');
define('APP_VERSION', '2.0.0');

/**
 * Daftar tahapan Sales Pipeline standar
 */
define('PIPELINE_STAGES', ['New', 'Contacted', 'Qualified', 'Won', 'Lost']);

/**
 * Daftar channel Follow-up standar
 */
define('FOLLOWUP_CHANNELS', ['Phone', 'WhatsApp', 'Email', 'Meeting']);

/**
 * Escape output HTML untuk mencegah XSS
 */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Format angka ke Rupiah
 */
function rupiah(float|int|string $amount): string
{
    return 'Rp ' . number_format((float)$amount, 0, ',', '.');
}

/**
 * Bangun URL WhatsApp wa.me dengan normalisasi awalan 62
 */
function wa_url(?string $number): ?string
{
    $digits = preg_replace('/\D+/', '', (string)$number);
    if ($digits === '') {
        return null;
    }
    if (str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    } elseif (!str_starts_with($digits, '62')) {
        $digits = '62' . $digits;
    }
    return 'https://wa.me/' . $digits;
}

/**
 * Format tanggal Indonesia sederhana
 */
function tgl_indo(?string $date, bool $withTime = false): string
{
    if (empty($date)) {
        return '-';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return e($date);
    }
    return $withTime ? date('d M Y, H:i', $ts) : date('d M Y', $ts);
}

/**
 * Label role
 */
function role_label(string $role): string
{
    return match ($role) {
        'Admin' => 'Admin',
        'Sales' => 'Sales',
        default => ucfirst($role),
    };
}

/**
 * Warna badge CSS berdasarkan status / priority / role / channel
 */
function status_badge_class(string $status): string
{
    return match ($status) {
        'Won', 'Customer', 'aktif', 'Admin'             => 'badge-success',
        'Contacted', 'Qualified', 'WhatsApp', 'Meeting' => 'badge-info',
        'New', 'Prospect', 'Medium', 'Sales', 'Phone'   => 'badge-warning',
        'Lost', 'High', 'nonaktif'                      => 'badge-danger',
        'Low', 'Email', 'Individual', 'Company'         => 'badge-secondary',
        default                                         => 'badge-secondary',
    };
}

/**
 * Redirect helper
 */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * Generate kode unik otomatis (CNT-001, LED-001, dll.)
 */
function generate_code(string $prefix, PDO $pdo, string $table, string $column): string
{
    $stmt = $pdo->query("SELECT COUNT(*) FROM `{$table}`");
    $count = (int)$stmt->fetchColumn() + 1;
    do {
        $code = sprintf('%s-%03d', $prefix, $count);
        $check = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = ?");
        $check->execute([$code]);
        $exists = (int)$check->fetchColumn() > 0;
        $count++;
    } while ($exists);

    return $code;
}

/**
 * Helper: Sinkronisasi status Lead (Won -> otomatis konversi Contact menjadi Customer)
 */
function sync_lead_conversion(PDO $pdo, int $leadId, int $contactId, string $newStatus, ?string $lostReason = null): void
{
    if ($newStatus === 'Won') {
        // Set closed_at jika belum terisi, kosongkan lost_reason
        $stmt = $pdo->prepare('UPDATE leads SET pipeline_status = ?, lost_reason = NULL, closed_at = COALESCE(closed_at, NOW()) WHERE lead_id = ?');
        $stmt->execute(['Won', $leadId]);

        // Otomatis konversi Contact lifecycle_status menjadi Customer
        $conv = $pdo->prepare("UPDATE contacts SET lifecycle_status = 'Customer' WHERE contact_id = ?");
        $conv->execute([$contactId]);
    } elseif ($newStatus === 'Lost') {
        $stmt = $pdo->prepare('UPDATE leads SET pipeline_status = ?, lost_reason = ?, closed_at = COALESCE(closed_at, NOW()) WHERE lead_id = ?');
        $stmt->execute(['Lost', $lostReason, $leadId]);
    } else {
        $stmt = $pdo->prepare('UPDATE leads SET pipeline_status = ?, lost_reason = NULL, closed_at = NULL WHERE lead_id = ?');
        $stmt->execute([$newStatus, $leadId]);
    }
}
