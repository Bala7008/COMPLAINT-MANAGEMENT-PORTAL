<?php
/**
 * Staff: Assigned Complaints List with Search, Filters & Pagination
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

require_role(['staff']);
$user       = current_user();
$pdo        = get_db();
$uid        = (int)$user['id'];
$categories = get_active_categories();

$search    = trim((string)($_GET['q'] ?? ''));
$statusFlt = trim((string)($_GET['status'] ?? ''));
$prioFlt   = trim((string)($_GET['priority'] ?? ''));
$catFlt    = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT) ?: 0;
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = ITEMS_PER_PAGE;

$conditions = ['ca.staff_id = :uid', 'ca.is_current = 1'];
$params     = [':uid' => $uid];

if ($search !== '') {
    $conditions[] = '(c.reference_number LIKE :q1 OR c.subject LIKE :q2 OR c.location LIKE :q3)';
    $like = '%' . $search . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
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

$whereSql = implode(' AND ', $conditions);

$cntStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM complaint_assignments ca
     INNER JOIN complaints c ON c.id = ca.complaint_id
     WHERE {$whereSql}"
);
$cntStmt->execute($params);
$totalRows  = (int)$cntStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT c.id, c.reference_number, c.subject, c.location, c.status, c.priority,
            c.is_anonymous, c.created_at, ca.assigned_at,
            cat.name AS category_name, cat.icon AS category_icon,
            u.full_name AS student_name
     FROM complaint_assignments ca
     INNER JOIN complaints c ON c.id = ca.complaint_id
     INNER JOIN complaint_categories cat ON cat.id = c.category_id
     INNER JOIN users u ON u.id = c.student_id
     WHERE {$whereSql}
     ORDER BY
        CASE WHEN c.status IN ('Reopened','Assigned','In Progress') THEN 0 ELSE 1 END,
        FIELD(c.priority, 'Urgent', 'High', 'Medium', 'Low'),
        ca.assigned_at DESC
     LIMIT :lim OFFSET :off"
);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $offset, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$pageTitle = 'Assigned Complaints';
$activeNav = 'assigned';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="card border-0 shadow-sm mb-4 no-print">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= e($search) ?>"
                       placeholder="Ref ID, subject, location...">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Category</label>
                <select name="category" class="form-select form-select-sm">
                    <option value="">All Categories</option>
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
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="bi bi-funnel me-1"></i>Filter</button>
                <a href="<?= e(url('staff/assigned_complaints.php')) ?>" class="btn btn-outline-secondary btn-sm" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <span class="fw-bold text-navy small">Showing <?= count($rows) ?> of <?= $totalRows ?> assigned complaint(s)</span>
        <button type="button" class="btn btn-sm btn-outline-secondary no-print" data-print-page>
            <i class="bi bi-printer me-1"></i>Print List
        </button>
    </div>
    <div class="card-body p-0">
        <?php if (empty($rows)): ?>
            <div class="text-center py-5 text-muted small">
                <i class="bi bi-inbox fs-1"></i>
                <p class="mt-2 mb-0">No assigned complaints match your filter.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Reference</th>
                            <th>Subject &amp; Location</th>
                            <th>Category</th>
                            <th>Student</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Assigned</th>
                            <th class="text-end pe-3 no-print">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="ps-3 font-monospace small fw-semibold text-primary"><?= e($r['reference_number']) ?></td>
                                <td>
                                    <div class="fw-semibold small text-navy text-truncate" style="max-width: 240px;">
                                        <?= e($r['subject']) ?>
                                    </div>
                                    <?php if (!empty($r['location'])): ?>
                                        <div class="extra-small text-muted"><i class="bi bi-geo-alt me-1"></i><?= e($r['location']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted text-nowrap">
                                    <i class="bi <?= e($r['category_icon']) ?> me-1"></i><?= e($r['category_name']) ?>
                                </td>
                                <td class="small">
                                    <?= (int)$r['is_anonymous'] === 1 ? '<span class="text-muted fst-italic">Confidential</span>' : e($r['student_name']) ?>
                                </td>
                                <td><?= render_priority_badge((string)$r['priority']) ?></td>
                                <td><?= render_status_badge((string)$r['status']) ?></td>
                                <td class="small text-muted text-nowrap"><?= e(format_datetime((string)$r['assigned_at'], 'd M Y')) ?></td>
                                <td class="text-end pe-3 no-print">
                                    <a href="<?= e(url('staff/view_complaint.php?id=' . (int)$r['id'])) ?>" class="btn btn-sm btn-primary">
                                        Open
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
