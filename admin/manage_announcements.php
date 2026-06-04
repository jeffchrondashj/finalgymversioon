<?php
date_default_timezone_set('Asia/Manila');
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

// Only admin & staff can access
if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

$creator_id = $_SESSION['user_id'];
$message = '';

// ── CSRF Token ─────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// ── Handle Create / Update ──────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($csrf_token, $_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token.');
    }

    $id = $_POST['id'] ?? null;
    $title = trim($_POST['title'] ?? '');
    $message_text = trim($_POST['message'] ?? '');
    $target = $_POST['target_audience'] ?? 'everyone';
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($title) || empty($message_text)) {
        $message = '<div class="bg-red-100 text-red-800 p-4 rounded-lg mb-6">Title and message are required.</div>';
    } else {
        if ($id) {
            // Update announcement
            $stmt = $pdo->prepare("
                UPDATE announcements 
                SET title = ?, message = ?, target_audience = ?, is_active = ?
                WHERE id = ? AND created_by = ?
            ");
            $stmt->execute([$title, $message_text, $target, $is_active, $id, $creator_id]);
            $msg = "Announcement updated successfully!";
        } else {
            // Create announcement
            $stmt = $pdo->prepare("
                INSERT INTO announcements (title, message, created_by, target_audience, is_active) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$title, $message_text, $creator_id, $target, $is_active]);
            $announcement_id = $pdo->lastInsertId();
            $msg = "Announcement posted successfully!";

            // ── Send notifications ─────────────
            $target_users = [];
            if ($target === 'everyone') {
                $target_users = $pdo->query("SELECT id FROM users")->fetchAll(PDO::FETCH_COLUMN);
            } elseif ($target === 'members_only') {
                $target_users = $pdo->query("SELECT id FROM users WHERE role = 'member'")->fetchAll(PDO::FETCH_COLUMN);
            } elseif ($target === 'staff_only') {
                $target_users = $pdo->query("SELECT id FROM users WHERE role IN ('admin','staff')")->fetchAll(PDO::FETCH_COLUMN);
            }

            if (!empty($target_users)) {
                $notif_title = "New Announcement: " . $title;
                $notif_message = $message_text;
                $notif_type = "info";
                $created_at = date('Y-m-d H:i:s');

                $stmt_notif = $pdo->prepare("
                    INSERT INTO notifications (user_id, title, message, type, created_at) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                foreach ($target_users as $uid) {
                    $stmt_notif->execute([$uid, $notif_title, $notif_message, $notif_type, $created_at]);
                }
            }
        }

        $message = '<div class="bg-green-100 text-green-800 p-4 rounded-lg mb-6">' . $msg . '</div>';
    }
}

// ── Handle Delete ──────────────────────────
if (isset($_GET['delete'])) {
    $del_id = (int)$_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM announcements WHERE id = ? AND created_by = ?");
    $stmt->execute([$del_id, $creator_id]);
    $message = '<div class="bg-green-100 text-green-800 p-4 rounded-lg mb-6">Announcement deleted.</div>';
}

