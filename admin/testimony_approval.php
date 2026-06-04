<?php
ob_start();
require '../includes/header.php';
require '../config/database.php';
include 'sidebar.php';

// Admin check
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$message = '';

// ───────────────────────────────────────────────
// Handle POST actions
// ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['testimony_id'])) {
    $testimony_id = (int)$_POST['testimony_id'];
    $action       = $_POST['action'];
    $admin_note   = trim($_POST['admin_note'] ?? '');

    try {
        $pdo->beginTransaction();

        if ($action === 'approve') {
            $stmt = $pdo->prepare("UPDATE member_testimonies SET status = 'approved', admin_note = ?, is_hidden = 0, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$admin_note ?: null, $testimony_id]);
            $message = '<div class="bg-green-50 border-l-4 border-green-500 text-green-800 p-4 rounded-lg mb-6">Testimony approved successfully.</div>';
        } 
        elseif ($action === 'reject') {
            $stmt = $pdo->prepare("UPDATE member_testimonies SET status = 'rejected', admin_note = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$admin_note ?: null, $testimony_id]);
            $message = '<div class="bg-red-50 border-l-4 border-red-500 text-red-800 p-4 rounded-lg mb-6">Testimony rejected.</div>';
        } 
        elseif ($action === 'delete') {
            $stmt = $pdo->prepare("DELETE FROM member_testimonies WHERE id = ?");
            $stmt->execute([$testimony_id]);
            $message = '<div class="bg-orange-50 border-l-4 border-orange-500 text-orange-800 p-4 rounded-lg mb-6">Testimony permanently deleted.</div>';
        } 
        elseif ($action === 'hide') {
            $stmt = $pdo->prepare("UPDATE member_testimonies SET is_hidden = 1, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$testimony_id]);
            $message = '<div class="bg-gray-100 border-l-4 border-gray-500 text-gray-800 p-4 rounded-lg mb-6">Testimony hidden from public view.</div>';
        } 
        elseif ($action === 'unhide') {
            $stmt = $pdo->prepare("UPDATE member_testimonies SET is_hidden = 0, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$testimony_id]);
            $message = '<div class="bg-blue-50 border-l-4 border-blue-500 text-blue-800 p-4 rounded-lg mb-6">Testimony is now visible again.</div>';
        }

        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        $message = '<div class="bg-red-50 border-l-4 border-red-500 text-red-800 p-4 rounded-lg mb-6">Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
    }

    // Prevent form resubmission
    header("Location: " . $_SERVER['PHP_SELF'] . (isset($_GET['status']) ? "?status=" . $_GET['status'] : ""));
    exit;
}

// ───────────────────────────────────────────────
// Filters & Search
// ───────────────────────────────────────────────
$search       = trim($_GET['search'] ?? '');
$status_filter = $_GET['status'] ?? 'all';

$where  = [];
$params = [];

if ($search !== '') {
    $where[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR t.testimony LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like, $like]);
}

if ($status_filter === 'pending') {
    $where[] = "t.status = 'pending'";
} elseif ($status_filter === 'approved') {
    $where[] = "t.status = 'approved'";
} elseif ($status_filter === 'rejected') {
    $where[] = "t.status = 'rejected'";
}

$where_clause = $where ? "WHERE " . implode(" AND ", $where) : "";

// ───────────────────────────────────────────────
// Fetch testimonies
// ───────────────────────────────────────────────
$query = "
    SELECT 
        t.id, t.testimony, t.rating, t.status, t.is_hidden,
        t.created_at, t.updated_at, t.admin_note,
        u.id AS user_id, u.first_name, u.last_name, u.email,
        CONCAT(u.first_name, ' ', COALESCE(u.last_name, '')) AS full_name
    FROM member_testimonies t
    JOIN users u ON t.user_id = u.id
    $where_clause
    ORDER BY t.updated_at DESC, t.created_at DESC
    LIMIT 150
";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$testimonies = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="min-h-screen bg-gray-50 pt-16 lg:pl-72">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-8">

        <div class="mb-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <h1 class="text-3xl font-bold text-gray-900">Testimony Management</h1>
            <div class="text-sm text-gray-600">
                Latest first • max 150 shown
            </div>
        </div>

        <!-- Search & Filter -->
        <form method="GET" class="mb-8 bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <div class="flex flex-col sm:flex-row gap-4">
                <div class="flex-1">
                    <input 
                        type="text" 
                        name="search" 
                        value="<?= htmlspecialchars($search) ?>"
                        placeholder="Search name, email or testimony..." 
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition"
                    >
                </div>

                <div class="sm:w-44">
                    <select name="status" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition">
                        <option value="all"     <?= $status_filter === 'all'     ? 'selected' : '' ?>>All Statuses</option>
                        <option value="pending"  <?= $status_filter === 'pending'  ? 'selected' : '' ?>>Pending</option>
                        <option value="approved" <?= $status_filter === 'approved' ? 'selected' : '' ?>>Approved</option>
                        <option value="rejected" <?= $status_filter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                    </select>
                </div>

                <div class="flex gap-3">
                    <button type="submit" class="px-6 py-3 bg-indigo-600 text-white font-medium rounded-lg hover:bg-indigo-700 focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition">
                        Filter
                    </button>

                    <?php if ($search || $status_filter !== 'all'): ?>
                        <a href="?status=all" class="px-6 py-3 bg-gray-200 text-gray-800 font-medium rounded-lg hover:bg-gray-300 focus:ring-2 focus:ring-gray-400 focus:ring-offset-2 transition">
                            Clear
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>

        <?php if ($message): ?>
            <?= $message ?>
        <?php endif; ?>

        <?php if (empty($testimonies)): ?>
            <div class="bg-white rounded-xl shadow-sm p-12 text-center text-gray-500 border border-dashed">
                No testimonies found matching your criteria.
            </div>
        <?php else: ?>

            <div class="space-y-6">
                <?php foreach ($testimonies as $t): ?>
                    <div class="bg-white rounded-xl shadow-sm border overflow-hidden
                        <?= $t['is_hidden'] ? 'opacity-75 border-gray-300' : '' ?>
                        <?= $t['status'] === 'pending'  ? 'border-l-4 border-yellow-400' : '' ?>
                        <?= $t['status'] === 'approved' ? 'border-l-4 border-green-400'  : '' ?>
                        <?= $t['status'] === 'rejected' ? 'border-l-4 border-red-400'    : '' ?>">
                        
                        <!-- Header -->
                        <div class="px-6 py-4 border-b flex flex-col sm:flex-row sm:items-center justify-between gap-4
                            <?= $t['status'] === 'pending'  ? 'bg-yellow-50' : '' ?>
                            <?= $t['status'] === 'approved' ? 'bg-green-50'  : '' ?>
                            <?= $t['status'] === 'rejected' ? 'bg-red-50'    : '' ?>">
                            
                            <div>
                                <h3 class="text-lg font-semibold text-gray-900 flex flex-wrap items-center gap-2">
                                    <?= htmlspecialchars($t['full_name']) ?>
                                    <span class="text-sm font-normal text-gray-600">
                                        (<?= htmlspecialchars($t['email']) ?>)
                                    </span>
                                    <?php if ($t['is_hidden']): ?>
                                        <span class="inline-flex px-2.5 py-0.5 text-xs font-medium bg-gray-200 text-gray-700 rounded-full">
                                            HIDDEN
                                        </span>
                                    <?php endif; ?>
                                </h3>
                                <div class="mt-1 text-sm text-gray-500">
                                    Submitted <?= date('M d, Y \a\t g:i A', strtotime($t['created_at'])) ?>
                                    <?php if ($t['updated_at'] !== $t['created_at']): ?>
                                        • Updated <?= date('M d, Y \a\t g:i A', strtotime($t['updated_at'])) ?>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="flex items-center gap-5 flex-wrap">
                                <div class="text-2xl font-bold text-gray-800">
                                    <?= str_repeat('★', $t['rating']) ?>
                                    <span class="text-gray-300"><?= str_repeat('★', 5 - $t['rating']) ?></span>
                                </div>
                                <span class="px-3 py-1 text-xs font-semibold uppercase tracking-wide rounded-full
                                    <?= $t['status'] === 'pending'  ? 'bg-yellow-100 text-yellow-800' : '' ?>
                                    <?= $t['status'] === 'approved' ? 'bg-green-100  text-green-800'  : '' ?>
                                    <?= $t['status'] === 'rejected' ? 'bg-red-100    text-red-800'    : '' ?>">
                                    <?= ucfirst($t['status']) ?>
                                </span>
                            </div>
                        </div>

                        <!-- Content -->
                        <div class="px-6 py-5 text-gray-800 leading-relaxed whitespace-pre-wrap">
                            <?= nl2br(htmlspecialchars($t['testimony'])) ?>
                            
                            <?php if ($t['admin_note']): ?>
                                <div class="mt-6 pt-5 border-t border-gray-200">
                                    <p class="text-sm font-medium text-gray-700">Admin Note:</p>
                                    <p class="mt-1.5 text-sm text-gray-600 italic">
                                        <?= nl2br(htmlspecialchars($t['admin_note'])) ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Actions -->
                        <div class="px-6 py-4 bg-gray-50 border-t flex flex-wrap gap-3">
                            <?php if ($t['status'] === 'pending'): ?>
                                <form method="POST" class="inline">
                                    <input type="hidden" name="testimony_id" value="<?= $t['id'] ?>">
                                    <input type="hidden" name="action" value="approve">
                                    <button type="submit" class="px-5 py-2.5 bg-green-600 hover:bg-green-700 text-white font-medium rounded-lg transition focus:ring-2 focus:ring-green-500 focus:ring-offset-2">
                                        Approve
                                    </button>
                                </form>

                                <button type="button" class="px-5 py-2.5 bg-red-600 hover:bg-red-700 text-white font-medium rounded-lg transition focus:ring-2 focus:ring-red-500 focus:ring-offset-2"
                                        onclick="showRejectModal(<?= $t['id'] ?>)">
                                    Reject…
                                </button>
                            <?php endif; ?>

                            <?php if ($t['is_hidden']): ?>
                                <button type="button" class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg transition focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
                                        onclick="showConfirmModal('unhide', <?= $t['id'] ?>, 'Unhide this testimony?')">
                                    Unhide
                                </button>
                            <?php else: ?>
                                <button type="button" class="px-5 py-2.5 bg-gray-600 hover:bg-gray-700 text-white font-medium rounded-lg transition focus:ring-2 focus:ring-gray-500 focus:ring-offset-2"
                                        onclick="showConfirmModal('hide', <?= $t['id'] ?>, 'Hide this testimony from public view?')">
                                    Hide
                                </button>
                            <?php endif; ?>

                            <button type="button" class="px-5 py-2.5 bg-red-700 hover:bg-red-800 text-white font-medium rounded-lg transition focus:ring-2 focus:ring-red-500 focus:ring-offset-2"
                                    onclick="showConfirmModal('delete', <?= $t['id'] ?>, 'Permanently delete this testimony?\nThis action cannot be undone.')">
                                Delete
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>

        <p class="text-center text-sm text-gray-500 mt-12">
            Showing up to 150 most recent testimonies
        </p>
    </div>
</main>

<!-- ───────────────────────────────────────────────
     SHARED MODAL (Confirm + Reject)
──────────────────────────────────────────────── -->
<div id="actionModal" class="fixed inset-0 bg-black/60 flex items-center justify-center z-50 hidden">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full mx-4 overflow-hidden transform transition-all">
        <div class="px-6 py-5 border-b border-gray-200">
            <h3 id="modalTitle" class="text-xl font-semibold text-gray-900">Confirm Action</h3>
        </div>

        <div class="px-6 py-6">
            <p id="modalMessage" class="text-gray-700 leading-relaxed"></p>

            <div id="rejectNoteContainer" class="mt-5 hidden">
                <label for="admin_note" class="block text-sm font-medium text-gray-700 mb-2">
                    Optional note / reason for rejection:
                </label>
                <textarea name="admin_note" id="admin_note" rows="3"
                          class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-red-500 outline-none resize-y"
                          placeholder="e.g. Contains inappropriate content, spam, etc..."></textarea>
            </div>
        </div>

        <div class="px-6 py-5 bg-gray-50 flex justify-end gap-3 border-t">
            <button type="button" id="modalCancelBtn"
                    class="px-5 py-2.5 bg-gray-200 hover:bg-gray-300 text-gray-800 font-medium rounded-lg transition focus:ring-2 focus:ring-gray-400 focus:ring-offset-2">
                Cancel
            </button>

            <form method="POST" id="modalActionForm" class="inline">
                <input type="hidden" name="testimony_id" id="modalTestimonyId">
                <input type="hidden" name="action" id="modalAction">
                <button type="submit" id="modalConfirm"
                        class="px-6 py-2.5 text-white font-medium rounded-lg transition focus:ring-2 focus:ring-offset-2">
                    Confirm
                </button>
            </form>
        </div>
    </div>
</div>

<script>
// ───────────────────────────────────────────────
// Modal Controls
// ───────────────────────────────────────────────
const modal = document.getElementById('actionModal');
const title = document.getElementById('modalTitle');
const message = document.getElementById('modalMessage');
const form = document.getElementById('modalActionForm');
const actionField = document.getElementById('modalAction');
const idField = document.getElementById('modalTestimonyId');
const confirmBtn = document.getElementById('modalConfirm');
const cancelBtn = document.getElementById('modalCancelBtn');
const noteContainer = document.getElementById('rejectNoteContainer');
const noteInput = document.getElementById('admin_note');

function showConfirmModal(action, id, msg) {
    title.textContent = action === 'delete'  ? 'Delete Testimony' :
                        action === 'hide'    ? 'Hide Testimony' :
                        action === 'unhide'  ? 'Unhide Testimony' : 'Confirm';

    message.textContent = msg;
    noteContainer.classList.add('hidden');
    noteInput.value = '';

    actionField.value = action;
    idField.value = id;

    // Style confirm button based on action
    confirmBtn.className = action === 'delete' ? 'px-6 py-2.5 bg-red-600 hover:bg-red-700 focus:ring-red-500' :
                           action === 'hide'   ? 'px-6 py-2.5 bg-gray-700 hover:bg-gray-800 focus:ring-gray-500' :
                           /* unhide */          'px-6 py-2.5 bg-blue-600 hover:bg-blue-700 focus:ring-blue-500';

    confirmBtn.textContent = action === 'delete' ? 'Delete Permanently' :
                             action === 'hide'   ? 'Hide' :
                             action === 'unhide' ? 'Unhide' : 'Confirm';

    modal.classList.remove('hidden');
}

function showRejectModal(id) {
    title.textContent = 'Reject Testimony';
    message.textContent = 'Are you sure you want to reject this testimony?';
    noteContainer.classList.remove('hidden');

    actionField.value = 'reject';
    idField.value = id;

    confirmBtn.className = 'px-6 py-2.5 bg-red-600 hover:bg-red-700 focus:ring-red-500';
    confirmBtn.textContent = 'Reject';

    modal.classList.remove('hidden');
}

// Close modal handlers
cancelBtn.onclick = () => modal.classList.add('hidden');
modal.onclick = e => {
    if (e.target === modal) modal.classList.add('hidden');
};

// Prevent double submit
form.addEventListener('submit', () => {
    confirmBtn.disabled = true;
    confirmBtn.textContent = confirmBtn.textContent.includes('Delete') ? 'Deleting...' :
                             confirmBtn.textContent.includes('Reject') ? 'Rejecting...' : 'Processing...';
});
</script>

<?php require '../includes/footer.php'; ?>