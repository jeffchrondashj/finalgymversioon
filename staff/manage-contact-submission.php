<?php
// admin/manage-contact-submissions.php

require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

// Security: Only admin can access
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

// CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle POST actions (delete / toggle read)
$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = "Invalid security token. Please try again.";
    } else {
        $action = $_POST['action'] ?? '';
        $id     = isset($_POST['id']) ? (int)$_POST['id'] : 0;

        if ($id <= 0) {
            $error = "Invalid message ID.";
        } elseif ($action === 'delete') {
            try {
                $stmt = $pdo->prepare("DELETE FROM contact_messages WHERE id = ?");
                $stmt->execute([$id]);
                $success = "Message deleted successfully.";
            } catch (PDOException $e) {
                $error = "Failed to delete message.";
                error_log("Delete contact message failed: " . $e->getMessage());
            }
        } elseif ($action === 'toggle_read') {
            try {
                $stmt = $pdo->prepare("UPDATE contact_messages SET is_read = NOT is_read WHERE id = ?");
                $stmt->execute([$id]);
                $success = "Read status updated.";
            } catch (PDOException $e) {
                $error = "Failed to update read status.";
                error_log("Toggle read status failed: " . $e->getMessage());
            }
        }
    }
}

// ─── Pagination & Search ───
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;
$offset  = ($page - 1) * $perPage;
$search  = trim($_GET['search'] ?? '');

$where  = '';
$params = [];

if ($search !== '') {
    $where      = "WHERE (name LIKE ? OR email LIKE ? OR subject LIKE ?)";
    $like       = "%$search%";
    $params     = [$like, $like, $like];
}

// Total count
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM contact_messages $where");
$countStmt->execute($params);
$total      = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

// Fetch messages
$query = "
    SELECT id, name, email, subject, message, submitted_at, is_read
    FROM contact_messages
    $where
    ORDER BY submitted_at DESC
    LIMIT ? OFFSET ?
