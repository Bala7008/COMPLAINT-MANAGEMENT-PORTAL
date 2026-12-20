<?php
/**
 * Student: Track Complaint Status, Timeline, Comments & Reopen
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

require_role(['student']);
$user = current_user();
$pdo  = get_db();
$uid  = (int)$user['id'];

$refQuery = trim((string)($_GET['ref'] ?? ''));
$idQuery  = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$complaint = null;
$notFoundMsg = '';

if ($refQuery !== '' || $idQuery) {
    if ($refQuery !== '') {
        $stmt = $pdo->prepare(
            'SELECT c.*, cat.name AS category_name, cat.icon AS category_icon, cat.sla_hours,
                    res.full_name AS resolved_by_name,
                    staff_u.full_name AS assigned_staff_name, staff_u.department AS assigned_staff_dept
             FROM complaints c
             INNER JOIN complaint_categories cat ON cat.id = c.category_id
             LEFT JOIN users res ON res.id = c.resolved_by
             LEFT JOIN complaint_assignments ca ON ca.complaint_id = c.id AND ca.is_current = 1
             LEFT JOIN users staff_u ON staff_u.id = ca.staff_id
             WHERE c.reference_number = :ref AND c.student_id = :uid
             LIMIT 1'
        );
        $stmt->execute([':ref' => strtoupper($refQuery), ':uid' => $uid]);
    } else {
        $stmt = $pdo->prepare(
            'SELECT c.*, cat.name AS category_name, cat.icon AS category_icon, cat.sla_hours,
                    res.full_name AS resolved_by_name,
                    staff_u.full_name AS assigned_staff_name, staff_u.department AS assigned_staff_dept
             FROM complaints c
             INNER JOIN complaint_categories cat ON cat.id = c.category_id
             LEFT JOIN users res ON res.id = c.resolved_by
             LEFT JOIN complaint_assignments ca ON ca.complaint_id = c.id AND ca.is_current = 1
             LEFT JOIN users staff_u ON staff_u.id = ca.staff_id
             WHERE c.id = :id AND c.student_id = :uid
             LIMIT 1'
        );
        $stmt->execute([':id' => $idQuery, ':uid' => $uid]);
    }

    $complaint = $stmt->fetch() ?: null;
    if (!$complaint) {
        $notFoundMsg = 'No complaint matching that reference was found under your account.';
    }
}

// Handle student POST actions: add comment OR reopen resolved/rejected complaint
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $complaint) {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $cid = (int)$complaint['id'];
    $ref = (string)$complaint['reference_number'];

    if ($action === 'add_comment') {
        $commentText = trim((string)($_POST['comment'] ?? ''));
        if (mb_strlen($commentText) < 2) {
            set_flash('danger', 'Comment cannot be empty.');
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO complaint_comments (complaint_id, user_id, comment, is_internal)
                 VALUES (:cid, :uid, :comment, 0)'
            );
            $ins->execute([':cid' => $cid, ':uid' => $uid, ':comment' => $commentText]);

            // Notify assigned staff & admins
            $staffStmt = $pdo->prepare('SELECT staff_id FROM complaint_assignments WHERE complaint_id = :cid AND is_current = 1 LIMIT 1');
            $staffStmt->execute([':cid' => $cid]);
            $assignedStaffId = $staffStmt->fetchColumn();
            if ($assignedStaffId) {
                create_notification($pdo, (int)$assignedStaffId, $cid, 'Student Commented', "New reply on {$ref}: " . mb_substr($commentText, 0, 100), 'info');
            }
            notify_admins($pdo, $cid, 'Student Comment Added', "Student replied on {$ref}.", 'info');

            set_flash('success', 'Your comment has been added.');
        }
        redirect('student/track_complaint.php?ref=' . urlencode($ref));
    }

    if ($action === 'reopen' && in_array((string)$complaint['status'], ['Resolved', 'Rejected'], true)) {
        $reason = trim((string)($_POST['reopen_reason'] ?? ''));
        if (mb_strlen($reason) < 10) {
            set_flash('danger', 'Please explain why you are reopening this complaint (minimum 10 characters).');
        } else {
            $pdo->beginTransaction();
            $oldStatus = (string)$complaint['status'];
            $upd = $pdo->prepare("UPDATE complaints SET status = 'Reopened' WHERE id = :cid AND student_id = :uid");
            $upd->execute([':cid' => $cid, ':uid' => $uid]);

            log_status_history($pdo, $cid, $oldStatus, 'Reopened', $uid, $reason);

            $insC = $pdo->prepare(
                'INSERT INTO complaint_comments (complaint_id, user_id, comment, is_internal)
                 VALUES (:cid, :uid, :comment, 0)'
            );
            $insC->execute([':cid' => $cid, ':uid' => $uid, ':comment' => "Complaint reopened: {$reason}"]);

            notify_admins($pdo, $cid, 'Complaint Reopened', "{$ref} was reopened by the student.", 'warning');
            $staffStmt = $pdo->prepare('SELECT staff_id FROM complaint_assignments WHERE complaint_id = :cid AND is_current = 1 LIMIT 1');
            $staffStmt->execute([':cid' => $cid]);
            $assignedStaffId = $staffStmt->fetchColumn();
            if ($assignedStaffId) {
                create_notification($pdo, (int)$assignedStaffId, $cid, 'Assigned Complaint Reopened', "{$ref} was reopened and needs follow-up.", 'warning');
            }
            $pdo->commit();
            set_flash('warning', "Complaint {$ref} has been reopened and flagged for review.");
        }
        redirect('student/track_complaint.php?ref=' . urlencode($ref));
    }
}

$history = [];
$comments = [];
$attachments = [];

if ($complaint) {
    $cid = (int)$complaint['id'];

    // Mark related notifications as read when viewing the ticket
    $readStmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND complaint_id = :cid AND is_read = 0');
    $readStmt->execute([':uid' => $uid, ':cid' => $cid]);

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

    // Students NEVER see internal staff/admin notes
    $cStmt = $pdo->prepare(
        'SELECT cm.*, u.full_name AS author_name, r.name AS author_role, r.label AS author_role_label
         FROM complaint_comments cm
         INNER JOIN users u ON u.id = cm.user_id
         INNER JOIN roles r ON r.id = u.role_id
         WHERE cm.complaint_id = :cid AND cm.is_internal = 0
         ORDER BY cm.created_at ASC, cm.id ASC'
    );
    $cStmt->execute([':cid' => $cid]);
    $comments = $cStmt->fetchAll();

    $aStmt = $pdo->prepare('SELECT * FROM complaint_attachments WHERE complaint_id = :cid ORDER BY id ASC');
    $aStmt->execute([':cid' => $cid]);
    $attachments = $aStmt->fetchAll();
}

// List student's recent refs for easy selection
$myRefsStmt = $pdo->prepare(
    'SELECT reference_number, subject, status FROM complaints WHERE student_id = :uid ORDER BY created_at DESC LIMIT 8'
);
$myRefsStmt->execute([':uid' => $uid]);
$myRefs = $myRefsStmt->fetchAll();

$pageTitle = $complaint ? ('Track ' . $complaint['reference_number']) : 'Track Complaint';
$activeNav = 'track';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- Search Bar -->
<div class="card border-0 shadow-sm mb-4 no-print">
    <div class="card-body">
        <form method="GET" action="<?= e(url('student/track_complaint.php')) ?>" class="row g-2 align-items-end">
            <div class="col-md-8 col-lg-6">
                <label for="ref" class="form-label small fw-semibold mb-1">Track by Reference Number</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="bi bi-hash"></i></span>
                    <input type="text" class="form-control font-monospace text-uppercase" id="ref" name="ref"
                           value="<?= e($refQuery ?: ($complaint['reference_number'] ?? '')) ?>"
                           placeholder="e.g., CMP-2026-0001" required>
                </div>
            </div>
            <div class="col-md-4 col-lg-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i> Track</button>
                <?php if ($complaint): ?>
                    <button type="button" class="btn btn-outline-secondary" data-print-page><i class="bi bi-printer"></i></button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<?php if ($notFoundMsg !== ''): ?>
    <div class="alert alert-warning d-flex align-items-center gap-2">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <span><?= e($notFoundMsg) ?></span>
    </div>
<?php endif; ?>

<?php if (!$complaint): ?>
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3">
            <h6 class="fw-bold text-navy mb-0">Select One of Your Recent Complaints</h6>
        </div>
        <div class="card-body p-0">
            <?php if (empty($myRefs)): ?>
                <div class="p-4 text-center text-muted small">No complaints found under your account yet.</div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($myRefs as $item): ?>
                        <a href="?ref=<?= e(urlencode((string)$item['reference_number'])) ?>"
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2 px-4 py-3">
                            <div>
                                <span class="font-monospace fw-semibold text-primary small me-2"><?= e($item['reference_number']) ?></span>
                                <span class="small text-navy"><?= e($item['subject']) ?></span>
                            </div>
                            <?= render_status_badge((string)$item['status']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <!-- Visual Status Progress Stepper -->
    <?php
    $flowSteps = ['Submitted', 'Under Review', 'Assigned', 'In Progress', 'Resolved'];
    $currentStatus = (string)$complaint['status'];
    $activeStepIdx = array_search($currentStatus, $flowSteps, true);
    if ($currentStatus === 'Reopened') {
        $activeStepIdx = 2;
    }
    ?>
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                        <span class="font-monospace fw-bold text-primary fs-5"><?= e($complaint['reference_number']) ?></span>
                        <?= render_status_badge($currentStatus) ?>
                        <?= render_priority_badge((string)$complaint['priority']) ?>
                        <?php if ((int)$complaint['is_anonymous'] === 1): ?>
                            <span class="badge bg-dark-subtle text-dark-emphasis"><i class="bi bi-incognito me-1"></i>Confidential</span>
                        <?php endif; ?>
                    </div>
                    <h4 class="fw-bold text-navy mb-1"><?= e($complaint['subject']) ?></h4>
                    <div class="small text-muted">
                        <i class="bi <?= e($complaint['category_icon']) ?> me-1"></i><?= e($complaint['category_name']) ?>
                        <?php if (!empty($complaint['location'])): ?>
                            &bull; <i class="bi bi-geo-alt ms-1 me-1"></i><?= e($complaint['location']) ?>
                        <?php endif; ?>
                        &bull; Submitted <?= e(format_datetime((string)$complaint['created_at'])) ?>
                    </div>
                </div>
                <?php if (in_array($currentStatus, ['Resolved', 'Rejected'], true)): ?>
                    <button class="btn btn-outline-warning btn-sm no-print" data-bs-toggle="modal" data-bs-target="#reopenModal">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reopen Complaint
                    </button>
                <?php endif; ?>
            </div>

            <?php if ($currentStatus !== 'Rejected'): ?>
                <div class="status-stepper mt-3">
                    <?php foreach ($flowSteps as $idx => $stepName): ?>
                        <?php
                        $cls = '';
                        if ($activeStepIdx !== false && $idx < $activeStepIdx) {
                            $cls = 'completed';
                        } elseif ($activeStepIdx !== false && $idx === $activeStepIdx) {
                            $cls = 'active';
                        }
                        ?>
                        <div class="stepper-item <?= $cls ?>">
                            <div class="stepper-dot"><i class="bi <?= $cls === 'completed' ? 'bi-check' : e(status_icon($stepName)) ?>"></i></div>
                            <div class="stepper-label"><?= e($stepName) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-4">
        <!-- Main Column -->
        <div class="col-lg-8 d-grid gap-4 align-content-start">
            <!-- Description -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3">
                    <h6 class="fw-bold text-navy mb-0">Complaint Details</h6>
                </div>
                <div class="card-body">
                    <p class="mb-0 text-break" style="white-space: pre-line;"><?= e($complaint['description']) ?></p>

                    <?php if (!empty($complaint['resolution_notes'])): ?>
                        <div class="alert <?= $currentStatus === 'Rejected' ? 'alert-danger' : 'alert-success' ?> mt-4 mb-0">
                            <div class="fw-bold small mb-1">
                                <i class="bi <?= $currentStatus === 'Rejected' ? 'bi-x-circle-fill' : 'bi-check-circle-fill' ?> me-1"></i>
                                <?= $currentStatus === 'Rejected' ? 'Rejection Reason' : 'Resolution Details' ?>
                            </div>
                            <div class="small" style="white-space: pre-line;"><?= e($complaint['resolution_notes']) ?></div>
                            <?php if (!empty($complaint['resolved_at'])): ?>
                                <div class="extra-small mt-2 opacity-75">
                                    Resolved on <?= e(format_datetime((string)$complaint['resolved_at'])) ?>
                                    <?php if (!empty($complaint['resolved_by_name'])): ?> by <?= e($complaint['resolved_by_name']) ?><?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Attachments -->
            <?php if (!empty($attachments)): ?>
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white py-3">
                        <h6 class="fw-bold text-navy mb-0"><i class="bi bi-paperclip me-1"></i>Attached Files (<?= count($attachments) ?>)</h6>
                    </div>
                    <div class="list-group list-group-flush">
                        <?php foreach ($attachments as $att): ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
                                <div class="text-truncate">
                                    <i class="bi bi-file-earmark text-primary me-2"></i>
                                    <span class="small fw-medium"><?= e($att['original_name']) ?></span>
                                    <span class="extra-small text-muted ms-2"><?= e(format_file_size((int)$att['file_size'])) ?></span>
                                </div>
                                <a href="<?= e(url('download.php?id=' . (int)$att['id'])) ?>" class="btn btn-sm btn-outline-primary flex-shrink-0 no-print">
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
                    <h6 class="fw-bold text-navy mb-0"><i class="bi bi-chat-dots me-1"></i>Discussion &amp; Additional Information</h6>
                </div>
                <div class="card-body">
                    <?php if (empty($comments)): ?>
                        <p class="small text-muted mb-3">No comments posted yet. You can add additional information below.</p>
                    <?php else: ?>
                        <div class="d-grid gap-3 mb-4">
                            <?php foreach ($comments as $cm): ?>
                                <?php $isSelf = (int)$cm['user_id'] === $uid; ?>
                                <div class="comment-bubble <?= $isSelf ? 'self' : 'other' ?>">
                                    <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                        <div>
                                            <span class="fw-semibold small"><?= e($cm['author_name']) ?></span>
                                            <span class="badge bg-light text-muted border extra-small ms-1"><?= e($cm['author_role_label']) ?></span>
                                        </div>
                                        <span class="extra-small text-muted"><?= e(format_datetime((string)$cm['created_at'])) ?></span>
                                    </div>
                                    <div class="small mb-0" style="white-space: pre-line;"><?= e($cm['comment']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="?ref=<?= e(urlencode((string)$complaint['reference_number'])) ?>" class="no-print">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_comment">
                        <label for="comment" class="form-label small fw-semibold">Add a Comment or Update</label>
                        <textarea class="form-control mb-2" id="comment" name="comment" rows="3"
                                  placeholder="Share additional details, clarifications, or feedback..." required></textarea>
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="bi bi-send me-1"></i> Post Comment
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Sidebar Column: Info + Timeline -->
        <div class="col-lg-4 d-grid gap-4 align-content-start">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3">
                    <h6 class="fw-bold text-navy mb-0">Ticket Summary</h6>
                </div>
                <div class="card-body small">
                    <dl class="row mb-0 gy-2">
                        <dt class="col-5 text-muted">Status</dt>
                        <dd class="col-7 mb-0"><?= render_status_badge($currentStatus) ?></dd>
                        <dt class="col-5 text-muted">Priority</dt>
                        <dd class="col-7 mb-0"><?= render_priority_badge((string)$complaint['priority']) ?></dd>
                        <dt class="col-5 text-muted">Assigned To</dt>
                        <dd class="col-7 mb-0"><?= e($complaint['assigned_staff_name'] ?: 'Pending assignment') ?></dd>
                        <?php if (!empty($complaint['assigned_staff_dept'])): ?>
                            <dt class="col-5 text-muted">Department</dt>
                            <dd class="col-7 mb-0"><?= e($complaint['assigned_staff_dept']) ?></dd>
                        <?php endif; ?>
                        <dt class="col-5 text-muted">Target SLA</dt>
                        <dd class="col-7 mb-0"><?= (int)$complaint['sla_hours'] ?> hours</dd>
                        <dt class="col-5 text-muted">Last Updated</dt>
                        <dd class="col-7 mb-0"><?= e(format_datetime((string)$complaint['updated_at'])) ?></dd>
                    </dl>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3">
                    <h6 class="fw-bold text-navy mb-0"><i class="bi bi-clock-history me-1"></i>Status Timeline</h6>
                </div>
                <div class="card-body">
                    <div class="timeline">
                        <?php foreach ($history as $h): ?>
                            <div class="timeline-item">
                                <div class="timeline-marker"></div>
                                <div class="timeline-content">
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <span class="fw-semibold small text-navy"><?= e($h['new_status']) ?></span>
                                        <span class="extra-small text-muted text-nowrap"><?= e(format_datetime((string)$h['created_at'], 'd M, h:i A')) ?></span>
                                    </div>
                                    <div class="extra-small text-muted">
                                        by <?= e($h['actor_name']) ?> (<?= e($h['actor_role']) ?>)
                                    </div>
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

    <!-- Reopen Modal -->
    <?php if (in_array($currentStatus, ['Resolved', 'Rejected'], true)): ?>
        <div class="modal fade" id="reopenModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" action="?ref=<?= e(urlencode((string)$complaint['reference_number'])) ?>" class="modal-content">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reopen">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold">Reopen Complaint</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted">Explain why this complaint needs to be reopened so administrators and staff can follow up.</p>
                        <textarea class="form-control" name="reopen_reason" rows="4" minlength="10"
                                  placeholder="e.g., Issue recurred after repair..." required></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-warning text-dark fw-semibold">Confirm Reopen</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
