<?php
// member/notification.php
ob_start();
require_once '../config/database.php';
require_once '../includes/header.php';
include_once 'sidebar.php';

if (!isset($_SESSION['user_id']) || !is_numeric($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$user_id = (int)$_SESSION['user_id'];

// ────────────────────────────────────────────────
// Settings & Filters
// ────────────────────────────────────────────────
$per_page     = 12;
$current_page = max(1, (int)($_GET['page'] ?? 1));
$offset       = ($current_page - 1) * $per_page;

$filter = $_GET['filter'] ?? 'all';

$where = "user_id = :uid";
$params = [':uid' => $user_id];

if ($filter === 'unread') {
    $where .= " AND is_read = 0";
} elseif ($filter === 'read') {
    $where .= " AND is_read = 1";
}

// ────────────────────────────────────────────────
// Handle actions
// ────────────────────────────────────────────────

// 1. Mark single as read
if (isset($_GET['mark']) && is_numeric($_GET['mark'])) {
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :uid");
    $stmt->execute([':id' => (int)$_GET['mark'], ':uid' => $user_id]);
    header("Location: notification.php?filter=$filter&page=$current_page");
    exit;
}

// 2. Mark all as read
if (isset($_GET['mark_all'])) {
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = :uid");
    $stmt->execute([':uid' => $user_id]);
    header("Location: notification.php?filter=$filter");
    exit;
}

// 3. Bulk actions (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['bulk_ids'])) {
    // Basic CSRF check (you should improve this with real token)
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        die("CSRF token validation failed");
    }

    $ids = array_filter(array_map('intval', (array)$_POST['bulk_ids']));

    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        if (isset($_POST['action_delete'])) {
            $stmt = $pdo->prepare("DELETE FROM notifications WHERE user_id = ? AND id IN ($placeholders)");
            $stmt->execute(array_merge([$user_id], $ids));
        } elseif (isset($_POST['action_mark_read'])) {
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND id IN ($placeholders)");
            $stmt->execute(array_merge([$user_id], $ids));
        }
    }

    header("Location: notification.php?filter=$filter&page=$current_page");
    exit;
}

// ────────────────────────────────────────────────
// Data fetching
// ────────────────────────────────────────────────

// Total count for pagination
$total_stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE $where");
$total_stmt->execute($params);
$total_notifications = (int)$total_stmt->fetchColumn();

$total_pages = max(1, (int)ceil($total_notifications / $per_page));

// Unread count (for badge)
$unread_stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0");
$unread_stmt->execute([':uid' => $user_id]);
$unread_count = (int)$unread_stmt->fetchColumn();

