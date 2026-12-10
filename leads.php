<?php
$pageTitle = 'Leads (Peluang Penjualan)';
require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/header.php';

$pdo = get_db();
$role = $user['role'];
$uid = $user['user_id'];

// Daftar Contacts untuk dropdown (Sales hanya lihat contact miliknya)
if ($role === 'Sales') {
    $cStmt = $pdo->prepare('SELECT contact_id, contact_code, company_name, contact_person, lifecycle_status FROM contacts WHERE assigned_sales_id = ? ORDER BY company_name, contact_person');
    $cStmt->execute([$uid]);
    $contactOptions = $cStmt->fetchAll();
} else {
    $contactOptions = $pdo->query('SELECT contact_id, contact_code, company_name, contact_person, lifecycle_status FROM contacts ORDER BY company_name, contact_person')->fetchAll();
}

$salesUsers = $pdo->query("SELECT user_id, full_name FROM users WHERE role = 'Sales' AND account_status = 'aktif' ORDER BY full_name")->fetchAll();

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $contactId         = (int)($_POST['contact_id'] ?? 0);
        $leadTitle         = trim($_POST['lead_title'] ?? '');
        $productOrService  = trim($_POST['product_or_service'] ?? '');
        $requirement       = trim($_POST['requirement'] ?? '');
        $leadSource        = trim($_POST['lead_source'] ?? '');
        $estimatedValue    = max(0, (float)($_POST['estimated_value'] ?? 0));
        $priority          = in_array($_POST['priority'] ?? '', ['Low', 'Medium', 'High'], true) ? $_POST['priority'] : 'Medium';
        $pipelineStatus    = in_array($_POST['pipeline_status'] ?? '', PIPELINE_STAGES, true) ? $_POST['pipeline_status'] : 'New';
        $expectedCloseDate = trim($_POST['expected_close_date'] ?? '') ?: null;
        $lostReason        = trim($_POST['lost_reason'] ?? '') ?: null;
        $assignedSales     = $role === 'Sales' ? $uid : ((int)($_POST['assigned_sales_id'] ?? 0) ?: null);

        if ($contactId <= 0 || $leadTitle === '' || $productOrService === '') {
            set_flash('danger', 'Contact, Judul Lead, dan Produk/Layanan wajib diisi.');
            redirect('leads.php');
        }

        if ($action === 'create') {
            $leadCode = generate_code('LED', $pdo, 'leads', 'lead_code');
            $stmt = $pdo->prepare(
                'INSERT INTO leads (
                    lead_code, contact_id, lead_title, product_or_service, requirement,
                    lead_source, estimated_value, priority, pipeline_status,
                    assigned_sales_id, expected_close_date, lost_reason
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $leadCode,
                $contactId,
                $leadTitle,
                $productOrService,
                $requirement ?: null,
                $leadSource ?: null,
                $estimatedValue,
                $priority,
                $pipelineStatus,
                $assignedSales,
                $expectedCloseDate,
                $pipelineStatus === 'Lost' ? $lostReason : null,
            ]);
            $newLeadId = (int)$pdo->lastInsertId();
            sync_lead_conversion($pdo, $newLeadId, $contactId, $pipelineStatus, $lostReason);

            $extraMsg = $pipelineStatus === 'Won' ? ' Contact otomatis dikonversi menjadi Customer.' : '';
            set_flash('success', "Lead {$leadCode} ({$leadTitle}) berhasil dibuat.{$extraMsg}");
        } else {
            $leadId = (int)($_POST['lead_id'] ?? 0);
            if ($role === 'Sales') {
                $chk = $pdo->prepare('SELECT assigned_sales_id FROM leads WHERE lead_id = ?');
                $chk->execute([$leadId]);
                if ((int)$chk->fetchColumn() !== $uid) {
                    set_flash('danger', 'Anda hanya dapat mengubah lead yang Anda tangani.');
                    redirect('leads.php');
                }
            }

            $stmt = $pdo->prepare(
                'UPDATE leads SET
                    contact_id = ?, lead_title = ?, product_or_service = ?, requirement = ?,
                    lead_source = ?, estimated_value = ?, priority = ?,
                    assigned_sales_id = ?, expected_close_date = ?
                 WHERE lead_id = ?'
            );
            $stmt->execute([
                $contactId,
                $leadTitle,
                $productOrService,
                $requirement ?: null,
                $leadSource ?: null,
                $estimatedValue,
                $priority,
                $assignedSales,
                $expectedCloseDate,
                $leadId,
            ]);
            sync_lead_conversion($pdo, $leadId, $contactId, $pipelineStatus, $lostReason);

            $extraMsg = $pipelineStatus === 'Won' ? ' Contact terkait otomatis berubah status menjadi Customer!' : '';
            set_flash('success', "Data lead berhasil diperbarui.{$extraMsg}");
        }
        redirect('leads.php');
    }

    if ($action === 'quick_status') {
        $leadId = (int)($_POST['lead_id'] ?? 0);
        $newStatus = $_POST['pipeline_status'] ?? 'New';
        $lostReason = trim($_POST['lost_reason'] ?? '') ?: null;

        if (!in_array($newStatus, PIPELINE_STAGES, true)) {
            redirect('leads.php');
        }

        $s = $pdo->prepare('SELECT lead_id, contact_id, assigned_sales_id FROM leads WHERE lead_id = ?');
        $s->execute([$leadId]);
        $leadRow = $s->fetch();
        if (!$leadRow || ($role === 'Sales' && (int)$leadRow['assigned_sales_id'] !== $uid)) {
            set_flash('danger', 'Lead tidak ditemukan atau akses ditolak.');
            redirect('leads.php');
        }

        sync_lead_conversion($pdo, $leadId, (int)$leadRow['contact_id'], $newStatus, $lostReason);
        $extraMsg = $newStatus === 'Won' ? ' Contact terkait otomatis dikonversi menjadi Customer!' : '';
        set_flash('success', "Status pipeline diperbarui ke {$newStatus}.{$extraMsg}");
        redirect('leads.php');
    }

    if ($action === 'delete' && has_role(['Admin'])) {
        $leadId = (int)($_POST['lead_id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM leads WHERE lead_id = ?');
        $stmt->execute([$leadId]);
        set_flash('success', 'Data lead berhasil dihapus.');
        redirect('leads.php');
    }
}

