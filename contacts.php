<?php
$pageTitle = 'Contacts (Prospect & Customer)';
require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/header.php';

$pdo = get_db();
$role = $user['role'];
$uid = $user['user_id'];

// Daftar Sales aktif untuk dropdown assignment (Admin)
$salesUsers = $pdo->query("SELECT user_id, full_name FROM users WHERE role = 'Sales' AND account_status = 'aktif' ORDER BY full_name")->fetchAll();

// Handle POST Actions (Create, Update, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $contactType    = in_array($_POST['contact_type'] ?? '', ['Individual', 'Company'], true) ? $_POST['contact_type'] : 'Company';
        $companyName    = trim($_POST['company_name'] ?? '');
        $contactPerson  = trim($_POST['contact_person'] ?? '');
        $jobTitle       = trim($_POST['job_title'] ?? '');
        $email          = trim($_POST['email'] ?? '');
        $phone          = trim($_POST['phone'] ?? '');
        $whatsapp       = trim($_POST['whatsapp'] ?? '');
        $address        = trim($_POST['address'] ?? '');
        $city           = trim($_POST['city'] ?? '');
        $province       = trim($_POST['province'] ?? '');
        $postalCode     = trim($_POST['postal_code'] ?? '');
        $country        = trim($_POST['country'] ?? 'Indonesia');
        $website        = trim($_POST['website'] ?? '');
        $industry       = trim($_POST['industry'] ?? '');
        $source         = trim($_POST['source'] ?? '');
        $lifecycle      = in_array($_POST['lifecycle_status'] ?? '', ['Prospect', 'Customer'], true) ? $_POST['lifecycle_status'] : 'Prospect';
        $notes          = trim($_POST['notes'] ?? '');
        $assignedSales  = $role === 'Sales' ? $uid : ((int)($_POST['assigned_sales_id'] ?? 0) ?: null);

        if ($contactPerson === '' || $phone === '') {
            set_flash('danger', 'Nama Contact Person dan No. Telepon wajib diisi.');
            redirect('contacts.php');
        }

        // Cek duplikat No. Telepon & Email agar tidak ada data dobel
        $contactId = $action === 'update' ? (int)($_POST['contact_id'] ?? 0) : 0;

        $cekPhone = $pdo->prepare('SELECT contact_id FROM contacts WHERE phone = ? AND contact_id != ? LIMIT 1');
        $cekPhone->execute([$phone, $contactId]);
        if ($cekPhone->fetch()) {
            set_flash('danger', "Gagal menyimpan: No. Telepon ({$phone}) sudah terdaftar.");
            redirect($action === 'update' ? 'contacts.php?edit=' . $contactId : 'contacts.php');
        }

        if ($email !== '') {
            $cekEmail = $pdo->prepare('SELECT contact_id FROM contacts WHERE email = ? AND contact_id != ? LIMIT 1');
            $cekEmail->execute([$email, $contactId]);
            if ($cekEmail->fetch()) {
                set_flash('danger', "Gagal menyimpan: Email ({$email}) sudah terdaftar.");
                redirect($action === 'update' ? 'contacts.php?edit=' . $contactId : 'contacts.php');
            }
        }

        if ($action === 'create') {
            $contactCode = generate_code('CNT', $pdo, 'contacts', 'contact_code');
            $stmt = $pdo->prepare(
                'INSERT INTO contacts (
                    contact_code, contact_type, company_name, contact_person, job_title,
                    email, phone, whatsapp, address, city, province, postal_code, country,
                    website, industry, source, lifecycle_status, assigned_sales_id, notes
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $contactCode,
                $contactType,
                $companyName ?: null,
                $contactPerson,
                $jobTitle ?: null,
                $email ?: null,
                $phone,
                $whatsapp ?: null,
                $address ?: null,
                $city ?: null,
                $province ?: null,
                $postalCode ?: null,
                $country ?: 'Indonesia',
                $website ?: null,
                $industry ?: null,
                $source ?: null,
                $lifecycle,
                $assignedSales,
                $notes ?: null,
            ]);
            set_flash('success', "Contact {$contactCode} ({$contactPerson}) berhasil ditambahkan.");
        } else {
            $contactId = (int)($_POST['contact_id'] ?? 0);
            if ($role === 'Sales') {
                $chk = $pdo->prepare('SELECT assigned_sales_id FROM contacts WHERE contact_id = ?');
                $chk->execute([$contactId]);
                if ((int)$chk->fetchColumn() !== $uid) {
                    set_flash('danger', 'Anda hanya dapat mengubah contact yang Anda tangani.');
                    redirect('contacts.php');
                }
            }

            $stmt = $pdo->prepare(
                'UPDATE contacts SET
                    contact_type = ?, company_name = ?, contact_person = ?, job_title = ?,
                    email = ?, phone = ?, whatsapp = ?, address = ?, city = ?, province = ?,
                    postal_code = ?, country = ?, website = ?, industry = ?, source = ?,
                    lifecycle_status = ?, assigned_sales_id = ?, notes = ?
                 WHERE contact_id = ?'
            );
            $stmt->execute([
                $contactType,
                $companyName ?: null,
                $contactPerson,
                $jobTitle ?: null,
                $email ?: null,
                $phone,
                $whatsapp ?: null,
                $address ?: null,
                $city ?: null,
                $province ?: null,
                $postalCode ?: null,
                $country ?: 'Indonesia',
                $website ?: null,
                $industry ?: null,
                $source ?: null,
                $lifecycle,
                $assignedSales,
                $notes ?: null,
                $contactId,
            ]);
            set_flash('success', 'Data contact berhasil diperbarui.');
        }
        redirect('contacts.php');
    }

    if ($action === 'delete' && has_role(['Admin'])) {
        $contactId = (int)($_POST['contact_id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM contacts WHERE contact_id = ?');
        $stmt->execute([$contactId]);
        set_flash('success', 'Data contact beserta riwayat lead terkait berhasil dihapus.');
        redirect('contacts.php');
    }
}

