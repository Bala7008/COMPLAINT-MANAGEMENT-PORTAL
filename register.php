<?php
/**
 * Student Self-Registration Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    redirect_by_role();
}

$departments = [
    'Computer Science',
    'Information Tech',
    'Electronics',
    'Electrical',
    'Mechanical',
    'Civil Engineering',
    'Biotechnology',
    'Science & Humanities',
    'Management Studies',
];

$form = [
    'full_name'      => '',
    'email'          => '',
    'roll_or_emp_id' => '',
    'department'     => '',
    'year_of_study'  => '',
    'phone'          => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $form['full_name']      = trim((string)($_POST['full_name'] ?? ''));
    $form['email']          = strtolower(trim((string)($_POST['email'] ?? '')));
    $form['roll_or_emp_id'] = strtoupper(trim((string)($_POST['roll_or_emp_id'] ?? '')));
    $form['department']     = trim((string)($_POST['department'] ?? ''));
    $form['year_of_study']  = trim((string)($_POST['year_of_study'] ?? ''));
    $form['phone']          = trim((string)($_POST['phone'] ?? ''));
    $password               = (string)($_POST['password'] ?? '');
    $confirmPassword        = (string)($_POST['confirm_password'] ?? '');

    if ($form['full_name'] === '' || mb_strlen($form['full_name']) < 3) {
        $errors[] = 'Full name must be at least 3 characters.';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please provide a valid email address.';
    }
    if ($form['roll_or_emp_id'] === '' || !preg_match('/^[A-Z0-9\-]{4,30}$/', $form['roll_or_emp_id'])) {
        $errors[] = 'Roll number must be 4–30 alphanumeric characters (e.g., CS2026001).';
    }
    if (!in_array($form['department'], $departments, true)) {
        $errors[] = 'Please select a valid department.';
    }
    $year = filter_var($form['year_of_study'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
    if ($year === false) {
        $errors[] = 'Please select your year of study (1 to 5).';
    }
    if ($form['phone'] !== '' && !preg_match('/^[0-9+\-\s]{7,20}$/', $form['phone'])) {
        $errors[] = 'Please enter a valid phone number.';
    }
    $pwdErr = validate_password_strength($password);
    if ($pwdErr !== null) {
        $errors[] = $pwdErr;
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        $pdo = get_db();

        $dupCheck = $pdo->prepare(
            'SELECT email, roll_or_emp_id FROM users WHERE email = :email OR roll_or_emp_id = :roll LIMIT 1'
        );
        $dupCheck->execute([':email' => $form['email'], ':roll' => $form['roll_or_emp_id']]);
        $existing = $dupCheck->fetch();

        if ($existing) {
            if (strcasecmp((string)$existing['email'], $form['email']) === 0) {
                $errors[] = 'An account with this email address already exists.';
            } else {
                $errors[] = 'This student roll number is already registered.';
            }
        } else {
            $roleStmt = $pdo->prepare("SELECT id FROM roles WHERE name = 'student' LIMIT 1");
            $roleStmt->execute();
            $studentRoleId = (int)$roleStmt->fetchColumn();

            $hash = password_hash($password, PASSWORD_DEFAULT);

            $ins = $pdo->prepare(
                'INSERT INTO users
                    (role_id, full_name, email, password_hash, roll_or_emp_id, department, phone, year_of_study, is_active)
                 VALUES
                    (:role_id, :full_name, :email, :password_hash, :roll, :department, :phone, :year, 1)'
            );
            $ins->execute([
                ':role_id'       => $studentRoleId,
                ':full_name'     => $form['full_name'],
                ':email'         => $form['email'],
                ':password_hash' => $hash,
                ':roll'          => $form['roll_or_emp_id'],
                ':department'    => $form['department'],
                ':phone'         => $form['phone'] !== '' ? $form['phone'] : null,
                ':year'          => $year,
            ]);

            $newUserId = (int)$pdo->lastInsertId();
            create_notification(
                $pdo,
                $newUserId,
                null,
                'Welcome to ' . APP_NAME,
                'Your student account is active. You can submit and track campus complaints anytime.',
                'success'
            );

            set_flash('success', 'Registration successful! Please sign in with your new account.');
            redirect('login.php');
        }
    }
}

$pageTitle = 'Student Registration';
$bodyClass = 'd-flex flex-column min-vh-100 bg-portal-surface';
require_once __DIR__ . '/includes/header.php';
?>

<section class="py-5 flex-grow-1">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8 col-xl-7">
                <div class="card border-0 shadow-lg rounded-4 overflow-hidden">
                    <div class="card-header bg-navy text-white p-4">
                        <div class="d-flex align-items-center gap-3">
                            <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="Logo" width="42" height="42">
                            <div>
                                <h3 class="h4 fw-bold mb-0">Student Registration</h3>
                                <p class="small text-white-50 mb-0">Register to submit, monitor, and resolve campus grievances online.</p>
                            </div>
                        </div>
                    </div>

                    <div class="card-body p-4 p-md-5 bg-white">
                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger small" role="alert">
                                <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Please fix the following errors:</div>
                                <ul class="mb-0 ps-3">
                                    <?php foreach ($errors as $err): ?>
                                        <li><?= e($err) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="<?= e(url('register.php')) ?>" novalidate>
                            <?= csrf_field() ?>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="full_name" class="form-label small fw-semibold">Full Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="full_name" name="full_name"
                                           value="<?= e($form['full_name']) ?>" placeholder="e.g., Aarav Sharma" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="roll_or_emp_id" class="form-label small fw-semibold">Roll Number <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control text-uppercase" id="roll_or_emp_id" name="roll_or_emp_id"
                                           value="<?= e($form['roll_or_emp_id']) ?>" placeholder="e.g., CS2026001" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="email" class="form-label small fw-semibold">College Email <span class="text-danger">*</span></label>
                                    <input type="email" class="form-control" id="email" name="email"
                                           value="<?= e($form['email']) ?>" placeholder="name@college.edu" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="phone" class="form-label small fw-semibold">Phone Number</label>
                                    <input type="tel" class="form-control" id="phone" name="phone"
                                           value="<?= e($form['phone']) ?>" placeholder="9876543210">
                                </div>
                                <div class="col-md-8">
                                    <label for="department" class="form-label small fw-semibold">Department <span class="text-danger">*</span></label>
                                    <select class="form-select" id="department" name="department" required>
                                        <option value="">Select department...</option>
                                        <?php foreach ($departments as $dept): ?>
                                            <option value="<?= e($dept) ?>" <?= $form['department'] === $dept ? 'selected' : '' ?>>
                                                <?= e($dept) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label for="year_of_study" class="form-label small fw-semibold">Year of Study <span class="text-danger">*</span></label>
                                    <select class="form-select" id="year_of_study" name="year_of_study" required>
                                        <option value="">Select...</option>
                                        <?php for ($y = 1; $y <= 5; $y++): ?>
                                            <option value="<?= $y ?>" <?= $form['year_of_study'] === (string)$y ? 'selected' : '' ?>>
                                                Year <?= $y ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="password" class="form-label small fw-semibold">Password <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="password" name="password"
                                               placeholder="Min 8 chars, Aa1" required>
                                        <button class="btn btn-outline-secondary" type="button" data-toggle-password="password" aria-label="Show password">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                    <div class="form-text extra-small">Min 8 characters with uppercase, lowercase, and a number.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="confirm_password" class="form-label small fw-semibold">Confirm Password <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                                           placeholder="Re-enter password" required>
                                </div>
                            </div>

                            <div class="mt-4 d-grid">
                                <button type="submit" class="btn btn-primary py-2 fw-semibold">
                                    <i class="bi bi-person-plus me-1"></i> Create Student Account
                                </button>
                            </div>
                        </form>

                        <div class="text-center mt-4 small">
                            Already registered? <a href="<?= e(url('login.php')) ?>" class="fw-semibold text-decoration-none">Sign in here</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