// Filter Query
$q = trim($_GET['q'] ?? '');
$statusFilter = $_GET['pipeline_status'] ?? '';
$priorityFilter = $_GET['priority'] ?? '';

$where = [];
$params = [];

if ($role === 'Sales') {
    $where[] = 'l.assigned_sales_id = ?';
    $params[] = $uid;
}
if ($q !== '') {
    $where[] = '(l.lead_code LIKE ? OR l.lead_title LIKE ? OR l.product_or_service LIKE ? OR c.company_name LIKE ? OR c.contact_person LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if (in_array($statusFilter, PIPELINE_STAGES, true)) {
    $where[] = 'l.pipeline_status = ?';
    $params[] = $statusFilter;
}
if (in_array($priorityFilter, ['Low', 'Medium', 'High'], true)) {
    $where[] = 'l.priority = ?';
    $params[] = $priorityFilter;
}

// Pengaturan Pagination (10 data per halaman)
$perPage = 10;
$page = max(1, (int)($_GET['page'] ?? 1));

$countSql = 'SELECT COUNT(*) FROM leads l JOIN contacts c ON c.contact_id = l.contact_id';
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

$sql = 'SELECT l.*, c.contact_code, c.company_name, c.contact_person, c.lifecycle_status, u.full_name AS sales_name,
               (SELECT COUNT(*) FROM followups f WHERE f.lead_id = l.lead_id) AS total_followups
        FROM leads l
        JOIN contacts c ON c.contact_id = l.contact_id
        LEFT JOIN users u ON u.user_id = l.assigned_sales_id';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= " ORDER BY l.created_at DESC LIMIT {$perPage} OFFSET {$offset}";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$leads = $stmt->fetchAll();

