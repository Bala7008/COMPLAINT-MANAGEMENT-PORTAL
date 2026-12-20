<?php
/**
 * Shared Domain Helpers (Formatting, Uploads, Notifications, Pagination, CSV)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

/**
 * Generate a unique complaint reference number (e.g., CMP-2026-0051).
 */
function generate_reference_number(PDO $pdo): string
{
    $year = date('Y');
    $prefix = "CMP-{$year}-";

    $stmt = $pdo->prepare(
        "SELECT reference_number FROM complaints
         WHERE reference_number LIKE :prefix
         ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([':prefix' => $prefix . '%']);
    $lastRef = $stmt->fetchColumn();

    $nextSeq = 1;
    if (is_string($lastRef) && preg_match('/^CMP-\d{4}-(\d+)$/', $lastRef, $m)) {
        $nextSeq = ((int)$m[1]) + 1;
    }

    // Ensure uniqueness even under concurrent submissions
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $candidate = sprintf('%s%04d', $prefix, $nextSeq + $attempt);
        $chk = $pdo->prepare('SELECT 1 FROM complaints WHERE reference_number = :ref LIMIT 1');
        $chk->execute([':ref' => $candidate]);
        if (!$chk->fetchColumn()) {
            return $candidate;
        }
    }

    return $prefix . strtoupper(bin2hex(random_bytes(3)));
}

/**
 * Bootstrap badge class for complaint status.
 */
function status_badge_class(string $status): string
{
    return match ($status) {
        'Submitted'    => 'badge-status-submitted',
        'Under Review' => 'badge-status-review',
        'Assigned'     => 'badge-status-assigned',
        'In Progress'  => 'badge-status-progress',
        'Resolved'     => 'badge-status-resolved',
        'Rejected'     => 'badge-status-rejected',
        'Reopened'     => 'badge-status-reopened',
        default        => 'bg-secondary-subtle text-secondary-emphasis',
    };
}

/**
 * Bootstrap icon name for complaint status.
 */
function status_icon(string $status): string
{
    return match ($status) {
        'Submitted'    => 'bi-send',
        'Under Review' => 'bi-search',
        'Assigned'     => 'bi-person-check',
        'In Progress'  => 'bi-gear-wide-connected',
        'Resolved'     => 'bi-check-circle-fill',
        'Rejected'     => 'bi-x-circle-fill',
        'Reopened'     => 'bi-arrow-counterclockwise',
        default        => 'bi-circle',
    };
}

/**
 * Bootstrap badge class for priority level.
 */
function priority_badge_class(string $priority): string
{
    return match ($priority) {
        'Urgent' => 'bg-danger text-white',
        'High'   => 'bg-warning-subtle text-danger border border-danger-subtle',
        'Medium' => 'bg-primary-subtle text-primary border border-primary-subtle',
        'Low'    => 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
        default  => 'bg-secondary text-white',
    };
}

/**
 * Render an HTML badge for status.
 */
function render_status_badge(string $status): string
{
    return '<span class="badge rounded-pill status-badge ' . e(status_badge_class($status)) . '">'
        . '<i class="bi ' . e(status_icon($status)) . ' me-1"></i>' . e($status) . '</span>';
}

/**
 * Render an HTML badge for priority.
 */
function render_priority_badge(string $priority): string
{
    return '<span class="badge rounded-pill ' . e(priority_badge_class($priority)) . '">'
        . e($priority) . '</span>';
}

/**
 * Format timestamp nicely for display.
 */
function format_datetime(?string $dt, string $format = 'd M Y, h:i A'): string
{
    if ($dt === null || $dt === '') {
        return '—';
    }
    try {
        return (new DateTime($dt))->format($format);
    } catch (Exception) {
        return $dt;
    }
}

/**
 * Human-readable relative time (e.g., "2 hours ago").
 */
function time_ago(?string $dt): string
{
    if ($dt === null || $dt === '') {
        return '';
    }
    try {
        $then = new DateTime($dt);
        $now = new DateTime();
        $diff = $now->getTimestamp() - $then->getTimestamp();

        if ($diff < 60) {
            return 'Just now';
        }
        if ($diff < 3600) {
            $m = (int)floor($diff / 60);
            return $m . ' min' . ($m === 1 ? '' : 's') . ' ago';
        }
        if ($diff < 86400) {
            $h = (int)floor($diff / 3600);
            return $h . ' hr' . ($h === 1 ? '' : 's') . ' ago';
        }
        if ($diff < 604800) {
            $d = (int)floor($diff / 86400);
            return $d . ' day' . ($d === 1 ? '' : 's') . ' ago';
        }
        return $then->format('d M Y');
    } catch (Exception) {
        return $dt;
    }
}

