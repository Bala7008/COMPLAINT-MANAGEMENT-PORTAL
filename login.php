<?php
/**
 * Unified Login Page (Student, Staff, Administrator)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    redirect_by_role();
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email    = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid college email address.';
    } elseif ($password === '') {
        $error = 'Please enter your password.';
    } else {
        $result = attempt_login($email, $password);
        if ($result['ok']) {
            set_flash('success', 'Welcome back, ' . $result['user']['full_name'] . '!');
            redirect(dashboard_path_for_role((string)$result['user']['role']));
        }
        $error = (string)$result['error'];
    }
}

$pageTitle = 'Sign In';
$bodyClass = 'd-flex flex-column min-vh-100 bg-portal-surface';
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-section py-5 flex-grow-1 d-flex align-items-center">
    <div class="container">
        <div class="row justify-content-center align-items-stretch g-0 shadow-lg rounded-4 overflow-hidden auth-card mx-auto">
            <!-- Left Visual Panel -->
            <div class="col-lg-5 auth-panel-left d-none d-lg-flex flex-column justify-content-between p-5 text-white">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-4">
                        <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="Logo" width="44" height="44">
                        <div>
                            <div class="fw-bold fs-5 lh-sm"><?= e(APP_NAME) ?></div>
                            <div class="extra-small text-white-50">Grievance Redressal Portal</div>
                        </div>
                    </div>
                    <h2 class="fw-bold mb-3">Voice Your Concerns. Track Every Step.</h2>
                    <p class="text-white-75 small mb-4">
                        Submit campus complaints online, attach supporting evidence, receive real-time status updates, and hold every resolution accountable.
                    </p>
                    <ul class="list-unstyled small d-grid gap-2 text-white-75">
                        <li><i class="bi bi-check-circle-fill text-warning me-2"></i>Unique Reference ID for every ticket</li>
                        <li><i class="bi bi-check-circle-fill text-warning me-2"></i>Role-based portals for Student, Staff &amp; Admin</li>
                        <li><i class="bi bi-check-circle-fill text-warning me-2"></i>Complete audit timeline &amp; notifications</li>
                        <li><i class="bi bi-check-circle-fill text-warning me-2"></i>Confidential safety &amp; harassment reporting</li>
                    </ul>
                </div>
                <div class="border-top border-white border-opacity-25 pt-3 extra-small text-white-50">
                    <?= e(APP_INSTITUTION) ?>
                </div>
            </div>

            <!-- Right Form Panel -->
            <div class="col-lg-7 bg-white p-4 p-md-5">
                <div class="mb-4">
                    <h3 class="fw-bold text-navy mb-1">Portal Sign In</h3>
                    <p class="text-muted small mb-0">Sign in with your college email for Student, Staff, or Admin access.</p>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger d-flex align-items-center gap-2 py-2 small" role="alert">
                        <i class="bi bi-exclamation-octagon-fill"></i>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= e(url('login.php')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="email" class="form-label fw-semibold small">College Email Address</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-envelope"></i></span>
                            <input type="email" class="form-control" id="email" name="email"
                                   value="<?= e($email) ?>" placeholder="you@college.edu" required autofocus>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label fw-semibold small">Password</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password"
                                   placeholder="Enter your password" required>
                            <button class="btn btn-outline-secondary" type="button" data-toggle-password="password" aria-label="Show password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
                    </button>
                </form>

                <div class="text-center mt-4 small">
                    <span class="text-muted">New student?</span>
                    <a href="<?= e(url('register.php')) ?>" class="fw-semibold text-decoration-none ms-1">Create a student account</a>
                </div>

                <?php if (APP_ENV === 'development'): ?>
                <div class="mt-4 pt-3 border-top">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="extra-small fw-bold text-uppercase text-muted">Demo Accounts (Click to Autofill)</span>
                        <span class="badge bg-light text-muted border extra-small">Dev Only</span>
                    </div>
                    <div class="row g-2">
                        <div class="col-4">
                            <button type="button" class="btn btn-outline-secondary btn-sm w-100 demo-fill-btn"
                                    data-email="admin@college.edu" data-pass="Admin@123">
                                <i class="bi bi-shield-lock d-block mb-1"></i>Admin
                            </button>
                        </div>
                        <div class="col-4">
                            <button type="button" class="btn btn-outline-secondary btn-sm w-100 demo-fill-btn"
                                    data-email="ramesh.kumar@college.edu" data-pass="Staff@123">
                                <i class="bi bi-person-badge d-block mb-1"></i>Staff
                            </button>
                        </div>
                        <div class="col-4">
                            <button type="button" class="btn btn-outline-secondary btn-sm w-100 demo-fill-btn"
                                    data-email="aarav.sharma@college.edu" data-pass="Student@123">
                                <i class="bi bi-mortarboard d-block mb-1"></i>Student
                            </button>
                        </div>
                    </div>
                    <div class="extra-small text-muted mt-2">
                        Note: Run <code>php database/seed_passwords.php</code> once after importing <code>sample_data.sql</code>.
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
