<?php
/**
 * In-App Notification Center (All Authenticated Roles)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();
$user = current_user();
$pdo  = get_db();
$uid  = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'mark_all_read') {
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND is_read = 0');
        $stmt->execute([':uid' => $uid]);
        set_flash('success', 'All notifications marked as read.');
        redirect('notifications.php');
    }

    if ($action === 'mark_read') {
        $nid = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);
        if ($nid) {
            $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :uid');
            $stmt->execute([':id' => $nid, ':uid' => $uid]);
        }
        redirect('notifications.php');
    }

    if ($action === 'delete') {
        $nid = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);
        if ($nid) {
            $stmt = $pdo->prepare('DELETE FROM notifications WHERE id = :id AND user_id = :uid');
            $stmt->execute([':id' => $nid, ':uid' => $uid]);
            set_flash('info', 'Notification removed.');
        }
        redirect('notifications.php');
    }
}

$filter = (string)($_GET['filter'] ?? 'all');
$where = 'n.user_id = :uid';
if ($filter === 'unread') {
    $where .= ' AND n.is_read = 0';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications n WHERE {$where}");
$cntStmt->execute([':uid' => $uid]);
$totalItems = (int)$cntStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalItems / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT n.*, c.reference_number
     FROM notifications n
     LEFT JOIN complaints c ON c.id = n.complaint_id
     WHERE {$where}
     ORDER BY n.created_at DESC, n.id DESC
     LIMIT :lim OFFSET :off"
);
$stmt->bindValue(':uid', $uid, PDO::PARAM_INT);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $offset, PDO::PARAM_INT);
$stmt->execute();
$notifications = $stmt->fetchAll();

$unreadStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0');
$unreadStmt->execute([':uid' => $uid]);
$unreadCount = (int)$unreadStmt->fetchColumn();

$pageTitle = 'Notifications';
$activeNav = 'notifications';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div class="btn-group btn-group-sm" role="group" aria-label="Filter notifications">
        <a href="?filter=all" class="btn <?= $filter !== 'unread' ? 'btn-primary' : 'btn-outline-primary' ?>">All</a>
        <a href="?filter=unread" class="btn <?= $filter === 'unread' ? 'btn-primary' : 'btn-outline-primary' ?>">
            Unread <?php if ($unreadCount > 0): ?><span class="badge bg-warning text-dark ms-1"><?= $unreadCount ?></span><?php endif; ?>
        </a>
    </div>

    <?php if ($unreadCount > 0): ?>
        <form method="POST" action="<?= e(url('notifications.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-check2-all me-1"></i> Mark All as Read
            </button>
        </form>
    <?php endif; ?>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <?php if (empty($notifications)): ?>
            <div class="empty-state py-5 text-center">
                <i class="bi bi-bell-slash fs-1 text-muted"></i>
                <h6 class="mt-3 fw-semibold text-navy">No notifications to display</h6>
                <p class="small text-muted mb-0">You will see updates here when complaints are submitted, assigned, commented on, or resolved.</p>
            </div>
        <?php else: ?>
            <div class="list-group list-group-flush">
                <?php foreach ($notifications as $n): ?>
                    <?php
                    $iconMap = [
                        'success' => ['bi-check-circle-fill', 'text-success bg-success-subtle'],
                        'warning' => ['bi-exclamation-triangle-fill', 'text-warning bg-warning-subtle'],
                        'danger'  => ['bi-x-circle-fill', 'text-danger bg-danger-subtle'],
                        'info'    => ['bi-info-circle-fill', 'text-primary bg-primary-subtle'],
                    ];
                    [$nIcon, $nColor] = $iconMap[$n['type']] ?? $iconMap['info'];
                    $isUnread = (int)$n['is_read'] === 0;
                    ?>
                    <div class="list-group-item px-4 py-3 <?= $isUnread ? 'bg-primary-subtle bg-opacity-25 border-start border-4 border-primary' : '' ?>">
                        <div class="d-flex align-items-start gap-3">
                            <div class="notif-icon-circle <?= e($nColor) ?> flex-shrink-0">
                                <i class="bi <?= e($nIcon) ?>"></i>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <div class="fw-semibold text-navy">
                                        <?= e($n['title']) ?>
                                        <?php if ($isUnread): ?>
                                            <span class="badge bg-primary rounded-pill ms-1 extra-small">New</span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="extra-small text-muted"><?= e(format_datetime((string)$n['created_at'])) ?> (<?= e(time_ago((string)$n['created_at'])) ?>)</span>
                                </div>
                                <p class="small text-muted mb-2 mt-1"><?= e($n['message']) ?></p>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <?php if (!empty($n['complaint_id'])): ?>
                                        <a href="<?= e(complaint_detail_url((string)$user['role'], (string)$n['complaint_id'], false)) ?>"
                                           class="btn btn-sm btn-outline-primary py-0 px-2">
                                            <i class="bi bi-eye me-1"></i>View <?= e($n['reference_number'] ?: 'Complaint') ?>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($isUnread): ?>
                                        <form method="POST" action="<?= e(url('notifications.php')) ?>" class="d-inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="mark_read">
                                            <input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-link text-decoration-none py-0 px-2">Mark read</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="POST" action="<?= e(url('notifications.php')) ?>" class="d-inline ms-auto">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-link text-danger text-decoration-none py-0 px-2" title="Delete notification">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="small text-muted">Showing <?= count($notifications) ?> of <?= $totalItems ?> notifications</span>
            <?= render_pagination($page, $totalPages) ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