/**
 * Format bytes into human-readable file size.
 */
function format_file_size(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1048576) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return number_format($bytes / 1048576, 2) . ' MB';
}

/**
 * Create an in-app notification record.
 */
function create_notification(
    PDO $pdo,
    int $userId,
    ?int $complaintId,
    string $title,
    string $message,
    string $type = 'info'
): void {
    $validType = in_array($type, ['info', 'success', 'warning', 'danger'], true) ? $type : 'info';
    $stmt = $pdo->prepare(
        'INSERT INTO notifications (user_id, complaint_id, title, message, type)
         VALUES (:user_id, :complaint_id, :title, :message, :type)'
    );
    $stmt->execute([
        ':user_id'      => $userId,
        ':complaint_id' => $complaintId,
        ':title'        => mb_substr($title, 0, 160),
        ':message'      => mb_substr($message, 0, 500),
        ':type'         => $validType,
    ]);
}

/**
 * Notify all active administrators.
 */
function notify_admins(PDO $pdo, ?int $complaintId, string $title, string $message, string $type = 'info'): void
{
    $stmt = $pdo->query(
        "SELECT u.id FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE r.name = 'admin' AND u.is_active = 1"
    );
    foreach ($stmt->fetchAll() as $admin) {
        create_notification($pdo, (int)$admin['id'], $complaintId, $title, $message, $type);
    }
}

/**
 * Record an entry in complaint_status_history.
 */
function log_status_history(
    PDO $pdo,
    int $complaintId,
    ?string $oldStatus,
    string $newStatus,
    int $changedBy,
    ?string $remarks = null
): void {
    $stmt = $pdo->prepare(
        'INSERT INTO complaint_status_history (complaint_id, old_status, new_status, changed_by, remarks)
         VALUES (:complaint_id, :old_status, :new_status, :changed_by, :remarks)'
    );
    $stmt->execute([
        ':complaint_id' => $complaintId,
        ':old_status'   => $oldStatus,
        ':new_status'   => $newStatus,
        ':changed_by'   => $changedBy,
        ':remarks'      => $remarks,
    ]);
}

/**
 * Get unread notification count and latest notifications for current user.
 *
 * @return array{count: int, items: array<int, array<string, mixed>>}
 */
function get_user_notifications_summary(int $userId, int $limit = 5): array
{
    $pdo = get_db();

    $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0');
    $cntStmt->execute([':uid' => $userId]);
    $count = (int)$cntStmt->fetchColumn();

    $listStmt = $pdo->prepare(
        'SELECT n.*, c.reference_number
         FROM notifications n
         LEFT JOIN complaints c ON c.id = n.complaint_id
         WHERE n.user_id = :uid
         ORDER BY n.created_at DESC, n.id DESC
         LIMIT :lim'
    );
    $listStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
    $listStmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $listStmt->execute();

    return ['count' => $count, 'items' => $listStmt->fetchAll()];
}

/**
 * Fetch active complaint categories ordered by name.
 *
 * @return array<int, array<string, mixed>>
 */
function get_active_categories(): array
{
    $pdo = get_db();
    return $pdo->query(
        "SELECT id, name, slug, description, icon, sla_hours
         FROM complaint_categories
         WHERE is_active = 1
         ORDER BY CASE WHEN name = 'Other' THEN 1 ELSE 0 END, name ASC"
    )->fetchAll();
}

/**
 * Fetch active staff members for assignment dropdowns.
 *
 * @return array<int, array<string, mixed>>
 */
function get_active_staff(): array
{
    $pdo = get_db();
    return $pdo->query(
        "SELECT u.id, u.full_name, u.email, u.department, u.designation,
                COUNT(DISTINCT CASE WHEN c.status IN ('Assigned','In Progress','Reopened') THEN ca.complaint_id END) AS active_load
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         LEFT JOIN complaint_assignments ca ON ca.staff_id = u.id AND ca.is_current = 1
         LEFT JOIN complaints c ON c.id = ca.complaint_id
         WHERE r.name = 'staff' AND u.is_active = 1
         GROUP BY u.id
         ORDER BY u.full_name ASC"
    )->fetchAll();
}

