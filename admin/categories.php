<?php
/**
 * Admin: Manage Complaint Categories (CRUD + SLA Targets)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

require_role(['admin']);
$pdo = get_db();

function make_slug(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?: 'category';
    return trim($slug, '-');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_category') {
        $id   = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;
        $name = trim((string)($_POST['name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $icon = trim((string)($_POST['icon'] ?? 'bi-folder'));
        $sla  = filter_input(INPUT_POST, 'sla_hours', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 720]]) ?: 72;

        if (!preg_match('/^bi-[a-z0-9\-]+$/', $icon)) {
            $icon = 'bi-folder';
        }

        if (mb_strlen($name) < 2 || mb_strlen($desc) < 5) {
            set_flash('danger', 'Category name and description are required.');
        } else {
            $slug = make_slug($name);
            try {
                if ($id > 0) {
                    $stmt = $pdo->prepare(
                        'UPDATE complaint_categories SET name = :name, slug = :slug, description = :desc, icon = :icon, sla_hours = :sla WHERE id = :id'
                    );
                    $stmt->execute([':name' => $name, ':slug' => $slug, ':desc' => $desc, ':icon' => $icon, ':sla' => $sla, ':id' => $id]);
                    set_flash('success', "Category \"{$name}\" updated.");
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO complaint_categories (name, slug, description, icon, sla_hours, is_active) VALUES (:name, :slug, :desc, :icon, :sla, 1)'
                    );
                    $stmt->execute([':name' => $name, ':slug' => $slug, ':desc' => $desc, ':icon' => $icon, ':sla' => $sla]);
                    set_flash('success', "Category \"{$name}\" added.");
                }
            } catch (PDOException $e) {
                if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                    set_flash('danger', 'A category with that name already exists.');
                } else {
                    error_log('Category save error: ' . $e->getMessage());
                    set_flash('danger', 'Could not save category.');
                }
            }
        }
        redirect('admin/categories.php');
    }

    if ($action === 'toggle_active') {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        if ($id) {
            $pdo->prepare('UPDATE complaint_categories SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id')
                ->execute([':id' => $id]);
            set_flash('success', 'Category status updated.');
        }
        redirect('admin/categories.php');
    }

    if ($action === 'delete_category') {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        if ($id) {
            $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM complaints WHERE category_id = :id');
            $cntStmt->execute([':id' => $id]);
            if ((int)$cntStmt->fetchColumn() > 0) {
                set_flash('warning', 'Cannot delete a category that already has complaints. Deactivate it instead.');
            } else {
                $pdo->prepare('DELETE FROM complaint_categories WHERE id = :id')->execute([':id' => $id]);
                set_flash('success', 'Category deleted.');
            }
        }
        redirect('admin/categories.php');
    }
}

$categories = $pdo->query(
    "SELECT cat.*,
            COUNT(c.id) AS total_complaints,
            SUM(CASE WHEN c.status = 'Resolved' THEN 1 ELSE 0 END) AS resolved_complaints
     FROM complaint_categories cat
     LEFT JOIN complaints c ON c.category_id = cat.id
     GROUP BY cat.id
     ORDER BY CASE WHEN cat.name = 'Other' THEN 1 ELSE 0 END, cat.name ASC"
)->fetchAll();

$pageTitle = 'Complaint Categories';
$activeNav = 'categories';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <p class="small text-muted mb-0">Configure grievance categories, target SLA response times, and active availability.</p>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#catModal" id="addCatBtn">
        <i class="bi bi-plus-circle me-1"></i>Add Category
    </button>
</div>

<div class="row g-3">
    <?php foreach ($categories as $cat): ?>
        <div class="col-md-6 col-xl-4">
            <div class="card border-0 shadow-sm h-100 <?= (int)$cat['is_active'] === 0 ? 'opacity-75' : '' ?>">
                <div class="card-body d-flex flex-column">
                    <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                        <div class="d-flex align-items-center gap-3">
                            <div class="cat-icon-box"><i class="bi <?= e($cat['icon']) ?>"></i></div>
                            <div>
                                <h6 class="fw-bold text-navy mb-0"><?= e($cat['name']) ?></h6>
                                <span class="badge <?= (int)$cat['is_active'] === 1 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?> extra-small">
                                    <?= (int)$cat['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                                </span>
                            </div>
                        </div>
                        <span class="badge bg-light text-muted border">SLA: <?= (int)$cat['sla_hours'] ?>h</span>
                    </div>

                    <p class="small text-muted flex-grow-1 mb-3"><?= e($cat['description']) ?></p>

                    <div class="d-flex justify-content-between align-items-center pt-2 border-top small">
                        <span class="text-muted">
                            <strong><?= (int)$cat['total_complaints'] ?></strong> tickets
                            (<?= (int)$cat['resolved_complaints'] ?> resolved)
                        </span>
                        <div class="d-flex gap-1">
                            <button type="button" class="btn btn-sm btn-outline-primary edit-cat-btn"
                                    data-bs-toggle="modal" data-bs-target="#catModal"
                                    data-id="<?= (int)$cat['id'] ?>"
                                    data-name="<?= e($cat['name']) ?>"
                                    data-desc="<?= e($cat['description']) ?>"
                                    data-icon="<?= e($cat['icon']) ?>"
                                    data-sla="<?= (int)$cat['sla_hours'] ?>"
                                    title="Edit">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <form method="POST" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_active">
                                <input type="hidden" name="id" value="<?= (int)$cat['id'] ?>">
                                <button type="submit" class="btn btn-sm <?= (int)$cat['is_active'] === 1 ? 'btn-outline-warning' : 'btn-outline-success' ?>"
                                        title="<?= (int)$cat['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>">
                                    <i class="bi <?= (int)$cat['is_active'] === 1 ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                </button>
                            </form>
                            <?php if ((int)$cat['total_complaints'] === 0): ?>
                                <form method="POST" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_category">
                                    <input type="hidden" name="id" value="<?= (int)$cat['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Delete this category?" title="Delete">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Category Modal -->
<div class="modal fade" id="catModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= e(url('admin/categories.php')) ?>" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_category">
            <input type="hidden" name="id" id="catId" value="0">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="catModalTitle">Add Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body d-grid gap-3">
                <div>
                    <label class="form-label small fw-semibold">Category Name *</label>
                    <input type="text" class="form-control form-control-sm" name="name" id="catName" required>
                </div>
                <div>
                    <label class="form-label small fw-semibold">Description *</label>
                    <textarea class="form-control form-control-sm" name="description" id="catDesc" rows="3" required></textarea>
                </div>
                <div class="row g-2">
                    <div class="col-7">
                        <label class="form-label small fw-semibold">Bootstrap Icon Class</label>
                        <input type="text" class="form-control form-control-sm font-monospace" name="icon" id="catIcon" value="bi-folder">
                    </div>
                    <div class="col-5">
                        <label class="form-label small fw-semibold">Target SLA (Hours)</label>
                        <input type="number" class="form-control form-control-sm" name="sla_hours" id="catSla" min="1" max="720" value="72" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Save Category</button>
            </div>
        </form>
    </div>
</div>

<?php
$inlineScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', () => {
    const title = document.getElementById('catModalTitle');
    const idEl = document.getElementById('catId');
    const nameEl = document.getElementById('catName');
    const descEl = document.getElementById('catDesc');
    const iconEl = document.getElementById('catIcon');
    const slaEl = document.getElementById('catSla');

    document.getElementById('addCatBtn')?.addEventListener('click', () => {
        title.textContent = 'Add Category';
        idEl.value = '0'; nameEl.value = ''; descEl.value = ''; iconEl.value = 'bi-folder'; slaEl.value = '72';
    });

    document.querySelectorAll('.edit-cat-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            title.textContent = 'Edit Category';
            idEl.value = btn.dataset.id;
            nameEl.value = btn.dataset.name;
            descEl.value = btn.dataset.desc;
            iconEl.value = btn.dataset.icon;
            slaEl.value = btn.dataset.sla;
        });
    });
});
</script>
HTML;
require_once dirname(__DIR__) . '/includes/footer.php';
?>
