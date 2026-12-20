<?php
/**
 * Staff Dashboard
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

require_role(['staff']);
$user = current_user();
$pdo  = get_db();
$uid  = (int)$user['id'];

$statsStmt = $pdo->prepare(
    "SELECT
        COUNT(DISTINCT c.id) AS total_assigned,
        SUM(CASE WHEN c.status IN ('Assigned','Reopened') THEN 1 ELSE 0 END) AS awaiting_action,
        SUM(CASE WHEN c.status = 'In Progress' THEN 1 ELSE 0 END) AS in_progress,
        SUM(CASE WHEN c.status = 'Resolved' THEN 1 ELSE 0 END) AS resolved,
        SUM(CASE WHEN c.priority = 'Urgent' AND c.status NOT IN ('Resolved','Rejected') THEN 1 ELSE 0 END) AS urgent_open
     FROM complaint_assignments ca
     INNER JOIN complaints c ON c.id = ca.complaint_id
     WHERE ca.staff_id = :uid AND ca.is_current = 1"
);
$statsStmt->execute([':uid' => $uid]);
$stats = $statsStmt->fetch() ?: ['total_assigned' => 0, 'awaiting_action' => 0, 'in_progress' => 0, 'resolved' => 0, 'urgent_open' => 0];

$recentStmt = $pdo->prepare(
    "SELECT c.id, c.reference_number, c.subject, c.status, c.priority, c.is_anonymous, c.created_at,
            cat.name AS category_name, cat.icon AS category_icon, cat.sla_hours,
            u.full_name AS student_name, ca.assigned_at
     FROM complaint_assignments ca
     INNER JOIN complaints c ON c.id = ca.complaint_id
     INNER JOIN complaint_categories cat ON cat.id = c.category_id
     INNER JOIN users u ON u.id = c.student_id
     WHERE ca.staff_id = :uid AND ca.is_current = 1
     ORDER BY
        CASE WHEN c.status IN ('Reopened','Assigned','In Progress') THEN 0 ELSE 1 END,
        FIELD(c.priority, 'Urgent', 'High', 'Medium', 'Low'),
        ca.assigned_at DESC
     LIMIT 8"
);
$recentStmt->execute([':uid' => $uid]);
$assignedList = $recentStmt->fetchAll();

$pageTitle = 'Staff Dashboard';
$activeNav = 'dashboard';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="card border-0 shadow-sm welcome-banner text-white mb-4">
    <div class="card-body p-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <div>
            <div class="extra-small text-uppercase text-white-50 fw-semibold mb-1">
                <?= e($user['department']) ?> &bull; <?= e($user['designation'] ?: 'Staff Member') ?>
            </div>
            <h2 class="h4 fw-bold mb-1">Welcome, <?= e($user['full_name']) ?></h2>
            <p class="small text-white-75 mb-0">Review assigned complaints, post progress updates, and record resolution notes.</p>
        </div>
        <a href="<?= e(url('staff/assigned_complaints.php')) ?>" class="btn btn-warning text-dark fw-semibold">
            <i class="bi bi-inbox me-1"></i> Open Work Queue
        </a>
    </div>
</div>

<!-- KPI Row -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm kpi-card h-100">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="kpi-label">Total Assigned</div>
                    <div class="kpi-value text-navy"><?= (int)$stats['total_assigned'] ?></div>
                    <div class="extra-small text-muted"><?= (int)$stats['urgent_open'] ?> urgent open</div>
                </div>
                <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-inbox-fill"></i></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm kpi-card h-100">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="kpi-label">Awaiting Action</div>
                    <div class="kpi-value text-warning-emphasis"><?= (int)$stats['awaiting_action'] ?></div>
                    <div class="extra-small text-muted">Assigned or reopened</div>
                </div>
                <div class="kpi-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-hourglass-split"></i></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm kpi-card h-100">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="kpi-label">In Progress</div>
                    <div class="kpi-value text-info-emphasis"><?= (int)$stats['in_progress'] ?></div>
                    <div class="extra-small text-muted">Work underway</div>
                </div>
                <div class="kpi-icon bg-info-subtle text-info-emphasis"><i class="bi bi-gear-wide-connected"></i></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm kpi-card h-100">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="kpi-label">Resolved</div>
                    <div class="kpi-value text-success"><?= (int)$stats['resolved'] ?></div>
                    <div class="extra-small text-muted">Closed successfully</div>
                </div>
                <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-check-circle-fill"></i></div>
            </div>
        </div>
    </div>
</div>

<!-- Priority Work Queue -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0 fw-bold text-navy fs-6">Priority Assigned Complaints</h5>
        <a href="<?= e(url('staff/assigned_complaints.php')) ?>" class="btn btn-sm btn-outline-primary">View All</a>
    </div>
    <div class="card-body p-0">
        <?php if (empty($assignedList)): ?>
            <div class="text-center py-5 text-muted small">
                <i class="bi bi-check2-circle fs-1 text-success"></i>
                <p class="mt-2 mb-0">No complaints are currently assigned to you.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Reference</th>
                            <th>Subject &amp; Category</th>
                            <th>Student</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Assigned</th>
                            <th class="text-end pe-3">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($assignedList as $c): ?>
                            <tr>
                                <td class="ps-3 font-monospace small fw-semibold text-primary"><?= e($c['reference_number']) ?></td>
                                <td>
                                    <div class="fw-semibold small text-navy text-truncate" style="max-width: 240px;">
                                        <?= e($c['subject']) ?>
                                    </div>
                                    <div class="extra-small text-muted">
                                        <i class="bi <?= e($c['category_icon']) ?> me-1"></i><?= e($c['category_name']) ?>
                                    </div>
                                </td>
                                <td class="small">
                                    <?= (int)$c['is_anonymous'] === 1 ? '<span class="text-muted fst-italic">Confidential</span>' : e($c['student_name']) ?>
                                </td>
                                <td><?= render_priority_badge((string)$c['priority']) ?></td>
                                <td><?= render_status_badge((string)$c['status']) ?></td>
                                <td class="small text-muted text-nowrap"><?= e(time_ago((string)$c['assigned_at'])) ?></td>
                                <td class="text-end pe-3">
                                    <a href="<?= e(url('staff/view_complaint.php?id=' . (int)$c['id'])) ?>" class="btn btn-sm btn-primary">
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
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