/**
 * Securely validate and store uploaded files for a complaint.
 *
 * @param array<string, mixed> $filesField  Entry from $_FILES['attachments']
 * @return array{saved: array<int, array<string, mixed>>, errors: array<int, string>}
 */
function handle_complaint_uploads(PDO $pdo, int $complaintId, int $userId, array $filesField): array
{
    $saved  = [];
    $errors = [];

    if (!isset($filesField['name']) || !is_array($filesField['name'])) {
        return ['saved' => $saved, 'errors' => $errors];
    }

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0750, true) && !is_dir(UPLOAD_DIR)) {
        return ['saved' => [], 'errors' => ['Upload directory is unavailable.']];
    }

    $total = count($filesField['name']);
    $nonEmpty = 0;
    for ($i = 0; $i < $total; $i++) {
        if (($filesField['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $nonEmpty++;
        }
    }

    if ($nonEmpty > MAX_UPLOAD_FILES) {
        return ['saved' => [], 'errors' => ['You can upload a maximum of ' . MAX_UPLOAD_FILES . ' files per submission.']];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    for ($i = 0; $i < $total; $i++) {
        $err = (int)($filesField['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        $rawName = (string)($filesField['name'][$i] ?? 'file');
        $cleanOriginal = preg_replace('/[^\w.\- ()]/u', '_', basename($rawName)) ?: 'attachment';

        if ($err !== UPLOAD_ERR_OK) {
            $errors[] = "Upload failed for \"{$cleanOriginal}\" (error code {$err}).";
            continue;
        }

        $tmpPath = (string)($filesField['tmp_name'][$i] ?? '');
        $size    = (int)($filesField['size'][$i] ?? 0);

        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            $errors[] = "Invalid upload source for \"{$cleanOriginal}\".";
            continue;
        }

        if ($size <= 0 || $size > MAX_UPLOAD_SIZE) {
            $errors[] = "\"{$cleanOriginal}\" exceeds the 5 MB file size limit.";
            continue;
        }

        // Guard against executable / double extensions (e.g. shell.php.jpg)
        $ext = strtolower(pathinfo($rawName, PATHINFO_EXTENSION));
        if (!in_array($ext, ALLOWED_UPLOAD_EXTENSIONS, true)) {
            $errors[] = "\"{$cleanOriginal}\" has an unsupported file type (.{$ext}).";
            continue;
        }

        if (preg_match('/\.(php\d?|phtml|phar|exe|bat|cmd|sh|js|html?|svg|jsp|asp|aspx)$/i', pathinfo($rawName, PATHINFO_FILENAME))) {
            $errors[] = "\"{$cleanOriginal}\" was rejected for security reasons.";
            continue;
        }

        $detectedMime = (string)($finfo->file($tmpPath) ?: 'application/octet-stream');
        $allowedMimes = ALLOWED_UPLOAD_MIME_TYPES[$ext] ?? [];
        if (!in_array($detectedMime, $allowedMimes, true)) {
            $errors[] = "\"{$cleanOriginal}\" content does not match its file extension ({$detectedMime}).";
            continue;
        }

        $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
        $destPath   = UPLOAD_DIR . DIRECTORY_SEPARATOR . $storedName;

        if (!move_uploaded_file($tmpPath, $destPath)) {
            $errors[] = "Could not save \"{$cleanOriginal}\" to server storage.";
            continue;
        }

        @chmod($destPath, 0640);

        $stmt = $pdo->prepare(
            'INSERT INTO complaint_attachments
                (complaint_id, uploaded_by, original_name, stored_name, file_path, mime_type, file_size)
             VALUES
                (:complaint_id, :uploaded_by, :original_name, :stored_name, :file_path, :mime_type, :file_size)'
        );
        $stmt->execute([
            ':complaint_id'  => $complaintId,
            ':uploaded_by'   => $userId,
            ':original_name' => mb_substr($cleanOriginal, 0, 255),
            ':stored_name'   => $storedName,
            ':file_path'     => 'uploads/' . $storedName,
            ':mime_type'     => $detectedMime,
            ':file_size'     => $size,
        ]);

        $saved[] = [
            'original_name' => $cleanOriginal,
            'stored_name'   => $storedName,
            'size'          => $size,
        ];
    }

    return ['saved' => $saved, 'errors' => $errors];
}

/**
 * Check if a user is allowed to access a given complaint record.
 *
 * @param array<string, mixed> $user
 */
function can_access_complaint(PDO $pdo, array $user, int $complaintId): bool
{
    $role = (string)$user['role'];
    $uid  = (int)$user['id'];

    if ($role === 'admin') {
        return true;
    }

    if ($role === 'student') {
        $stmt = $pdo->prepare('SELECT 1 FROM complaints WHERE id = :cid AND student_id = :uid LIMIT 1');
        $stmt->execute([':cid' => $complaintId, ':uid' => $uid]);
        return (bool)$stmt->fetchColumn();
    }

    if ($role === 'staff') {
        $stmt = $pdo->prepare(
            'SELECT 1 FROM complaint_assignments
             WHERE complaint_id = :cid AND staff_id = :uid AND is_current = 1
             LIMIT 1'
        );
        $stmt->execute([':cid' => $complaintId, ':uid' => $uid]);
        return (bool)$stmt->fetchColumn();
    }

    return false;
}

/**
 * Build Bootstrap pagination markup preserving existing query parameters.
 */
function render_pagination(int $currentPage, int $totalPages, array $extraParams = []): string
{
    if ($totalPages <= 1) {
        return '';
    }

    $params = array_merge($_GET, $extraParams);
    $buildUrl = static function (int $p) use ($params): string {
        $params['page'] = $p;
        return '?' . http_build_query($params);
    };

    $html = '<nav aria-label="Pagination"><ul class="pagination pagination-sm mb-0 justify-content-end">';

    $prevDisabled = $currentPage <= 1 ? ' disabled' : '';
    $html .= '<li class="page-item' . $prevDisabled . '"><a class="page-link" href="' . e($buildUrl(max(1, $currentPage - 1))) . '">&laquo; Prev</a></li>';

    $start = max(1, $currentPage - 2);
    $end   = min($totalPages, $currentPage + 2);

    if ($start > 1) {
        $html .= '<li class="page-item"><a class="page-link" href="' . e($buildUrl(1)) . '">1</a></li>';
        if ($start > 2) {
            $html .= '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
        }
    }

    for ($p = $start; $p <= $end; $p++) {
        $active = $p === $currentPage ? ' active' : '';
        $html .= '<li class="page-item' . $active . '"><a class="page-link" href="' . e($buildUrl($p)) . '">' . $p . '</a></li>';
    }

    if ($end < $totalPages) {
        if ($end < $totalPages - 1) {
            $html .= '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
        }
        $html .= '<li class="page-item"><a class="page-link" href="' . e($buildUrl($totalPages)) . '">' . $totalPages . '</a></li>';
    }

    $nextDisabled = $currentPage >= $totalPages ? ' disabled' : '';
    $html .= '<li class="page-item' . $nextDisabled . '"><a class="page-link" href="' . e($buildUrl(min($totalPages, $currentPage + 1))) . '">Next &raquo;</a></li>';

    $html .= '</ul></nav>';
    return $html;
}

/**
 * Neutralize CSV formula injection (Excel/Sheets).
 */
function csv_safe(mixed $value): string
{
    $str = (string)($value ?? '');
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

/**
 * Validate safe password strength.
 *
 * @return string|null Error message or null if valid
 */
function validate_password_strength(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return 'Password must include at least one uppercase letter.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        return 'Password must include at least one lowercase letter.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        return 'Password must include at least one number.';
    }
    return null;
}

/**
 * Resolve complaint detail link based on current user role.
 */
function complaint_detail_url(string $role, string $refOrId, bool $useRef = false): string
{
    return match ($role) {
        'admin'   => url('admin/view_complaint.php?' . ($useRef ? 'ref=' : 'id=') . urlencode($refOrId)),
        'staff'   => url('staff/view_complaint.php?' . ($useRef ? 'ref=' : 'id=') . urlencode($refOrId)),
        'student' => url('student/track_complaint.php?' . ($useRef ? 'ref=' : 'id=') . urlencode($refOrId)),
        default   => url('login.php'),
    };
}
