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
$totalLeadsAll = $activeLeads + $wonQty + $lostQty;
$winRate     = $totalLeadsAll > 0 ? (int)round(($wonQty / $totalLeadsAll) * 100) : 0;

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

<!-- Hero Welcome Banner + Foto Full PT K33 Distribusi -->
<div class="hero-banner">
    <img src="assets/img/k33-hero.jpg?v=<?= filemtime(__DIR__ . '/assets/img/k33-hero.jpg') ?>" alt="Tim PT K33 Distribusi" class="hero-bg-photo">
    <div class="hero-overlay"></div>
    <div class="hero-content">
        <div class="hero-badge"><i class="bi bi-building"></i> PT K33 Distribusi &bull; <?= e(role_label($role)) ?></div>
        <h2>Welcome Back,<br><?= e($user['full_name']) ?>! &#128075;</h2>
        <p>Siap mengelola prospek dan menutup lebih banyak deal hari ini? Pantau pipeline penjualan dan jadwal follow-up Anda secara real-time.</p>
        <div class="hero-actions">
            <a href="leads.php" class="btn btn-hero-primary"><i class="bi bi-send-fill"></i> Tambah Lead <i class="bi bi-chevron-right"></i></a>
            <a href="pipeline.php" class="btn btn-hero-ghost">Buka Pipeline</a>
        </div>
    </div>

    <div class="hero-stats-col">
        <div class="hero-float-card">
            <div class="hero-float-label"><i class="bi bi-graph-up"></i> Potensi Aktif</div>
            <div class="hero-float-val"><?= rupiah($activeValue) ?></div>
            <div class="hero-float-sub"><?= number_format($activeLeads) ?> Lead Berjalan</div>
        </div>
        <div class="hero-float-card">
            <div class="hero-float-label"><i class="bi bi-trophy-fill text-success"></i> Win Rate</div>
            <div class="hero-float-val"><?= $winRate ?>%</div>
            <div class="hero-float-sub"><?= number_format($wonQty) ?> dari <?= number_format($totalLeadsAll) ?> Lead</div>
        </div>
    </div>
</div>

<!-- 4 Quick Action Module Cards -->
<div class="module-cards-grid">
    <div class="module-card module-blue">
        <div class="module-card-top">
            <div class="module-icon"><i class="bi bi-people-fill"></i></div>
            <div>
                <div class="module-title">Contacts</div>
                <div class="module-desc">Kelola master prospect &amp; customer</div>
            </div>
        </div>
        <a href="contacts.php" class="module-cta">Buka Contacts <i class="bi bi-arrow-right"></i></a>
    </div>

    <div class="module-card module-green">
        <div class="module-card-top">
            <div class="module-icon"><i class="bi bi-briefcase-fill"></i></div>
            <div>
                <div class="module-title">Leads</div>
                <div class="module-desc">Catat peluang penjualan baru</div>
            </div>
        </div>
        <a href="leads.php" class="module-cta">Kelola Leads <i class="bi bi-arrow-right"></i></a>
    </div>

    <div class="module-card module-purple">
        <div class="module-card-top">
            <div class="module-icon"><i class="bi bi-kanban-fill"></i></div>
            <div>
                <div class="module-title">Sales Pipeline</div>
                <div class="module-desc">Pantau progres deal per tahap</div>
            </div>
        </div>
        <a href="pipeline.php" class="module-cta">Buka Board <i class="bi bi-arrow-right"></i></a>
    </div>

    <div class="module-card module-amber">
        <div class="module-card-top">
            <div class="module-icon"><i class="bi bi-pie-chart-fill"></i></div>
            <div>
                <div class="module-title">Laporan</div>
                <div class="module-desc">Analitik &amp; performa penjualan</div>
            </div>
        </div>
        <a href="reports.php" class="module-cta">Lihat Laporan <i class="bi bi-arrow-right"></i></a>
    </div>
</div>

