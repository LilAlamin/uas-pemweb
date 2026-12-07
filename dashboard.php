<?php
$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';

$pdo = get_db();
$role = $user['role'];
$uid = $user['user_id'];

// Filter scope berdasarkan role (Sales = data sendiri, Admin = seluruh data)
if ($role === 'Sales') {
    $cStmt = $pdo->prepare(
        "SELECT
            COUNT(*) AS total_contacts,
            SUM(CASE WHEN lifecycle_status = 'Customer' THEN 1 ELSE 0 END) AS total_customers,
            SUM(CASE WHEN lifecycle_status = 'Prospect' THEN 1 ELSE 0 END) AS total_prospects
         FROM contacts WHERE assigned_sales_id = ?"
    );
    $cStmt->execute([$uid]);
    $contactStats = $cStmt->fetch();

    $lStmt = $pdo->prepare(
        "SELECT
            pipeline_status,
            COUNT(*) AS qty,
            COALESCE(SUM(estimated_value), 0) AS total_value
         FROM leads
         WHERE assigned_sales_id = ?
         GROUP BY pipeline_status"
    );
    $lStmt->execute([$uid]);
    $pipelineRows = $lStmt->fetchAll();

    $fuStmt = $pdo->prepare(
        "SELECT f.*, l.lead_code, l.lead_title, l.pipeline_status, c.company_name, c.contact_person
         FROM followups f
         JOIN leads l ON l.lead_id = f.lead_id
         JOIN contacts c ON c.contact_id = l.contact_id
         WHERE (f.created_by = ? OR l.assigned_sales_id = ?)
           AND f.next_followup_at IS NOT NULL
           AND l.pipeline_status NOT IN ('Won', 'Lost')
         ORDER BY f.next_followup_at ASC
         LIMIT 6"
    );
    $fuStmt->execute([$uid, $uid]);
    $upcomingFollowups = $fuStmt->fetchAll();

    $rlStmt = $pdo->prepare(
        'SELECT l.*, c.company_name, c.contact_person
         FROM leads l
         JOIN contacts c ON c.contact_id = l.contact_id
         WHERE l.assigned_sales_id = ?
         ORDER BY l.updated_at DESC LIMIT 6'
    );
    $rlStmt->execute([$uid]);
    $recentLeads = $rlStmt->fetchAll();
} else {
    $contactStats = $pdo->query(
        "SELECT
            COUNT(*) AS total_contacts,
            SUM(CASE WHEN lifecycle_status = 'Customer' THEN 1 ELSE 0 END) AS total_customers,
            SUM(CASE WHEN lifecycle_status = 'Prospect' THEN 1 ELSE 0 END) AS total_prospects
         FROM contacts"
    )->fetch();

    $pipelineRows = $pdo->query(
        "SELECT
            pipeline_status,
            COUNT(*) AS qty,
            COALESCE(SUM(estimated_value), 0) AS total_value
         FROM leads
         GROUP BY pipeline_status"
    )->fetchAll();

    $upcomingFollowups = $pdo->query(
        "SELECT f.*, l.lead_code, l.lead_title, l.pipeline_status, c.company_name, c.contact_person, u.full_name AS creator_name
         FROM followups f
         JOIN leads l ON l.lead_id = f.lead_id
         JOIN contacts c ON c.contact_id = l.contact_id
         JOIN users u ON u.user_id = f.created_by
         WHERE f.next_followup_at IS NOT NULL
           AND l.pipeline_status NOT IN ('Won', 'Lost')
         ORDER BY f.next_followup_at ASC
         LIMIT 6"
    )->fetchAll();

    $recentLeads = $pdo->query(
        'SELECT l.*, c.company_name, c.contact_person, u.full_name AS sales_name
         FROM leads l
         JOIN contacts c ON c.contact_id = l.contact_id
         LEFT JOIN users u ON u.user_id = l.assigned_sales_id
         ORDER BY l.updated_at DESC LIMIT 6'
    )->fetchAll();
}

// Susun data Sales Pipeline Funnel
$pipelineMap = [];
$maxStageQty = 1;
foreach (PIPELINE_STAGES as $st) {
    $pipelineMap[$st] = ['qty' => 0, 'total_value' => 0.0];
}
foreach ($pipelineRows as $pr) {
    $st = $pr['pipeline_status'];
    if (isset($pipelineMap[$st])) {
        $pipelineMap[$st]['qty'] = (int)$pr['qty'];
        $pipelineMap[$st]['total_value'] = (float)$pr['total_value'];
        if ((int)$pr['qty'] > $maxStageQty) {
            $maxStageQty = (int)$pr['qty'];
        }
    }
}