";
$params[] = $perPage;
$params[] = $offset;

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="pt-20 px-4 sm:px-6 lg:ml-72 min-h-screen transition-all duration-300">
    <div class="max-w-7xl mx-auto py-8">

        <!-- Header + Search -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between mb-8 gap-4">
            <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">Contact Form Submissions</h1>

            <form method="GET" class="flex gap-2">
                <input type="text" name="search" value="<?= htmlspecialchars($search ?? '') ?>"
                       placeholder="Search name, email, subject..."
                       class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 w-64 sm:w-72">
                <button type="submit" class="bg-blue-600 text-white px-5 py-2 rounded-lg hover:bg-blue-700 transition">
                    <i class="fas fa-search"></i>
                </button>
                <?php if ($search): ?>
                    <a href="?page=1" class="bg-gray-600 text-white px-5 py-2 rounded-lg hover:bg-gray-700 transition">
                        Clear
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Messages / Feedback -->
        <?php if ($success): ?>
            <div class="bg-green-50 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded-r-lg">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded-r-lg">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if (empty($messages)): ?>
            <div class="bg-white rounded-xl shadow p-12 text-center text-gray-500">
                <i class="fas fa-inbox text-7xl text-gray-300 mb-6 block"></i>
                <p class="text-lg">No contact messages found<?= $search ? " matching <strong>'" . htmlspecialchars($search) . "'</strong>" : '.' ?></p>
            </div>
        <?php else: ?>

            <!-- Table -->
            <div class="bg-white rounded-xl shadow overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Date</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Name</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Email</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Subject</th>
                                <th class="px-6 py-4 text-center text-xs font-semibold text-gray-600 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-4 text-center text-xs font-semibold text-gray-600 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            <?php foreach ($messages as $msg): ?>
                            <tr class="<?= $msg['is_read'] ? 'bg-gray-50' : 'bg-white hover:bg-gray-50' ?> transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                                    <?= date('M d, Y • H:i', strtotime($msg['submitted_at'])) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                    <?= htmlspecialchars($msg['name']) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                                    <?= htmlspecialchars($msg['email']) ?>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-900 max-w-md truncate">
                                    <?= htmlspecialchars($msg['subject']) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-center">
                                    <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full <?= $msg['is_read'] ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800' ?>">
                                        <?= $msg['is_read'] ? 'Read' : 'Unread' ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-center text-lg">
                                    <div class="flex items-center justify-center gap-4">

                                        <!-- View -->
                                        <button type="button"
                                                onclick="viewMessage(
                                                    <?= $msg['id'] ?>,
                                                    '<?= addslashes(htmlspecialchars($msg['name'])) ?>',
                                                    '<?= addslashes(htmlspecialchars($msg['email'])) ?>',
                                                    '<?= addslashes(htmlspecialchars($msg['subject'])) ?>',
                                                    '<?= addslashes(nl2br(htmlspecialchars($msg['message']))) ?>',
                                                    '<?= date('M d, Y • H:i', strtotime($msg['submitted_at'])) ?>'
                                                )"
                                                class="text-blue-600 hover:text-blue-800 transition"
                                                title="View message"
                                                aria-label="View message">
                                            <i class="fas fa-eye"></i>
                                        </button>

                                        <!-- Toggle Read -->
                                        <button type="button"
                                                class="toggle-read-btn text-purple-600 hover:text-purple-800 transition"
                                                data-id="<?= $msg['id'] ?>"
                                                data-csrf="<?= $_SESSION['csrf_token'] ?>"
                                                data-is-read="<?= $msg['is_read'] ? '1' : '0' ?>"
                                                title="<?= $msg['is_read'] ? 'Mark as Unread' : 'Mark as Read' ?>"
                                                aria-label="<?= $msg['is_read'] ? 'Mark as unread' : 'Mark as read' ?>">
                                            <i class="fas fa-envelope<?= $msg['is_read'] ? '-open' : '' ?>"></i>
                                        </button>

                                        <!-- Delete -->
                                        <button type="button"
                                                class="delete-btn text-red-600 hover:text-red-800 transition"
                                                data-id="<?= $msg['id'] ?>"
                                                data-csrf="<?= $_SESSION['csrf_token'] ?>"
                                                title="Delete message"
                                                aria-label="Delete message">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>

                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div class="mt-10 flex justify-center">
                <nav class="inline-flex rounded-lg shadow-sm border border-gray-200" aria-label="Pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?= $page-1 ?><?= $search ? '&search=' . urlencode($search) : '' ?>"
                           class="px-5 py-2.5 bg-white text-gray-700 hover:bg-gray-50 border-r border-gray-200">
                            Previous
                        </a>
                    <?php endif; ?>

                    <?php
                    $range = 2;
                    $start = max(1, $page - $range);
                    $end   = min($totalPages, $page + $range);

                    for ($i = $start; $i <= $end; $i++): ?>
                        <a href="?page=<?= $i ?><?= $search ? '&search=' . urlencode($search) : '' ?>"
                           class="px-5 py-2.5 border-r border-gray-200 <?= $i === $page ? 'bg-blue-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-50' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?= $page+1 ?><?= $search ? '&search=' . urlencode($search) : '' ?>"
                           class="px-5 py-2.5 bg-white text-gray-700 hover:bg-gray-50">
                            Next
                        </a>
                    <?php endif; ?>
                </nav>
            </div>
            <?php endif; ?>

        <?php endif; ?>

    </div>
</main>

<!-- Message Detail Modal -->
<div id="messageModal" class="fixed inset-0 bg-black/60 hidden flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-3xl w-full max-h-[90vh] overflow-y-auto">
        <div class="p-6 sm:p-8">
            <div class="flex justify-between items-center mb-6 pb-4 border-b">
                <h3 class="text-2xl font-bold text-gray-900">Message Details</h3>
                <button type="button" onclick="closeModal()" class="text-gray-500 hover:text-gray-700 text-3xl">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="space-y-5 text-gray-800">
                <p><strong class="text-gray-700">Submitted:</strong> <span id="modalDate"></span></p>
                <p><strong class="text-gray-700">Name:</strong> <span id="modalName"></span></p>
                <p><strong class="text-gray-700">Email:</strong> <span id="modalEmail"></span></p>
                <p><strong class="text-gray-700">Subject:</strong> <span id="modalSubject"></span></p>
                <div class="pt-5 border-t">
                    <p class="font-semibold text-gray-700 mb-2">Message:</p>
                    <div id="modalMessage" class="whitespace-pre-wrap leading-relaxed text-gray-800"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Confirmation Modal -->
