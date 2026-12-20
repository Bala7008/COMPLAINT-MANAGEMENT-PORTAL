<?php
/**
 * Secure Complaint Attachment Download Endpoint
 * Verifies authentication, role/ownership, and prevents path traversal.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();
$user = current_user();

$attachmentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$attachmentId || $attachmentId <= 0) {
    http_response_code(400);
    exit('Invalid attachment request.');
}

$pdo = get_db();
$stmt = $pdo->prepare(
    'SELECT id, complaint_id, original_name, stored_name, mime_type, file_size
     FROM complaint_attachments
     WHERE id = :id
     LIMIT 1'
);
$stmt->execute([':id' => $attachmentId]);
$attachment = $stmt->fetch();

if (!$attachment) {
    http_response_code(404);
    exit('Attachment not found.');
}

if (!can_access_complaint($pdo, $user, (int)$attachment['complaint_id'])) {
    http_response_code(403);
    exit('You do not have permission to download this file.');
}

$safeStored = basename((string)$attachment['stored_name']);
$fullPath = realpath(UPLOAD_DIR . DIRECTORY_SEPARATOR . $safeStored);
$uploadRoot = realpath(UPLOAD_DIR);

if ($fullPath === false || $uploadRoot === false || !str_starts_with($fullPath, $uploadRoot . DIRECTORY_SEPARATOR) || !is_file($fullPath)) {
    http_response_code(404);
    exit('File is missing on the server.');
}

$downloadName = str_replace(['"', "\r", "\n"], '_', (string)$attachment['original_name']);
$mime = (string)($attachment['mime_type'] ?: 'application/octet-stream');

header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($fullPath));
header('Cache-Control: private, no-store, max-age=0');

readfile($fullPath);
exit;
