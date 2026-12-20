<?php
/**
 * Application Configuration
 * College Complaint Management Portal
 */

declare(strict_types=1);

if (!defined('PORTAL_INIT')) {
    define('PORTAL_INIT', true);
}

// Application Metadata
define('APP_NAME', 'CampusResolve');
define('APP_FULL_NAME', 'College Complaint Management Portal');
define('APP_INSTITUTION', 'National Institute of Engineering & Science');
define('APP_VERSION', '1.0.0');

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Detect Base URL dynamically so the portal works both at:
//   http://localhost/complaint_portal/   (XAMPP htdocs)
//   http://localhost:8000/               (PHP built-in server)
function portal_detect_base_url(): string
{
    static $baseUrl = null;
    if ($baseUrl !== null) {
        return $baseUrl;
    }

    $envBase = getenv('APP_BASE_URL');
    if ($envBase !== false && $envBase !== '') {
        $baseUrl = rtrim($envBase, '/');
        return $baseUrl;
    }

    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']) : '';
    $appRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));

    if ($docRoot !== '' && strpos($appRoot, $docRoot) === 0) {
        $relative = substr($appRoot, strlen($docRoot));
        $baseUrl = rtrim($relative, '/');
    } else {
        $baseUrl = '';
    }

    return $baseUrl;
}

define('BASE_URL', portal_detect_base_url());
define('APP_ROOT', dirname(__DIR__));
define('UPLOAD_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'uploads');

// File Upload Settings
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5 MB per file
define('MAX_UPLOAD_FILES', 3);
define('ALLOWED_UPLOAD_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'txt']);
define('ALLOWED_UPLOAD_MIME_TYPES', [
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
    'gif'  => ['image/gif'],
    'webp' => ['image/webp'],
    'pdf'  => ['application/pdf'],
    'doc'  => ['application/msword', 'application/octet-stream'],
    'docx' => [
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/zip',
    ],
    'txt'  => ['text/plain'],
]);

// Pagination
define('ITEMS_PER_PAGE', 10);

// Complaint Status Workflow
define('COMPLAINT_STATUSES', [
    'Submitted',
    'Under Review',
    'Assigned',
    'In Progress',
    'Resolved',
    'Rejected',
    'Reopened',
]);

define('COMPLAINT_PRIORITIES', ['Low', 'Medium', 'High', 'Urgent']);

// Allowed status transitions by role
define('STAFF_ALLOWED_STATUSES', [
    'Assigned',
    'In Progress',
    'Resolved',
]);

// Login rate limiting (session-based defense-in-depth)
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_SECONDS', 300); // 5 minutes

// Environment mode ('development' or 'production')
define('APP_ENV', getenv('APP_ENV') ?: 'development');

if (APP_ENV === 'production') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}
