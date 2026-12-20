<?php
/**
 * Staff: Complaint Detail, Progress Update, Resolution & Comments
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

require_role(['staff']);
$user = current_user();
$pdo  = get_db();
$uid  = (int)$user['id'];

$cid = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$cid || $cid <= 0) {
    set_flash('warning', 'Invalid complaint identifier.');
    redirect('staff/assigned_complaints.php');
}

// Verify ownership/assignment
$stmt = $pdo->prepare(
    'SELECT c.*, cat.name AS category_name, cat.icon AS category_icon, cat.sla_hours,
            s.full_name AS student_name, s.email AS student_email, s.roll_or_emp_id AS student_roll,
            s.department AS student_dept, s.phone AS student_phone,
            ca.assignment_note, ca.assigned_at, ab.full_name AS assigned_by_name
     FROM complaints c
     INNER JOIN complaint_assignments ca ON ca.complaint_id = c.id AND ca.is_current = 1 AND ca.staff_id = :uid
     INNER JOIN complaint_categories cat ON cat.id = c.category_id
     INNER JOIN users s ON s.id = c.student_id
     INNER JOIN users ab ON ab.id = ca.assigned_by
     WHERE c.id = :cid
     LIMIT 1'
);
$stmt->execute([':cid' => $cid, ':uid' => $uid]);
$complaint = $stmt->fetch();

if (!$complaint) {
    http_response_code(403);
    set_flash('danger', 'This complaint is not assigned to you.');
    redirect('staff/assigned_complaints.php');
}

$ref = (string)$complaint['reference_number'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'update_progress') {
        $newStatus  = trim((string)($_POST['status'] ?? ''));
        $remarks    = trim((string)($_POST['remarks'] ?? ''));
        $resolution = trim((string)($_POST['resolution_notes'] ?? ''));

        if (!in_array($newStatus, STAFF_ALLOWED_STATUSES, true)) {
            set_flash('danger', 'Invalid status selected for staff update.');
        } elseif ($newStatus === 'Resolved' && mb_strlen($resolution) < 10) {
            set_flash('danger', 'Please provide clear resolution details (minimum 10 characters) before marking as Resolved.');
        } else {
            $oldStatus = (string)$complaint['status'];
            $pdo->beginTransaction();

            if ($newStatus === 'Resolved') {
                $upd = $pdo->prepare(
                    'UPDATE complaints
                     SET status = :status, resolution_notes = :res, resolved_by = :rby, resolved_at = NOW()
                     WHERE id = :cid'
                );
                $upd->execute([
                    ':status' => $newStatus,
                    ':res'    => $resolution,
                    ':rby'    => $uid,
                    ':cid'    => $cid,
                ]);
                $logText = $remarks !== '' ? $remarks : $resolution;
            } else {
                $upd = $pdo->prepare('UPDATE complaints SET status = :status WHERE id = :cid');
                $upd->execute([':status' => $newStatus, ':cid' => $cid]);
                $logText = $remarks !== '' ? $remarks : "Status updated to {$newStatus} by assigned staff.";
            }

            log_status_history($pdo, $cid, $oldStatus, $newStatus, $uid, $logText);

            // Notify student
            $nType = $newStatus === 'Resolved' ? 'success' : 'info';
            create_notification(
                $pdo,
                (int)$complaint['student_id'],
                $cid,
                "Complaint {$newStatus}",
                "{$ref} has been updated to '{$newStatus}' by assigned staff.",
                $nType
            );

            // Notify admins
            notify_admins(
                $pdo,
                $cid,
                "Staff Updated {$ref}",
                "{$user['full_name']} changed status to {$newStatus}.",
                $nType
            );

            $pdo->commit();
            set_flash('success', "Complaint {$ref} updated to {$newStatus}.");
        }
        redirect('staff/view_complaint.php?id=' . $cid);
    }

    if ($action === 'add_comment') {
        $commentText = trim((string)($_POST['comment'] ?? ''));
        $isInternal  = isset($_POST['is_internal']) ? 1 : 0;

        if (mb_strlen($commentText) < 2) {
            set_flash('danger', 'Comment cannot be empty.');
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO complaint_comments (complaint_id, user_id, comment, is_internal)
                 VALUES (:cid, :uid, :comment, :internal)'
            );
            $ins->execute([
                ':cid'      => $cid,
                ':uid'      => $uid,
                ':comment'  => $commentText,
                ':internal' => $isInternal,
            ]);

            if ($isInternal === 0) {
                create_notification(
                    $pdo,
                    (int)$complaint['student_id'],
                    $cid,
                    'New Staff Update',
                    "Update on {$ref}: " . mb_substr($commentText, 0, 120),
                    'info'
                );
            }
            notify_admins($pdo, $cid, $isInternal ? 'Internal Note Added' : 'Staff Comment Added', "{$user['full_name']} commented on {$ref}.", 'info');

            set_flash('success', $isInternal ? 'Internal note saved.' : 'Public comment posted to student.');
        }
        redirect('staff/view_complaint.php?id=' . $cid);
    }
}

// Mark related notifications as read
$pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND complaint_id = :cid AND is_read = 0')
    ->execute([':uid' => $uid, ':cid' => $cid]);

// Load history, comments (staff can see internal notes), attachments
$hStmt = $pdo->prepare(
    'SELECT h.*, u.full_name AS actor_name, r.label AS actor_role
     FROM complaint_status_history h
     INNER JOIN users u ON u.id = h.changed_by
     INNER JOIN roles r ON r.id = u.role_id
     WHERE h.complaint_id = :cid
     ORDER BY h.created_at DESC, h.id DESC'
);
$hStmt->execute([':cid' => $cid]);
$history = $hStmt->fetchAll();

$cStmt = $pdo->prepare(
    'SELECT cm.*, u.full_name AS author_name, r.label AS author_role_label
     FROM complaint_comments cm
     INNER JOIN users u ON u.id = cm.user_id
     INNER JOIN roles r ON r.id = u.role_id
     WHERE cm.complaint_id = :cid
     ORDER BY cm.created_at ASC, cm.id ASC'
);
$cStmt->execute([':cid' => $cid]);
$comments = $cStmt->fetchAll();

$aStmt = $pdo->prepare('SELECT * FROM complaint_attachments WHERE complaint_id = :cid ORDER BY id ASC');
$aStmt->execute([':cid' => $cid]);
$attachments = $aStmt->fetchAll();

$pageTitle = 'Manage ' . $ref;
$activeNav = 'assigned';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <a href="<?= e(url('staff/assigned_complaints.php')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Back to Assigned List
    </a>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-print-page>
        <i class="bi bi-printer me-1"></i>Print Report
    </button>
</div>

<div class="row g-4">
    <!-- Left Detail Column -->
    <div class="col-lg-8 d-grid gap-4 align-content-start">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="font-monospace fw-bold text-primary fs-5"><?= e($ref) ?></span>
                    <?= render_status_badge((string)$complaint['status']) ?>
                    <?= render_priority_badge((string)$complaint['priority']) ?>
                    <?php if ((int)$complaint['is_anonymous'] === 1): ?>
                        <span class="badge bg-dark-subtle text-dark-emphasis"><i class="bi bi-incognito me-1"></i>Confidential</span>
                    <?php endif; ?>
                </div>
                <h4 class="fw-bold text-navy mb-2"><?= e($complaint['subject']) ?></h4>
                <div class="small text-muted mb-3">
                    <i class="bi <?= e($complaint['category_icon']) ?> me-1"></i><?= e($complaint['category_name']) ?>
                    <?php if (!empty($complaint['location'])): ?>
                        &bull; <i class="bi bi-geo-alt ms-1 me-1"></i><?= e($complaint['location']) ?>
                    <?php endif; ?>
                    &bull; Target SLA: <?= (int)$complaint['sla_hours'] ?> hrs
                </div>
                <div class="p-3 bg-light rounded-3 small" style="white-space: pre-line;"><?= e($complaint['description']) ?></div>

                <?php if (!empty($complaint['assignment_note'])): ?>
                    <div class="alert alert-info small mt-3 mb-0">
                        <i class="bi bi-person-check-fill me-1"></i><strong>Admin Assignment Note:</strong>
                        <?= e($complaint['assignment_note']) ?>
                        <span class="extra-small text-muted ms-2">— <?= e($complaint['assigned_by_name']) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($complaint['resolution_notes'])): ?>
                    <div class="alert alert-success small mt-3 mb-0">
                        <div class="fw-bold mb-1"><i class="bi bi-check-circle-fill me-1"></i>Submitted Resolution Notes</div>
                        <div style="white-space: pre-line;"><?= e($complaint['resolution_notes']) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($attachments)): ?>
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3">
                    <h6 class="fw-bold text-navy mb-0"><i class="bi bi-paperclip me-1"></i>Attachments (<?= count($attachments) ?>)</h6>
                </div>
                <div class="list-group list-group-flush">
                    <?php foreach ($attachments as $att): ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
                            <div class="text-truncate">
                                <i class="bi bi-file-earmark text-primary me-2"></i>
                                <span class="small fw-medium"><?= e($att['original_name']) ?></span>
                                <span class="extra-small text-muted ms-2"><?= e(format_file_size((int)$att['file_size'])) ?></span>
                            </div>
                            <a href="<?= e(url('download.php?id=' . (int)$att['id'])) ?>" class="btn btn-sm btn-outline-primary no-print">
                                <i class="bi bi-download me-1"></i>Download
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Comments -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold text-navy mb-0"><i class="bi bi-chat-dots me-1"></i>Comments &amp; Internal Notes</h6>
            </div>
            <div class="card-body">
                <?php if (empty($comments)): ?>
                    <p class="small text-muted">No comments yet.</p>
                <?php else: ?>
                    <div class="d-grid gap-3 mb-4">
                        <?php foreach ($comments as $cm): ?>
                            <?php $internal = (int)$cm['is_internal'] === 1; ?>
                            <div class="comment-bubble <?= $internal ? 'internal' : ((int)$cm['user_id'] === $uid ? 'self' : 'other') ?>">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                    <div>
                                        <span class="fw-semibold small"><?= e($cm['author_name']) ?></span>
                                        <span class="badge bg-light text-muted border extra-small ms-1"><?= e($cm['author_role_label']) ?></span>
                                        <?php if ($internal): ?>
                                            <span class="badge bg-warning text-dark extra-small ms-1"><i class="bi bi-lock-fill me-1"></i>Internal Only</span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="extra-small text-muted"><?= e(format_datetime((string)$cm['created_at'])) ?></span>
                                </div>
                                <div class="small" style="white-space: pre-line;"><?= e($cm['comment']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="?id=<?= $cid ?>" class="no-print">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_comment">
                    <textarea class="form-control mb-2" name="comment" rows="3" placeholder="Write a progress update or internal note..." required></textarea>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="is_internal" name="is_internal" value="1">
                            <label class="form-check-label small text-muted" for="is_internal">Mark as internal note (hidden from student)</label>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-send me-1"></i>Post Comment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Right Action Column -->
    <div class="col-lg-4 d-grid gap-4 align-content-start">
        <!-- Update Progress Card -->
        <div class="card border-0 shadow-sm no-print">
            <div class="card-header bg-navy text-white py-3">
                <h6 class="mb-0 fw-semibold"><i class="bi bi-sliders me-2 text-warning"></i>Update Progress / Resolve</h6>
            </div>
            <div class="card-body">
                <form method="POST" action="?id=<?= $cid ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_progress">

                    <div class="mb-3">
                        <label for="staffStatus" class="form-label small fw-semibold">Update Status</label>
                        <select class="form-select form-select-sm" id="staffStatus" name="status" required>
                            <?php foreach (STAFF_ALLOWED_STATUSES as $st): ?>
                                <option value="<?= e($st) ?>" <?= $complaint['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="staffRemarks" class="form-label small fw-semibold">Progress Remarks</label>
                        <textarea class="form-control form-control-sm" id="staffRemarks" name="remarks" rows="2"
                                  placeholder="Brief update recorded in status history..."></textarea>
                    </div>

                    <div class="mb-3" id="resolutionBox">
                        <label for="resolution_notes" class="form-label small fw-semibold">
                            Resolution Details <span class="text-danger" id="resReqMark">*</span>
                        </label>
                        <textarea class="form-control form-control-sm" id="resolution_notes" name="resolution_notes" rows="4"
                                  placeholder="Describe exact action taken to resolve the complaint..."><?= e($complaint['resolution_notes'] ?? '') ?></textarea>
                        <div class="form-text extra-small">Required when marking status as Resolved.</div>
                    </div>

                    <button type="submit" class="btn btn-success btn-sm w-100 fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i> Save Update
                    </button>
                </form>
            </div>
        </div>

        <!-- Student Card (honors confidentiality flag) -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold text-navy mb-0">Submitted By</h6>
            </div>
            <div class="card-body small">
                <?php if ((int)$complaint['is_anonymous'] === 1): ?>
                    <div class="text-muted fst-italic"><i class="bi bi-incognito me-1"></i>Identity hidden per student confidentiality request. Coordinate via portal comments or administrator.</div>
                <?php else: ?>
                    <div class="fw-semibold text-navy"><?= e($complaint['student_name']) ?></div>
                    <div class="text-muted"><?= e($complaint['student_dept']) ?> &bull; <?= e($complaint['student_roll'] ?: 'N/A') ?></div>
                    <div class="text-muted mt-1"><i class="bi bi-envelope me-1"></i><?= e($complaint['student_email']) ?></div>
                    <?php if (!empty($complaint['student_phone'])): ?>
                        <div class="text-muted"><i class="bi bi-telephone me-1"></i><?= e($complaint['student_phone']) ?></div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Status Timeline -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold text-navy mb-0"><i class="bi bi-clock-history me-1"></i>Status History</h6>
            </div>
            <div class="card-body">
                <div class="timeline">
                    <?php foreach ($history as $h): ?>
                        <div class="timeline-item">
                            <div class="timeline-marker"></div>
                            <div class="timeline-content">
                                <div class="d-flex justify-content-between gap-2">
                                    <span class="fw-semibold small text-navy"><?= e($h['new_status']) ?></span>
                                    <span class="extra-small text-muted text-nowrap"><?= e(format_datetime((string)$h['created_at'], 'd M, h:i A')) ?></span>
                                </div>
                                <div class="extra-small text-muted">by <?= e($h['actor_name']) ?> (<?= e($h['actor_role']) ?>)</div>
                                <?php if (!empty($h['remarks'])): ?>
                                    <div class="extra-small mt-1 text-body-secondary"><?= e($h['remarks']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$inlineScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', () => {
    const sel = document.getElementById('staffStatus');
    const resMark = document.getElementById('resReqMark');
    const resField = document.getElementById('resolution_notes');
    const sync = () => {
        const isRes = sel && sel.value === 'Resolved';
        if (resMark) resMark.style.display = isRes ? 'inline' : 'none';
        if (resField) resField.required = isRes;
    };
    if (sel) { sel.addEventListener('change', sync); sync(); }
});
</script>
HTML;
require_once dirname(__DIR__) . '/includes/footer.php';
?>