// Filter Query
$q = trim($_GET['q'] ?? '');
$statusFilter = $_GET['lifecycle_status'] ?? '';
$typeFilter = $_GET['contact_type'] ?? '';

$where = [];
$params = [];

if ($role === 'Sales') {
    $where[] = 'c.assigned_sales_id = ?';
    $params[] = $uid;
}
if ($q !== '') {
    $where[] = '(c.contact_code LIKE ? OR c.company_name LIKE ? OR c.contact_person LIKE ? OR c.phone LIKE ? OR c.city LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if (in_array($statusFilter, ['Prospect', 'Customer'], true)) {
    $where[] = 'c.lifecycle_status = ?';
    $params[] = $statusFilter;
}
if (in_array($typeFilter, ['Individual', 'Company'], true)) {
    $where[] = 'c.contact_type = ?';
    $params[] = $typeFilter;
}

// Pengaturan Pagination (10 data per halaman)
$perPage = 10;
$page = max(1, (int)($_GET['page'] ?? 1));

$countSql = 'SELECT COUNT(*) FROM contacts c';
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

$sql = 'SELECT c.*, u.full_name AS sales_name,
               (SELECT COUNT(*) FROM leads l WHERE l.contact_id = c.contact_id) AS total_leads
        FROM contacts c
        LEFT JOIN users u ON u.user_id = c.assigned_sales_id';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= " ORDER BY c.created_at DESC LIMIT {$perPage} OFFSET {$offset}";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$contacts = $stmt->fetchAll();

// Parameter filter untuk menjaga link Prev/Next
$filterQuery = array_filter([
    'q'                => $q,
    'lifecycle_status' => $statusFilter,
    'contact_type'     => $typeFilter,
], fn($v) => $v !== '');

