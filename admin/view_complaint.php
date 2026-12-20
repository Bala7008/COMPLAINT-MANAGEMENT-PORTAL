<?php
/**
 * Admin: Manage Single Complaint (Assign Staff, Change Status, Resolution, Comments)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

require_role(['admin']);
$user      = current_user();
$pdo       = get_db();
$adminId   = (int)$user['id'];
$staffList = get_active_staff();

$cid = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$refParam = trim((string)($_GET['ref'] ?? ''));

if ($cid && $cid > 0) {
    $stmt = $pdo->prepare(
        'SELECT c.*, cat.name AS category_name, cat.icon AS category_icon, cat.sla_hours,
                s.full_name AS student_name, s.email AS student_email, s.roll_or_emp_id AS student_roll,
                s.department AS student_dept, s.phone AS student_phone, s.year_of_study AS student_year,
                res.full_name AS resolved_by_name,
                ca.staff_id AS current_staff_id, ca.assignment_note, ca.assigned_at,
                st.full_name AS current_staff_name, st.department AS current_staff_dept
         FROM complaints c
         INNER JOIN complaint_categories cat ON cat.id = c.category_id
         INNER JOIN users s ON s.id = c.student_id
         LEFT JOIN users res ON res.id = c.resolved_by
         LEFT JOIN complaint_assignments ca ON ca.complaint_id = c.id AND ca.is_current = 1
         LEFT JOIN users st ON st.id = ca.staff_id
         WHERE c.id = :cid
         LIMIT 1'
    );
    $stmt->execute([':cid' => $cid]);
} elseif ($refParam !== '') {
    $stmt = $pdo->prepare(
        'SELECT c.*, cat.name AS category_name, cat.icon AS category_icon, cat.sla_hours,
                s.full_name AS student_name, s.email AS student_email, s.roll_or_emp_id AS student_roll,
                s.department AS student_dept, s.phone AS student_phone, s.year_of_study AS student_year,
                res.full_name AS resolved_by_name,
                ca.staff_id AS current_staff_id, ca.assignment_note, ca.assigned_at,
                st.full_name AS current_staff_name, st.department AS current_staff_dept
         FROM complaints c
         INNER JOIN complaint_categories cat ON cat.id = c.category_id
         INNER JOIN users s ON s.id = c.student_id
         LEFT JOIN users res ON res.id = c.resolved_by
         LEFT JOIN complaint_assignments ca ON ca.complaint_id = c.id AND ca.is_current = 1
         LEFT JOIN users st ON st.id = ca.staff_id
         WHERE c.reference_number = :ref
         LIMIT 1'
    );
    $stmt->execute([':ref' => strtoupper($refParam)]);
} else {
    set_flash('warning', 'Complaint not specified.');
    redirect('admin/complaints.php');
}

$complaint = $stmt->fetch();
if (!$complaint) {
    set_flash('danger', 'Complaint record not found.');
    redirect('admin/complaints.php');
}

$cid = (int)$complaint['id'];
$ref = (string)$complaint['reference_number'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'assign_staff') {
        $newStaffId = filter_input(INPUT_POST, 'staff_id', FILTER_VALIDATE_INT);
        $note       = trim((string)($_POST['assignment_note'] ?? ''));

        $validStaffIds = array_map(static fn($s) => (int)$s['id'], $staffList);
        if (!$newStaffId || !in_array($newStaffId, $validStaffIds, true)) {
            set_flash('danger', 'Please select a valid active staff member.');
        } else {
            $pdo->beginTransaction();

            // Mark previous assignment(s) inactive
            $pdo->prepare('UPDATE complaint_assignments SET is_current = 0 WHERE complaint_id = :cid')
                ->execute([':cid' => $cid]);

            $ins = $pdo->prepare(
                'INSERT INTO complaint_assignments (complaint_id, staff_id, assigned_by, assignment_note, is_current)
                 VALUES (:cid, :sid, :by, :note, 1)'
            );
            $ins->execute([
                ':cid'  => $cid,
                ':sid'  => $newStaffId,
                ':by'   => $adminId,
                ':note' => $note !== '' ? $note : null,
            ]);

            $oldStatus = (string)$complaint['status'];
            $nextStatus = in_array($oldStatus, ['Submitted', 'Under Review', 'Reopened'], true) ? 'Assigned' : $oldStatus;

            if ($nextStatus !== $oldStatus) {
                $pdo->prepare('UPDATE complaints SET status = :st WHERE id = :cid')
                    ->execute([':st' => $nextStatus, ':cid' => $cid]);
            }

            $staffName = '';
            foreach ($staffList as $stItem) {
                if ((int)$stItem['id'] === $newStaffId) {
                    $staffName = (string)$stItem['full_name'];
                    break;
                }
            }

            log_status_history(
                $pdo,
                $cid,
                $oldStatus,
                $nextStatus,
                $adminId,
                "Assigned to {$staffName}." . ($note !== '' ? " Note: {$note}" : '')
            );

            create_notification(
                $pdo,
                $newStaffId,
                $cid,
                'New Complaint Assigned',
                "You have been assigned {$ref}: {$complaint['subject']}",
                'warning'
            );
            create_notification(
                $pdo,
                (int)$complaint['student_id'],
                $cid,
                'Complaint Assigned',
                "{$ref} has been assigned to {$staffName} for resolution.",
                'info'
            );

            $pdo->commit();
            set_flash('success', "Complaint {$ref} assigned to {$staffName}.");
        }
        redirect('admin/view_complaint.php?id=' . $cid);
    }

    if ($action === 'update_status') {
        $newStatus  = trim((string)($_POST['status'] ?? ''));
        $newPrio    = trim((string)($_POST['priority'] ?? (string)$complaint['priority']));
        $remarks    = trim((string)($_POST['remarks'] ?? ''));
        $resolution = trim((string)($_POST['resolution_notes'] ?? ''));

        if (!in_array($newStatus, COMPLAINT_STATUSES, true)) {
            set_flash('danger', 'Invalid status selected.');
        } elseif (!in_array($newPrio, COMPLAINT_PRIORITIES, true)) {
            set_flash('danger', 'Invalid priority selected.');
        } else {
            $oldStatus = (string)$complaint['status'];
            $pdo->beginTransaction();

            if ($newStatus === 'Resolved') {
                $upd = $pdo->prepare(
                    'UPDATE complaints
                     SET status = :st, priority = :pr, resolution_notes = :res, resolved_by = :rby, resolved_at = NOW()
                     WHERE id = :cid'
                );
                $upd->execute([
                    ':st'  => $newStatus,
                    ':pr'  => $newPrio,
                    ':res' => $resolution !== '' ? $resolution : ($remarks !== '' ? $remarks : $complaint['resolution_notes']),
                    ':rby' => $adminId,
                    ':cid' => $cid,
                ]);
            } elseif ($newStatus === 'Rejected') {
                $upd = $pdo->prepare(
                    'UPDATE complaints SET status = :st, priority = :pr, resolution_notes = :res WHERE id = :cid'
                );
                $upd->execute([
                    ':st'  => $newStatus,
                    ':pr'  => $newPrio,
                    ':res' => $resolution !== '' ? $resolution : ($remarks !== '' ? $remarks : $complaint['resolution_notes']),
                    ':cid' => $cid,
                ]);
            } else {
                $upd = $pdo->prepare(
                    'UPDATE complaints SET status = :st, priority = :pr, resolution_notes = :res WHERE id = :cid'
                );
                $upd->execute([
                    ':st'  => $newStatus,
                    ':pr'  => $newPrio,
                    ':res' => $resolution !== '' ? $resolution : $complaint['resolution_notes'],
                    ':cid' => $cid,
                ]);
            }

            $historyNote = $remarks !== '' ? $remarks : ($resolution !== '' ? $resolution : "Updated to {$newStatus} by administrator.");
            log_status_history($pdo, $cid, $oldStatus, $newStatus, $adminId, $historyNote);

            $nType = match ($newStatus) {
                'Resolved' => 'success',
                'Rejected' => 'danger',
                'Reopened' => 'warning',
                default    => 'info',
            };
            create_notification(
                $pdo,
                (int)$complaint['student_id'],
                $cid,
                "Status Updated: {$newStatus}",
                "Your complaint {$ref} status changed from {$oldStatus} to {$newStatus}.",
                $nType
            );
            if (!empty($complaint['current_staff_id'])) {
                create_notification(
                    $pdo,
                    (int)$complaint['current_staff_id'],
                    $cid,
                    "Admin Updated {$ref}",
                    "Status updated to {$newStatus}.",
                    $nType
                );
            }

            $pdo->commit();
            set_flash('success', "Complaint {$ref} updated successfully.");
        }
        redirect('admin/view_complaint.php?id=' . $cid);
    }

    if ($action === 'add_comment') {
        $commentText = trim((string)($_POST['comment'] ?? ''));
        $isInternal  = isset($_POST['is_internal']) ? 1 : 0;
        if (mb_strlen($commentText) < 2) {
            set_flash('danger', 'Comment cannot be empty.');
        } else {
            $pdo->prepare(
                'INSERT INTO complaint_comments (complaint_id, user_id, comment, is_internal)
                 VALUES (:cid, :uid, :cm, :int)'
            )->execute([':cid' => $cid, ':uid' => $adminId, ':cm' => $commentText, ':int' => $isInternal]);

            if ($isInternal === 0) {
                create_notification($pdo, (int)$complaint['student_id'], $cid, 'Admin Commented', "Administrator posted an update on {$ref}.", 'info');
            }
            if (!empty($complaint['current_staff_id'])) {
                create_notification($pdo, (int)$complaint['current_staff_id'], $cid, 'Admin Note on Ticket', "New note on {$ref}.", 'info');
            }
            set_flash('success', $isInternal ? 'Internal note added.' : 'Comment posted.');
        }
        redirect('admin/view_complaint.php?id=' . $cid);
    }
}

// Mark related notifications as read
$pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND complaint_id = :cid AND is_read = 0')
    ->execute([':uid' => $adminId, ':cid' => $cid]);

// Load history, comments, attachments, assignment log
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
$activeNav = 'complaints';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <a href="<?= e(url('admin/complaints.php')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Back to Complaints
    </a>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-print-page>
        <i class="bi bi-printer me-1"></i>Print Complaint Report
    </button>
</div>

<div class="row g-4">
    <div class="col-lg-8 d-grid gap-4 align-content-start">
        <!-- Main Ticket Card -->
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="font-monospace fw-bold text-primary fs-5"><?= e($ref) ?></span>
                    <?= render_status_badge((string)$complaint['status']) ?>
                    <?= render_priority_badge((string)$complaint['priority']) ?>
                    <?php if ((int)$complaint['is_anonymous'] === 1): ?>
                        <span class="badge bg-dark-subtle text-dark-emphasis"><i class="bi bi-incognito me-1"></i>Confidential Request</span>
                    <?php endif; ?>
                </div>
                <h4 class="fw-bold text-navy mb-2"><?= e($complaint['subject']) ?></h4>
                <div class="small text-muted mb-3">
                    <i class="bi <?= e($complaint['category_icon']) ?> me-1"></i><?= e($complaint['category_name']) ?>
                    <?php if (!empty($complaint['location'])): ?>
                        &bull; <i class="bi bi-geo-alt ms-1 me-1"></i><?= e($complaint['location']) ?>
                    <?php endif; ?>
                    &bull; Filed <?= e(format_datetime((string)$complaint['created_at'])) ?>
                    &bull; SLA: <?= (int)$complaint['sla_hours'] ?> hrs
                </div>

                <div class="p-3 bg-light rounded-3 small" style="white-space: pre-line;"><?= e($complaint['description']) ?></div>

                <?php if (!empty($complaint['resolution_notes'])): ?>
                    <div class="alert <?= $complaint['status'] === 'Rejected' ? 'alert-danger' : 'alert-success' ?> small mt-3 mb-0">
                        <div class="fw-bold mb-1">
                            <?= $complaint['status'] === 'Rejected' ? 'Rejection Reason' : 'Resolution Notes' ?>
                        </div>
                        <div style="white-space: pre-line;"><?= e($complaint['resolution_notes']) ?></div>
                        <?php if (!empty($complaint['resolved_at'])): ?>
                            <div class="extra-small mt-1 opacity-75">
                                Resolved <?= e(format_datetime((string)$complaint['resolved_at'])) ?>
                                <?= $complaint['resolved_by_name'] ? ' by ' . e($complaint['resolved_by_name']) : '' ?>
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
                    <h6 class="fw-bold text-navy mb-0"><i class="bi bi-paperclip me-1"></i>Supporting Attachments (<?= count($attachments) ?>)</h6>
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
                <h6 class="fw-bold text-navy mb-0"><i class="bi bi-chat-dots me-1"></i>Communication &amp; Notes</h6>
            </div>
            <div class="card-body">
                <?php if (empty($comments)): ?>
                    <p class="small text-muted">No comments posted yet.</p>
                <?php else: ?>
                    <div class="d-grid gap-3 mb-4">
                        <?php foreach ($comments as $cm): ?>
                            <?php $internal = (int)$cm['is_internal'] === 1; ?>
                            <div class="comment-bubble <?= $internal ? 'internal' : ((int)$cm['user_id'] === $adminId ? 'self' : 'other') ?>">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                    <div>
                                        <span class="fw-semibold small"><?= e($cm['author_name']) ?></span>
                                        <span class="badge bg-light text-muted border extra-small ms-1"><?= e($cm['author_role_label']) ?></span>
                                        <?php if ($internal): ?>
                                            <span class="badge bg-warning text-dark extra-small ms-1"><i class="bi bi-lock-fill me-1"></i>Internal</span>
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
                    <textarea class="form-control mb-2" name="comment" rows="3" placeholder="Add an official update or internal note..." required></textarea>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="admin_internal" name="is_internal" value="1">
                            <label class="form-check-label small text-muted" for="admin_internal">Internal note (visible to Admin &amp; Staff only)</label>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-send me-1"></i>Post Comment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Right Controls Column -->
    <div class="col-lg-4 d-grid gap-4 align-content-start">
        <!-- Assign Staff -->
        <div class="card border-0 shadow-sm no-print">
            <div class="card-header bg-navy text-white py-3">
                <h6 class="mb-0 fw-semibold"><i class="bi bi-person-plus me-2 text-warning"></i>Assign to Staff</h6>
            </div>
            <div class="card-body">
                <?php if (!empty($complaint['current_staff_name'])): ?>
                    <div class="alert alert-light border small py-2 mb-3">
                        Currently assigned to <strong><?= e($complaint['current_staff_name']) ?></strong>
                        <div class="extra-small text-muted"><?= e($complaint['current_staff_dept']) ?> &bull; <?= e(time_ago((string)$complaint['assigned_at'])) ?></div>
                    </div>
                <?php endif; ?>
                <form method="POST" action="?id=<?= $cid ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="assign_staff">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Staff Member</label>
                        <select class="form-select form-select-sm" name="staff_id" required>
                            <option value="">Select staff...</option>
                            <?php foreach ($staffList as $st): ?>
                                <option value="<?= (int)$st['id'] ?>" <?= (int)$complaint['current_staff_id'] === (int)$st['id'] ? 'selected' : '' ?>>
                                    <?= e($st['full_name']) ?> (<?= e($st['department']) ?> — <?= (int)$st['active_load'] ?> active)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Assignment Note</label>
                        <input type="text" class="form-control form-control-sm" name="assignment_note" placeholder="Optional instruction for staff...">
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">
                        <i class="bi bi-person-check me-1"></i><?= !empty($complaint['current_staff_id']) ? 'Reassign Staff' : 'Assign Staff' ?>
                    </button>
                </form>
            </div>
        </div>

        <!-- Status & Resolution Update -->
        <div class="card border-0 shadow-sm no-print">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold text-navy mb-0"><i class="bi bi-sliders me-1"></i>Update Status &amp; Resolution</h6>
            </div>
            <div class="card-body">
                <form method="POST" action="?id=<?= $cid ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_status">
                    <div class="row g-2 mb-2">
                        <div class="col-7">
                            <label class="form-label small fw-semibold">Status</label>
                            <select class="form-select form-select-sm" name="status" required>
                                <?php foreach (COMPLAINT_STATUSES as $st): ?>
                                    <option value="<?= e($st) ?>" <?= $complaint['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-5">
                            <label class="form-label small fw-semibold">Priority</label>
                            <select class="form-select form-select-sm" name="priority" required>
                                <?php foreach (COMPLAINT_PRIORITIES as $p): ?>
                                    <option value="<?= e($p) ?>" <?= $complaint['priority'] === $p ? 'selected' : '' ?>><?= e($p) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">History Remarks</label>
                        <input type="text" class="form-control form-control-sm" name="remarks" placeholder="Brief note for audit log...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Resolution / Rejection Notes</label>
                        <textarea class="form-control form-control-sm" name="resolution_notes" rows="3"
                                  placeholder="Visible to student upon resolution/rejection..."><?= e($complaint['resolution_notes'] ?? '') ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-success btn-sm w-100 fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i>Save Changes
                    </button>
                </form>
            </div>
        </div>

        <!-- Student Details -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold text-navy mb-0">Student Information</h6>
            </div>
            <div class="card-body small">
                <div class="fw-semibold text-navy"><?= e($complaint['student_name']) ?></div>
                <div class="text-muted"><?= e($complaint['student_dept']) ?> &bull; Year <?= (int)($complaint['student_year'] ?? 0) ?></div>
                <div class="text-muted">Roll: <span class="font-monospace"><?= e($complaint['student_roll'] ?: 'N/A') ?></span></div>
                <div class="text-muted mt-1"><i class="bi bi-envelope me-1"></i><?= e($complaint['student_email']) ?></div>
                <?php if (!empty($complaint['student_phone'])): ?>
                    <div class="text-muted"><i class="bi bi-telephone me-1"></i><?= e($complaint['student_phone']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Timeline -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold text-navy mb-0"><i class="bi bi-clock-history me-1"></i>Complete Status History</h6>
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

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