$totalContacts  = (int)($contactStats['total_contacts'] ?? 0);
$totalCustomers = (int)($contactStats['total_customers'] ?? 0);
$totalProspects = (int)($contactStats['total_prospects'] ?? 0);

$activeLeads = $pipelineMap['New']['qty'] + $pipelineMap['Contacted']['qty'] + $pipelineMap['Qualified']['qty'];
$activeValue = $pipelineMap['New']['total_value'] + $pipelineMap['Contacted']['total_value'] + $pipelineMap['Qualified']['total_value'];
$wonQty      = $pipelineMap['Won']['qty'];
$wonValue    = $pipelineMap['Won']['total_value'];
$lostQty     = $pipelineMap['Lost']['qty'];

// Performa Tim Sales (khusus Admin)
$salesPerformance = [];
if ($role === 'Admin') {
    $salesPerformance = $pdo->query(
        "SELECT u.full_name, u.phone,
                (SELECT COUNT(*) FROM contacts c WHERE c.assigned_sales_id = u.user_id) AS total_contacts,
                (SELECT COUNT(*) FROM leads l WHERE l.assigned_sales_id = u.user_id) AS total_leads,
                (SELECT COUNT(*) FROM leads l WHERE l.assigned_sales_id = u.user_id AND l.pipeline_status = 'Won') AS won_leads,
                (SELECT COALESCE(SUM(l.estimated_value), 0) FROM leads l WHERE l.assigned_sales_id = u.user_id AND l.pipeline_status = 'Won') AS won_value
         FROM users u
         WHERE u.role = 'Sales'
         ORDER BY won_value DESC, total_leads DESC"
    )->fetchAll();
}
?>

<div class="welcome-banner">
    <div>
        <h2>Halo, <?= e($user['full_name']) ?>!</h2>
        <p>Anda login sebagai <strong><?= e(role_label($role)) ?></strong> &bull; Pantau data pelanggan, peluang penjualan, dan jadwal follow-up Anda.</p>
    </div>
    <div class="quick-actions">
        <a href="contacts.php" class="btn btn-secondary">+ Contact</a>
        <a href="leads.php" class="btn btn-primary">+ Tambah Lead</a>
        <a href="followups.php" class="btn btn-secondary">Catat Follow-up</a>
    </div>
</div>

<!-- 4 KPI Cards sesuai Mockup PDF -->
<div class="kpi-grid">
    <div class="kpi-card kpi-blue">
        <div class="kpi-label">Total Contact</div>
        <div class="kpi-value"><?= number_format($totalContacts) ?></div>
        <div class="kpi-sub"><?= number_format($totalCustomers) ?> Customer &bull; <?= number_format($totalProspects) ?> Prospect</div>
    </div>
    <div class="kpi-card kpi-amber">
        <div class="kpi-label">Lead Aktif</div>
        <div class="kpi-value"><?= number_format($activeLeads) ?></div>
        <div class="kpi-sub">Potensi: <?= rupiah($activeValue) ?></div>
    </div>
    <div class="kpi-card kpi-green">
        <div class="kpi-label">Deal Won</div>
        <div class="kpi-value"><?= number_format($wonQty) ?></div>
        <div class="kpi-sub">Nilai: <?= rupiah($wonValue) ?></div>
    </div>
    <div class="kpi-card kpi-red">
        <div class="kpi-label">Deal Lost</div>
        <div class="kpi-value"><?= number_format($lostQty) ?></div>
        <div class="kpi-sub">Tersimpan sebagai riwayat</div>
    </div>
</div>

