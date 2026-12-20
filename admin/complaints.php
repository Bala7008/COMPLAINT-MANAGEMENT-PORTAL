<?php
/**
 * Admin: All Complaints Management (Search, Multi-Filter, Pagination)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

require_role(['admin']);
$pdo        = get_db();
$categories = get_active_categories();
$staffList  = get_active_staff();

$search    = trim((string)($_GET['q'] ?? ''));
$statusFlt = trim((string)($_GET['status'] ?? ''));
$prioFlt   = trim((string)($_GET['priority'] ?? ''));
$catFlt    = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT) ?: 0;
$staffFlt  = trim((string)($_GET['staff'] ?? ''));
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = ITEMS_PER_PAGE;

$conditions = ['1 = 1'];
$params     = [];

if ($search !== '') {
    $conditions[] = '(c.reference_number LIKE :q1 OR c.subject LIKE :q2 OR s.full_name LIKE :q3 OR s.roll_or_emp_id LIKE :q4)';
    $like = '%' . $search . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
    $params[':q4'] = $like;
}
if ($statusFlt !== '' && in_array($statusFlt, COMPLAINT_STATUSES, true)) {
    $conditions[] = 'c.status = :status';
    $params[':status'] = $statusFlt;
}
if ($prioFlt !== '' && in_array($prioFlt, COMPLAINT_PRIORITIES, true)) {
    $conditions[] = 'c.priority = :prio';
    $params[':prio'] = $prioFlt;
}
if ($catFlt > 0) {
    $conditions[] = 'c.category_id = :cat';
    $params[':cat'] = $catFlt;
}
if ($staffFlt === 'unassigned') {
    $conditions[] = 'ca.staff_id IS NULL';
} elseif (ctype_digit($staffFlt) && (int)$staffFlt > 0) {
    $conditions[] = 'ca.staff_id = :staff_id';
    $params[':staff_id'] = (int)$staffFlt;
}

$whereSql = implode(' AND ', $conditions);

$fromSql = 'FROM complaints c
            INNER JOIN complaint_categories cat ON cat.id = c.category_id
            INNER JOIN users s ON s.id = c.student_id
            LEFT JOIN complaint_assignments ca ON ca.complaint_id = c.id AND ca.is_current = 1
            LEFT JOIN users st ON st.id = ca.staff_id';

$cntStmt = $pdo->prepare("SELECT COUNT(*) {$fromSql} WHERE {$whereSql}");
$cntStmt->execute($params);
$totalRows  = (int)$cntStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$sql = "SELECT c.id, c.reference_number, c.subject, c.status, c.priority, c.is_anonymous,
               c.created_at, c.updated_at,
               cat.name AS category_name, cat.icon AS category_icon,
               s.full_name AS student_name, s.roll_or_emp_id AS student_roll,
               st.full_name AS staff_name
        {$fromSql}
        WHERE {$whereSql}
        ORDER BY c.created_at DESC, c.id DESC
        LIMIT :lim OFFSET :off";

$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $offset, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$pageTitle = 'All Complaints';
$activeNav = 'complaints';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="card border-0 shadow-sm mb-4 no-print">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= e($search) ?>"
                       placeholder="Ref ID, subject, student, roll...">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Category</label>
                <select name="category" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= $catFlt === (int)$cat['id'] ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach (COMPLAINT_STATUSES as $st): ?>
                        <option value="<?= e($st) ?>" <?= $statusFlt === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Priority</label>
                <select name="priority" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach (COMPLAINT_PRIORITIES as $p): ?>
                        <option value="<?= e($p) ?>" <?= $prioFlt === $p ? 'selected' : '' ?>><?= e($p) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Assigned Staff</label>
                <select name="staff" class="form-select form-select-sm">
                    <option value="">Anyone</option>
                    <option value="unassigned" <?= $staffFlt === 'unassigned' ? 'selected' : '' ?>>Unassigned</option>
                    <?php foreach ($staffList as $st): ?>
                        <option value="<?= (int)$st['id'] ?>" <?= $staffFlt === (string)$st['id'] ? 'selected' : '' ?>>
                            <?= e($st['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1" title="Filter"><i class="bi bi-funnel"></i></button>
                <a href="<?= e(url('admin/complaints.php')) ?>" class="btn btn-outline-secondary btn-sm" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span class="fw-bold text-navy small">Showing <?= count($rows) ?> of <?= $totalRows ?> complaint(s)</span>
        <div class="d-flex gap-2 no-print">
            <a href="<?= e(url('admin/reports.php?' . http_build_query(['category' => $catFlt ?: '', 'status' => $statusFlt, 'staff' => $staffFlt, 'export' => 'csv']))) ?>"
               class="btn btn-sm btn-outline-success">
                <i class="bi bi-filetype-csv me-1"></i>Export CSV
            </a>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-print-page>
                <i class="bi bi-printer me-1"></i>Print
            </button>
        </div>
    </div>
    <div class="card-body p-0">
        <?php if (empty($rows)): ?>
            <div class="text-center py-5 text-muted small">
                <i class="bi bi-search fs-1"></i>
                <p class="mt-2 mb-0">No complaints matched your search criteria.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Reference</th>
                            <th>Subject</th>
                            <th>Student</th>
                            <th>Category</th>
                            <th>Staff</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Submitted</th>
                            <th class="text-end pe-3 no-print">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="ps-3 font-monospace small fw-semibold text-primary text-nowrap"><?= e($r['reference_number']) ?></td>
                                <td>
                                    <div class="fw-semibold small text-navy text-truncate" style="max-width: 220px;">
                                        <?= e($r['subject']) ?>
                                    </div>
                                    <?php if ((int)$r['is_anonymous'] === 1): ?>
                                        <span class="badge bg-dark-subtle text-dark-emphasis extra-small"><i class="bi bi-incognito me-1"></i>Confidential</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <div><?= e($r['student_name']) ?></div>
                                    <div class="extra-small text-muted"><?= e($r['student_roll'] ?: '') ?></div>
                                </td>
                                <td class="small text-muted text-nowrap"><?= e($r['category_name']) ?></td>
                                <td class="small"><?= $r['staff_name'] ? e($r['staff_name']) : '<span class="badge bg-warning-subtle text-warning-emphasis">Unassigned</span>' ?></td>
                                <td><?= render_priority_badge((string)$r['priority']) ?></td>
                                <td><?= render_status_badge((string)$r['status']) ?></td>
                                <td class="small text-muted text-nowrap"><?= e(format_datetime((string)$r['created_at'], 'd M Y')) ?></td>
                                <td class="text-end pe-3 no-print">
                                    <a href="<?= e(url('admin/view_complaint.php?id=' . (int)$r['id'])) ?>" class="btn btn-sm btn-primary">
                                        Manage
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2 no-print">
            <span class="small text-muted">Page <?= $page ?> of <?= $totalPages ?></span>
            <?= render_pagination($page, $totalPages) ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
