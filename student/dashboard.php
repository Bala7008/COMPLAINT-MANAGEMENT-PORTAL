<?php
/**
 * Student Dashboard
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

require_role(['student']);
$user = current_user();
$pdo  = get_db();
$uid  = (int)$user['id'];

// Dashboard KPIs strictly from MySQL
$statsStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status IN ('Submitted','Under Review','Assigned','Reopened') THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END) AS in_progress,
        SUM(CASE WHEN status = 'Resolved' THEN 1 ELSE 0 END) AS resolved,
        SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) AS rejected
     FROM complaints
     WHERE student_id = :uid"
);
$statsStmt->execute([':uid' => $uid]);
$stats = $statsStmt->fetch() ?: ['total' => 0, 'pending' => 0, 'in_progress' => 0, 'resolved' => 0, 'rejected' => 0];

// Recent 6 complaints
$recentStmt = $pdo->prepare(
    'SELECT c.id, c.reference_number, c.subject, c.status, c.priority, c.created_at, c.updated_at,
            cat.name AS category_name, cat.icon AS category_icon
     FROM complaints c
     INNER JOIN complaint_categories cat ON cat.id = c.category_id
     WHERE c.student_id = :uid
     ORDER BY c.created_at DESC, c.id DESC
     LIMIT 6'
);
$recentStmt->execute([':uid' => $uid]);
$recentComplaints = $recentStmt->fetchAll();

// Recent unread notifications
$recentNotifStmt = $pdo->prepare(
    'SELECT n.*, c.reference_number
     FROM notifications n
     LEFT JOIN complaints c ON c.id = n.complaint_id
     WHERE n.user_id = :uid
     ORDER BY n.created_at DESC, n.id DESC
     LIMIT 4'
);
$recentNotifStmt->execute([':uid' => $uid]);
$recentNotifs = $recentNotifStmt->fetchAll();

$pageTitle = 'Student Dashboard';
$activeNav = 'dashboard';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- Welcome Banner -->
<div class="card border-0 shadow-sm welcome-banner text-white mb-4">
    <div class="card-body p-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <div>
            <div class="extra-small text-uppercase text-white-50 fw-semibold mb-1">
                <?= e($user['department']) ?> &bull; Roll No: <?= e($user['roll_or_emp_id'] ?: 'N/A') ?>
                <?php if (!empty($user['year_of_study'])): ?> &bull; Year <?= (int)$user['year_of_study'] ?><?php endif; ?>
            </div>
            <h2 class="h4 fw-bold mb-1">Welcome back, <?= e($user['full_name']) ?>!</h2>
            <p class="small text-white-75 mb-0">Submit a new grievance, check progress timelines, or respond to staff updates below.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="<?= e(url('student/submit_complaint.php')) ?>" class="btn btn-warning text-dark fw-semibold">
                <i class="bi bi-plus-circle me-1"></i> Submit Complaint
            </a>
            <a href="<?= e(url('student/track_complaint.php')) ?>" class="btn btn-outline-light">
                <i class="bi bi-search me-1"></i> Track by ID
            </a>
        </div>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm kpi-card h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="kpi-label">Total Submitted</div>
                    <div class="kpi-value text-navy"><?= (int)$stats['total'] ?></div>
                    <div class="extra-small text-muted">All-time records</div>
                </div>
                <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-journal-text"></i></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm kpi-card h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="kpi-label">Pending</div>
                    <div class="kpi-value text-warning-emphasis"><?= (int)$stats['pending'] ?></div>
                    <div class="extra-small text-muted">Submitted / Review / Assigned</div>
                </div>
                <div class="kpi-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-hourglass-split"></i></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm kpi-card h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="kpi-label">In Progress</div>
                    <div class="kpi-value text-info-emphasis"><?= (int)$stats['in_progress'] ?></div>
                    <div class="extra-small text-muted">Actively being resolved</div>
                </div>
                <div class="kpi-icon bg-info-subtle text-info-emphasis"><i class="bi bi-gear-wide-connected"></i></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm kpi-card h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="kpi-label">Resolved</div>
                    <div class="kpi-value text-success"><?= (int)$stats['resolved'] ?></div>
                    <div class="extra-small text-muted"><?= (int)$stats['rejected'] ?> rejected</div>
                </div>
                <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-check-circle-fill"></i></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Recent Complaints -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0 fw-bold text-navy fs-6">Recently Submitted Complaints</h5>
                <a href="<?= e(url('student/history.php')) ?>" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($recentComplaints)): ?>
                    <div class="text-center py-5">
                        <i class="bi bi-inbox fs-1 text-muted"></i>
                        <p class="mt-2 mb-3 text-muted small">You haven't submitted any complaints yet.</p>
                        <a href="<?= e(url('student/submit_complaint.php')) ?>" class="btn btn-primary btn-sm">
                            <i class="bi bi-plus-circle me-1"></i> Submit Your First Complaint
                        </a>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Reference</th>
                                    <th>Subject &amp; Category</th>
                                    <th>Status</th>
                                    <th>Submitted</th>
                                    <th class="text-end pe-3">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentComplaints as $c): ?>
                                    <tr>
                                        <td class="ps-3">
                                            <span class="font-monospace fw-semibold small text-primary"><?= e($c['reference_number']) ?></span>
                                        </td>
                                        <td>
                                            <div class="fw-semibold small text-navy text-truncate" style="max-width: 260px;">
                                                <?= e($c['subject']) ?>
                                            </div>
                                            <div class="extra-small text-muted">
                                                <i class="bi <?= e($c['category_icon']) ?> me-1"></i><?= e($c['category_name']) ?>
                                            </div>
                                        </td>
                                        <td><?= render_status_badge((string)$c['status']) ?></td>
                                        <td class="small text-muted text-nowrap"><?= e(format_datetime((string)$c['created_at'], 'd M Y')) ?></td>
                                        <td class="text-end pe-3">
                                            <a href="<?= e(url('student/track_complaint.php?ref=' . urlencode((string)$c['reference_number']))) ?>"
                                               class="btn btn-sm btn-outline-secondary">Track</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right Column: Quick Track + Notifications -->
    <div class="col-lg-4 d-grid gap-4 align-content-start">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h5 class="card-title mb-0 fw-bold text-navy fs-6">Quick Track</h5>
            </div>
            <div class="card-body">
                <form action="<?= e(url('student/track_complaint.php')) ?>" method="GET">
                    <label for="quickRef" class="form-label small text-muted">Enter complaint reference number</label>
                    <div class="input-group">
                        <input type="text" class="form-control font-monospace" id="quickRef" name="ref"
                               placeholder="CMP-2026-0001" required>
                        <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i></button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0 fw-bold text-navy fs-6">Latest Updates</h5>
                <a href="<?= e(url('notifications.php')) ?>" class="extra-small fw-semibold text-decoration-none">View all</a>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($recentNotifs)): ?>
                    <div class="p-3 text-center small text-muted">No updates yet.</div>
                <?php else: ?>
                    <?php foreach ($recentNotifs as $n): ?>
                        <a href="<?= e(!empty($n['complaint_id']) ? url('student/track_complaint.php?id=' . (int)$n['complaint_id']) : url('notifications.php')) ?>"
                           class="list-group-item list-group-item-action py-2 px-3 <?= (int)$n['is_read'] === 0 ? 'bg-primary-subtle bg-opacity-25' : '' ?>">
                            <div class="d-flex justify-content-between gap-2">
                                <span class="small fw-semibold text-navy text-truncate"><?= e($n['title']) ?></span>
                                <span class="extra-small text-muted flex-shrink-0"><?= e(time_ago((string)$n['created_at'])) ?></span>
                            </div>
                            <div class="extra-small text-muted text-truncate"><?= e($n['message']) ?></div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
