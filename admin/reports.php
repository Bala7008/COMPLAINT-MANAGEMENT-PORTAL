<?php
/**
 * Admin: Filtered Reports, CSV Export & Print-Friendly View
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

require_role(['admin']);
$pdo        = get_db();
$categories = get_active_categories();
$staffList  = get_active_staff();

$fromDate  = trim((string)($_GET['from'] ?? ''));
$toDate    = trim((string)($_GET['to'] ?? ''));
$catFlt    = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT) ?: 0;
$statusFlt = trim((string)($_GET['status'] ?? ''));
$staffFlt  = trim((string)($_GET['staff'] ?? ''));
$export    = trim((string)($_GET['export'] ?? ''));

$conditions = ['1 = 1'];
$params     = [];

if ($fromDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $conditions[] = 'c.created_at >= :from_dt';
    $params[':from_dt'] = $fromDate . ' 00:00:00';
}
if ($toDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $conditions[] = 'c.created_at <= :to_dt';
    $params[':to_dt'] = $toDate . ' 23:59:59';
}
if ($catFlt > 0) {
    $conditions[] = 'c.category_id = :cat';
    $params[':cat'] = $catFlt;
}
if ($statusFlt !== '' && in_array($statusFlt, COMPLAINT_STATUSES, true)) {
    $conditions[] = 'c.status = :status';
    $params[':status'] = $statusFlt;
}
if ($staffFlt === 'unassigned') {
    $conditions[] = 'ca.staff_id IS NULL';
} elseif (ctype_digit($staffFlt) && (int)$staffFlt > 0) {
    $conditions[] = 'ca.staff_id = :staff_id';
    $params[':staff_id'] = (int)$staffFlt;
}

$whereSql = implode(' AND ', $conditions);

$sql = "SELECT c.id, c.reference_number, c.subject, c.location, c.priority, c.status,
               c.created_at, c.resolved_at, c.resolution_notes,
               TIMESTAMPDIFF(HOUR, c.created_at, c.resolved_at) AS resolution_hours,
               cat.name AS category_name,
               s.full_name AS student_name, s.roll_or_emp_id AS student_roll, s.department AS student_dept,
               st.full_name AS assigned_staff
        FROM complaints c
        INNER JOIN complaint_categories cat ON cat.id = c.category_id
        INNER JOIN users s ON s.id = c.student_id
        LEFT JOIN complaint_assignments ca ON ca.complaint_id = c.id AND ca.is_current = 1
        LEFT JOIN users st ON st.id = ca.staff_id
        WHERE {$whereSql}
        ORDER BY c.created_at DESC, c.id DESC";

$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->execute();
$rows = $stmt->fetchAll();

// Handle CSV Export (with formula-injection protection)
if ($export === 'csv') {
    $filename = 'complaint_report_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');

    $out = fopen('php://output', 'w');
    // UTF-8 BOM for proper Excel display
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, [
        'Reference Number',
        'Subject',
        'Category',
        'Location',
        'Priority',
        'Status',
        'Student Name',
        'Roll Number',
        'Department',
        'Assigned Staff',
        'Submitted At',
        'Resolved At',
        'Resolution Hours',
        'Resolution Notes',
    ]);

    foreach ($rows as $r) {
        fputcsv($out, [
            csv_safe($r['reference_number']),
            csv_safe($r['subject']),
            csv_safe($r['category_name']),
            csv_safe($r['location']),
            csv_safe($r['priority']),
            csv_safe($r['status']),
            csv_safe($r['student_name']),
            csv_safe($r['student_roll']),
            csv_safe($r['student_dept']),
            csv_safe($r['assigned_staff'] ?: 'Unassigned'),
            csv_safe($r['created_at']),
            csv_safe($r['resolved_at']),
            $r['resolution_hours'] !== null ? (string)$r['resolution_hours'] : '',
            csv_safe($r['resolution_notes']),
        ]);
    }
    fclose($out);
    exit;
}

// Compute summary statistics for filtered dataset
$total     = count($rows);
$resolved  = 0;
$pending   = 0;
$rejected  = 0;
$hoursList = [];
foreach ($rows as $r) {
    if ($r['status'] === 'Resolved') {
        $resolved++;
        if ($r['resolution_hours'] !== null) {
            $hoursList[] = (float)$r['resolution_hours'];
        }
    } elseif ($r['status'] === 'Rejected') {
        $rejected++;
    } else {
        $pending++;
    }
}
$avgHours = count($hoursList) > 0 ? round(array_sum($hoursList) / count($hoursList), 1) : 0.0;
$rate     = $total > 0 ? round(($resolved / $total) * 100, 1) : 0.0;

$pageTitle = 'Reports & Export';
$activeNav = 'reports';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="card border-0 shadow-sm mb-4 no-print">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">From Date</label>
                <input type="date" name="from" class="form-control form-control-sm" value="<?= e($fromDate) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">To Date</label>
                <input type="date" name="to" class="form-control form-control-sm" value="<?= e($toDate) ?>">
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
                <label class="form-label small fw-semibold mb-1">Staff</label>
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
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="bi bi-funnel me-1"></i>Apply</button>
                <a href="<?= e(url('admin/reports.php')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- Summary Strip -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm p-3">
            <div class="extra-small text-muted text-uppercase fw-semibold">Matching Tickets</div>
            <div class="fs-3 fw-bold text-navy"><?= $total ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm p-3">
            <div class="extra-small text-muted text-uppercase fw-semibold">Resolved (Rate)</div>
            <div class="fs-3 fw-bold text-success"><?= $resolved ?> <span class="fs-6 fw-normal text-muted">(<?= $rate ?>%)</span></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm p-3">
            <div class="extra-small text-muted text-uppercase fw-semibold">Active / Rejected</div>
            <div class="fs-3 fw-bold text-warning-emphasis"><?= $pending ?> <span class="fs-6 fw-normal text-danger">/ <?= $rejected ?></span></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm p-3">
            <div class="extra-small text-muted text-uppercase fw-semibold">Avg. Resolution Time</div>
            <div class="fs-3 fw-bold text-primary"><?= $avgHours ?><span class="fs-6 fw-normal"> hrs</span></div>
        </div>
    </div>
</div>

<!-- Report Table -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h6 class="fw-bold text-navy mb-0">Complaint Report Dataset (<?= $total ?> records)</h6>
        <div class="d-flex gap-2 no-print">
            <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-success btn-sm">
                <i class="bi bi-filetype-csv me-1"></i>Download CSV
            </a>
            <button type="button" class="btn btn-outline-secondary btn-sm" data-print-page>
                <i class="bi bi-printer me-1"></i>Print Report
            </button>
        </div>
    </div>
    <div class="card-body p-0">
        <?php if (empty($rows)): ?>
            <div class="text-center py-5 text-muted small">No complaints matched the selected report criteria.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm table-striped align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Ref ID</th>
                            <th>Subject</th>
                            <th>Category</th>
                            <th>Student</th>
                            <th>Assigned Staff</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Submitted</th>
                            <th class="pe-3 text-end">Turnaround</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="ps-3 font-monospace small fw-semibold text-nowrap"><?= e($r['reference_number']) ?></td>
                                <td class="small" style="max-width: 240px;"><?= e($r['subject']) ?></td>
                                <td class="small text-nowrap"><?= e($r['category_name']) ?></td>
                                <td class="small text-nowrap">
                                    <?= e($r['student_name']) ?>
                                    <div class="extra-small text-muted"><?= e($r['student_roll'] ?: '') ?></div>
                                </td>
                                <td class="small text-nowrap"><?= e($r['assigned_staff'] ?: 'Unassigned') ?></td>
                                <td><?= render_priority_badge((string)$r['priority']) ?></td>
                                <td><?= render_status_badge((string)$r['status']) ?></td>
                                <td class="extra-small text-nowrap"><?= e(format_datetime((string)$r['created_at'], 'd M Y')) ?></td>
                                <td class="pe-3 text-end small text-nowrap">
                                    <?= $r['resolution_hours'] !== null ? ((int)$r['resolution_hours'] . ' hrs') : '—' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
