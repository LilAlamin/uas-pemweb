<?php
$pageTitle = 'Sales Pipeline';
require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/header.php';

$pdo = get_db();
$role = $user['role'];
$uid = $user['user_id'];

// Handle perubahan tahap pipeline langsung dari board
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'move_stage') {
        $leadId     = (int)($_POST['lead_id'] ?? 0);
        $newStatus  = $_POST['pipeline_status'] ?? 'New';
        $lostReason = trim($_POST['lost_reason'] ?? '') ?: null;

        if (!in_array($newStatus, PIPELINE_STAGES, true)) {
            redirect('pipeline.php');
        }

        $s = $pdo->prepare('SELECT lead_id, contact_id, lead_title, assigned_sales_id FROM leads WHERE lead_id = ?');
        $s->execute([$leadId]);
        $leadRow = $s->fetch();

        if (!$leadRow || ($role === 'Sales' && (int)$leadRow['assigned_sales_id'] !== $uid)) {
            set_flash('danger', 'Lead tidak ditemukan atau Anda tidak memiliki akses.');
            redirect('pipeline.php');
        }

        sync_lead_conversion($pdo, $leadId, (int)$leadRow['contact_id'], $newStatus, $lostReason);

        if ($newStatus === 'Won') {
            set_flash('success', "Selamat! Lead \"{$leadRow['lead_title']}\" berstatus Won dan Contact terkait otomatis dikonversi menjadi Customer.");
        } elseif ($newStatus === 'Lost') {
            set_flash('warning', "Lead \"{$leadRow['lead_title']}\" ditandai sebagai Lost dan disimpan ke riwayat.");
        } else {
            set_flash('success', "Lead \"{$leadRow['lead_title']}\" dipindahkan ke tahap {$newStatus}.");
        }
        redirect('pipeline.php');
    }
}

// Filter Sales (khusus Admin)
$salesFilter = $role === 'Admin' ? (int)($_GET['sales_id'] ?? 0) : $uid;
$salesUsers = $pdo->query("SELECT user_id, full_name FROM users WHERE role = 'Sales' ORDER BY full_name")->fetchAll();

$where = [];
$params = [];
if ($salesFilter > 0) {
    $where[] = 'l.assigned_sales_id = ?';
    $params[] = $salesFilter;
}

$sql = 'SELECT l.*, c.company_name, c.contact_person, c.lifecycle_status, u.full_name AS sales_name
        FROM leads l
        JOIN contacts c ON c.contact_id = l.contact_id
        LEFT JOIN users u ON u.user_id = l.assigned_sales_id';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY FIELD(l.priority, "High", "Medium", "Low"), l.updated_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$allLeads = $stmt->fetchAll();

// Kelompokkan berdasarkan tahapan pipeline
$grouped = [];
$stageTotals = [];
foreach (PIPELINE_STAGES as $st) {
    $grouped[$st] = [];
    $stageTotals[$st] = 0.0;
}

foreach ($allLeads as $ld) {
    $st = $ld['pipeline_status'];
    if (isset($grouped[$st])) {
        $grouped[$st][] = $ld;
        $stageTotals[$st] += (float)$ld['estimated_value'];
    }
}
?>

<div class="page-toolbar">
    <div>
        <?php if ($role === 'Admin'): ?>
            <form method="GET" action="pipeline.php" class="filter-bar">
                <select name="sales_id" onchange="this.form.submit()">
                    <option value="0">Semua Tim Sales</option>
                    <?php foreach ($salesUsers as $su): ?>
                        <option value="<?= (int)$su['user_id'] ?>" <?= $salesFilter === (int)$su['user_id'] ? 'selected' : '' ?>>
                            Sales: <?= e($su['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php else: ?>
            <p class="text-muted" style="margin:0;">Pantau dan perbarui tahapan penjualan Anda: <strong>New &rarr; Contacted &rarr; Qualified &rarr; Won / Lost</strong>.</p>
        <?php endif; ?>
    </div>
    <div class="actions-cell">
        <a href="leads.php" class="btn btn-secondary">Tampilan Tabel</a>
        <a href="leads.php?new_for=0" class="btn btn-primary">+ Tambah Lead</a>
    </div>
</div>

<div class="pipeline-board">
    <?php foreach (PIPELINE_STAGES as $stage): ?>
        <div class="pipeline-col">
            <div class="pipeline-col-header">
                <h3><?= e($stage) ?></h3>
                <span class="badge <?= status_badge_class($stage) ?>"><?= count($grouped[$stage]) ?></span>
            </div>
            <div class="pipeline-col-sum">
                Total: <strong><?= rupiah($stageTotals[$stage]) ?></strong>
            </div>
            <div class="pipeline-cards">
                <?php if (empty($grouped[$stage])): ?>
                    <div class="text-muted small text-center" style="padding:20px 8px;">Tidak ada lead di tahap ini.</div>
                <?php else: ?>
                    <?php foreach ($grouped[$stage] as $ld): ?>
                        <div class="pipeline-card">
                            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                                <code><?= e($ld['lead_code']) ?></code>
                                <span class="badge <?= status_badge_class($ld['priority']) ?>"><?= e($ld['priority']) ?></span>
                            </div>
                            <div class="pipeline-card-title">
                                <a href="leads.php?view=<?= (int)$ld['lead_id'] ?>"><?= e($ld['lead_title']) ?></a>
                            </div>
                            <div class="pipeline-card-meta">
                                <?= e($ld['company_name'] ?: $ld['contact_person']) ?> &bull; <?= e($ld['product_or_service']) ?>
                            </div>
                            <div class="pipeline-card-value"><?= rupiah($ld['estimated_value']) ?></div>
                            <div class="pipeline-card-meta">
                                Sales: <?= e($ld['sales_name'] ?: '-') ?>
                                <?php if (!empty($ld['expected_close_date'])): ?>
                                    <br>Target: <?= e(tgl_indo($ld['expected_close_date'])) ?>
                                <?php endif; ?>
                                <?php if ($stage === 'Lost' && !empty($ld['lost_reason'])): ?>
                                    <br><span class="text-danger">Alasan: <?= e($ld['lost_reason']) ?></span>
                                <?php endif; ?>
                            </div>

                            <form method="POST" action="pipeline.php" class="pipeline-card-actions" onsubmit="return handleStageMove(this)">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="move_stage">
                                <input type="hidden" name="lead_id" value="<?= (int)$ld['lead_id'] ?>">
                                <input type="hidden" name="lost_reason" value="">
                                <select name="pipeline_status" style="padding:4px 8px;font-size:12px;flex:1;">
                                    <?php foreach (PIPELINE_STAGES as $opt): ?>
                                        <option value="<?= e($opt) ?>" <?= $opt === $stage ? 'selected' : '' ?>><?= e($opt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-sm btn-primary">Pindah</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<script>
function handleStageMove(form) {
    var status = form.querySelector('select[name="pipeline_status"]').value;
    if (status === 'Lost') {
        var reason = prompt('Masukkan alasan kenapa lead ini Lost (opsional):', '');
        if (reason === null) {
            return false;
        }
        form.querySelector('input[name="lost_reason"]').value = reason;
    } else if (status === 'Won') {
        return confirm('Tandai lead ini sebagai Won? Contact terkait akan otomatis dikonversi menjadi Customer.');
    }
    return true;
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
