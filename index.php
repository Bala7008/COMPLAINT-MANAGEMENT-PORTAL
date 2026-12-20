<?php
/**
 * Public Landing Page — College Complaint Management Portal
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    redirect_by_role();
}

// Fetch live public aggregate transparency metrics safely from MySQL
$stats = [
    'total'     => 0,
    'resolved'  => 0,
    'rate'      => 0,
    'avg_hours' => 0,
];
$categories = [];

try {
    $pdo = get_db();
    $row = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'Resolved' THEN 1 ELSE 0 END) AS resolved,
            AVG(CASE WHEN status = 'Resolved' AND resolved_at IS NOT NULL
                     THEN TIMESTAMPDIFF(HOUR, created_at, resolved_at) END) AS avg_hours
         FROM complaints"
    )->fetch();

    if ($row) {
        $stats['total']     = (int)($row['total'] ?? 0);
        $stats['resolved']  = (int)($row['resolved'] ?? 0);
        $stats['rate']      = $stats['total'] > 0 ? (int)round(($stats['resolved'] / $stats['total']) * 100) : 0;
        $stats['avg_hours'] = $row['avg_hours'] !== null ? round((float)$row['avg_hours'], 1) : 0;
    }

    $categories = get_active_categories();
} catch (Throwable) {
    // Allow landing page to render gracefully if DB isn't initialized yet
}

$pageTitle = 'Home';
$bodyClass = 'd-flex flex-column min-vh-100';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Hero Section -->
<section class="hero-section text-white">
    <div class="container py-5">
        <div class="row align-items-center g-5 py-lg-4">
            <div class="col-lg-7">
                <span class="badge rounded-pill bg-warning text-dark fw-semibold px-3 py-2 mb-3">
                    <i class="bi bi-shield-check me-1"></i> Official Grievance Redressal Portal
                </span>
                <h1 class="display-5 fw-bold lh-sm mb-3">
                    Transparent Campus Complaint Resolution for Every Student
                </h1>
                <p class="lead text-white-75 mb-4">
                    Submit grievances online across infrastructure, hostel, academics, Wi-Fi, and safety. Track every status update in real time until final resolution.
                </p>
                <div class="d-flex flex-wrap gap-3">
                    <a href="<?= e(url('register.php')) ?>" class="btn btn-warning btn-lg px-4 fw-semibold text-dark shadow-sm">
                        <i class="bi bi-plus-circle me-1"></i> Register as Student
                    </a>
                    <a href="<?= e(url('login.php')) ?>" class="btn btn-outline-light btn-lg px-4">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Portal Sign In
                    </a>
                </div>
                <div class="d-flex flex-wrap gap-4 mt-4 pt-2 small text-white-75">
                    <span><i class="bi bi-lock-fill text-warning me-1"></i> Encrypted &amp; Secure</span>
                    <span><i class="bi bi-clock-history text-warning me-1"></i> Full Audit Timeline</span>
                    <span><i class="bi bi-bell-fill text-warning me-1"></i> Live Status Notifications</span>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="hero-panel p-4 rounded-4 shadow-lg">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="fw-semibold text-white">Live Resolution Snapshot</span>
                        <span class="badge bg-success-subtle text-success rounded-pill">MySQL Live</span>
                    </div>
                    <div class="row g-3" id="stats">
                        <div class="col-6">
                            <div class="hero-stat-tile">
                                <div class="fs-2 fw-bold text-white"><?= $stats['total'] ?></div>
                                <div class="extra-small text-white-50 text-uppercase fw-semibold">Complaints Logged</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="hero-stat-tile">
                                <div class="fs-2 fw-bold text-warning"><?= $stats['resolved'] ?></div>
                                <div class="extra-small text-white-50 text-uppercase fw-semibold">Resolved Cases</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="hero-stat-tile">
                                <div class="fs-2 fw-bold text-info"><?= $stats['rate'] ?>%</div>
                                <div class="extra-small text-white-50 text-uppercase fw-semibold">Resolution Rate</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="hero-stat-tile">
                                <div class="fs-2 fw-bold text-white"><?= $stats['avg_hours'] ?><span class="fs-6 fw-normal">h</span></div>
                                <div class="extra-small text-white-50 text-uppercase fw-semibold">Avg. Turnaround</div>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top border-white border-opacity-10 d-flex align-items-center gap-2 small text-white-75">
                        <i class="bi bi-info-circle text-warning"></i>
                        <span>Already filed a ticket? <a href="<?= e(url('login.php')) ?>" class="text-warning fw-semibold">Sign in to track by Reference ID</a>.</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Workflow Section -->
<section class="py-5 bg-white border-bottom" id="how-it-works">
    <div class="container py-2">
        <div class="text-center mb-5">
            <span class="text-primary fw-semibold text-uppercase small">Structured Workflow</span>
            <h2 class="fw-bold text-navy mt-1">How Your Complaint Moves Forward</h2>
            <p class="text-muted mx-auto" style="max-width: 600px;">
                Every grievance follows a transparent, timestamped workflow with clear ownership at every stage.
            </p>
        </div>

        <div class="row g-4">
            <?php
            $steps = [
                ['num' => '01', 'icon' => 'bi-send',                'title' => 'Submit Online',  'desc' => 'Select a category, describe the issue, set priority, and attach supporting images or documents.'],
                ['num' => '02', 'icon' => 'bi-search',              'title' => 'Admin Review',   'desc' => 'Grievance officers verify the complaint and move it to Under Review or request clarifications.'],
                ['num' => '03', 'icon' => 'bi-person-check',        'title' => 'Staff Assigned', 'desc' => 'The ticket is assigned to the responsible department staff with SLA target timelines.'],
                ['num' => '04', 'icon' => 'bi-check-circle-fill',   'title' => 'Resolved',       'desc' => 'Resolution notes are recorded. Students receive notifications and may reopen if unresolved.'],
            ];
            foreach ($steps as $s):
            ?>
            <div class="col-md-6 col-lg-3">
                <div class="card h-100 border-0 shadow-sm workflow-card p-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="workflow-icon"><i class="bi <?= e($s['icon']) ?>"></i></span>
                            <span class="workflow-num"><?= e($s['num']) ?></span>
                        </div>
                        <h5 class="fw-bold text-navy h6"><?= e($s['title']) ?></h5>
                        <p class="small text-muted mb-0"><?= e($s['desc']) ?></p>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Categories Section -->
<section class="py-5 bg-portal-surface" id="categories">
    <div class="container py-2">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end mb-4 gap-2">
            <div>
                <span class="text-primary fw-semibold text-uppercase small">Coverage</span>
                <h2 class="fw-bold text-navy mt-1 mb-0">Complaint Categories</h2>
            </div>
            <a href="<?= e(url('register.php')) ?>" class="btn btn-outline-primary btn-sm">File a Complaint <i class="bi bi-arrow-right ms-1"></i></a>
        </div>

        <div class="row g-3">
            <?php foreach ($categories as $cat): ?>
                <div class="col-sm-6 col-lg-4 col-xl-3">
                    <div class="card h-100 border-0 shadow-sm category-tile">
                        <div class="card-body d-flex align-items-start gap-3">
                            <div class="cat-icon-box flex-shrink-0">
                                <i class="bi <?= e($cat['icon'] ?: 'bi-folder') ?>"></i>
                            </div>
                            <div>
                                <h6 class="fw-bold text-navy mb-1"><?= e($cat['name']) ?></h6>
                                <p class="extra-small text-muted mb-1"><?= e($cat['description']) ?></p>
                                <span class="badge bg-light text-muted border extra-small">SLA: <?= (int)$cat['sla_hours'] ?> hrs</span>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- CTA Band -->
<section class="py-5 bg-navy text-white">
    <div class="container text-center py-2">
        <h2 class="fw-bold mb-2">Ready to Report a Campus Issue?</h2>
        <p class="text-white-75 mb-4">Students, staff, and administrators can access their dedicated portal below.</p>
        <div class="d-flex justify-content-center gap-3 flex-wrap">
            <a href="<?= e(url('register.php')) ?>" class="btn btn-warning text-dark fw-semibold px-4">Student Registration</a>
            <a href="<?= e(url('login.php')) ?>" class="btn btn-outline-light px-4">Sign In to Portal</a>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