<div class="dashboard-grid">
    <!-- Sales Pipeline Funnel -->
    <div class="card">
        <div class="card-header">
            <h3>Sales Pipeline</h3>
            <a href="pipeline.php" class="btn btn-sm btn-secondary">Buka Board</a>
        </div>
        <div class="funnel-list">
            <?php
            $funnelClasses = [
                'New'       => 'funnel-new',
                'Contacted' => 'funnel-contacted',
                'Qualified' => 'funnel-qualified',
                'Won'       => 'funnel-won',
                'Lost'      => 'funnel-lost',
            ];
            foreach (PIPELINE_STAGES as $st):
                $qty = $pipelineMap[$st]['qty'];
                $val = $pipelineMap[$st]['total_value'];
                $pct = $qty > 0 ? max(16, (int)round(($qty / $maxStageQty) * 100)) : 8;
            ?>
                <div class="funnel-row">
                    <div class="funnel-label"><?= e($st) ?></div>
                    <div class="funnel-bar-track">
                        <div class="funnel-bar-fill <?= $funnelClasses[$st] ?>" style="width: <?= $pct ?>%;">
                            <?= $qty ?>
                        </div>
                    </div>
                    <div class="funnel-meta"><strong><?= rupiah($val) ?></strong></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Aktivitas Follow-up Mendatang -->
    <div class="card">
        <div class="card-header">
            <h3>Aktivitas Follow-up Mendatang</h3>
            <a href="followups.php" class="btn btn-sm btn-secondary">Lihat Semua</a>
        </div>
        <div class="activity-list">
            <?php if (empty($upcomingFollowups)): ?>
                <p class="text-muted">Belum ada jadwal follow-up mendatang.</p>
            <?php else: ?>
                <?php foreach ($upcomingFollowups as $fu): ?>
                    <?php $isOverdue = strtotime($fu['next_followup_at']) < time(); ?>
                    <div class="activity-item">
                        <div class="activity-top">
                            <strong><a href="leads.php?view=<?= (int)$fu['lead_id'] ?>"><?= e($fu['company_name'] ?: $fu['contact_person']) ?></a></strong>
                            <span class="badge <?= status_badge_class($fu['channel']) ?>"><?= e($fu['channel']) ?></span>
                        </div>
                        <div class="small"><?= e($fu['next_action'] ?: $fu['lead_title']) ?></div>
                        <div class="small <?= $isOverdue ? 'text-danger fw-bold' : 'text-muted' ?>">
                            Jadwal: <?= e(tgl_indo($fu['next_followup_at'], true)) ?><?= $isOverdue ? ' (Lewat Jadwal)' : '' ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Baris Bawah: Leads Terbaru & Performa Sales (Admin) -->
<div class="dashboard-grid">
    <div class="card">
        <div class="card-header">
            <h3>Leads Terbaru</h3>
            <a href="leads.php" class="btn btn-sm btn-secondary">Kelola Leads</a>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Lead</th>
                        <th>Contact</th>
                        <th>Estimasi</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentLeads)): ?>
                        <tr><td colspan="4" class="text-center text-muted">Belum ada data lead.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentLeads as $ld): ?>
                            <tr>
                                <td>
                                    <strong><a href="leads.php?view=<?= (int)$ld['lead_id'] ?>"><?= e($ld['lead_title']) ?></a></strong>
                                    <div class="text-muted small"><code><?= e($ld['lead_code']) ?></code></div>
                                </td>
                                <td><?= e($ld['company_name'] ?: $ld['contact_person']) ?></td>
                                <td><?= rupiah($ld['estimated_value']) ?></td>
                                <td><span class="badge <?= status_badge_class($ld['pipeline_status']) ?>"><?= e($ld['pipeline_status']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($role === 'Admin'): ?>
    <div class="card">
        <div class="card-header">
            <h3>Performa Tim Sales</h3>
            <a href="reports.php" class="btn btn-sm btn-secondary">Laporan Lengkap</a>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Sales</th>
                        <th>Contacts</th>
                        <th>Won / Leads</th>
                        <th>Nilai Won</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($salesPerformance)): ?>
                        <tr><td colspan="4" class="text-center text-muted">Belum ada akun Sales.</td></tr>
                    <?php else: ?>
                        <?php foreach ($salesPerformance as $sp): ?>
                            <tr>
                                <td>
                                    <strong><?= e($sp['full_name']) ?></strong>
                                    <div class="text-muted small"><?= e($sp['phone'] ?: '-') ?></div>
                                </td>
                                <td><?= (int)$sp['total_contacts'] ?></td>
                                <td><strong><?= (int)$sp['won_leads'] ?></strong> / <?= (int)$sp['total_leads'] ?></td>
                                <td><strong><?= rupiah($sp['won_value']) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php else: ?>
    <div class="card">
        <div class="card-header">
            <h3>Alur Kerja Mini CRM</h3>
        </div>
        <ol style="padding-left:18px;margin:0;color:#334155;">
            <li style="margin-bottom:8px;"><strong>Simpan Contact:</strong> Masukkan data master prospect sekali saja di menu <a href="contacts.php">Contacts</a>.</li>
            <li style="margin-bottom:8px;"><strong>Input Lead:</strong> Buat peluang penjualan baru yang terhubung ke Contact di menu <a href="leads.php">Leads</a>.</li>
            <li style="margin-bottom:8px;"><strong>Catat Follow-up:</strong> Rekam aktivitas komunikasi &amp; jadwal berikutnya di menu <a href="followups.php">Follow-up</a>.</li>
            <li><strong>Konversi Otomatis:</strong> Pindahkan Lead ke tahap <strong>Won</strong> di <a href="pipeline.php">Sales Pipeline</a> agar Contact otomatis menjadi <strong>Customer</strong>.</li>
        </ol>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