// Edit Contact
$editContact = null;
if (isset($_GET['edit'])) {
    $s = $pdo->prepare('SELECT * FROM contacts WHERE contact_id = ?');
    $s->execute([(int)$_GET['edit']]);
    $row = $s->fetch();
    if ($row && ($role === 'Admin' || (int)$row['assigned_sales_id'] === $uid)) {
        $editContact = $row;
    }
}

// View Detail Contact
$viewContact = null;
$contactLeads = [];
if (isset($_GET['view'])) {
    $s = $pdo->prepare(
        'SELECT c.*, u.full_name AS sales_name
         FROM contacts c
         LEFT JOIN users u ON u.user_id = c.assigned_sales_id
         WHERE c.contact_id = ?'
    );
    $s->execute([(int)$_GET['view']]);
    $row = $s->fetch();
    if ($row && ($role === 'Admin' || (int)$row['assigned_sales_id'] === $uid)) {
        $viewContact = $row;
        $ls = $pdo->prepare(
            'SELECT l.*, u.full_name AS sales_name
             FROM leads l
             LEFT JOIN users u ON u.user_id = l.assigned_sales_id
             WHERE l.contact_id = ?
             ORDER BY l.created_at DESC'
        );
        $ls->execute([$viewContact['contact_id']]);
        $contactLeads = $ls->fetchAll();
    }
}
?>

<div class="page-toolbar">
    <form method="GET" action="contacts.php" class="filter-bar">
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama, perusahaan, kota, kode...">
        <select name="lifecycle_status">
            <option value="">Semua Status</option>
            <option value="Prospect" <?= $statusFilter === 'Prospect' ? 'selected' : '' ?>>Prospect</option>
            <option value="Customer" <?= $statusFilter === 'Customer' ? 'selected' : '' ?>>Customer</option>
        </select>
        <select name="contact_type">
            <option value="">Semua Tipe</option>
            <option value="Company" <?= $typeFilter === 'Company' ? 'selected' : '' ?>>Company</option>
            <option value="Individual" <?= $typeFilter === 'Individual' ? 'selected' : '' ?>>Individual</option>
        </select>
        <button type="submit" class="btn btn-secondary">Filter</button>
        <?php if ($q !== '' || $statusFilter !== '' || $typeFilter !== ''): ?>
            <a href="contacts.php" class="btn btn-link">Reset</a>
        <?php endif; ?>
    </form>

    <button type="button" class="btn btn-primary" data-toggle-panel="contactFormPanel">
        <?= $editContact ? 'Edit Contact' : '+ Tambah Contact' ?>
    </button>
</div>

