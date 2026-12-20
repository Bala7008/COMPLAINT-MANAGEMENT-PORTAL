<?php
/**
 * Authentication, Session Security, CSRF & Authorization Helpers
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

/**
 * Send HTTP security headers on every response.
 */
function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-XSS-Protection: 1; mode=block');
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
        . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; "
        . "font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com data:; "
        . "img-src 'self' data: blob:; "
        . "connect-src 'self'; frame-ancestors 'self';"
    );
}

/**
 * Start a hardened PHP session.
 */
function start_secure_session(): void
{
    send_security_headers();

    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    );

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_name('CAMPUSRESOLVE_SESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();

    // Idle session timeout (60 minutes)
    $idleLimit = 3600;
    if (isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > $idleLimit) {
        $_SESSION = [];
        session_destroy();
        session_start();
    }
    $_SESSION['last_activity'] = time();
}

/**
 * HTML-escape output safely to prevent XSS.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build an application URL respecting BASE_URL.
 */
function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    if (BASE_URL === '') {
        return '/' . $clean;
    }
    return BASE_URL . ($clean === '' ? '/' : '/' . $clean);
}

/**
 * Redirect safely to an internal path.
 */
function redirect(string $path): never
{
    $target = (str_starts_with($path, 'http://') || str_starts_with($path, 'https://'))
        ? url('index.php')
        : (str_starts_with($path, '/') ? $path : url($path));

    header('Location: ' . $target);
    exit;
}

/**
 * Generate or retrieve CSRF token for the active session.
 */
function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Output hidden CSRF form input element.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify CSRF token from POST request (exits 403 on mismatch).
 */
function verify_csrf(): void
{
    start_secure_session();
    $submitted = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected  = $_SESSION['csrf_token'] ?? '';

    if (!is_string($submitted) || !is_string($expected) || $expected === '' || !hash_equals($expected, $submitted)) {
        http_response_code(403);
        set_flash('danger', 'Security check failed (invalid or expired CSRF token). Please try again.');
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        if ($referer !== '' && str_starts_with($referer, 'http')) {
            $parsedRef = parse_url($referer, PHP_URL_HOST);
            $parsedCur = $_SERVER['HTTP_HOST'] ?? '';
            if ($parsedRef && $parsedCur && strcasecmp($parsedRef, explode(':', $parsedCur)[0]) === 0) {
                $path = parse_url($referer, PHP_URL_PATH) ?: '/';
                $query = parse_url($referer, PHP_URL_QUERY);
                redirect($path . ($query ? '?' . $query : ''));
            }
        }
        redirect('index.php');
    }
}

/**
 * Flash message helpers.
 */
function set_flash(string $type, string $message): void
{
    start_secure_session();
    $_SESSION['flash_messages'][] = [
        'type'    => in_array($type, ['success', 'danger', 'warning', 'info'], true) ? $type : 'info',
        'message' => $message,
    ];
}

/**
 * Retrieve and clear flash messages.
 *
 * @return array<int, array{type: string, message: string}>
 */
function get_flashes(): array
{
    start_secure_session();
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return is_array($messages) ? $messages : [];
}

/**
 * Check if a user is currently authenticated.
 */
function is_logged_in(): bool
{
    start_secure_session();
    return !empty($_SESSION['user']['id']) && !empty($_SESSION['user']['role']);
}

/**
 * Return current authenticated user array or null.
 *
 * @return array<string, mixed>|null
 */
function current_user(): ?array
{
    if (!is_logged_in()) {
        return null;
    }
    return $_SESSION['user'];
}

/**
 * Authenticate a user by email and password, populating session on success.
 *
 * @return array{ok: bool, error: ?string, user: ?array<string, mixed>}
 */
function attempt_login(string $email, string $password): array
{
    start_secure_session();

    // Check rate limit
    $now = time();
    $lockUntil = (int)($_SESSION['login_lock_until'] ?? 0);
    if ($lockUntil > $now) {
        $wait = $lockUntil - $now;
        return [
            'ok'    => false,
            'error' => "Too many failed login attempts. Please wait {$wait} seconds and try again.",
            'user'  => null,
        ];
    }

    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT u.id, u.full_name, u.email, u.password_hash, u.roll_or_emp_id,
                u.department, u.phone, u.year_of_study, u.designation,
                u.is_active, r.name AS role_name, r.label AS role_label
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE u.email = :email
         LIMIT 1'
    );
    $stmt->execute([':email' => strtolower(trim($email))]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($password, (string)$row['password_hash'])) {
        $attempts = (int)($_SESSION['login_attempts'] ?? 0) + 1;
        $_SESSION['login_attempts'] = $attempts;
        if ($attempts >= LOGIN_MAX_ATTEMPTS) {
            $_SESSION['login_lock_until'] = $now + LOGIN_LOCKOUT_SECONDS;
            $_SESSION['login_attempts'] = 0;
        }
        return [
            'ok'    => false,
            'error' => 'Invalid email address or password.',
            'user'  => null,
        ];
    }

    if ((int)$row['is_active'] !== 1) {
        return [
            'ok'    => false,
            'error' => 'Your account has been deactivated. Please contact the administrator.',
            'user'  => null,
        ];
    }

    // Rehash transparently if algorithm/cost upgrades
    if (password_needs_rehash((string)$row['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $updHash = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $updHash->execute([':hash' => $newHash, ':id' => $row['id']]);
    }

    // Update last_login_at
    $updLogin = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
    $updLogin->execute([':id' => $row['id']]);

    // Regenerate session ID to prevent session fixation
    session_regenerate_id(true);
    unset($_SESSION['login_attempts'], $_SESSION['login_lock_until']);

    $userData = [
        'id'             => (int)$row['id'],
        'full_name'      => (string)$row['full_name'],
        'email'          => (string)$row['email'],
        'role'           => (string)$row['role_name'],
        'role_label'     => (string)$row['role_label'],
        'roll_or_emp_id' => $row['roll_or_emp_id'],
        'department'     => (string)$row['department'],
        'phone'          => $row['phone'],
        'year_of_study'  => $row['year_of_study'],
        'designation'    => $row['designation'],
    ];

    $_SESSION['user'] = $userData;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    return ['ok' => true, 'error' => null, 'user' => $userData];
}

/**
 * Terminate the current user session completely.
 */
function logout_user(): void
{
    start_secure_session();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }

    session_destroy();
}

/**
 * Dashboard route for a given role.
 */
function dashboard_path_for_role(string $role): string
{
    return match ($role) {
        'admin'   => 'admin/dashboard.php',
        'staff'   => 'staff/dashboard.php',
        'student' => 'student/dashboard.php',
        default   => 'login.php',
    };
}

/**
 * Redirect logged-in user to their role-appropriate dashboard.
 */
function redirect_by_role(): never
{
    $user = current_user();
    if (!$user) {
        redirect('login.php');
    }
    redirect(dashboard_path_for_role((string)$user['role']));
}

/**
 * Enforce authentication on a page.
 */
function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Please log in to continue.');
        redirect('login.php');
    }
}

/**
 * Enforce role-based access control on a page.
 *
 * @param array<int, string> $allowedRoles
 */
function require_role(array $allowedRoles): void
{
    require_login();
    $user = current_user();
    if (!$user || !in_array((string)$user['role'], $allowedRoles, true)) {
        http_response_code(403);
        set_flash('danger', 'You do not have permission to access that page.');
        redirect_by_role();
    }
}
