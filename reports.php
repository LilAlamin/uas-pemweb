<?php
$pageTitle = 'Laporan Penjualan & Follow-up';
require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = get_db();
$role = current_user()['role'];
$uid = current_user()['user_id'];

$startDate    = $_GET['start_date'] ?? date('Y-m-01');
$endDate      = $_GET['end_date'] ?? date('Y-m-t');
$statusFilter = $_GET['pipeline_status'] ?? '';
$salesFilter  = $role === 'Admin' ? (int)($_GET['sales_id'] ?? 0) : $uid;

$where = ['DATE(l.created_at) BETWEEN ? AND ?'];
$params = [$startDate, $endDate];

if ($salesFilter > 0) {
    $where[] = 'l.assigned_sales_id = ?';
    $params[] = $salesFilter;
}
if (in_array($statusFilter, PIPELINE_STAGES, true)) {
    $where[] = 'l.pipeline_status = ?';
    $params[] = $statusFilter;
}

$sql = 'SELECT l.*, c.contact_code, c.company_name, c.contact_person, c.lifecycle_status,
               u.full_name AS sales_name,
               (SELECT COUNT(*) FROM followups f WHERE f.lead_id = l.lead_id) AS followup_count
        FROM leads l
        JOIN contacts c ON c.contact_id = l.contact_id
        LEFT JOIN users u ON u.user_id = l.assigned_sales_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY l.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reportLeads = $stmt->fetchAll();

// Export CSV jika diminta
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-mini-crm-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Kode Lead', 'Judul Lead', 'Kode Contact', 'Perusahaan / PIC', 'Status Contact',
        'Produk/Layanan', 'Estimasi Nilai', 'Prioritas', 'Pipeline Status',
        'Sales PIC', 'Jumlah Follow-up', 'Tanggal Dibuat', 'Tanggal Closed'
    ]);
    foreach ($reportLeads as $r) {
        fputcsv($out, [
            $r['lead_code'],
            $r['lead_title'],
            $r['contact_code'],
            $r['company_name'] ?: $r['contact_person'],
            $r['lifecycle_status'],
            $r['product_or_service'],
            $r['estimated_value'],
            $r['priority'],
            $r['pipeline_status'],
            $r['sales_name'] ?: '-',
            $r['followup_count'],
            $r['created_at'],
            $r['closed_at'] ?: '-',
        ]);
    }
    fclose($out);
    exit;
}

require_once __DIR__ . '/includes/header.php';

$salesUsers = $pdo->query("SELECT user_id, full_name FROM users WHERE role = 'Sales' ORDER BY full_name")->fetchAll();

// Hitung ringkasan KPI Laporan
$totalLeadsCount = count($reportLeads);
$wonCount = 0;
$lostCount = 0;
$wonValue = 0.0;
$pipelineValue = 0.0;
$totalFollowupsInLeads = 0;

foreach ($reportLeads as $r) {
    $totalFollowupsInLeads += (int)$r['followup_count'];
    if ($r['pipeline_status'] === 'Won') {
        $wonCount++;
        $wonValue += (float)$r['estimated_value'];
    } elseif ($r['pipeline_status'] === 'Lost') {
        $lostCount++;
    } else {
        $pipelineValue += (float)$r['estimated_value'];
    }
}

$conversionRate = $totalLeadsCount > 0 ? round(($wonCount / $totalLeadsCount) * 100, 1) : 0;

// Ringkasan Aktivitas Follow-up per Channel pada periode ini
$fuWhere = ['DATE(f.activity_datetime) BETWEEN ? AND ?'];
$fuParams = [$startDate, $endDate];
if ($salesFilter > 0) {
    $fuWhere[] = 'f.created_by = ?';
    $fuParams[] = $salesFilter;
}
$fuStmt = $pdo->prepare(
    'SELECT f.channel, COUNT(*) AS qty
     FROM followups f
     WHERE ' . implode(' AND ', $fuWhere) . '
     GROUP BY f.channel'
);
$fuStmt->execute($fuParams);
$channelSummary = $fuStmt->fetchAll();
?>

<!-- Kop Laporan khusus saat dicetak / simpan PDF -->
<div class="print-header">
    <h2>PT K33 Distribusi &mdash; Laporan Penjualan &amp; Follow-up</h2>
    <div class="print-meta">
        Periode: <strong><?= e(tgl_indo($startDate)) ?> &ndash; <?= e(tgl_indo($endDate)) ?></strong>
        &bull; Tahap: <strong><?= e($statusFilter !== '' ? $statusFilter : 'Semua Tahap') ?></strong>
        &bull; Dicetak pada: <?= e(date('d M Y, H:i')) ?> WIB
    </div>
</div>