// Fetch notifications
$stmt = $pdo->prepare("
    SELECT id, type, title, message, is_read, created_at
    FROM notifications
    WHERE $where
    ORDER BY created_at DESC
    LIMIT :limit OFFSET :offset
");
$stmt->bindValue(':limit',  $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="pt-20 px-4 sm:px-6 lg:ml-72 w-full transition-all duration-300">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-6 mb-10">
        <div>
            <h1 class="text-3xl font-bold text-gray-900 tracking-tight">Notifications</h1>
            <div class="mt-4 flex flex-wrap gap-2">
                <a href="?filter=all"
                   class="px-4 py-1.5 rounded-full text-sm font-medium <?= $filter === 'all' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' ?>">
                    All
                </a>
                <a href="?filter=unread"
                   class="px-4 py-1.5 rounded-full text-sm font-medium <?= $filter === 'unread' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' ?>">
                    Unread <?= $unread_count > 0 ? "($unread_count)" : "" ?>
                </a>
                <a href="?filter=read"
                   class="px-4 py-1.5 rounded-full text-sm font-medium <?= $filter === 'read' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' ?>">
                    Read
                </a>
            </div>
        </div>

        <div class="flex items-center gap-4">
            <?php if ($unread_count > 0): ?>
                <a href="?mark_all=1&filter=<?= urlencode($filter) ?>"
                   class="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                    Mark all as read
                </a>
            <?php endif; ?>
        </div>
    </div>

    <form method="POST" id="bulkForm">
        <!-- You should generate and store real CSRF token in session -->
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

        <div class="bg-white rounded-xl shadow border border-gray-100 overflow-hidden">
            <?php if (!empty($notifications)): ?>
                <div class="px-6 py-3 bg-gray-50 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="flex items-center gap-4">
                        <input type="checkbox" id="selectAll" class="w-5 h-5 text-indigo-600 rounded border-gray-300 focus:ring-indigo-500">
                        <span class="text-sm font-medium text-gray-700">Select all</span>
                    </div>
                    <div class="flex gap-3">
                        <button type="submit" name="action_mark_read"
                                class="px-4 py-2 text-sm font-medium bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                            Mark as Read
                        </button>
                        <button type="submit" name="action_delete" id="bulkDeleteBtn"
                                class="px-4 py-2 text-sm font-medium text-red-600 bg-red-50 border border-red-200 rounded-lg hover:bg-red-100">
                            Delete
                        </button>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (empty($notifications)): ?>
                <div class="py-20 px-6 text-center text-gray-500">
                    <h3 class="text-xl font-semibold text-gray-800 mb-3">No notifications yet</h3>
                    <p>Check back later or try changing the filter.</p>
                </div>
            <?php else: ?>
                <div class="divide-y divide-gray-100">
                    <?php foreach ($notifications as $notif):
                        $isUnread = !$notif['is_read'];

                        $typeConfig = match(strtolower($notif['type'] ?? 'info')) {
                            'success'     => ['bg-emerald-50', 'text-emerald-700', 'circle-check'],
                            'warning'     => ['bg-amber-50',   'text-amber-700',   'triangle-exclamation'],
                            'error','danger' => ['bg-rose-50',   'text-rose-700',    'circle-xmark'],
                            'payment'     => ['bg-blue-50',    'text-blue-700',    'credit-card'],
                            'membership','pass' => ['bg-purple-50','text-purple-700', 'id-card'],
                            default       => ['bg-gray-50',    'text-gray-600',    'circle-info'],
                        };
                        [$bg, $color, $icon] = $typeConfig;
                    ?>
                        <div class="p-5 sm:p-6 flex items-start gap-5 <?= $isUnread ? 'bg-indigo-50/50' : '' ?> hover:bg-gray-50 transition-colors">
                            <input type="checkbox" name="bulk_ids[]" value="<?= $notif['id'] ?>"
                                   class="item-checkbox mt-1.5 w-5 h-5 text-indigo-600 rounded border-gray-300">

                            <div class="flex-shrink-0">
                                <div class="w-12 h-12 rounded-full <?= $bg ?> <?= $color ?> flex items-center justify-center">
                                    <i class="fa-solid fa-<?= $icon ?> text-xl"></i>
                                </div>
                            </div>

                            <div class="flex-1 min-w-0">
                                <div class="flex items-start justify-between gap-4">
                                    <h3 class="font-semibold text-gray-900 truncate">
                                        <?= htmlspecialchars($notif['title'] ?? 'Notification') ?>
                                    </h3>
                                    <?php if ($isUnread): ?>
                                        <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-100 text-indigo-800 whitespace-nowrap">
                                            New
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <div class="mt-2 text-gray-700 text-sm leading-relaxed">
                                    <?= nl2br(htmlspecialchars($notif['message'])) ?>
                                </div>

                                <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-gray-500">
                                    <time datetime="<?= $notif['created_at'] ?>">
                                        <?= date('M j, Y • g:i a', strtotime($notif['created_at'])) ?>
                                    </time>
                                    <?php if ($isUnread): ?>
                                        <a href="?mark=<?= $notif['id'] ?>&filter=<?= urlencode($filter) ?>&page=<?= $current_page ?>"
                                           class="text-indigo-600 hover:underline font-medium">
                                            Mark as read
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="px-6 py-5 bg-gray-50 border-t border-gray-100 flex justify-center gap-2 flex-wrap">
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <a href="?page=<?= $i ?>&filter=<?= urlencode($filter) ?>"
                               class="px-4 py-2 border rounded-lg text-sm font-medium <?= $i === $current_page ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white hover:bg-gray-50' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </form>
</main>

<script>
// Select All
document.getElementById('selectAll')?.addEventListener('change', function() {
    document.querySelectorAll('.item-checkbox').forEach(cb => cb.checked = this.checked);
});

// Confirm bulk delete
document.getElementById('bulkDeleteBtn')?.addEventListener('click', function(e) {
    const checked = document.querySelectorAll('.item-checkbox:checked').length;
    if (checked === 0) {
        e.preventDefault();
        alert("No notifications selected.");
        return;
    }
    if (!confirm(`Delete ${checked} selected notification(s)?`)) {
        e.preventDefault();
    }
});
</script>

<?php
// Generate CSRF token if not exists (place this near session start in a central file ideally)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
require_once '../includes/footer.php';
ob_end_flush();
?>