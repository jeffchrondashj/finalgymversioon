<?php
// admin/manage-contact-submissions.php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

require '../vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$mailerConfig = require '../config/mailer.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = "Invalid security token. Please try again.";
    } else {
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);

        // ─── DELETE ────────────────────────────────────────
        if ($action === 'delete' && $id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM contact_messages WHERE id = ?");
                $stmt->execute([$id]);
                $success = "Message deleted successfully.";
            } catch (PDOException $e) {
                $error = "Failed to delete message.";
                error_log("Delete failed: " . $e->getMessage());
            }
        }

        // ─── TOGGLE READ ───────────────────────────────────
        elseif ($action === 'toggle_read' && $id > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE contact_messages SET is_read = NOT is_read WHERE id = ?");
                $stmt->execute([$id]);
                $success = "Read status updated.";
            } catch (PDOException $e) {
                $error = "Failed to update read status.";
                error_log("Toggle read failed: " . $e->getMessage());
            }
        }

        // ─── SEND REPLY ────────────────────────────────────
        elseif ($action === 'send_reply') {
            $contact_id    = (int)($_POST['contact_id']  ?? 0);
            $to_email      = trim($_POST['to_email']     ?? '');
            $reply_subject = trim($_POST['subject']      ?? '');
            $reply_message = trim($_POST['reply_message'] ?? '');

            if ($contact_id <= 0 || empty($to_email) || empty($reply_subject) || empty($reply_message)) {
                $error = "Please fill in all required fields.";
            } elseif (!filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
                $error = "Invalid email address.";
            } else {
                try {
                    $mail = new PHPMailer(true);
                    $mail->isSMTP();
                    $mail->Host       = $mailerConfig['host'];
                    $mail->SMTPAuth   = true;
                    $mail->Username   = $mailerConfig['username'];
                    $mail->Password   = $mailerConfig['password'];
                    $mail->SMTPSecure = $mailerConfig['smtp_secure'];
                    $mail->Port       = $mailerConfig['port'];

                    $mail->setFrom($mailerConfig['from_email'], $mailerConfig['from_name']);
                    $mail->addAddress($to_email);
                    $mail->addReplyTo($mailerConfig['reply_to'] ?? $mailerConfig['from_email']);
                    $mail->isHTML(false);
                    $mail->Subject = $reply_subject;
                    $mail->Body    = $reply_message . "\n\n----------------------------------------\nThis is a reply to your original message.\nOriginal subject: " . $reply_subject . "\nSent from Super Red Metallic Gym Admin";

                    $mail->send();

                    // Save reply content + mark as replied
                    $stmt = $pdo->prepare("
                        UPDATE contact_messages 
                        SET is_read       = 1,
                            replied_at    = NOW(),
                            reply_subject = ?,
                            reply_body    = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$reply_subject, $reply_message, $contact_id]);

                    $success = "Reply sent successfully!";
                    // We'll trigger nice modal via JS in HTML below

                } catch (Exception $e) {
                    $error = "Failed to send reply: " . htmlspecialchars($mail->ErrorInfo);
                    error_log("PHPMailer error: " . $mail->ErrorInfo);
                }
            }
        }
    }
}

// ─── Pagination + Search ───────────────────────────────────────
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;
$offset  = ($page - 1) * $perPage;

$search = trim($_GET['search'] ?? '');
$where  = $params = [];