<div class="card no-print">
    <form method="GET" action="reports.php" class="filter-bar">
        <div class="form-group">
            <label class="small">Dari Tanggal</label>
            <input type="date" name="start_date" value="<?= e($startDate) ?>">
        </div>
        <div class="form-group">
            <label class="small">Sampai Tanggal</label>
            <input type="date" name="end_date" value="<?= e($endDate) ?>">
        </div>
        <div class="form-group">
            <label class="small">Tahap Pipeline</label>
            <select name="pipeline_status">
                <option value="">Semua Tahap</option>
                <?php foreach (PIPELINE_STAGES as $st): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($role === 'Admin'): ?>
        <div class="form-group">
            <label class="small">Sales</label>
            <select name="sales_id">
                <option value="0">Semua Sales</option>
                <?php foreach ($salesUsers as $su): ?>
                    <option value="<?= (int)$su['user_id'] ?>" <?= $salesFilter === (int)$su['user_id'] ? 'selected' : '' ?>><?= e($su['full_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="form-group" style="justify-content:flex-end;">
            <label class="small">&nbsp;</label>
            <div class="actions-cell">
                <button type="submit" class="btn btn-primary">Terapkan</button>
                <a href="reports.php?start_date=<?= urlencode($startDate) ?>&end_date=<?= urlencode($endDate) ?>&pipeline_status=<?= urlencode($statusFilter) ?>&sales_id=<?= (int)$salesFilter ?>&export=csv" class="btn btn-secondary">Export CSV</a>
                <button type="button" class="btn btn-secondary" onclick="window.print()"><i class="bi bi-printer"></i> Cetak Laporan</button>
            </div>
        </div>
    </form>
</div>

<div class="kpi-grid">
    <div class="kpi-card kpi-blue">
        <div class="kpi-label">Total Lead Periode</div>
        <div class="kpi-value"><?= number_format($totalLeadsCount) ?></div>
        <div class="kpi-sub">Total follow-up tercatat: <?= number_format($totalFollowupsInLeads) ?></div>
    </div>
    <div class="kpi-card kpi-green">
        <div class="kpi-label">Total Nilai Deal Won</div>
        <div class="kpi-value"><?= rupiah($wonValue) ?></div>
        <div class="kpi-sub"><?= number_format($wonCount) ?> deal berhasil dikonversi</div>
    </div>
    <div class="kpi-card kpi-amber">
        <div class="kpi-label">Conversion Rate</div>
        <div class="kpi-value"><?= $conversionRate ?>%</div>
        <div class="kpi-sub">Won: <?= $wonCount ?> &bull; Lost: <?= $lostCount ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Nilai Pipeline Aktif</div>
        <div class="kpi-value"><?= rupiah($pipelineValue) ?></div>
        <div class="kpi-sub">Tahap New / Contacted / Qualified</div>
    </div>
</div>

<!-- Ringkasan Follow-up per Channel -->
<div class="card">
    <div class="card-header">
        <h3>Ringkasan Aktivitas Follow-up per Channel</h3>
        <span class="text-muted small">Periode <?= e(tgl_indo($startDate)) ?> &ndash; <?= e(tgl_indo($endDate)) ?></span>
    </div>
    <div style="display:flex;gap:12px;flex-wrap:wrap;">
        <?php if (empty($channelSummary)): ?>
            <span class="text-muted">Belum ada aktivitas follow-up pada periode ini.</span>
        <?php else: ?>
            <?php foreach ($channelSummary as $cs): ?>
                <div style="background:#f8fafc;border:1px solid var(--border);border-radius:10px;padding:12px 18px;min-width:150px;">
                    <span class="badge <?= status_badge_class($cs['channel']) ?>"><?= e($cs['channel']) ?></span>
                    <div style="font-size:1.35rem;font-weight:800;margin-top:6px;"><?= (int)$cs['qty'] ?></div>
                    <div class="text-muted small">Aktivitas</div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Detail Tabel Laporan Leads -->
<div class="card">
    <div class="card-header">
        <h3>Rincian Data Penjualan (Leads)</h3>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Judul Lead &amp; Produk</th>
                    <th>Contact</th>
                    <th>Sales</th>
                    <th>Estimasi Nilai</th>
                    <th>Follow-up</th>
                    <th>Pipeline</th>
                    <th>Tanggal</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($reportLeads)): ?>
                    <tr><td colspan="8" class="text-center text-muted">Tidak ada data lead pada periode yang dipilih.</td></tr>
                <?php else: ?>
                    <?php foreach ($reportLeads as $r): ?>
                        <tr>
                            <td><code><?= e($r['lead_code']) ?></code></td>
                            <td>
                                <strong><a href="leads.php?view=<?= (int)$r['lead_id'] ?>"><?= e($r['lead_title']) ?></a></strong>
                                <div class="text-muted small"><?= e($r['product_or_service']) ?></div>
                            </td>
                            <td>
                                <?= e($r['company_name'] ?: $r['contact_person']) ?>
                                <div class="text-muted small"><span class="badge <?= status_badge_class($r['lifecycle_status']) ?>"><?= e($r['lifecycle_status']) ?></span></div>
                            </td>
                            <td><?= e($r['sales_name'] ?: '-') ?></td>
                            <td><strong><?= rupiah($r['estimated_value']) ?></strong></td>
                            <td><?= (int)$r['followup_count'] ?>x</td>
                            <td><span class="badge <?= status_badge_class($r['pipeline_status']) ?>"><?= e($r['pipeline_status']) ?></span></td>
                            <td><?= e(tgl_indo($r['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
