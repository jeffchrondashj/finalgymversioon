<?php
// book-approval.php
// Staff/Admin page to approve/reject pending cash bookings

require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

require_once '../vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Only staff or admin
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

$staff_id = (int) ($_SESSION['user_id'] ?? 0);
$alert = '';

// ── Helper: Send Email ──────────────────────────────────────────────────────
function sendBookingEmail(string $to, string $toName, string $subject, string $htmlBody): bool {
    $config = require '../config/mailer.php';
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = $config['host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $config['username'];
        $mail->Password   = $config['password'];
        $mail->SMTPSecure = $config['smtp_secure'];
        $mail->Port       = $config['port'];

        $mail->setFrom($config['from_email'], $config['from_name']);
        $mail->addAddress($to, $toName);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = strip_tags(str_replace(['<br>', '</p>'], "\n", $htmlBody));

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Email failed: " . $mail->ErrorInfo);
        return false;
    }
}

// ── Handle Approve / Reject ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = (int) ($_POST['booking_id'] ?? 0);
    $action     = $_POST['action'] ?? '';
    $reason     = trim($_POST['reason'] ?? '');

    if ($booking_id < 1 || !in_array($action, ['approve', 'reject'])) {
        $alert = ['type' => 'error', 'text' => 'Invalid request.'];
    } else {
        $stmt = $pdo->prepare("
            SELECT cb.id, cb.user_id, cb.class_id,
                   gc.name AS class_name, gc.instructor, gc.schedule_date, gc.start_time, gc.end_time,
                   u.first_name, u.last_name, u.email
            FROM class_bookings cb
            JOIN gym_classes gc ON cb.class_id = gc.id
            JOIN users u ON cb.user_id = u.id
            WHERE cb.id = ? AND cb.status = 'pending'
            LIMIT 1
        ");
        $stmt->execute([$booking_id]);
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$booking) {
            $alert = ['type' => 'error', 'text' => 'Booking not found or already processed.'];
        } else {
            $date_str = date('F j, Y', strtotime($booking['schedule_date']));
            $time_str = date('g:i A', strtotime($booking['start_time'])) . ' – ' .
                        date('g:i A', strtotime($booking['end_time']));
            $session  = "$date_str • $time_str";

            if ($action === 'approve') {
                $pdo->prepare("
                    UPDATE class_bookings 
                    SET status = 'confirmed', approved_by = ?, approved_at = NOW()
                    WHERE id = ?
                ")->execute([$staff_id, $booking_id]);

                // Notification
                $msg = "Your booking for <strong>{$booking['class_name']}</strong> on {$session} was <strong>approved</strong>! See you at the gym!";
                $pdo->prepare("
                    INSERT INTO notifications (user_id, title, message, type, is_read)
                    VALUES (?, 'Booking Approved', ?, 'success', 0)
                ")->execute([$booking['user_id'], $msg]);

                // Email
                $html = "
                <div style='font-family: system-ui, sans-serif; max-width:580px; margin:0 auto; color:#111827;'>
                    <h2 style='color:#4f46e5; margin-bottom:1.25rem;'>Booking Confirmed 🎉</h2>
                    <p>Hi {$booking['first_name']},</p>
                    <p>Your class booking has been approved:</p>
                    <div style='background:#f3f4f6; padding:1rem; border-radius:0.5rem; margin:1rem 0;'>
                        <strong>Class:</strong> {$booking['class_name']}<br>
                        <strong>Instructor:</strong> {$booking['instructor']}<br>
                        <strong>When:</strong> {$session}
                    </div>
                    <p><strong>Reminder:</strong> No refunds or cancellations are allowed.</p>
                    <p style='margin-top:2rem; font-weight:500;'>— Super Red Metallic Gym Team</p>
                </div>";

                $emailOk = sendBookingEmail(
                    $booking['email'],
                    "{$booking['first_name']} {$booking['last_name']}",
                    "Your Class Booking is Confirmed",
                    $html
                );

                $alert = [
                    'type' => 'success',
                    'text' => 'Booking approved successfully.' . ($emailOk ? ' (email sent)' : ' <small>— email failed</small>')
                ];
            } 
            elseif ($action === 'reject') {
                if (strlen($reason) < 3) {
                    $alert = ['type' => 'error', 'text' => 'Please provide a clear rejection reason (min 3 characters).'];
                } else {
                    $pdo->prepare("
                        UPDATE class_bookings 
                        SET status = 'rejected', rejected_reason = ?, approved_by = ?, approved_at = NOW()
                        WHERE id = ?
                    ")->execute([$reason, $staff_id, $booking_id]);

                    // Notification
                    $msg = "Your booking for \"{$booking['class_name']}\" on {$session} was <strong>rejected</strong>.<br>Reason: {$reason}";
                    $pdo->prepare("
                        INSERT INTO notifications (user_id, title, message, type, is_read)
                        VALUES (?, 'Booking Rejected', ?, 'error', 0)
                    ")->execute([$booking['user_id'], $msg]);

                    // Email
                    $html = "
                    <div style='font-family: system-ui, sans-serif; max-width:580px; margin:0 auto; color:#111827;'>
                        <h2 style='color:#dc2626; margin-bottom:1.25rem;'>Booking Update</h2>
                        <p>Hi {$booking['first_name']},</p>
                        <p>Your class booking request was not approved.</p>
                        <div style='background:#f3f4f6; padding:1rem; border-radius:0.5rem; margin:1rem 0;'>
                            <strong>Class:</strong> {$booking['class_name']}<br>
                            <strong>When:</strong> {$session}<br>
                            <strong>Reason:</strong> " . nl2br(htmlspecialchars($reason)) . "
                        </div>
                        <p>Please visit reception if you have questions or would like to book another session.</p>
                        <p style='margin-top:2rem; font-weight:500;'>— Super Red Metallic Gym Team</p>
                    </div>";

                    $emailOk = sendBookingEmail(
                        $booking['email'],
                        "{$booking['first_name']} {$booking['last_name']}",
                        "Your Class Booking Request Update",
                        $html
                    );

                    $alert = [
                        'type' => 'error',
                        'text' => 'Booking rejected.' . ($emailOk ? ' (email sent)' : ' <small>— email failed</small>')
                    ];
                }
            }
        }
    }
}

// ── Fetch Pending Bookings ──────────────────────────────────────────────────
$search = trim($_GET['search'] ?? '');
$where  = "cb.status = 'pending'";
$params = [];

if ($search !== '') {
    $like = "%$search%";
    $where .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR gc.name LIKE ? OR u.email LIKE ?)";
    $params = [$like, $like, $like, $like];
}

$stmt = $pdo->prepare("
    SELECT 
        cb.id, cb.booked_at, cb.amount,
        gc.name AS class_name, gc.instructor, gc.schedule_date, gc.start_time, gc.end_time,
        u.first_name, u.last_name, u.email, u.profile_image
    FROM class_bookings cb
    JOIN gym_classes gc ON cb.class_id = gc.id
    JOIN users u ON cb.user_id = u.id
    WHERE $where
    ORDER BY cb.booked_at DESC
");
$stmt->execute($params);
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="min-h-screen bg-gray-50 pt-20 px-4 sm:px-6 lg:pl-72 transition-all duration-300">
    <div class="max-w-7xl mx-auto pb-12">

        <!-- Header + Counter -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-6 mb-10">
            <div>
                <h1 class="text-3xl sm:text-4xl font-bold text-gray-900">Class Booking Approvals</h1>
                <p class="mt-2 text-gray-600">Review and manage pending cash bookings</p>
            </div>
            <div class="bg-white shadow-sm rounded-xl px-8 py-5 text-center min-w-[180px]">
                <div class="text-4xl font-bold text-indigo-600"><?= count($bookings) ?></div>
                <div class="text-sm text-gray-600 mt-1">Pending</div>
            </div>
        </div>

        <!-- Alert -->
        <?php if ($alert): ?>
            <div class="mb-8 rounded-xl p-5 shadow-sm <?= 
                $alert['type'] === 'success' 
                    ? 'bg-green-50 text-green-800 border-l-4 border-green-500' 
                    : 'bg-red-50 text-red-800 border-l-4 border-red-500' 
            ?>">
                <?= $alert['text'] ?>
            </div>
        <?php endif; ?>

        <!-- Search -->
        <div class="bg-white rounded-xl shadow-sm p-5 mb-8">
            <form method="GET" class="flex flex-col sm:flex-row gap-4">
                <input type="search" name="search" value="<?= htmlspecialchars($search) ?>"
                       placeholder="Search name, email, class..."
                       class="flex-1 px-5 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition">
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white px-8 py-3 rounded-lg font-medium transition shadow-sm">
                    Search
                </button>
            </form>
        </div>

        <!-- Table / Empty State -->
        <div class="bg-white rounded-xl shadow-sm overflow-hidden">
            <?php if (empty($bookings)): ?>
                <div class="py-16 text-center text-gray-500">
                    <p class="text-xl">No pending booking requests at the moment.</p>
                    <p class="mt-2">All paid bookings are processed.</p>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1000px]">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Member</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Email</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Class</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Schedule</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Amount</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Requested</th>
                                <th class="px-6 py-4 text-center text-xs font-semibold text-gray-600 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <?php foreach ($bookings as $b): 
                                $when = date('M j, Y', strtotime($b['schedule_date'])) . ' • ' .
                                        date('g:i A', strtotime($b['start_time'])) . ' – ' .
                                        date('g:i A', strtotime($b['end_time']));
                                $amountDisplay = $b['amount'] > 0 ? '₱' . number_format($b['amount'], 2) : 'FREE';
                                $memberName = htmlspecialchars($b['first_name'] . ' ' . $b['last_name']);
                                $classInfo  = htmlspecialchars($b['class_name']) . ' • ' . $when;
                            ?>
                            <tr class="hover:bg-gray-50/70 transition-colors">
                                <td class="px-6 py-5 whitespace-nowrap">
                                    <div class="flex items-center gap-3">
                                        <img src="<?= htmlspecialchars($b['profile_image'] ?: '../assets/default-avatar.png') ?>"
                                             class="w-10 h-10 rounded-full object-cover ring-1 ring-gray-200"
                                             alt="Profile">
                                        <div>
                                            <div class="font-medium text-gray-900">
                                                <?= $memberName ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-5 text-sm text-gray-600">
                                    <?= htmlspecialchars($b['email']) ?>
                                </td>
                                <td class="px-6 py-5">
                                    <div class="font-medium"><?= htmlspecialchars($b['class_name']) ?></div>
                                    <div class="text-sm text-gray-600 mt-0.5">with <?= htmlspecialchars($b['instructor']) ?></div>
                                </td>
                                <td class="px-6 py-5 text-gray-700"><?= $when ?></td>
                                <td class="px-6 py-5 font-medium <?= $b['amount'] > 0 ? 'text-indigo-700' : 'text-emerald-600' ?>">
                                    <?= $amountDisplay ?>
                                </td>
                                <td class="px-6 py-5 text-sm text-gray-500">
                                    <?= date('M j, g:i A', strtotime($b['booked_at'])) ?>
                                </td>
                                <td class="px-6 py-5 text-center">
                                    <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
                                        <button 
                                            type="button"
                                            class="bg-green-600 hover:bg-green-700 text-white px-5 py-2.5 rounded-lg font-medium text-sm shadow-sm transition min-w-[90px] approve-btn"
                                            data-action="approve"
                                            data-booking-id="<?= $b['id'] ?>"
                                            data-member="<?= $memberName ?>"
                                            data-class="<?= $classInfo ?>">
                                            Approve
                                        </button>

                                        <button 
                                            type="button"
                                            class="bg-red-600 hover:bg-red-700 text-white px-5 py-2.5 rounded-lg font-medium text-sm shadow-sm transition min-w-[90px] reject-btn"
                                            data-action="reject"
                                            data-booking-id="<?= $b['id'] ?>"
                                            data-member="<?= $memberName ?>"
                                            data-class="<?= $classInfo ?>">
                                            Reject
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    </div>
</main>

<!-- Confirmation Modal -->
<div id="confirmModal" class="fixed inset-0 z-50 hidden bg-black bg-opacity-60 flex items-center justify-center">
    <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full mx-4 overflow-hidden transform transition-all">
        <div class="p-6 sm:p-8">
            <h3 id="modalTitle" class="text-2xl font-bold text-gray-900 mb-4"></h3>
            <div id="modalMessage" class="text-gray-600 mb-6 text-base leading-relaxed"></div>
            
            <!-- Rejection reason field -->
            <div id="reasonContainer" class="hidden mb-6">
                <label for="rejectReason" class="block text-sm font-medium text-gray-700 mb-2">
                    Reason for rejection <span class="text-red-600">*</span>
                </label>
                <textarea 
                    id="rejectReason" 
                    rows="3" 
                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-red-500 outline-none resize-none transition"
                    placeholder="Please enter a clear reason..."></textarea>
                <p class="mt-2 text-sm text-gray-500">Minimum 3 characters required</p>
            </div>

            <div class="flex flex-col sm:flex-row justify-end gap-4">
                <button 
                    id="modalCancel" 
                    type="button"
                    class="px-6 py-3 bg-gray-200 hover:bg-gray-300 text-gray-800 font-medium rounded-lg transition">
                    Cancel
                </button>
                <button 
                    id="modalConfirm" 
                    type="button"
                    class="px-6 py-3 text-white font-medium rounded-lg transition min-w-[120px]">
                    Confirm
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Hidden form for submission -->
<form id="actionForm" method="POST" class="hidden">
    <input type="hidden" name="booking_id" id="formBookingId">
    <input type="hidden" name="action" id="formAction">
    <input type="hidden" name="reason" id="formReason">
</form>

<!-- JavaScript -->
<script>
document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('confirmModal');
    const titleEl = document.getElementById('modalTitle');
    const messageEl = document.getElementById('modalMessage');
    const reasonContainer = document.getElementById('reasonContainer');
    const reasonInput = document.getElementById('rejectReason');
    const cancelBtn = document.getElementById('modalCancel');
    const confirmBtn = document.getElementById('modalConfirm');
    const form = document.getElementById('actionForm');

    let currentAction = null;
    let currentBookingId = null;

    // Open modal when clicking Approve / Reject
    document.querySelectorAll('.approve-btn, .reject-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            currentAction = btn.dataset.action;
            currentBookingId = btn.dataset.bookingId;

            const member = btn.dataset.member;
            const classInfo = btn.dataset.class;

            if (currentAction === 'approve') {
                titleEl.textContent = 'Confirm Approval';
                messageEl.innerHTML = `Are you sure you want to <strong>approve</strong> the booking for<br><strong>${member}</strong>?<br><span class="text-gray-500">${classInfo}</span>`;
                reasonContainer.classList.add('hidden');
                confirmBtn.className = 'px-6 py-3 bg-green-600 hover:bg-green-700 text-white font-medium rounded-lg transition min-w-[120px]';
                confirmBtn.textContent = 'Approve';
            } else {
                titleEl.textContent = 'Confirm Rejection';
                messageEl.innerHTML = `Are you sure you want to <strong>reject</strong> the booking for<br><strong>${member}</strong>?<br><span class="text-gray-500">${classInfo}</span>`;
                reasonContainer.classList.remove('hidden');
                confirmBtn.className = 'px-6 py-3 bg-red-600 hover:bg-red-700 text-white font-medium rounded-lg transition min-w-[120px]';
                confirmBtn.textContent = 'Reject';
                reasonInput.value = '';
                reasonInput.focus();
            }

            modal.classList.remove('hidden');
        });
    });

    // Close modal
    cancelBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', e => {
        if (e.target === modal) closeModal();
    });

    function closeModal() {
        modal.classList.add('hidden');
        reasonInput.value = '';
    }

    // Confirm action
    confirmBtn.addEventListener('click', () => {
        if (currentAction === 'reject') {
            const reason = reasonInput.value.trim();
            if (reason.length < 3) {
                alert('Please provide a rejection reason (at least 3 characters).');
                reasonInput.focus();
                return;
            }
            document.getElementById('formReason').value = reason;
        }

        document.getElementById('formBookingId').value = currentBookingId;
        document.getElementById('formAction').value = currentAction;

        form.submit();
    });

    // Close modal with Escape key
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeModal();
        }
    });
});
</script>

<?php require '../includes/footer.php'; ?>