if ($search !== '') {
    $where = "WHERE (name LIKE ? OR email LIKE ? OR subject LIKE ?)";
    $like  = "%$search%";
    $params = [$like, $like, $like];
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM contact_messages $where");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$query = "
    SELECT id, name, email, subject, message, submitted_at, is_read, replied_at,
           reply_subject, reply_body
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

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-7xl mx-auto">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between mb-8 gap-4">
            <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">Contact Submissions</h1>
            <form method="GET" class="flex gap-2 flex-wrap">
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>"
                       placeholder="Search name, email, subject..." class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 w-full sm:w-72">
                <button type="submit" class="bg-blue-600 text-white px-5 py-2 rounded-lg hover:bg-blue-700 transition">
                    <i class="fas fa-search"></i>
                </button>
                <?php if ($search): ?>
                    <a href="?page=1" class="bg-gray-600 text-white px-5 py-2 rounded-lg hover:bg-gray-700 transition">Clear</a>
                <?php endif; ?>
            </form>
        </div>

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
                <p class="text-lg">No messages found<?= $search ? " for <strong>'".htmlspecialchars($search)."'</strong>" : '.' ?></p>
            </div>
        <?php else: ?>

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
                        <tbody class="divide-y divide-gray-200">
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
                                    <div class="flex flex-col items-center gap-1.5">
                                        <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full <?= $msg['is_read'] ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800' ?>">
                                            <?= $msg['is_read'] ? 'Read' : 'Unread' ?>
                                        </span>
                                        <?php if ($msg['replied_at']): ?>
                                        <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full bg-indigo-100 text-indigo-800"
                                              title="Replied <?= date('M d, Y H:i', strtotime($msg['replied_at'])) ?>">
                                            Replied
                                        </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-center text-lg">
                                    <div class="flex items-center justify-center gap-4">
                                        <button type="button" class="view-btn text-blue-600 hover:text-blue-800 transition"
                                                data-id="<?= $msg['id'] ?>"
                                                data-name="<?= htmlspecialchars($msg['name'], ENT_QUOTES) ?>"
                                                data-email="<?= htmlspecialchars($msg['email'], ENT_QUOTES) ?>"
                                                data-subject="<?= htmlspecialchars($msg['subject'], ENT_QUOTES) ?>"
                                                data-message="<?= htmlspecialchars($msg['message'], ENT_QUOTES) ?>"
                                                data-date="<?= date('M d, Y • H:i', strtotime($msg['submitted_at'])) ?>"
                                                title="View" aria-label="View message">
                                            <i class="fas fa-eye"></i>
                                        </button>

                                        <button type="button" class="reply-btn text-green-600 hover:text-green-800 transition"
                                                data-id="<?= $msg['id'] ?>"
                                                data-email="<?= htmlspecialchars($msg['email'], ENT_QUOTES) ?>"
                                                data-subject="<?= htmlspecialchars($msg['subject'], ENT_QUOTES) ?>"
                                                data-message="<?= htmlspecialchars($msg['message'], ENT_QUOTES) ?>"
                                                title="Reply" aria-label="Reply">
                                            <i class="fas fa-reply"></i>
                                        </button>

                                        <?php if ($msg['replied_at']): ?>
                                        <button type="button" class="view-reply-btn text-indigo-600 hover:text-indigo-800 transition"
                                                data-id="<?= $msg['id'] ?>"
                                                data-to="<?= htmlspecialchars($msg['email'], ENT_QUOTES) ?>"
                                                data-reply-subject="<?= htmlspecialchars($msg['reply_subject'] ?? '', ENT_QUOTES) ?>"
                                                data-reply-body="<?= htmlspecialchars($msg['reply_body'] ?? '', ENT_QUOTES) ?>"
                                                data-replied-at="<?= $msg['replied_at'] ? date('M d, Y • H:i', strtotime($msg['replied_at'])) : '' ?>"
                                                title="View sent reply" aria-label="View sent reply">
                                            <i class="fas fa-envelope-open-text"></i>
                                        </button>
                                        <?php endif; ?>

                                        <button type="button" class="toggle-read-btn text-purple-600 hover:text-purple-800 transition"
                                                data-id="<?= $msg['id'] ?>"
                                                data-csrf="<?= $_SESSION['csrf_token'] ?>"
                                                data-is-read="<?= $msg['is_read'] ? '1' : '0' ?>"
                                                title="<?= $msg['is_read'] ? 'Mark Unread' : 'Mark Read' ?>"
                                                aria-label="<?= $msg['is_read'] ? 'Mark as unread' : 'Mark as read' ?>">
                                            <i class="fas fa-envelope<?= $msg['is_read'] ? '-open' : '' ?>"></i>
                                        </button>

                                        <button type="button" class="delete-btn text-red-600 hover:text-red-800 transition"
                                                data-id="<?= $msg['id'] ?>"
                                                data-csrf="<?= $_SESSION['csrf_token'] ?>"
                                                title="Delete" aria-label="Delete">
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
                        <a href="?page=<?= $page-1 ?><?= $search ? '&search='.urlencode($search) : '' ?>" class="px-5 py-2.5 bg-white text-gray-700 hover:bg-gray-50 border-r border-gray-200">Previous</a>
                    <?php endif; ?>
                    <?php
                    $range = 2;
                    $start = max(1, $page - $range);
                    $end = min($totalPages, $page + $range);
                    for ($i = $start; $i <= $end; $i++): ?>
                        <a href="?page=<?= $i ?><?= $search ? '&search='.urlencode($search) : '' ?>"
                           class="px-5 py-2.5 border-r border-gray-200 <?= $i === $page ? 'bg-blue-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-50' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>
                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?= $page+1 ?><?= $search ? '&search='.urlencode($search) : '' ?>" class="px-5 py-2.5 bg-white text-gray-700 hover:bg-gray-50">Next</a>
                    <?php endif; ?>
                </nav>
            </div>
            <?php endif; ?>

        <?php endif; ?>
    </div>
</main>

<!-- ─── MODALS ──────────────────────────────────────────────────────────────── -->

<!-- View original message -->
<div id="messageModal" class="modal hidden fixed inset-0 bg-black/60 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-3xl w-full p-8 relative">
        <button data-close="messageModal" class="absolute top-4 right-4 text-gray-500 hover:text-gray-800"><i class="fas fa-times text-2xl"></i></button>
        <h3 class="text-2xl font-bold mb-6">Message Details</h3>
        <div class="space-y-4">
            <p><strong>Date:</strong> <span id="modalDate"></span></p>
            <p><strong>Name:</strong> <span id="modalName"></span></p>
            <p><strong>Email:</strong> <span id="modalEmail"></span></p>
            <p><strong>Subject:</strong> <span id="modalSubject"></span></p>
            <div><strong>Message:</strong><div id="modalMessage" class="mt-2 whitespace-pre-wrap"></div></div>
        </div>
    </div>
</div>

<!-- Reply modal -->
<div id="replyModal" class="modal hidden fixed inset-0 bg-black/60 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-3xl w-full p-8 relative max-h-[90vh] overflow-y-auto">
        <button data-close="replyModal" class="absolute top-4 right-4 text-gray-500 hover:text-gray-800"><i class="fas fa-times text-2xl"></i></button>
        <h3 class="text-2xl font-bold mb-6">Send Reply</h3>
        <form id="replyForm" method="POST" class="space-y-5">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="send_reply">
            <input type="hidden" name="contact_id" id="reply_contact_id">
            <input type="hidden" name="to_email" id="reply_to_hidden">

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">To</label>
                <input id="reply_to_display" class="w-full border border-gray-300 p-3 rounded-lg bg-gray-50" readonly>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Subject</label>
                <input id="reply_subject" name="subject" class="w-full border border-gray-300 p-3 rounded-lg focus:ring-2 focus:ring-green-500" required>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Your Reply</label>
                <textarea id="reply_message" name="reply_message" rows="10" class="w-full border border-gray-300 p-3 rounded-lg focus:ring-2 focus:ring-green-500" required></textarea>
            </div>

            <div class="bg-gray-50 border border-gray-200 rounded-lg p-4 text-sm">
                <p class="font-medium text-gray-700 mb-2">Original message:</p>
                <div id="reply_original" class="whitespace-pre-wrap"></div>
            </div>

            <div class="flex justify-end gap-4 pt-4">
                <button type="button" data-close="replyModal" class="px-5 py-2.5 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300">Cancel</button>
                <button type="submit" id="sendReplyBtn" class="px-6 py-2.5 bg-green-600 text-white rounded-lg hover:bg-green-700 disabled:opacity-60">Send Reply</button>
            </div>
        </form>
    </div>
</div>

<!-- View SENT reply modal -->
<div id="viewReplyModal" class="modal hidden fixed inset-0 bg-black/60 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-3xl w-full p-8 relative max-h-[90vh] overflow-y-auto">
        <button data-close="viewReplyModal" class="absolute top-4 right-4 text-gray-500 hover:text-gray-800"><i class="fas fa-times text-2xl"></i></button>
        <h3 class="text-2xl font-bold mb-6 text-indigo-700">Sent Reply</h3>
        <div class="space-y-5">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <p class="text-sm font-medium text-gray-600">Sent to</p>
                    <p id="viewReplyTo" class="font-medium"></p>
                </div>
                <div>
                    <p class="text-sm font-medium text-gray-600">Sent on</p>
                    <p id="viewReplyDate" class="font-medium"></p>
                </div>
            </div>
            <div>
                <p class="text-sm font-medium text-gray-600 mb-1">Subject</p>
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-3" id="viewReplySubject"></div>
            </div>
            <div>
                <p class="text-sm font-medium text-gray-600 mb-1">Message Sent</p>
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-4 whitespace-pre-wrap min-h-[140px]" id="viewReplyBody"></div>
            </div>
        </div>
        <div class="flex justify-end mt-8">
            <button data-close="viewReplyModal" class="px-6 py-3 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700">Close</button>
        </div>
    </div>
</div>

<!-- Success confirmation modal after send -->
<div id="sentSuccessModal" class="modal hidden fixed inset-0 bg-black/60 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-8 text-center relative">
        <button data-close="sentSuccessModal" class="absolute top-4 right-4 text-gray-500 hover:text-gray-800"><i class="fas fa-times text-2xl"></i></button>
        <div class="text-green-600 text-6xl mb-6"><i class="fas fa-check-circle"></i></div>
        <h3 class="text-2xl font-bold mb-4 text-gray-800">Reply Sent Successfully!</h3>
        <p class="text-gray-600 mb-6">Your message was sent to <strong id="sentToEmail"></strong>.</p>
        <button data-close="sentSuccessModal" class="px-6 py-3 bg-green-600 text-white rounded-lg hover:bg-green-700">Done</button>
    </div>
</div>

<!-- Confirm action modal (delete / toggle) -->
<div id="confirmModal" class="modal hidden fixed inset-0 bg-black/60 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-xl shadow-xl p-8 max-w-md w-full text-center">
        <h3 id="confirmTitle" class="text-xl font-bold mb-4"></h3>
        <p id="confirmMessage" class="mb-6 text-gray-600"></p>
        <div class="flex justify-center gap-4">
            <button data-close="confirmModal" class="px-5 py-2 bg-gray-300 rounded hover:bg-gray-400">Cancel</button>
            <button id="confirmBtn" class="px-5 py-2 text-white rounded"></button>
        </div>
    </div>
</div>

<script>
// Modal helpers
const body = document.body;
function openModal(id) { document.getElementById(id).classList.remove('hidden'); body.classList.add('overflow-hidden'); }
function closeModal(id) { document.getElementById(id).classList.add('hidden'); body.classList.remove('overflow-hidden'); }

// ESC close
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal').forEach(m => m.classList.add('hidden'));
        body.classList.remove('overflow-hidden');
    }
});

