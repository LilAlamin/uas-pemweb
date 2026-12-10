<?php
$pageTitle = 'Aktivitas Follow-up';
require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/header.php';

$pdo = get_db();
$role = $user['role'];
$uid = $user['user_id'];

// Daftar Leads untuk dropdown (Sales hanya melihat lead miliknya)
if ($role === 'Sales') {
    $lStmt = $pdo->prepare(
        'SELECT l.lead_id, l.lead_code, l.lead_title, l.pipeline_status, c.company_name, c.contact_person
         FROM leads l
         JOIN contacts c ON c.contact_id = l.contact_id
         WHERE l.assigned_sales_id = ?
         ORDER BY l.updated_at DESC'
    );
    $lStmt->execute([$uid]);
    $leadOptions = $lStmt->fetchAll();
} else {
    $leadOptions = $pdo->query(
        'SELECT l.lead_id, l.lead_code, l.lead_title, l.pipeline_status, c.company_name, c.contact_person
         FROM leads l
         JOIN contacts c ON c.contact_id = l.contact_id
         ORDER BY l.updated_at DESC'
    )->fetchAll();
}

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $leadId          = (int)($_POST['lead_id'] ?? 0);
        $activityDtRaw   = trim($_POST['activity_datetime'] ?? '');
        $channel         = in_array($_POST['channel'] ?? '', FOLLOWUP_CHANNELS, true) ? $_POST['channel'] : 'WhatsApp';
        $activitySummary = trim($_POST['activity_summary'] ?? '');
        $followupResult  = trim($_POST['followup_result'] ?? '') ?: null;
        $nextAction      = trim($_POST['next_action'] ?? '') ?: null;
        $nextFollowupRaw = trim($_POST['next_followup_at'] ?? '');

        $activityDatetime = $activityDtRaw !== '' ? str_replace('T', ' ', $activityDtRaw) : date('Y-m-d H:i:s');
        $nextFollowupAt   = $nextFollowupRaw !== '' ? str_replace('T', ' ', $nextFollowupRaw) : null;

        if ($leadId <= 0 || $activitySummary === '') {
            set_flash('danger', 'Lead dan ringkasan aktivitas follow-up wajib diisi.');
            redirect('followups.php');
        }

        // Validasi akses Sales terhadap Lead
        if ($role === 'Sales') {
            $chk = $pdo->prepare('SELECT assigned_sales_id FROM leads WHERE lead_id = ?');
            $chk->execute([$leadId]);
            if ((int)$chk->fetchColumn() !== $uid) {
                set_flash('danger', 'Anda hanya dapat mencatat follow-up untuk lead yang Anda tangani.');
                redirect('followups.php');
            }
        }

        $stmt = $pdo->prepare(
            'INSERT INTO followups (
                lead_id, activity_datetime, channel, activity_summary,
                followup_result, next_action, next_followup_at, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $leadId,
            $activityDatetime,
            $channel,
            $activitySummary,
            $followupResult,
            $nextAction,
            $nextFollowupAt,
            $uid,
        ]);

        // Otomatis naikkan status Lead dari New ke Contacted jika masih New
        $autoMove = $pdo->prepare("UPDATE leads SET pipeline_status = 'Contacted' WHERE lead_id = ? AND pipeline_status = 'New'");
        $autoMove->execute([$leadId]);

        set_flash('success', 'Aktivitas follow-up berhasil dicatat.');
        redirect('followups.php');
    }

    if ($action === 'delete' && has_role(['Admin'])) {
        $followupId = (int)($_POST['followup_id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM followups WHERE followup_id = ?');
        $stmt->execute([$followupId]);
        set_flash('success', 'Riwayat follow-up berhasil dihapus.');
        redirect('followups.php');
    }
}

// Filter Query
$channelFilter = $_GET['channel'] ?? '';
$scheduleFilter = $_GET['schedule'] ?? '';
$prefillLeadId = (int)($_GET['lead_id'] ?? 0);

$where = [];
$params = [];

if ($role === 'Sales') {
    $where[] = '(f.created_by = ? OR l.assigned_sales_id = ?)';
    $params[] = $uid;
    $params[] = $uid;
}
if (in_array($channelFilter, FOLLOWUP_CHANNELS, true)) {
    $where[] = 'f.channel = ?';
    $params[] = $channelFilter;
}
if ($scheduleFilter === 'upcoming') {
    $where[] = 'f.next_followup_at IS NOT NULL AND f.next_followup_at >= NOW()';
} elseif ($scheduleFilter === 'overdue') {
    $where[] = "f.next_followup_at IS NOT NULL AND f.next_followup_at < NOW() AND l.pipeline_status NOT IN ('Won', 'Lost')";
}