<!-- Main Portal 2-Column Grid -->
<div class="portal-grid">
    <div class="portal-main">
        <!-- Performance Overview (4 KPI Cards) -->
        <div class="card">
            <div class="card-header">
                <h3>Performance Overview</h3>
                <span class="text-muted small">Ringkasan Real-time</span>
            </div>
            <div class="kpi-grid kpi-grid-compact">
                <div class="kpi-card kpi-blue">
                    <div class="kpi-head">
                        <div class="kpi-icon"><i class="bi bi-people-fill"></i></div>
                        <div>
                            <div class="kpi-value"><?= number_format($totalContacts) ?></div>
                            <div class="kpi-label">Total Contact</div>
                        </div>
                    </div>
                    <div class="kpi-sub"><?= number_format($totalCustomers) ?> Customer &bull; <?= number_format($totalProspects) ?> Prospect</div>
                </div>
                <div class="kpi-card kpi-amber">
                    <div class="kpi-head">
                        <div class="kpi-icon"><i class="bi bi-lightning-charge-fill"></i></div>
                        <div>
                            <div class="kpi-value"><?= number_format($activeLeads) ?></div>
                            <div class="kpi-label">Lead Aktif</div>
                        </div>
                    </div>
                    <div class="kpi-sub">Potensi: <?= rupiah($activeValue) ?></div>
                </div>
                <div class="kpi-card kpi-green">
                    <div class="kpi-head">
                        <div class="kpi-icon"><i class="bi bi-trophy-fill"></i></div>
                        <div>
                            <div class="kpi-value"><?= number_format($wonQty) ?></div>
                            <div class="kpi-label">Deal Won</div>
                        </div>
                    </div>
                    <div class="kpi-sub">Nilai: <?= rupiah($wonValue) ?></div>
                </div>
                <div class="kpi-card kpi-red">
                    <div class="kpi-head">
                        <div class="kpi-icon"><i class="bi bi-x-circle-fill"></i></div>
                        <div>
                            <div class="kpi-value"><?= number_format($lostQty) ?></div>
                            <div class="kpi-label">Deal Lost</div>
                        </div>
                    </div>
                    <div class="kpi-sub">Tersimpan sebagai riwayat</div>
                </div>
            </div>

            <!-- 2 Charts Row: Bar & Doughnut -->
            <div class="charts-grid">
                <div class="chart-panel">
                    <div class="chart-panel-title">Sales Pipeline (Jumlah Lead)</div>
                    <div class="chart-box">
                        <canvas id="pipelineChart"></canvas>
                    </div>
                </div>
                <div class="chart-panel">
                    <div class="chart-panel-title">Distribusi Tahap Pipeline</div>
                    <div class="doughnut-wrap">
                        <div class="doughnut-canvas-box">
                            <canvas id="pipelineDoughnutChart"></canvas>
                        </div>
                        <div class="doughnut-legend">
                            <?php
                            $stageColors = [
                                'New'       => '#f43f5e',
                                'Contacted' => '#f97316',
                                'Qualified' => '#eab308',
                                'Won'       => '#16a34a',
                                'Lost'      => '#dc2626',
                            ];
                            foreach (PIPELINE_STAGES as $st):
                                $qty = $pipelineMap[$st]['qty'];
                                $pct = $totalLeadsAll > 0 ? (int)round(($qty / $totalLeadsAll) * 100) : 0;
                            ?>
                                <div class="doughnut-legend-row">
                                    <span class="legend-dot" style="background: <?= $stageColors[$st] ?>;"></span>
                                    <span class="legend-name"><?= e($st) ?></span>
                                    <span class="legend-val"><?= $qty ?> (<?= $pct ?>%)</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Leads Terbaru -->
        <div class="card">
            <div class="card-header">
                <h3><i class="bi bi-clock-history"></i> Leads Terbaru</h3>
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
    </div>

    <!-- Right Sidebar Column -->
    <div class="portal-side">
        <!-- User / K33 Profile Card -->
        <div class="card profile-side-card">
            <div class="card-header">
                <h3>Profil Sales</h3>
                <span class="badge <?= status_badge_class($role) ?>"><?= e(role_label($role)) ?></span>
            </div>
            <div class="profile-side-top">
                <div class="profile-avatar-lg"><?= e(strtoupper(substr($user['full_name'], 0, 1))) ?></div>
                <div>
                    <div class="profile-side-name"><?= e($user['full_name']) ?></div>
                    <div class="text-muted small">PT K33 Distribusi</div>
                    <div class="text-muted small"><?= e($user['email'] ?? '-') ?></div>
                </div>
            </div>
            <div class="profile-progress-wrap">
                <div class="profile-progress-head">
                    <span>Rasio Konversi (Win Rate)</span>
                    <strong><?= $winRate ?>%</strong>
                </div>
                <div class="profile-progress-track">
                    <div class="profile-progress-fill" style="width: <?= $winRate ?>%;"></div>
                </div>
            </div>
        </div>

        <!-- Upcoming Follow-ups -->
        <div class="card">
            <div class="card-header">
                <h3>Follow-up Mendatang</h3>
                <a href="followups.php" class="btn btn-sm btn-link">Lihat Semua</a>
            </div>
            <div class="upcoming-list">
                <?php if (empty($upcomingFollowups)): ?>
                    <p class="text-muted small">Belum ada jadwal follow-up mendatang.</p>
                <?php else: ?>
                    <?php foreach ($upcomingFollowups as $fu): ?>
                        <?php
                            $ts = strtotime($fu['next_followup_at']);
                            $isOverdue = $ts < time();
                        ?>
                        <div class="upcoming-item">
                            <div class="upcoming-date-box <?= $isOverdue ? 'overdue' : '' ?>">
                                <span class="upcoming-day"><?= date('d', $ts) ?></span>
                                <span class="upcoming-month"><?= strtoupper(date('M', $ts)) ?></span>
                            </div>
                            <div class="upcoming-info">
                                <div class="upcoming-title">
                                    <a href="leads.php?view=<?= (int)$fu['lead_id'] ?>"><?= e($fu['company_name'] ?: $fu['contact_person']) ?></a>
                                </div>
                                <div class="text-muted small"><?= e($fu['next_action'] ?: $fu['lead_title']) ?></div>
                                <div class="text-muted small"><?= date('H:i', $ts) ?> WIB &bull; <?= e($fu['channel']) ?></div>
                            </div>
                            <span class="badge <?= $isOverdue ? 'badge-danger' : 'badge-info' ?>">
                                <?= $isOverdue ? 'Lewat' : 'Jadwal' ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Performa Tim Sales (Admin) atau Alur Kerja (Sales) -->
        <?php if ($role === 'Admin'): ?>
        <div class="card">
            <div class="card-header">
                <h3>Performa Tim Sales</h3>
                <a href="reports.php" class="btn btn-sm btn-link">Detail</a>
            </div>
            <div class="activity-list">
                <?php if (empty($salesPerformance)): ?>
                    <p class="text-muted small">Belum ada akun Sales.</p>
                <?php else: ?>
                    <?php foreach ($salesPerformance as $sp): ?>
                        <div class="activity-item">
                            <div class="activity-top">
                                <strong><?= e($sp['full_name']) ?></strong>
                                <span class="badge badge-success"><?= (int)$sp['won_leads'] ?> Won</span>
                            </div>
                            <div class="small text-muted">
                                <?= (int)$sp['total_contacts'] ?> Contact &bull; <?= (int)$sp['total_leads'] ?> Lead &bull; <strong><?= rupiah($sp['won_value']) ?></strong>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php else: ?>
        <div class="card">
            <div class="card-header">
                <h3>Alur Kerja Mini CRM</h3>
            </div>
            <ol style="padding-left:18px;margin:0;color:#334155;font-size:13px;">
                <li style="margin-bottom:8px;"><strong>Simpan Contact:</strong> Masukkan data prospect di <a href="contacts.php">Contacts</a>.</li>
                <li style="margin-bottom:8px;"><strong>Input Lead:</strong> Buat peluang baru di <a href="leads.php">Leads</a>.</li>
                <li style="margin-bottom:8px;"><strong>Follow-up:</strong> Catat aktivitas di <a href="followups.php">Follow-up</a>.</li>
                <li><strong>Closing Won:</strong> Geser ke <strong>Won</strong> di <a href="pipeline.php">Pipeline</a> agar otomatis menjadi <strong>Customer</strong>.</li>
            </ol>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php