<!-- Detail Contact Panel -->
<?php if ($viewContact): ?>
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e($viewContact['company_name'] ?: $viewContact['contact_person']) ?>
                <span class="badge <?= status_badge_class($viewContact['lifecycle_status']) ?>"><?= e($viewContact['lifecycle_status']) ?></span>
            </h3>
            <div class="text-muted small">
                <code><?= e($viewContact['contact_code']) ?></code> &bull; <?= e($viewContact['contact_type']) ?> &bull; PIC: <?= e($viewContact['contact_person']) ?> <?= $viewContact['job_title'] ? '(' . e($viewContact['job_title']) . ')' : '' ?>
            </div>
        </div>
        <div class="actions-cell">
            <?php $detailWaUrl = wa_url($viewContact['whatsapp'] ?: $viewContact['phone']); ?>
            <?php if ($detailWaUrl): ?>
                <a href="<?= e($detailWaUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-wa"><i class="bi bi-whatsapp"></i> Chat WA</a>
            <?php endif; ?>
            <a href="leads.php?new_for=<?= (int)$viewContact['contact_id'] ?>" class="btn btn-sm btn-primary">+ Tambah Lead</a>
            <a href="contacts.php?edit=<?= (int)$viewContact['contact_id'] ?>" class="btn btn-sm btn-secondary">Edit</a>
            <a href="contacts.php" class="btn btn-sm btn-secondary">Tutup</a>
        </div>
    </div>

    <div class="detail-meta-grid">
        <div>
            <div class="meta-label">Informasi Kontak</div>
            <div>Telp: <strong><?= e($viewContact['phone']) ?></strong></div>
            <div>WhatsApp: <?= e($viewContact['whatsapp'] ?: '-') ?></div>
            <div>Email: <?= e($viewContact['email'] ?: '-') ?></div>
            <div>Website: <?= $viewContact['website'] ? '<a href="' . e($viewContact['website']) . '" target="_blank" rel="noopener">' . e($viewContact['website']) . '</a>' : '-' ?></div>
        </div>
        <div>
            <div class="meta-label">Alamat &amp; Lokasi</div>
            <div><?= e($viewContact['address'] ?: '-') ?></div>
            <div><?= e(trim(($viewContact['city'] ?? '') . ', ' . ($viewContact['province'] ?? ''), ', ')) ?: '-' ?> <?= e($viewContact['postal_code'] ?? '') ?></div>
            <div><?= e($viewContact['country'] ?: 'Indonesia') ?></div>
        </div>
        <div>
            <div class="meta-label">Profil &amp; Penugasan</div>
            <div>Industri: <strong><?= e($viewContact['industry'] ?: '-') ?></strong></div>
            <div>Sumber: <?= e($viewContact['source'] ?: '-') ?></div>
            <div>Sales PIC: <strong><?= e($viewContact['sales_name'] ?: 'Belum ditugaskan') ?></strong></div>
            <div>Terdaftar: <?= e(tgl_indo($viewContact['created_at'], true)) ?></div>
        </div>
    </div>

    <?php if (!empty($viewContact['notes'])): ?>
        <div class="note-box"><strong>Catatan:</strong> <?= nl2br(e($viewContact['notes'])) ?></div>
    <?php endif; ?>

    <h4 style="margin:20px 0 10px;">Daftar Peluang Penjualan (Leads) terkait (<?= count($contactLeads) ?>)</h4>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Judul Lead</th>
                    <th>Produk / Layanan</th>
                    <th>Estimasi Nilai</th>
                    <th>Pipeline</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($contactLeads)): ?>
                    <tr><td colspan="6" class="text-center text-muted">Belum ada lead untuk contact ini.</td></tr>
                <?php else: ?>
                    <?php foreach ($contactLeads as $ld): ?>
                        <tr>
                            <td><code><?= e($ld['lead_code']) ?></code></td>
                            <td><strong><?= e($ld['lead_title']) ?></strong></td>
                            <td><?= e($ld['product_or_service']) ?></td>
                            <td><?= rupiah($ld['estimated_value']) ?></td>
                            <td><span class="badge <?= status_badge_class($ld['pipeline_status']) ?>"><?= e($ld['pipeline_status']) ?></span></td>
                            <td><a href="leads.php?view=<?= (int)$ld['lead_id'] ?>" class="btn btn-sm btn-secondary">Detail</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Form Tambah / Edit Contact -->