// Pengaturan Pagination (10 data per halaman)
$perPage = 10;
$page = max(1, (int)($_GET['page'] ?? 1));

$countSql = 'SELECT COUNT(*)
             FROM followups f
             JOIN leads l ON l.lead_id = f.lead_id
             JOIN contacts c ON c.contact_id = l.contact_id
             JOIN users u ON u.user_id = f.created_by';
if ($where) {
    $countSql .= ' WHERE ' . implode(' AND ', $where);
}
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$sql = 'SELECT f.*, l.lead_code, l.lead_title, l.pipeline_status,
               c.company_name, c.contact_person, u.full_name AS creator_name
        FROM followups f
        JOIN leads l ON l.lead_id = f.lead_id
        JOIN contacts c ON c.contact_id = l.contact_id
        JOIN users u ON u.user_id = f.created_by';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= " ORDER BY f.activity_datetime DESC LIMIT {$perPage} OFFSET {$offset}";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$followups = $stmt->fetchAll();

// Parameter filter untuk menjaga link Prev/Next
$filterQuery = array_filter([
    'channel'  => $channelFilter,
    'schedule' => $scheduleFilter,
], fn($v) => $v !== '');
?>

<div class="page-toolbar">
    <form method="GET" action="followups.php" class="filter-bar">
        <select name="channel">
            <option value="">Semua Channel</option>
            <?php foreach (FOLLOWUP_CHANNELS as $ch): ?>
                <option value="<?= e($ch) ?>" <?= $channelFilter === $ch ? 'selected' : '' ?>><?= e($ch) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="schedule">
            <option value="">Semua Jadwal</option>
            <option value="upcoming" <?= $scheduleFilter === 'upcoming' ? 'selected' : '' ?>>Jadwal Mendatang</option>
            <option value="overdue" <?= $scheduleFilter === 'overdue' ? 'selected' : '' ?>>Lewat Jadwal (Overdue)</option>
        </select>
        <button type="submit" class="btn btn-secondary">Filter</button>
        <?php if ($channelFilter !== '' || $scheduleFilter !== ''): ?>
            <a href="followups.php" class="btn btn-link">Reset</a>
        <?php endif; ?>
    </form>

    <button type="button" class="btn btn-primary" data-toggle-panel="followupFormPanel">+ Catat Follow-up</button>
</div>