<div id="confirmModal" class="fixed inset-0 bg-black/60 hidden flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full">
        <div class="p-6 sm:p-8">
            <h3 id="confirmTitle" class="text-xl font-bold text-gray-900 mb-4"></h3>
            <p id="confirmMessage" class="text-gray-600 mb-8"></p>

            <div class="flex justify-end gap-4">
                <button type="button" onclick="closeConfirm()"
                        class="px-6 py-3 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300 transition font-medium">
                    Cancel
                </button>
                <button id="confirmBtn"
                        class="px-6 py-3 text-white rounded-lg transition font-medium">
                    Confirm
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// Message Detail Modal
function viewMessage(id, name, email, subject, message, date) {
    document.getElementById('modalDate').textContent    = date;
    document.getElementById('modalName').textContent    = name;
    document.getElementById('modalEmail').textContent   = email;
    document.getElementById('modalSubject').textContent = subject;
    document.getElementById('modalMessage').innerHTML   = message;
    document.getElementById('messageModal').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('messageModal').classList.add('hidden');
}

// Confirmation Modal
const confirmModal   = document.getElementById('confirmModal');
const confirmTitle   = document.getElementById('confirmTitle');
const confirmMessage = document.getElementById('confirmMessage');
const confirmBtn     = document.getElementById('confirmBtn');

let confirmCallback = null;

function showConfirm(title, msg, btnText, isDanger = false, callback) {
    confirmTitle.textContent   = title;
    confirmMessage.textContent = msg;
    confirmBtn.textContent     = btnText;

    confirmBtn.className = isDanger
        ? 'bg-red-600 hover:bg-red-700'
        : 'bg-blue-600 hover:bg-blue-700';

    confirmCallback = callback;
    confirmModal.classList.remove('hidden');
}

function closeConfirm() {
    confirmModal.classList.add('hidden');
    confirmCallback = null;
}

confirmModal.addEventListener('click', e => {
    if (e.target === confirmModal) closeConfirm();
});

confirmBtn.addEventListener('click', () => {
    if (confirmCallback) confirmCallback();
    closeConfirm();
});

// Toggle Read
document.querySelectorAll('.toggle-read-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const id      = this.dataset.id;
        const csrf    = this.dataset.csrf;
        const isRead  = this.dataset.isRead === '1';
        
        showConfirm(
            isRead ? "Mark as Unread?" : "Mark as Read?",
            isRead ? "This will mark the message as unread." : "This will mark the message as read.",
            isRead ? "Mark Unread" : "Mark Read",
            false,
            () => submitAction('toggle_read', id, csrf)
        );
    });
});

// Delete
document.querySelectorAll('.delete-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const id   = this.dataset.id;
        const csrf = this.dataset.csrf;
        
        showConfirm(
            "Delete Message?",
            "This action is permanent and cannot be undone.",
            "Delete",
            true,
            () => submitAction('delete', id, csrf)
        );
    });
});

// Submit form programmatically
function submitAction(action, id, csrf) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '';

    const fields = [
        { name: 'csrf_token', value: csrf },
        { name: 'action',     value: action },
        { name: 'id',         value: id }
    ];

    fields.forEach(f => {
        const input = document.createElement('input');
        input.type  = 'hidden';
        input.name  = f.name;
        input.value = f.value;
        form.appendChild(input);
    });

    document.body.appendChild(form);
    form.submit();
}

// Close message modal on backdrop click
document.getElementById('messageModal')?.addEventListener('click', e => {
    if (e.target === e.currentTarget) closeModal();
});
</script>

<?php require '../includes/footer.php'; ?>