let isSending = false;

document.addEventListener('click', e => {
    const closeBtn = e.target.closest('[data-close]');
    if (closeBtn) return closeModal(closeBtn.dataset.close);

    if (e.target.classList.contains('modal')) closeModal(e.target.id);

    // View original message
    const view = e.target.closest('.view-btn');
    if (view) {
        openModal('messageModal');
        document.getElementById('modalDate').textContent    = view.dataset.date;
        document.getElementById('modalName').textContent    = view.dataset.name;
        document.getElementById('modalEmail').textContent   = view.dataset.email;
        document.getElementById('modalSubject').textContent = view.dataset.subject;
        document.getElementById('modalMessage').textContent = view.dataset.message;
    }

    // Open reply modal
    const reply = e.target.closest('.reply-btn');
    if (reply) {
        openModal('replyModal');
        document.getElementById('reply_contact_id').value = reply.dataset.id;
        document.getElementById('reply_to_hidden').value  = reply.dataset.email;
        document.getElementById('reply_to_display').value = reply.dataset.email;
        document.getElementById('reply_subject').value    = 'Re: ' + reply.dataset.subject;
        document.getElementById('reply_original').textContent = reply.dataset.message;
        document.getElementById('reply_message').focus();
    }

    // View sent reply
    const viewReply = e.target.closest('.view-reply-btn');
    if (viewReply) {
        openModal('viewReplyModal');
        document.getElementById('viewReplyTo').textContent     = viewReply.dataset.to;
        document.getElementById('viewReplyDate').textContent   = viewReply.dataset.repliedAt;
        document.getElementById('viewReplySubject').textContent = viewReply.dataset.replySubject;
        document.getElementById('viewReplyBody').textContent   = viewReply.dataset.replyBody;
    }

    // Toggle read
    const toggle = e.target.closest('.toggle-read-btn');
    if (toggle) {
        confirmAction(
            toggle.dataset.isRead == '1' ? 'Mark as Unread?' : 'Mark as Read?',
            () => submitAction('toggle_read', toggle.dataset.id, toggle.dataset.csrf)
        );
    }

    // Delete
    const del = e.target.closest('.delete-btn');
    if (del) {
        confirmAction('Delete this message?', () => submitAction('delete', del.dataset.id, del.dataset.csrf), true);
    }
});

