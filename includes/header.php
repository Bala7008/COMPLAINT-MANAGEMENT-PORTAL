<?php
/**
 * Shared Application Header & Role-Based Sidebar Layout
 *
 * Expected optional variables before including:
 *   $pageTitle  (string)
 *   $activeNav  (string)  e.g. 'dashboard','submit','track','history','complaints','users','categories','reports','assigned','notifications'
 *   $loadCharts (bool)    set true to load Chart.js in footer
 *   $bodyClass  (string)  optional extra body class
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

start_secure_session();

$user       = current_user();
$pageTitle  = $pageTitle ?? APP_FULL_NAME;
$activeNav  = $activeNav ?? '';
$bodyClass  = $bodyClass ?? '';
$flashes    = get_flashes();

$notifSummary = ['count' => 0, 'items' => []];
if ($user) {
    $notifSummary = get_user_notifications_summary((int)$user['id'], 5);
}

$role = $user['role'] ?? null;

$navItems = [];
if ($role === 'student') {
    $navItems = [
        ['key' => 'dashboard',     'label' => 'Dashboard',         'icon' => 'bi-speedometer2',      'href' => 'student/dashboard.php'],
        ['key' => 'submit',        'label' => 'Submit Complaint',  'icon' => 'bi-plus-circle',       'href' => 'student/submit_complaint.php'],
        ['key' => 'track',         'label' => 'Track Complaint',   'icon' => 'bi-search',            'href' => 'student/track_complaint.php'],
        ['key' => 'history',       'label' => 'Complaint History', 'icon' => 'bi-clock-history',     'href' => 'student/history.php'],
        ['key' => 'notifications', 'label' => 'Notifications',     'icon' => 'bi-bell',              'href' => 'notifications.php', 'badge' => $notifSummary['count']],
    ];
} elseif ($role === 'staff') {
    $navItems = [
        ['key' => 'dashboard',     'label' => 'Dashboard',           'icon' => 'bi-speedometer2', 'href' => 'staff/dashboard.php'],
        ['key' => 'assigned',      'label' => 'Assigned Complaints', 'icon' => 'bi-inbox',        'href' => 'staff/assigned_complaints.php'],
        ['key' => 'notifications', 'label' => 'Notifications',       'icon' => 'bi-bell',         'href' => 'notifications.php', 'badge' => $notifSummary['count']],
    ];
} elseif ($role === 'admin') {
    $navItems = [
        ['key' => 'dashboard',     'label' => 'Dashboard',       'icon' => 'bi-speedometer2',   'href' => 'admin/dashboard.php'],
        ['key' => 'complaints',    'label' => 'All Complaints',  'icon' => 'bi-journal-text',   'href' => 'admin/complaints.php'],
        ['key' => 'users',         'label' => 'Manage Users',    'icon' => 'bi-people',         'href' => 'admin/users.php'],
        ['key' => 'categories',    'label' => 'Categories',      'icon' => 'bi-tags',           'href' => 'admin/categories.php'],
        ['key' => 'reports',       'label' => 'Reports & Export','icon' => 'bi-bar-chart-line', 'href' => 'admin/reports.php'],
        ['key' => 'notifications', 'label' => 'Notifications',   'icon' => 'bi-bell',           'href' => 'notifications.php', 'badge' => $notifSummary['count']],
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/images/logo.svg')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet" crossorigin="anonymous">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="<?= e($user ? 'portal-body ' . $bodyClass : $bodyClass) ?>">

<?php if ($user): ?>
<div class="portal-wrapper">
    <!-- Sidebar Backdrop (mobile) -->
    <div class="sidebar-backdrop d-lg-none" id="sidebarBackdrop"></div>

    <!-- Left Sidebar -->
    <aside class="portal-sidebar no-print" id="portalSidebar">
        <div class="sidebar-brand">
            <a href="<?= e(url(dashboard_path_for_role((string)$user['role']))) ?>" class="d-flex align-items-center gap-2 text-decoration-none text-white">
                <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="Logo" width="38" height="38" class="flex-shrink-0">
                <div class="overflow-hidden">
                    <div class="fw-bold lh-sm text-truncate brand-title"><?= e(APP_NAME) ?></div>
                    <div class="small text-white-50 text-truncate brand-sub"><?= e(ucfirst((string)$user['role'])) ?> Portal</div>
                </div>
            </a>
            <button class="btn btn-sm btn-link text-white d-lg-none ms-auto p-1" id="sidebarCloseBtn" aria-label="Close navigation">
                <i class="bi bi-x-lg fs-5"></i>
            </button>
        </div>

        <div class="sidebar-nav-section">
            <div class="sidebar-heading">Navigation</div>
            <ul class="nav flex-column sidebar-nav">
                <?php foreach ($navItems as $item): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $activeNav === $item['key'] ? 'active' : '' ?>"
                           href="<?= e(url($item['href'])) ?>">
                            <i class="bi <?= e($item['icon']) ?>"></i>
                            <span class="flex-grow-1"><?= e($item['label']) ?></span>
                            <?php if (!empty($item['badge']) && (int)$item['badge'] > 0): ?>
                                <span class="badge rounded-pill bg-warning text-dark ms-2"><?= (int)$item['badge'] ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div class="sidebar-footer mt-auto">
            <div class="sidebar-user-card">
                <div class="avatar-circle"><?= e(strtoupper(mb_substr((string)$user['full_name'], 0, 1))) ?></div>
                <div class="overflow-hidden">
                    <div class="fw-semibold text-white small text-truncate"><?= e($user['full_name']) ?></div>
                    <div class="text-white-50 extra-small text-truncate"><?= e($user['department']) ?></div>
                </div>
            </div>
            <form action="<?= e(url('logout.php')) ?>" method="POST" class="mt-2">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-light btn-sm w-100 d-flex align-items-center justify-content-center gap-2">
                    <i class="bi bi-box-arrow-right"></i> Sign Out
                </button>
            </form>
        </div>
    </aside>

    <!-- Main Area -->
    <div class="portal-main">
        <!-- Top Bar -->
        <header class="portal-topbar no-print">
            <div class="d-flex align-items-center gap-2">
                <button class="btn btn-outline-secondary btn-sm d-lg-none" id="sidebarToggleBtn" aria-label="Toggle navigation">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <h1 class="topbar-title mb-0"><?= e($pageTitle) ?></h1>
                    <div class="text-muted extra-small d-none d-sm-block"><?= e(APP_INSTITUTION) ?></div>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2 gap-md-3">
                <?php if ($role === 'student'): ?>
                    <a href="<?= e(url('student/submit_complaint.php')) ?>" class="btn btn-primary btn-sm d-none d-md-inline-flex align-items-center gap-1">
                        <i class="bi bi-plus-lg"></i> New Complaint
                    </a>
                <?php endif; ?>

                <!-- Notifications Dropdown -->
                <div class="dropdown">
                    <button class="btn btn-light btn-icon position-relative border" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
                        <i class="bi bi-bell"></i>
                        <?php if ($notifSummary['count'] > 0): ?>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger notif-dot">
                                <?= $notifSummary['count'] > 99 ? '99+' : (int)$notifSummary['count'] ?>
                            </span>
                        <?php endif; ?>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end shadow-lg notif-dropdown p-0">
                        <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom bg-light">
                            <span class="fw-semibold small">Notifications</span>
                            <span class="badge bg-primary-subtle text-primary rounded-pill"><?= (int)$notifSummary['count'] ?> unread</span>
                        </div>
                        <div class="notif-dropdown-list">
                            <?php if (empty($notifSummary['items'])): ?>
                                <div class="p-3 text-center text-muted small">No notifications yet.</div>
                            <?php else: ?>
                                <?php foreach ($notifSummary['items'] as $n): ?>
                                    <?php
                                    $nLink = !empty($n['complaint_id'])
                                        ? complaint_detail_url((string)$role, (string)$n['complaint_id'], false)
                                        : url('notifications.php');
                                    ?>
                                    <a href="<?= e($nLink) ?>" class="dropdown-item px-3 py-2 border-bottom notif-item <?= (int)$n['is_read'] === 0 ? 'unread' : '' ?>">
                                        <div class="d-flex justify-content-between align-items-start gap-2">
                                            <span class="fw-semibold small text-wrap"><?= e($n['title']) ?></span>
                                            <span class="extra-small text-muted flex-shrink-0"><?= e(time_ago((string)$n['created_at'])) ?></span>
                                        </div>
                                        <div class="extra-small text-muted text-wrap mt-1"><?= e($n['message']) ?></div>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <div class="p-2 text-center bg-light">
                            <a href="<?= e(url('notifications.php')) ?>" class="small fw-semibold text-decoration-none">View all notifications</a>
                        </div>
                    </div>
                </div>

                <!-- User Info Pill -->
                <div class="dropdown">
                    <button class="btn btn-light border d-flex align-items-center gap-2 py-1 px-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="avatar-circle avatar-sm"><?= e(strtoupper(mb_substr((string)$user['full_name'], 0, 1))) ?></span>
                        <span class="d-none d-md-inline small fw-semibold"><?= e($user['full_name']) ?></span>
                        <i class="bi bi-chevron-down extra-small text-muted"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li class="px-3 py-2 border-bottom">
                            <div class="fw-semibold small"><?= e($user['full_name']) ?></div>
                            <div class="extra-small text-muted"><?= e($user['email']) ?></div>
                            <span class="badge bg-primary-subtle text-primary mt-1"><?= e($user['role_label']) ?></span>
                        </li>
                        <li><a class="dropdown-item small py-2" href="<?= e(url(dashboard_path_for_role((string)$user['role']))) ?>"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a></li>
                        <li><a class="dropdown-item small py-2" href="<?= e(url('notifications.php')) ?>"><i class="bi bi-bell me-2"></i>Notifications</a></li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li>
                            <form action="<?= e(url('logout.php')) ?>" method="POST">
                                <?= csrf_field() ?>
                                <button type="submit" class="dropdown-item small py-2 text-danger"><i class="bi bi-box-arrow-right me-2"></i>Sign Out</button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <!-- Print Header (only visible when printing) -->
        <div class="print-only-header">
            <div class="fw-bold fs-5"><?= e(APP_INSTITUTION) ?></div>
            <div class="small text-muted"><?= e(APP_FULL_NAME) ?> — <?= e($pageTitle) ?></div>
            <div class="extra-small text-muted">Generated on <?= e(date('d M Y, h:i A')) ?></div>
            <hr class="my-2">
        </div>

        <!-- Page Content -->
        <main class="portal-content">
            <?php foreach ($flashes as $flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show shadow-sm border-0 d-flex align-items-center gap-2 no-print" role="alert">
                    <?php
                    $fIcon = match ($flash['type']) {
                        'success' => 'bi-check-circle-fill',
                        'danger'  => 'bi-exclamation-octagon-fill',
                        'warning' => 'bi-exclamation-triangle-fill',
                        default   => 'bi-info-circle-fill',
                    };
                    ?>
                    <i class="bi <?= $fIcon ?>"></i>
                    <div><?= e($flash['message']) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endforeach; ?>
<?php else: ?>
<!-- Public Layout Top Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark public-navbar sticky-top no-print">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold" href="<?= e(url('index.php')) ?>">
            <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="Logo" width="34" height="34">
            <span><?= e(APP_NAME) ?></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#publicNav" aria-controls="publicNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="publicNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-3">
                <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php#categories')) ?>">Categories</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php#how-it-works')) ?>">Workflow</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php#stats')) ?>">Transparency</a></li>
            </ul>
            <div class="d-flex gap-2">
                <a href="<?= e(url('login.php')) ?>" class="btn btn-outline-light btn-sm px-3">Sign In</a>
                <a href="<?= e(url('register.php')) ?>" class="btn btn-warning btn-sm px-3 fw-semibold text-dark">Student Register</a>
            </div>
        </div>
    </div>
</nav>

<?php if (!empty($flashes)): ?>
    <div class="container mt-3 no-print">
        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show shadow-sm border-0" role="alert">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php endif; ?>
