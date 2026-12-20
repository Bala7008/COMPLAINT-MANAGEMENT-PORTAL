<?php
/**
 * Student: Complete Complaint History with Search, Filters & Pagination
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

require_role(['student']);
$user       = current_user();
$pdo        = get_db();
$uid        = (int)$user['id'];
$categories = get_active_categories();

$search     = trim((string)($_GET['q'] ?? ''));
$statusFlt  = trim((string)($_GET['status'] ?? ''));
$catFlt     = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT) ?: 0;
$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = ITEMS_PER_PAGE;

$conditions = ['c.student_id = :uid'];
$params     = [':uid' => $uid];

if ($search !== '') {
    $conditions[] = '(c.reference_number LIKE :q1 OR c.subject LIKE :q2 OR c.description LIKE :q3)';
    $like = '%' . $search . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
}
if ($statusFlt !== '' && in_array($statusFlt, COMPLAINT_STATUSES, true)) {
    $conditions[] = 'c.status = :status';
    $params[':status'] = $statusFlt;
}
if ($catFlt > 0) {
    $conditions[] = 'c.category_id = :cat';
    $params[':cat'] = $catFlt;
}

$whereSql = implode(' AND ', $conditions);

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM complaints c WHERE {$whereSql}");
$cntStmt->execute($params);
$totalRows  = (int)$cntStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$sql = "SELECT c.id, c.reference_number, c.subject, c.status, c.priority, c.created_at, c.updated_at,
               cat.name AS category_name, cat.icon AS category_icon
        FROM complaints c
        INNER JOIN complaint_categories cat ON cat.id = c.category_id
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

$pageTitle = 'Complaint History';
$activeNav = 'history';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="card border-0 shadow-sm mb-4 no-print">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= e($search) ?>"
                       placeholder="Ref ID, subject, or keyword...">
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
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <?php foreach (COMPLAINT_STATUSES as $st): ?>
                        <option value="<?= e($st) ?>" <?= $statusFlt === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="bi bi-funnel me-1"></i>Filter</button>
                <a href="<?= e(url('student/history.php')) ?>" class="btn btn-outline-secondary btn-sm" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <span class="fw-bold text-navy small">Showing <?= count($rows) ?> of <?= $totalRows ?> complaint(s)</span>
        <a href="<?= e(url('student/submit_complaint.php')) ?>" class="btn btn-sm btn-primary no-print">
            <i class="bi bi-plus-lg me-1"></i> New Complaint
        </a>
    </div>
    <div class="card-body p-0">
        <?php if (empty($rows)): ?>
            <div class="text-center py-5">
                <i class="bi bi-journal-x fs-1 text-muted"></i>
                <h6 class="mt-2 fw-semibold text-navy">No matching complaints found</h6>
                <p class="small text-muted mb-0">Try adjusting your filters or submit a new complaint.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Reference</th>
                            <th>Subject</th>
                            <th>Category</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Submitted</th>
                            <th>Updated</th>
                            <th class="text-end pe-3 no-print">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="ps-3 font-monospace small fw-semibold text-primary"><?= e($r['reference_number']) ?></td>
                                <td>
                                    <div class="fw-semibold small text-navy text-truncate" style="max-width: 260px;">
                                        <?= e($r['subject']) ?>
                                    </div>
                                </td>
                                <td class="small text-muted text-nowrap">
                                    <i class="bi <?= e($r['category_icon']) ?> me-1"></i><?= e($r['category_name']) ?>
                                </td>
                                <td><?= render_priority_badge((string)$r['priority']) ?></td>
                                <td><?= render_status_badge((string)$r['status']) ?></td>
                                <td class="small text-muted text-nowrap"><?= e(format_datetime((string)$r['created_at'], 'd M Y')) ?></td>
                                <td class="small text-muted text-nowrap"><?= e(time_ago((string)$r['updated_at'])) ?></td>
                                <td class="text-end pe-3 no-print">
                                    <a href="<?= e(url('student/track_complaint.php?ref=' . urlencode((string)$r['reference_number']))) ?>"
                                       class="btn btn-sm btn-outline-primary">View Details</a>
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