// ── Handle Toggle Active ───────────────────
if (isset($_GET['toggle'])) {
    $toggle_id = (int)$_GET['toggle'];
    $stmt = $pdo->prepare("
        UPDATE announcements 
        SET is_active = CASE WHEN is_active=1 THEN 0 ELSE 1 END 
        WHERE id = ? AND created_by = ?
    ");
    $stmt->execute([$toggle_id, $creator_id]);
    header('Location: manage_announcements.php');
    exit;
}

// ── Fetch Announcements ────────────────────
$stmt = $pdo->prepare("
    SELECT a.*, u.first_name, u.last_name 
    FROM announcements a
    JOIN users u ON a.created_by = u.id
    WHERE a.created_by = ?
    ORDER BY a.created_at DESC
");
$stmt->execute([$creator_id]);
$announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ── For Edit Form ─────────────────────────
$edit = null;
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM announcements WHERE id = ? AND created_by = ?");
    $stmt->execute([$edit_id, $creator_id]);
    $edit = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-5xl mx-auto">
        <div class="flex justify-between items-center mb-10">
            <div>
                <h1 class="text-3xl font-bold text-gray-800">Manage Announcements</h1>
                <p class="text-gray-600 mt-2">Create and manage system-wide announcements</p>
            </div>
        </div>

        <?= $message ?>

        <!-- Create/Edit Form -->
        <div class="bg-white rounded-2xl shadow-xl p-8 mb-10">
            <h2 class="text-2xl font-bold text-gray-800 mb-6"><?= $edit ? 'Edit' : 'Create New' ?> Announcement</h2>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <?php if ($edit): ?>
                    <input type="hidden" name="id" value="<?= $edit['id'] ?>">
                <?php endif; ?>

                <div class="mb-6">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Title</label>
                    <input type="text" name="title" value="<?= htmlspecialchars($edit['title'] ?? '') ?>" required
                           class="w-full px-4 py-3 border rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>

                <div class="mb-6">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Message</label>
                    <textarea name="message" rows="6" required
                              class="w-full px-4 py-3 border rounded-lg focus:ring-2 focus:ring-blue-500"><?= htmlspecialchars($edit['message'] ?? '') ?></textarea>
                </div>

                <div class="mb-6">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Target Audience</label>
                    <select name="target_audience" class="w-full px-4 py-3 border rounded-lg focus:ring-2 focus:ring-blue-500">
                        <option value="everyone" <?= ($edit['target_audience'] ?? 'everyone') === 'everyone' ? 'selected' : '' ?>>Everyone (Members + Staff)</option>
                        <option value="members_only" <?= ($edit['target_audience'] ?? '') === 'members_only' ? 'selected' : '' ?>>Members Only</option>
                        <option value="staff_only" <?= ($edit['target_audience'] ?? '') === 'staff_only' ? 'selected' : '' ?>>Staff & Admin Only</option>
                    </select>
                </div>

                <div class="mb-6 flex items-center">
                    <input type="checkbox" name="is_active" id="is_active" <?= ($edit['is_active'] ?? 1) ? 'checked' : '' ?>
                           class="w-5 h-5 text-blue-600 rounded focus:ring-blue-500">
                    <label for="is_active" class="ml-3 text-sm font-medium text-gray-700">Publish Immediately (Active)</label>
                </div>

                <div class="flex gap-4">
                    <button type="submit"
                            class="bg-blue-600 text-white px-8 py-3 rounded-lg font-semibold hover:bg-blue-700 transition shadow">
                        <?= $edit ? 'Update' : 'Post' ?> Announcement
                    </button>
                    <?php if ($edit): ?>
                        <a href="manage_announcements.php" class="bg-gray-300 text-gray-800 px-8 py-3 rounded-lg font-semibold hover:bg-gray-400 transition">
                            Cancel
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- List of Announcements -->
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden">
            <div class="p-6 border-b bg-gray-50">
                <h2 class="text-2xl font-bold text-gray-800">Your Announcements</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase">Title</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase">Audience</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase">Posted</th>
                            <th class="px-6 py-4 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php if (empty($announcements)): ?>
                            <tr>
                                <td colspan="5" class="px-6 py-12 text-center text-gray-500">No announcements yet. Create one above!</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($announcements as $ann): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4">
                                        <p class="font-medium text-gray-900"><?= htmlspecialchars($ann['title']) ?></p>
                                        <p class="text-sm text-gray-500 line-clamp-2 mt-1"><?= htmlspecialchars($ann['message']) ?></p>
                                    </td>
                                    <td class="px-6 py-4 text-sm"><?= ucwords(str_replace('_', ' ', $ann['target_audience'])) ?></td>
                                    <td class="px-6 py-4">
                                        <span class="px-3 py-1 text-xs font-semibold rounded-full <?= $ann['is_active'] ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' ?>">
                                            <?= $ann['is_active'] ? 'Active' : 'Draft' ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-500"><?= date('M j, Y g:i A', strtotime($ann['created_at'])) ?></td>
                                    <td class="px-6 py-4 text-center">
                                        <div class="flex justify-center gap-3">
                                            <a href="?edit=<?= $ann['id'] ?>" class="text-blue-600 hover:text-blue-800" title="Edit">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                                </svg>
                                            </a>

                                            <a href="?toggle=<?= $ann['id'] ?>" class="text-yellow-600 hover:text-yellow-800" title="Toggle Active">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                                </svg>
                                            </a>

                                            <a href="?delete=<?= $ann['id'] ?>" onclick="return confirm('Delete this announcement?')" class="text-red-600 hover:text-red-800" title="Delete">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<?php require '../includes/footer.php'; ?>