// Prevent double submit
document.getElementById('replyForm')?.addEventListener('submit', function(e) {
    if (isSending) { e.preventDefault(); return; }
    isSending = true;
    document.getElementById('sendReplyBtn').disabled = true;
    // form submits normally → PHP handles success
});

// Show success modal after send (called from PHP via inline script)
function showReplySentConfirmation(email) {
    document.getElementById('sentToEmail').textContent = email;
    openModal('sentSuccessModal');
}

function confirmAction(title, callback, danger = false) {
    document.getElementById('confirmTitle').textContent = title;
    const btn = document.getElementById('confirmBtn');
    btn.textContent = danger ? 'Delete' : 'Confirm';
    btn.className = danger
        ? 'px-5 py-2 bg-red-600 hover:bg-red-700 text-white rounded'
        : 'px-5 py-2 bg-green-600 hover:bg-green-700 text-white rounded';
    openModal('confirmModal');
    btn.onclick = () => { callback(); closeModal('confirmModal'); };
}

function submitAction(action, id, csrf) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input name="action" value="${action}">
        <input name="id" value="${id}">
        <input name="csrf_token" value="${csrf}">
    `;
    document.body.appendChild(form);
    form.submit();
}
</script>

<?php
// If reply was just sent successfully → trigger nice modal
if (isset($success) && $success === "Reply sent successfully!" && !empty($to_email)) {
    echo "<script>showReplySentConfirmation(" . json_encode($to_email) . ");</script>";
}
?>

<?php require '../includes/footer.php'; ?>