// Parameter filter untuk menjaga link Prev/Next
$filterQuery = array_filter([
    'q'               => $q,
    'pipeline_status' => $statusFilter,
    'priority'        => $priorityFilter,
], fn($v) => $v !== '');

// Pre-select contact if coming from contacts.php?view=...
$prefillContactId = (int)($_GET['new_for'] ?? 0);

// Edit Lead
$editLead = null;
if (isset($_GET['edit'])) {
    $s = $pdo->prepare('SELECT * FROM leads WHERE lead_id = ?');
    $s->execute([(int)$_GET['edit']]);
    $row = $s->fetch();
    if ($row && ($role === 'Admin' || (int)$row['assigned_sales_id'] === $uid)) {
        $editLead = $row;
    }
}

// View Detail Lead
$viewLead = null;
$leadFollowups = [];
if (isset($_GET['view'])) {
    $s = $pdo->prepare(
        'SELECT l.*, c.contact_code, c.company_name, c.contact_person, c.phone, c.email, c.lifecycle_status, u.full_name AS sales_name
         FROM leads l
         JOIN contacts c ON c.contact_id = l.contact_id
         LEFT JOIN users u ON u.user_id = l.assigned_sales_id
         WHERE l.lead_id = ?'
    );
    $s->execute([(int)$_GET['view']]);
    $row = $s->fetch();
    if ($row && ($role === 'Admin' || (int)$row['assigned_sales_id'] === $uid)) {
        $viewLead = $row;
        $fs = $pdo->prepare(
            'SELECT f.*, u.full_name AS creator_name
             FROM followups f
             JOIN users u ON u.user_id = f.created_by
             WHERE f.lead_id = ?
             ORDER BY f.activity_datetime DESC'
        );
        $fs->execute([$viewLead['lead_id']]);
        $leadFollowups = $fs->fetchAll();
    }
}
?>

<div class="page-toolbar">
    <form method="GET" action="leads.php" class="filter-bar">
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari judul lead, kode, produk, contact...">
        <select name="pipeline_status">
            <option value="">Semua Tahap Pipeline</option>
            <?php foreach (PIPELINE_STAGES as $st): ?>
                <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="priority">
            <option value="">Semua Prioritas</option>
            <?php foreach (['High', 'Medium', 'Low'] as $pr): ?>
                <option value="<?= e($pr) ?>" <?= $priorityFilter === $pr ? 'selected' : '' ?>><?= e($pr) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-secondary">Filter</button>
        <?php if ($q !== '' || $statusFilter !== '' || $priorityFilter !== ''): ?>
            <a href="leads.php" class="btn btn-link">Reset</a>
        <?php endif; ?>
    </form>

    <div class="actions-cell">
        <a href="pipeline.php" class="btn btn-secondary">Lihat Board Pipeline</a>
        <button type="button" class="btn btn-primary" data-toggle-panel="leadFormPanel">
            <?= $editLead ? 'Edit Lead' : '+ Tambah Lead' ?>
        </button>
    </div>
</div>