<!-- Form Catat Follow-up -->
<div class="card <?= $prefillLeadId > 0 ? '' : 'hidden' ?>" id="followupFormPanel">
    <div class="card-header">
        <h3>Catat Aktivitas Follow-up Baru</h3>
        <?php if ($prefillLeadId > 0): ?><a href="followups.php" class="btn btn-sm btn-secondary">Batal</a><?php endif; ?>
    </div>
    <form method="POST" action="followups.php" class="form-stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">

        <div class="form-grid-3">
            <div class="form-group">
                <label>Pilih Lead *</label>
                <select name="lead_id" required>
                    <option value="">-- Pilih Lead --</option>
                    <?php foreach ($leadOptions as $lo): ?>
                        <option value="<?= (int)$lo['lead_id'] ?>" <?= $prefillLeadId === (int)$lo['lead_id'] ? 'selected' : '' ?>>
                            <?= e($lo['lead_code']) ?> - <?= e($lo['lead_title']) ?> (<?= e($lo['company_name'] ?: $lo['contact_person']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Channel Komunikasi *</label>
                <select name="channel">
                    <?php foreach (FOLLOWUP_CHANNELS as $ch): ?>
                        <option value="<?= e($ch) ?>"><?= e($ch) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Waktu Aktivitas (Activity Datetime) *</label>
                <input type="datetime-local" name="activity_datetime" value="<?= date('Y-m-d\TH:i') ?>" required>
            </div>
        </div>

        <div class="form-group">
            <label>Ringkasan Aktivitas (Activity Summary) *</label>
            <textarea name="activity_summary" rows="2" placeholder="Apa yang dibahas saat menelepon / chat / meeting dengan calon pelanggan?" required></textarea>
        </div>

        <div class="form-group">
            <label>Hasil Follow-up (Follow-up Result)</label>
            <textarea name="followup_result" rows="2" placeholder="Respons calon pelanggan, kesepakatan sementara, atau kendala yang ditemukan..."></textarea>
        </div>

        <div class="form-grid-2">
            <div class="form-group">
                <label>Tindak Lanjut Berikutnya (Next Action)</label>
                <input type="text" name="next_action" placeholder="contoh: Kirim revisi proposal harga / Jadwalkan demo">
            </div>
            <div class="form-group">
                <label>Jadwal Follow-up Berikutnya (Next Follow-up At)</label>
                <input type="datetime-local" name="next_followup_at">
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Simpan Follow-up</button>
        </div>
    </form>
</div>

<!-- Tabel Riwayat Follow-up -->
<div class="card">
    <div class="card-header">
        <h3>Riwayat Aktivitas Follow-up (<?= $totalRows ?>)</h3>
        <span class="text-muted small">Mencatat komunikasi Phone, WhatsApp, Email, dan Meeting</span>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Lead &amp; Contact</th>
                    <th>Channel</th>
                    <th>Ringkasan &amp; Hasil</th>
                    <th>Tindak Lanjut Berikutnya</th>
                    <th>Dicatat Oleh</th>
                    <?php if (has_role(['Admin'])): ?><th>Aksi</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($followups)): ?>
                    <tr><td colspan="<?= has_role(['Admin']) ? 7 : 6 ?>" class="text-center text-muted">Belum ada catatan aktivitas follow-up.</td></tr>
                <?php else: ?>
                    <?php foreach ($followups as $f): ?>
                        <tr>
                            <td><?= e(tgl_indo($f['activity_datetime'], true)) ?></td>
                            <td>
                                <strong><a href="leads.php?view=<?= (int)$f['lead_id'] ?>"><?= e($f['lead_title']) ?></a></strong>
                                <div class="text-muted small">
                                    <code><?= e($f['lead_code']) ?></code> &bull; <?= e($f['company_name'] ?: $f['contact_person']) ?>
                                    <span class="badge <?= status_badge_class($f['pipeline_status']) ?>"><?= e($f['pipeline_status']) ?></span>
                                </div>
                            </td>
                            <td><span class="badge <?= status_badge_class($f['channel']) ?>"><?= e($f['channel']) ?></span></td>
                            <td>
                                <div><?= nl2br(e($f['activity_summary'])) ?></div>
                                <?php if (!empty($f['followup_result'])): ?>
                                    <div class="text-muted small" style="margin-top:4px;"><strong>Hasil:</strong> <?= e($f['followup_result']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= e($f['next_action'] ?: '-') ?></div>
                                <?php if (!empty($f['next_followup_at'])): ?>
                                    <?php $isOverdue = strtotime($f['next_followup_at']) < time() && !in_array($f['pipeline_status'], ['Won', 'Lost'], true); ?>
                                    <div class="small <?= $isOverdue ? 'text-danger fw-bold' : 'text-muted' ?>">
                                        Jadwal: <?= e(tgl_indo($f['next_followup_at'], true)) ?><?= $isOverdue ? ' (Overdue)' : '' ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($f['creator_name']) ?></td>
                            <?php if (has_role(['Admin'])): ?>
                            <td>
                                <form method="POST" action="followups.php" class="inline-form" onsubmit="return confirm('Hapus catatan follow-up ini?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="followup_id" value="<?= (int)$f['followup_id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                </form>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="pagination-bar">
        <div class="text-muted small">
            Halaman <strong><?= $page ?></strong> dari <strong><?= $totalPages ?></strong> (Total <?= $totalRows ?> data)
        </div>
        <div class="pagination-actions">
            <?php if ($page > 1): ?>
                <a href="followups.php?<?= e(http_build_query(array_merge($filterQuery, ['page' => $page - 1]))) ?>" class="btn btn-sm btn-secondary">&laquo; Prev</a>
            <?php else: ?>
                <span class="btn btn-sm btn-secondary disabled">&laquo; Prev</span>
            <?php endif; ?>

            <?php if ($page < $totalPages): ?>
                <a href="followups.php?<?= e(http_build_query(array_merge($filterQuery, ['page' => $page + 1]))) ?>" class="btn btn-sm btn-secondary">Next &raquo;</a>
            <?php else: ?>
                <span class="btn btn-sm btn-secondary disabled">Next &raquo;</span>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