$chartLabels = array_values(PIPELINE_STAGES);
$chartQty = [];
$chartValues = [];
foreach (PIPELINE_STAGES as $st) {
    $chartQty[] = $pipelineMap[$st]['qty'];
    $chartValues[] = $pipelineMap[$st]['total_value'];
}
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const canvas = document.getElementById('pipelineChart');
    if (!canvas || typeof Chart === 'undefined') return;

    const labels = <?= json_encode($chartLabels) ?>;
    const counts = <?= json_encode($chartQty) ?>;
    const values = <?= json_encode($chartValues) ?>;

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Jumlah Lead',
                data: counts,
                backgroundColor: [
                    'rgba(244, 63, 94, 0.85)',
                    'rgba(249, 115, 22, 0.85)',
                    'rgba(234, 179, 8, 0.85)',
                    'rgba(22, 163, 74, 0.85)',
                    'rgba(220, 38, 38, 0.85)'
                ],
                borderRadius: 8,
                borderSkipped: false,
                maxBarThickness: 38
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        afterLabel: function (ctx) {
                            const val = values[ctx.dataIndex] || 0;
                            return 'Nilai: Rp ' + Number(val).toLocaleString('id-ID');
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { stepSize: 1, precision: 0 },
                    grid: { color: '#f1f5f9' }
                },
                x: {
                    grid: { display: false }
                }
            }
        }
    });

    const doughnutCanvas = document.getElementById('pipelineDoughnutChart');
    if (doughnutCanvas) {
        const hasAny = counts.some(function (n) { return n > 0; });
        new Chart(doughnutCanvas, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: hasAny ? counts : [1, 1, 1, 1, 1],
                    backgroundColor: ['#f43f5e', '#f97316', '#eab308', '#16a34a', '#dc2626'],
                    borderWidth: 2,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '66%',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        enabled: hasAny,
                        callbacks: {
                            label: function (ctx) {
                                return ctx.label + ': ' + ctx.parsed + ' Lead';
                            }
                        }
                    }
                }
            }
        });
    }
});
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