<div class="card <?= $editContact ? '' : 'hidden' ?>" id="contactFormPanel">
    <div class="card-header">
        <h3><?= $editContact ? 'Edit Contact: ' . e($editContact['contact_code']) : 'Tambah Contact Baru (Master Data)' ?></h3>
        <?php if ($editContact): ?><a href="contacts.php" class="btn btn-sm btn-secondary">Batal</a><?php endif; ?>
    </div>
    <form method="POST" action="contacts.php" class="form-stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editContact ? 'update' : 'create' ?>">
        <?php if ($editContact): ?><input type="hidden" name="contact_id" value="<?= (int)$editContact['contact_id'] ?>"><?php endif; ?>

        <div class="form-grid-3">
            <div class="form-group">
                <label>Tipe Contact *</label>
                <select name="contact_type" id="contactTypeSelect">
                    <option value="Company" <?= ($editContact['contact_type'] ?? 'Company') === 'Company' ? 'selected' : '' ?>>Company</option>
                    <option value="Individual" <?= ($editContact['contact_type'] ?? '') === 'Individual' ? 'selected' : '' ?>>Individual</option>
                </select>
            </div>
            <div class="form-group">
                <label>Nama Perusahaan (Company Name)</label>
                <input type="text" name="company_name" id="companyNameInput" value="<?= e($editContact['company_name'] ?? '') ?>" placeholder="PT / CV / Instansi">
            </div>
            <div class="form-group">
                <label>Status Siklus (Lifecycle) *</label>
                <select name="lifecycle_status">
                    <option value="Prospect" <?= ($editContact['lifecycle_status'] ?? 'Prospect') === 'Prospect' ? 'selected' : '' ?>>Prospect (Calon Pelanggan)</option>
                    <option value="Customer" <?= ($editContact['lifecycle_status'] ?? '') === 'Customer' ? 'selected' : '' ?>>Customer (Pelanggan Aktif)</option>
                </select>
            </div>
        </div>

        <div class="form-grid-3">
            <div class="form-group">
                <label>Contact Person (Nama PIC) *</label>
                <input type="text" name="contact_person" value="<?= e($editContact['contact_person'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label>Jabatan (Job Title)</label>
                <input type="text" name="job_title" value="<?= e($editContact['job_title'] ?? '') ?>" placeholder="Owner / Manager / Purchasing">
            </div>
            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" value="<?= e($editContact['email'] ?? '') ?>" placeholder="nama@perusahaan.co.id">
            </div>
        </div>

        <div class="form-grid-3">
            <div class="form-group">
                <label>No. Telepon *</label>
                <input type="text" name="phone" value="<?= e($editContact['phone'] ?? '') ?>" placeholder="08xx-xxxx-xxxx" required>
            </div>
            <div class="form-group">
                <label>WhatsApp</label>
                <input type="text" name="whatsapp" value="<?= e($editContact['whatsapp'] ?? '') ?>" placeholder="628xxxxxxxxxx">
            </div>
            <div class="form-group">
                <label>Website</label>
                <input type="url" name="website" value="<?= e($editContact['website'] ?? '') ?>" placeholder="https://contoh.co.id">
            </div>
        </div>

        <div class="form-grid-3">
            <div class="form-group">
                <label>Industri</label>
                <input type="text" name="industry" value="<?= e($editContact['industry'] ?? '') ?>" placeholder="Manufaktur / Retail / IT / F&B">
            </div>
            <div class="form-group">
                <label>Sumber Contact (Source)</label>
                <input type="text" name="source" value="<?= e($editContact['source'] ?? '') ?>" placeholder="Website / Referral / LinkedIn / Event">
            </div>
            <?php if ($role === 'Admin'): ?>
            <div class="form-group">
                <label>Sales Penanggung Jawab</label>
                <select name="assigned_sales_id">
                    <option value="">-- Belum Ditugaskan --</option>
                    <?php foreach ($salesUsers as $su): ?>
                        <option value="<?= (int)$su['user_id'] ?>" <?= (int)($editContact['assigned_sales_id'] ?? 0) === (int)$su['user_id'] ? 'selected' : '' ?>>
                            <?= e($su['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Alamat Lengkap</label>
            <textarea name="address" rows="2" placeholder="Jalan, nomor, gedung..."><?= e($editContact['address'] ?? '') ?></textarea>
        </div>

        <div class="form-grid-3">
            <div class="form-group">
                <label>Kota (City)</label>
                <input type="text" name="city" value="<?= e($editContact['city'] ?? '') ?>" placeholder="Semarang / Jakarta / Surakarta">
            </div>
            <div class="form-group">
                <label>Provinsi (Province)</label>
                <input type="text" name="province" value="<?= e($editContact['province'] ?? '') ?>" placeholder="Jawa Tengah">
            </div>
            <div class="form-group">
                <label>Kode Pos &amp; Negara</label>
                <div style="display:flex;gap:8px;">
                    <input type="text" name="postal_code" value="<?= e($editContact['postal_code'] ?? '') ?>" placeholder="Kode Pos" style="max-width:110px;">
                    <input type="text" name="country" value="<?= e($editContact['country'] ?? 'Indonesia') ?>" placeholder="Negara">
                </div>
            </div>
        </div>

        <div class="form-group">
            <label>Catatan (Notes)</label>
            <textarea name="notes" rows="2" placeholder="Catatan tambahan mengenai prospect/customer ini..."><?= e($editContact['notes'] ?? '') ?></textarea>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= $editContact ? 'Simpan Perubahan' : 'Simpan Contact' ?></button>
        </div>
    </form>
</div>

<!-- Tabel Daftar Contacts -->
<div class="card">
    <div class="card-header">
        <h3>Daftar Contacts (<?= $totalRows ?>)</h3>
        <span class="text-muted small">Data master Prospect &amp; Customer (tanpa duplikasi)</span>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Perusahaan / Contact Person</th>
                    <th>Kontak</th>
                    <th>Lokasi &amp; Industri</th>
                    <th>Status</th>
                    <th>Leads</th>
                    <th>Sales PIC</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($contacts)): ?>
                    <tr><td colspan="8" class="text-center text-muted">Belum ada data contact.</td></tr>
                <?php else: ?>
                    <?php foreach ($contacts as $c): ?>
                        <tr>
                            <td>
                                <code><?= e($c['contact_code']) ?></code>
                                <div class="text-muted small"><?= e($c['contact_type']) ?></div>
                            </td>
                            <td>
                                <strong><?= e($c['company_name'] ?: $c['contact_person']) ?></strong>
                                <div class="text-muted small">
                                    <?= e($c['contact_person']) ?><?= $c['job_title'] ? ' &bull; ' . e($c['job_title']) : '' ?>
                                </div>
                            </td>
                            <td>
                                <div><?= e($c['phone']) ?></div>
                                <div class="text-muted small"><?= e($c['email'] ?: '-') ?></div>
                            </td>
                            <td>
                                <div><?= e($c['city'] ?: '-') ?></div>
                                <div class="text-muted small"><?= e($c['industry'] ?: '-') ?></div>
                            </td>
                            <td>
                                <span class="badge <?= status_badge_class($c['lifecycle_status']) ?>"><?= e($c['lifecycle_status']) ?></span>
                            </td>
                            <td><strong><?= (int)$c['total_leads'] ?></strong></td>
                            <td><?= e($c['sales_name'] ?: '-') ?></td>
                            <td class="actions-cell">
                                <?php $rowWaUrl = wa_url($c['whatsapp'] ?: $c['phone']); ?>
                                <?php if ($rowWaUrl): ?>
                                    <a href="<?= e($rowWaUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-wa" title="Chat WhatsApp"><i class="bi bi-whatsapp"></i> Chat WA</a>
                                <?php endif; ?>
                                <a href="contacts.php?view=<?= (int)$c['contact_id'] ?>" class="btn btn-sm btn-secondary">Detail</a>
                                <a href="contacts.php?edit=<?= (int)$c['contact_id'] ?>" class="btn btn-sm btn-secondary">Edit</a>
                                <?php if (has_role(['Admin'])): ?>
                                    <form method="POST" action="contacts.php" class="inline-form" onsubmit="return confirm('Hapus contact ini beserta seluruh lead dan follow-up terkait?')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="contact_id" value="<?= (int)$c['contact_id'] ?>">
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
                <a href="contacts.php?<?= e(http_build_query(array_merge($filterQuery, ['page' => $page - 1]))) ?>" class="btn btn-sm btn-secondary">&laquo; Prev</a>
            <?php else: ?>
                <span class="btn btn-sm btn-secondary disabled">&laquo; Prev</span>
            <?php endif; ?>

            <?php if ($page < $totalPages): ?>
                <a href="contacts.php?<?= e(http_build_query(array_merge($filterQuery, ['page' => $page + 1]))) ?>" class="btn btn-sm btn-secondary">Next &raquo;</a>
            <?php else: ?>
                <span class="btn btn-sm btn-secondary disabled">Next &raquo;</span>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
