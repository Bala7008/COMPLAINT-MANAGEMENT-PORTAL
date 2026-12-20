<?php
/**
 * Admin: Manage User Accounts (Students, Staff, Administrators)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

require_role(['admin']);
$pdo     = get_db();
$adminId = (int)current_user()['id'];

$roles = $pdo->query('SELECT id, name, label FROM roles ORDER BY id ASC')->fetchAll();
$roleMapById = [];
foreach ($roles as $r) {
    $roleMapById[(int)$r['id']] = $r;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_user') {
        $fullName   = trim((string)($_POST['full_name'] ?? ''));
        $email      = strtolower(trim((string)($_POST['email'] ?? '')));
        $roleId     = filter_input(INPUT_POST, 'role_id', FILTER_VALIDATE_INT);
        $rollEmp    = strtoupper(trim((string)($_POST['roll_or_emp_id'] ?? '')));
        $department = trim((string)($_POST['department'] ?? ''));
        $phone      = trim((string)($_POST['phone'] ?? ''));
        $year       = filter_input(INPUT_POST, 'year_of_study', FILTER_VALIDATE_INT) ?: null;
        $desig      = trim((string)($_POST['designation'] ?? ''));
        $password   = (string)($_POST['password'] ?? '');

        $pwdErr = validate_password_strength($password);

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$roleId || !isset($roleMapById[$roleId]) || $department === '') {
            set_flash('danger', 'Please fill in all required fields with valid values.');
        } elseif ($pwdErr !== null) {
            set_flash('danger', $pwdErr);
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO users
                        (role_id, full_name, email, password_hash, roll_or_emp_id, department, phone, year_of_study, designation, is_active)
                     VALUES
                        (:role_id, :full_name, :email, :hash, :roll, :dept, :phone, :year, :desig, 1)'
                );
                $stmt->execute([
                    ':role_id'   => $roleId,
                    ':full_name' => $fullName,
                    ':email'     => $email,
                    ':hash'      => password_hash($password, PASSWORD_DEFAULT),
                    ':roll'      => $rollEmp !== '' ? $rollEmp : null,
                    ':dept'      => $department,
                    ':phone'     => $phone !== '' ? $phone : null,
                    ':year'      => $roleMapById[$roleId]['name'] === 'student' ? $year : null,
                    ':desig'     => $roleMapById[$roleId]['name'] !== 'student' && $desig !== '' ? $desig : null,
                ]);
                set_flash('success', "Account created for {$fullName}.");
            } catch (PDOException $e) {
                if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                    set_flash('danger', 'Email address or Roll/Employee ID already exists.');
                } else {
                    error_log('Create user error: ' . $e->getMessage());
                    set_flash('danger', 'Could not create user account.');
                }
            }
        }
        redirect('admin/users.php');
    }

    if ($action === 'toggle_active') {
        $targetId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
        if (!$targetId) {
            set_flash('danger', 'Invalid user ID.');
        } elseif ($targetId === $adminId) {
            set_flash('warning', 'You cannot deactivate your own active administrator account.');
        } else {
            $stmt = $pdo->prepare('UPDATE users SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id');
            $stmt->execute([':id' => $targetId]);
            set_flash('success', 'User account status updated.');
        }
        redirect('admin/users.php?' . http_build_query($_GET));
    }

    if ($action === 'reset_password') {
        $targetId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
        $newPass  = (string)($_POST['new_password'] ?? '');
        $pwdErr   = validate_password_strength($newPass);

        if (!$targetId) {
            set_flash('danger', 'Invalid user ID.');
        } elseif ($pwdErr !== null) {
            set_flash('danger', $pwdErr);
        } else {
            $stmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
            $stmt->execute([':hash' => password_hash($newPass, PASSWORD_DEFAULT), ':id' => $targetId]);
            set_flash('success', 'Password reset successfully.');
        }
        redirect('admin/users.php?' . http_build_query($_GET));
    }
}

$search   = trim((string)($_GET['q'] ?? ''));
$roleFlt  = trim((string)($_GET['role'] ?? ''));
$statFlt  = trim((string)($_GET['status'] ?? ''));
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 12;

$conditions = ['1 = 1'];
$params     = [];

if ($search !== '') {
    $conditions[] = '(u.full_name LIKE :q1 OR u.email LIKE :q2 OR u.roll_or_emp_id LIKE :q3 OR u.department LIKE :q4)';
    $like = '%' . $search . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
    $params[':q4'] = $like;
}
if ($roleFlt !== '' && in_array($roleFlt, ['student', 'staff', 'admin'], true)) {
    $conditions[] = 'r.name = :role';
    $params[':role'] = $roleFlt;
}
if ($statFlt === 'active') {
    $conditions[] = 'u.is_active = 1';
} elseif ($statFlt === 'inactive') {
    $conditions[] = 'u.is_active = 0';
}

$whereSql = implode(' AND ', $conditions);

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE {$whereSql}");
$cntStmt->execute($params);
$totalRows  = (int)$cntStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT u.*, r.name AS role_name, r.label AS role_label,
            (SELECT COUNT(*) FROM complaints c WHERE c.student_id = u.id) AS filed_count,
            (SELECT COUNT(*) FROM complaint_assignments ca WHERE ca.staff_id = u.id AND ca.is_current = 1) AS assigned_count
     FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     WHERE {$whereSql}
     ORDER BY FIELD(r.name, 'admin', 'staff', 'student'), u.full_name ASC
     LIMIT :lim OFFSET :off"
);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v, PDO::PARAM_STR);
}
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $offset, PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();

// Role counts summary
$roleCounts = $pdo->query(
    'SELECT r.name, COUNT(u.id) AS total FROM roles r LEFT JOIN users u ON u.role_id = r.id GROUP BY r.name'
)->fetchAll(PDO::FETCH_KEY_PAIR);

$pageTitle = 'Manage Users';
$activeNav = 'users';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-4 col-md-4">
        <div class="card border-0 shadow-sm p-3">
            <div class="extra-small text-muted fw-semibold text-uppercase">Students</div>
            <div class="fs-3 fw-bold text-primary"><?= (int)($roleCounts['student'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-4 col-md-4">
        <div class="card border-0 shadow-sm p-3">
            <div class="extra-small text-muted fw-semibold text-uppercase">Staff</div>
            <div class="fs-3 fw-bold text-info-emphasis"><?= (int)($roleCounts['staff'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-4 col-md-4">
        <div class="card border-0 shadow-sm p-3">
            <div class="extra-small text-muted fw-semibold text-uppercase">Administrators</div>
            <div class="fs-3 fw-bold text-navy"><?= (int)($roleCounts['admin'] ?? 0) ?></div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm mb-4 no-print">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= e($search) ?>"
                       placeholder="Name, email, roll/emp ID, department...">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Role</label>
                <select name="role" class="form-select form-select-sm">
                    <option value="">All Roles</option>
                    <option value="student" <?= $roleFlt === 'student' ? 'selected' : '' ?>>Students</option>
                    <option value="staff" <?= $roleFlt === 'staff' ? 'selected' : '' ?>>Staff</option>
                    <option value="admin" <?= $roleFlt === 'admin' ? 'selected' : '' ?>>Admins</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="active" <?= $statFlt === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $statFlt === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="bi bi-funnel me-1"></i>Filter</button>
                <a href="<?= e(url('admin/users.php')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
            <div class="col-md-2 text-md-end">
                <button type="button" class="btn btn-success btn-sm w-100" data-bs-toggle="modal" data-bs-target="#addUserModal">
                    <i class="bi bi-person-plus me-1"></i>Add User
                </button>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">User</th>
                        <th>Role</th>
                        <th>ID</th>
                        <th>Department</th>
                        <th>Activity</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th class="text-end pe-3 no-print">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td class="ps-3">
                                <div class="fw-semibold small text-navy"><?= e($u['full_name']) ?></div>
                                <div class="extra-small text-muted"><?= e($u['email']) ?></div>
                            </td>
                            <td>
                                <?php
                                $rb = match ($u['role_name']) {
                                    'admin' => 'bg-dark text-white',
                                    'staff' => 'bg-info-subtle text-info-emphasis',
                                    default => 'bg-primary-subtle text-primary',
                                };
                                ?>
                                <span class="badge rounded-pill <?= $rb ?>"><?= e($u['role_label']) ?></span>
                            </td>
                            <td class="font-monospace small text-muted"><?= e($u['roll_or_emp_id'] ?: '—') ?></td>
                            <td class="small">
                                <?= e($u['department']) ?>
                                <?php if (!empty($u['year_of_study'])): ?>
                                    <div class="extra-small text-muted">Year <?= (int)$u['year_of_study'] ?></div>
                                <?php elseif (!empty($u['designation'])): ?>
                                    <div class="extra-small text-muted"><?= e($u['designation']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted">
                                <?php if ($u['role_name'] === 'student'): ?>
                                    <?= (int)$u['filed_count'] ?> filed
                                <?php elseif ($u['role_name'] === 'staff'): ?>
                                    <?= (int)$u['assigned_count'] ?> assigned
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ((int)$u['is_active'] === 1): ?>
                                    <span class="badge bg-success-subtle text-success rounded-pill">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-danger rounded-pill">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="extra-small text-muted text-nowrap"><?= e($u['last_login_at'] ? time_ago((string)$u['last_login_at']) : 'Never') ?></td>
                            <td class="text-end pe-3 text-nowrap no-print">
                                <button type="button" class="btn btn-sm btn-outline-secondary"
                                        data-bs-toggle="modal" data-bs-target="#resetPwdModal"
                                        data-user-id="<?= (int)$u['id'] ?>" data-user-name="<?= e($u['full_name']) ?>"
                                        title="Reset Password">
                                    <i class="bi bi-key"></i>
                                </button>
                                <?php if ((int)$u['id'] !== $adminId): ?>
                                    <form method="POST" action="?<?= e(http_build_query($_GET)) ?>" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_active">
                                        <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                        <button type="submit" class="btn btn-sm <?= (int)$u['is_active'] === 1 ? 'btn-outline-danger' : 'btn-outline-success' ?>"
                                                data-confirm="<?= (int)$u['is_active'] === 1 ? 'Deactivate this account?' : 'Reactivate this account?' ?>"
                                                title="<?= (int)$u['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>">
                                            <i class="bi <?= (int)$u['is_active'] === 1 ? 'bi-person-slash' : 'bi-person-check' ?>"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2 no-print">
            <span class="small text-muted">Showing <?= count($users) ?> of <?= $totalRows ?> users</span>
            <?= render_pagination($page, $totalPages) ?>
        </div>
    <?php endif; ?>
</div>

<!-- Create User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="<?= e(url('admin/users.php')) ?>" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_user">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Create User Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Full Name *</label>
                        <input type="text" class="form-control form-control-sm" name="full_name" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Email *</label>
                        <input type="email" class="form-control form-control-sm" name="email" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Role *</label>
                        <select class="form-select form-select-sm" name="role_id" required>
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= (int)$r['id'] ?>"><?= e($r['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Roll / Employee ID</label>
                        <input type="text" class="form-control form-control-sm text-uppercase" name="roll_or_emp_id">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Phone</label>
                        <input type="tel" class="form-control form-control-sm" name="phone">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Department *</label>
                        <input type="text" class="form-control form-control-sm" name="department" placeholder="e.g., Computer Science" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Year (Students)</label>
                        <select class="form-select form-select-sm" name="year_of_study">
                            <option value="">N/A</option>
                            <?php for ($y = 1; $y <= 5; $y++): ?>
                                <option value="<?= $y ?>">Year <?= $y ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Designation</label>
                        <input type="text" class="form-control form-control-sm" name="designation" placeholder="Staff/Admin">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Initial Password *</label>
                        <input type="password" class="form-control form-control-sm" name="password" minlength="8"
                               placeholder="Min 8 chars, uppercase, lowercase, number" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Create Account</button>
            </div>
        </form>
    </div>
</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPwdModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= e(url('admin/users.php')) ?>" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="user_id" id="resetUserId">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Reset Password</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Set a new password for <strong id="resetUserName"></strong>.</p>
                <input type="password" class="form-control" name="new_password" minlength="8"
                       placeholder="Min 8 chars, uppercase, lowercase, number" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Update Password</button>
            </div>
        </form>
    </div>
</div>

<?php
$inlineScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('resetPwdModal');
    if (modal) {
        modal.addEventListener('show.bs.modal', (ev) => {
            const btn = ev.relatedTarget;
            document.getElementById('resetUserId').value = btn.getAttribute('data-user-id') || '';
            document.getElementById('resetUserName').textContent = btn.getAttribute('data-user-name') || '';
        });
    }
});
</script>
HTML;
require_once dirname(__DIR__) . '/includes/footer.php';
?>
