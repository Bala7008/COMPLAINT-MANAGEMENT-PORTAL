<?php
/**
 * Student: Submit a New Complaint
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

require_role(['student']);
$user       = current_user();
$pdo        = get_db();
$categories = get_active_categories();

$form = [
    'category_id'  => '',
    'subject'      => '',
    'location'     => '',
    'priority'     => 'Medium',
    'description'  => '',
    'is_anonymous' => 0,
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $form['category_id']  = trim((string)($_POST['category_id'] ?? ''));
    $form['subject']      = trim((string)($_POST['subject'] ?? ''));
    $form['location']     = trim((string)($_POST['location'] ?? ''));
    $form['priority']     = trim((string)($_POST['priority'] ?? 'Medium'));
    $form['description']  = trim((string)($_POST['description'] ?? ''));
    $form['is_anonymous'] = isset($_POST['is_anonymous']) ? 1 : 0;

    $catId = filter_var($form['category_id'], FILTER_VALIDATE_INT);
    $validCategoryIds = array_map(static fn($c) => (int)$c['id'], $categories);

    if (!$catId || !in_array($catId, $validCategoryIds, true)) {
        $errors[] = 'Please select a valid complaint category.';
    }
    if (mb_strlen($form['subject']) < 5 || mb_strlen($form['subject']) > 180) {
        $errors[] = 'Subject must be between 5 and 180 characters.';
    }
    if (mb_strlen($form['description']) < 20) {
        $errors[] = 'Please provide a clear description (at least 20 characters).';
    }
    if (!in_array($form['priority'], COMPLAINT_PRIORITIES, true)) {
        $form['priority'] = 'Medium';
    }
    if (mb_strlen($form['location']) > 150) {
        $errors[] = 'Location cannot exceed 150 characters.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $refNo = generate_reference_number($pdo);

            $stmt = $pdo->prepare(
                'INSERT INTO complaints
                    (reference_number, student_id, category_id, subject, description, location, priority, status, is_anonymous)
                 VALUES
                    (:ref, :student_id, :category_id, :subject, :description, :location, :priority, :status, :is_anonymous)'
            );
            $stmt->execute([
                ':ref'          => $refNo,
                ':student_id'   => (int)$user['id'],
                ':category_id'  => $catId,
                ':subject'      => $form['subject'],
                ':description'  => $form['description'],
                ':location'     => $form['location'] !== '' ? $form['location'] : null,
                ':priority'     => $form['priority'],
                ':status'       => 'Submitted',
                ':is_anonymous' => $form['is_anonymous'],
            ]);

            $complaintId = (int)$pdo->lastInsertId();

            // Log initial status history
            log_status_history(
                $pdo,
                $complaintId,
                null,
                'Submitted',
                (int)$user['id'],
                'Complaint submitted online by student.'
            );

            // Handle optional file uploads
            $uploadWarnings = [];
            if (!empty($_FILES['attachments'])) {
                $uploadResult = handle_complaint_uploads($pdo, $complaintId, (int)$user['id'], $_FILES['attachments']);
                $uploadWarnings = $uploadResult['errors'];
            }

            // Notify admins
            notify_admins(
                $pdo,
                $complaintId,
                'New Complaint Submitted',
                "{$refNo} ({$form['priority']}): {$form['subject']}",
                $form['priority'] === 'Urgent' ? 'danger' : 'info'
            );

            // Confirmation notification to student
            create_notification(
                $pdo,
                (int)$user['id'],
                $complaintId,
                'Complaint Received',
                "Your complaint {$refNo} has been submitted successfully and awaits review.",
                'success'
            );

            $pdo->commit();

            if (!empty($uploadWarnings)) {
                set_flash('warning', "Complaint {$refNo} submitted, but some files were rejected: " . implode(' ', $uploadWarnings));
            } else {
                set_flash('success', "Complaint {$refNo} submitted successfully! You can track its progress below.");
            }
            redirect('student/track_complaint.php?ref=' . urlencode($refNo));
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Submit complaint error: ' . $ex->getMessage());
            $errors[] = 'Unable to save your complaint right now. Please try again.';
        }
    }
}

$pageTitle = 'Submit Complaint';
$activeNav = 'submit';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h5 class="card-title mb-0 fw-bold text-navy">New Grievance Form</h5>
                <p class="small text-muted mb-0">Provide accurate details so the concerned department can resolve your issue quickly.</p>
            </div>
            <div class="card-body p-4">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger small" role="alert">
                        <div class="fw-semibold mb-1"><i class="bi bi-exclamation-octagon-fill me-1"></i>Please correct the following:</div>
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= e(url('student/submit_complaint.php')) ?>" enctype="multipart/form-data" novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3">
                        <div class="col-md-7">
                            <label for="category_id" class="form-label fw-semibold small">Complaint Category <span class="text-danger">*</span></label>
                            <select class="form-select" id="category_id" name="category_id" required>
                                <option value="">Choose a category...</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int)$cat['id'] ?>" <?= $form['category_id'] === (string)$cat['id'] ? 'selected' : '' ?>>
                                        <?= e($cat['name']) ?> (Target SLA: <?= (int)$cat['sla_hours'] ?> hrs)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-5">
                            <label for="priority" class="form-label fw-semibold small">Priority Level <span class="text-danger">*</span></label>
                            <select class="form-select" id="priority" name="priority" required>
                                <?php foreach (COMPLAINT_PRIORITIES as $p): ?>
                                    <option value="<?= e($p) ?>" <?= $form['priority'] === $p ? 'selected' : '' ?>><?= e($p) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12">
                            <label for="subject" class="form-label fw-semibold small">Complaint Subject / Title <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="subject" name="subject" maxlength="180"
                                   value="<?= e($form['subject']) ?>" placeholder="Brief summary, e.g., Wi-Fi dead zone in Block D 2nd floor" required>
                            <div class="form-text extra-small"><span id="subjectCount">0</span>/180 characters</div>
                        </div>

                        <div class="col-12">
                            <label for="location" class="form-label fw-semibold small">Location / Building / Room (Optional)</label>
                            <input type="text" class="form-control" id="location" name="location" maxlength="150"
                                   value="<?= e($form['location']) ?>" placeholder="e.g., Kaveri Hostel Room 214, Lab 3, Bus Route 7">
                        </div>

                        <div class="col-12">
                            <label for="description" class="form-label fw-semibold small">Detailed Description <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="description" name="description" rows="5"
                                      placeholder="Explain what happened, when it started, how it affects students, and any prior attempts to resolve it..." required><?= e($form['description']) ?></textarea>
                            <div class="form-text extra-small">Minimum 20 characters. <span id="descCount">0</span> characters entered.</div>
                        </div>

                        <div class="col-12">
                            <label for="attachments" class="form-label fw-semibold small">Supporting Evidence (Optional)</label>
                            <input type="file" class="form-control" id="attachments" name="attachments[]" multiple
                                   accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.txt">
                            <div class="form-text extra-small">
                                Up to <?= MAX_UPLOAD_FILES ?> files (max 5 MB each). Allowed: JPG, PNG, GIF, WEBP, PDF, DOC, DOCX, TXT.
                            </div>
                            <div id="filePreviewList" class="mt-2 d-grid gap-1"></div>
                        </div>

                        <div class="col-12">
                            <div class="form-check p-3 rounded-3 bg-light border">
                                <input class="form-check-input ms-0 me-2" type="checkbox" id="is_anonymous" name="is_anonymous" value="1"
                                       <?= $form['is_anonymous'] === 1 ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="is_anonymous">
                                    <strong>Request confidentiality</strong> — Hide my name from general assigned staff view (visible only to authorized administrators for follow-up).
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                        <a href="<?= e(url('student/dashboard.php')) ?>" class="btn btn-outline-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-send me-1"></i> Submit Complaint
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Submission Guidelines -->
    <div class="col-lg-4 d-grid gap-3 align-content-start">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-navy text-white py-3">
                <h6 class="mb-0 fw-semibold"><i class="bi bi-lightbulb me-2 text-warning"></i>Submission Tips</h6>
            </div>
            <div class="card-body small">
                <ul class="list-unstyled d-grid gap-2 mb-0 text-muted">
                    <li><i class="bi bi-check2 text-success me-2"></i>Choose the closest matching category for faster routing.</li>
                    <li><i class="bi bi-check2 text-success me-2"></i>Include exact room numbers, bus routes, or exam codes.</li>
                    <li><i class="bi bi-check2 text-success me-2"></i>Attach clear photos, receipts, or screenshots when relevant.</li>
                    <li><i class="bi bi-check2 text-success me-2"></i>Save your generated Reference Number (e.g., <code>CMP-2026-0051</code>).</li>
                </ul>
            </div>
        </div>

        <div class="card border-0 shadow-sm border-start border-4 border-danger">
            <div class="card-body small">
                <div class="fw-bold text-danger mb-1"><i class="bi bi-shield-exclamation me-1"></i>Urgent Safety Concerns?</div>
                <p class="text-muted mb-0">For ragging, harassment, or immediate physical hazards, select <strong>Harassment or safety concerns</strong> with <strong>Urgent</strong> priority. Confidential reports are routed directly to senior administrators.</p>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