<!-- Detail Lead Panel -->
<?php if ($viewLead): ?>
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e($viewLead['lead_title']) ?>
                <span class="badge <?= status_badge_class($viewLead['pipeline_status']) ?>"><?= e($viewLead['pipeline_status']) ?></span>
                <span class="badge <?= status_badge_class($viewLead['priority']) ?>">Priority: <?= e($viewLead['priority']) ?></span>
            </h3>
            <div class="text-muted small">
                <code><?= e($viewLead['lead_code']) ?></code> &bull; Produk/Layanan: <strong><?= e($viewLead['product_or_service']) ?></strong>
            </div>
        </div>
        <div class="actions-cell">
            <a href="followups.php?lead_id=<?= (int)$viewLead['lead_id'] ?>" class="btn btn-sm btn-primary">+ Catat Follow-up</a>
            <a href="leads.php?edit=<?= (int)$viewLead['lead_id'] ?>" class="btn btn-sm btn-secondary">Edit</a>
            <a href="leads.php" class="btn btn-sm btn-secondary">Tutup</a>
        </div>
    </div>

    <div class="detail-meta-grid">
        <div>
            <div class="meta-label">Contact Terkait</div>
            <div><strong><a href="contacts.php?view=<?= (int)$viewLead['contact_id'] ?>"><?= e($viewLead['company_name'] ?: $viewLead['contact_person']) ?></a></strong></div>
            <div>PIC: <?= e($viewLead['contact_person']) ?> (<?= e($viewLead['phone']) ?>)</div>
            <div>Lifecycle: <span class="badge <?= status_badge_class($viewLead['lifecycle_status']) ?>"><?= e($viewLead['lifecycle_status']) ?></span></div>
        </div>
        <div>
            <div class="meta-label">Detail Peluang</div>
            <div>Estimasi Nilai: <strong style="color:var(--primary);"><?= rupiah($viewLead['estimated_value']) ?></strong></div>
            <div>Sumber Lead: <?= e($viewLead['lead_source'] ?: '-') ?></div>
            <div>Target Closing: <?= e(tgl_indo($viewLead['expected_close_date'])) ?></div>
        </div>
        <div>
            <div class="meta-label">Status &amp; Penugasan</div>
            <div>Sales PIC: <strong><?= e($viewLead['sales_name'] ?: '-') ?></strong></div>
            <div>Dibuat: <?= e(tgl_indo($viewLead['created_at'], true)) ?></div>
            <div>Closed At: <?= e(tgl_indo($viewLead['closed_at'], true)) ?></div>
        </div>
    </div>

    <?php if (!empty($viewLead['requirement'])): ?>
        <div class="note-box"><strong>Kebutuhan (Requirement):</strong> <?= nl2br(e($viewLead['requirement'])) ?></div>
    <?php endif; ?>

    <?php if ($viewLead['pipeline_status'] === 'Lost' && !empty($viewLead['lost_reason'])): ?>
        <div class="alert alert-danger" style="margin-top:14px;">
            <strong>Alasan Lost:</strong> <?= nl2br(e($viewLead['lost_reason'])) ?>
        </div>
    <?php endif; ?>

    <h4 style="margin:20px 0 10px;">Riwayat Aktivitas Follow-up (<?= count($leadFollowups) ?>)</h4>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Channel</th>
                    <th>Ringkasan &amp; Hasil</th>
                    <th>Tindak Lanjut Berikutnya</th>
                    <th>Dicatat Oleh</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($leadFollowups)): ?>
                    <tr><td colspan="5" class="text-center text-muted">Belum ada catatan follow-up untuk lead ini.</td></tr>
                <?php else: ?>
                    <?php foreach ($leadFollowups as $fu): ?>
                        <tr>
                            <td><?= e(tgl_indo($fu['activity_datetime'], true)) ?></td>
                            <td><span class="badge <?= status_badge_class($fu['channel']) ?>"><?= e($fu['channel']) ?></span></td>
                            <td>
                                <div><?= nl2br(e($fu['activity_summary'])) ?></div>
                                <?php if (!empty($fu['followup_result'])): ?>
                                    <div class="text-muted small"><strong>Hasil:</strong> <?= e($fu['followup_result']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= e($fu['next_action'] ?: '-') ?></div>
                                <?php if (!empty($fu['next_followup_at'])): ?>
                                    <div class="text-muted small">Jadwal: <?= e(tgl_indo($fu['next_followup_at'], true)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($fu['creator_name']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Form Tambah / Edit Lead -->
<div class="card <?= ($editLead || $prefillContactId > 0) ? '' : 'hidden' ?>" id="leadFormPanel">
    <div class="card-header">
        <h3><?= $editLead ? 'Edit Lead: ' . e($editLead['lead_code']) : 'Tambah Lead (Peluang Penjualan Baru)' ?></h3>
        <?php if ($editLead || $prefillContactId > 0): ?><a href="leads.php" class="btn btn-sm btn-secondary">Batal</a><?php endif; ?>
    </div>
    <form method="POST" action="leads.php" class="form-stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editLead ? 'update' : 'create' ?>">
        <?php if ($editLead): ?><input type="hidden" name="lead_id" value="<?= (int)$editLead['lead_id'] ?>"><?php endif; ?>

        <div class="form-grid-2">
            <div class="form-group">
                <label>Pilih Contact (Master Prospect/Customer) *</label>
                <select name="contact_id" required>
                    <option value="">-- Pilih Contact --</option>
                    <?php $selectedContact = (int)($editLead['contact_id'] ?? $prefillContactId); ?>
                    <?php foreach ($contactOptions as $co): ?>
                        <option value="<?= (int)$co['contact_id'] ?>" <?= $selectedContact === (int)$co['contact_id'] ? 'selected' : '' ?>>
                            <?= e($co['contact_code']) ?> - <?= e($co['company_name'] ? $co['company_name'] . ' (' . $co['contact_person'] . ')' : $co['contact_person']) ?> [<?= e($co['lifecycle_status']) ?>]
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="text-muted">Belum ada contact? <a href="contacts.php">Tambahkan di menu Contacts terlebih dahulu</a> (tanpa duplikasi).</small>
            </div>
            <div class="form-group">
                <label>Judul Peluang (Lead Title) *</label>
                <input type="text" name="lead_title" value="<?= e($editLead['lead_title'] ?? '') ?>" placeholder="contoh: Pengadaan Sistem CRM Cabang" required>
            </div>
        </div>

        <div class="form-grid-3">
            <div class="form-group">
                <label>Produk / Layanan (Product or Service) *</label>
                <input type="text" name="product_or_service" value="<?= e($editLead['product_or_service'] ?? '') ?>" placeholder="contoh: Paket Business CRM" required>
            </div>
            <div class="form-group">
                <label>Estimasi Nilai (Rp)</label>
                <input type="number" name="estimated_value" min="0" step="10000" value="<?= e((string)($editLead['estimated_value'] ?? 0)) ?>">
            </div>
            <div class="form-group">
                <label>Sumber Lead (Lead Source)</label>
                <input type="text" name="lead_source" value="<?= e($editLead['lead_source'] ?? '') ?>" placeholder="Website / Referral / Instagram Ads">
            </div>
        </div>

        <div class="form-grid-3">
            <div class="form-group">
                <label>Prioritas *</label>
                <select name="priority">
                    <?php foreach (['Low', 'Medium', 'High'] as $pr): ?>
                        <option value="<?= e($pr) ?>" <?= ($editLead['priority'] ?? 'Medium') === $pr ? 'selected' : '' ?>><?= e($pr) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Status Pipeline *</label>
                <select name="pipeline_status" id="leadPipelineStatus">
                    <?php foreach (PIPELINE_STAGES as $st): ?>
                        <option value="<?= e($st) ?>" <?= ($editLead['pipeline_status'] ?? 'New') === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
                <small class="text-muted">Status <strong>Won</strong> otomatis mengubah Contact menjadi <strong>Customer</strong>.</small>
            </div>
            <div class="form-group">
                <label>Target Closing (Expected Close Date)</label>
                <input type="date" name="expected_close_date" value="<?= e($editLead['expected_close_date'] ?? '') ?>">
            </div>
        </div>

        <?php if ($role === 'Admin'): ?>
        <div class="form-grid-2">
            <div class="form-group">
                <label>Sales Penanggung Jawab</label>
                <select name="assigned_sales_id">
                    <option value="">-- Belum Ditugaskan --</option>
                    <?php foreach ($salesUsers as $su): ?>
                        <option value="<?= (int)$su['user_id'] ?>" <?= (int)($editLead['assigned_sales_id'] ?? 0) === (int)$su['user_id'] ? 'selected' : '' ?>>
                            <?= e($su['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <?php endif; ?>

        <div class="form-group">
            <label>Kebutuhan Klien (Requirement)</label>
            <textarea name="requirement" rows="2" placeholder="Jelaskan kebutuhan spesifik calon pelanggan..."><?= e($editLead['requirement'] ?? '') ?></textarea>
        </div>

        <div class="form-group <?= ($editLead['pipeline_status'] ?? '') === 'Lost' ? '' : 'hidden' ?>" id="lostReasonGroup">
            <label>Alasan Lost (Disimpan sebagai riwayat)</label>
            <textarea name="lost_reason" rows="2" placeholder="Contoh: Budget belum mencukupi, memilih kompetitor, pengadaan ditunda..."><?= e($editLead['lost_reason'] ?? '') ?></textarea>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= $editLead ? 'Simpan Perubahan' : 'Simpan Lead' ?></button>
        </div>
    </form>
</div>

<!-- Tabel Daftar Leads -->
<div class="card">
    <div class="card-header">
        <h3>Daftar Leads (<?= $totalRows ?>)</h3>
        <span class="text-muted small">Peluang penjualan terhubung ke master Contacts</span>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Kode &amp; Judul Lead</th>
                    <th>Contact</th>
                    <th>Produk / Layanan</th>
                    <th>Estimasi Nilai</th>
                    <th>Prioritas</th>
                    <th>Pipeline</th>
                    <th>Sales</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($leads)): ?>
                    <tr><td colspan="8" class="text-center text-muted">Belum ada data lead.</td></tr>
                <?php else: ?>
                    <?php foreach ($leads as $l): ?>
                        <tr>
                            <td>
                                <code><?= e($l['lead_code']) ?></code>
                                <div><strong><?= e($l['lead_title']) ?></strong></div>
                                <div class="text-muted small">Target: <?= e(tgl_indo($l['expected_close_date'])) ?> &bull; <?= (int)$l['total_followups'] ?> follow-up</div>
                            </td>
                            <td>
                                <strong><?= e($l['company_name'] ?: $l['contact_person']) ?></strong>
                                <div class="text-muted small">
                                    <?= e($l['contact_person']) ?>
                                    <span class="badge <?= status_badge_class($l['lifecycle_status']) ?>"><?= e($l['lifecycle_status']) ?></span>
                                </div>
                            </td>
                            <td><?= e($l['product_or_service']) ?></td>
                            <td><strong><?= rupiah($l['estimated_value']) ?></strong></td>
                            <td><span class="badge <?= status_badge_class($l['priority']) ?>"><?= e($l['priority']) ?></span></td>
                            <td><span class="badge <?= status_badge_class($l['pipeline_status']) ?>"><?= e($l['pipeline_status']) ?></span></td>
                            <td><?= e($l['sales_name'] ?: '-') ?></td>
                            <td class="actions-cell">
                                <a href="leads.php?view=<?= (int)$l['lead_id'] ?>" class="btn btn-sm btn-secondary">Detail</a>
                                <a href="leads.php?edit=<?= (int)$l['lead_id'] ?>" class="btn btn-sm btn-secondary">Edit</a>
                                <?php if (has_role(['Admin'])): ?>
                                    <form method="POST" action="leads.php" class="inline-form" onsubmit="return confirm('Hapus lead ini?')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="lead_id" value="<?= (int)$l['lead_id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                    </form>
                                <?php endif; ?>
                            </td>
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
                <a href="leads.php?<?= e(http_build_query(array_merge($filterQuery, ['page' => $page - 1]))) ?>" class="btn btn-sm btn-secondary">&laquo; Prev</a>
            <?php else: ?>
                <span class="btn btn-sm btn-secondary disabled">&laquo; Prev</span>
            <?php endif; ?>

            <?php if ($page < $totalPages): ?>
                <a href="leads.php?<?= e(http_build_query(array_merge($filterQuery, ['page' => $page + 1]))) ?>" class="btn btn-sm btn-secondary">Next &raquo;</a>
            <?php else: ?>
                <span class="btn btn-sm btn-secondary disabled">Next &raquo;</span>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
