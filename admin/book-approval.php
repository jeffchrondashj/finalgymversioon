<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

if (!in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

$staff_id = $_SESSION['user_id'];
$message = '';

// Handle Approve / Reject
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = (int)$_POST['booking_id'];
    $action = $_POST['action']; // 'approve' or 'reject'
    $reason = trim($_POST['reason'] ?? '');

    // Fetch booking with updated fields
    $stmt = $pdo->prepare("
        SELECT cb.*, 
               gc.name AS class_name, gc.schedule_date, gc.start_time, gc.end_time, gc.instructor,
               u.first_name, u.last_name, u.email, m.member_id
        FROM class_bookings cb
        JOIN gym_classes gc ON cb.class_id = gc.id
        JOIN users u ON cb.user_id = u.id
        LEFT JOIN memberships m ON u.id = m.user_id AND m.status = 'active'
        WHERE cb.id = ? AND cb.status = 'pending'
    ");
    $stmt->execute([$booking_id]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        $message = '<div class="bg-red-100 text-red-800 p-6 rounded-xl mb-8 shadow-lg">Booking not found or already processed.</div>';
    } else {
        // Format schedule
        $class_date = date('F j, Y', strtotime($booking['schedule_date']));
        $class_time = date('g:i A', strtotime($booking['start_time'])) . ' - ' . 
                      date('g:i A', strtotime($booking['end_time']));
        $session_info = "$class_date at $class_time";

        if ($action === 'approve') {
            $pdo->prepare("UPDATE class_bookings SET status = 'confirmed', approved_by = ?, approved_at = NOW() WHERE id = ?")
                ->execute([$staff_id, $booking_id]);

            // Notify member
            $msg = "Your booking for \"{$booking['class_name']}\" on <strong>{$session_info}</strong> has been **approved**! See you there! 💪";
            $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, 'Booking Approved!', ?, 'success')")
                ->execute([$booking['user_id'], $msg]);

            $message = '<div class="bg-green-100 text-green-800 p-6 rounded-xl mb-8 shadow-lg">Booking approved successfully!</div>';
        } elseif ($action === 'reject') {
            if (empty($reason)) {
                $message = '<div class="bg-red-100 text-red-800 p-6 rounded-xl mb-8 shadow-lg">Please provide a reason for rejection.</div>';
            } else {
                $pdo->prepare("UPDATE class_bookings SET status = 'rejected', rejected_reason = ?, approved_by = ?, approved_at = NOW() WHERE id = ?")
                    ->execute([$reason, $staff_id, $booking_id]);

                // Notify member
                $msg = "Your booking for \"{$booking['class_name']}\" on {$session_info} was **not approved**.<br>Reason: {$reason}<br>Please contact the front desk if you have questions.";
                $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, 'Booking Rejected', ?, 'error')")
                    ->execute([$booking['user_id'], $msg]);

                $message = '<div class="bg-red-100 text-red-800 p-6 rounded-xl mb-8 shadow-lg">Booking rejected.</div>';
            }
        }
    }
}

// Filters
$search = trim($_GET['search'] ?? '');
$status_filter = $_GET['status'] ?? 'pending';

$where = "cb.status = 'pending'";
$params = [];

if ($search !== '') {
    $where .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR m.member_id LIKE ? OR gc.name LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like, $like]);
}

$stmt = $pdo->prepare("
    SELECT cb.id, cb.booked_at, cb.status, cb.rejected_reason,
           gc.name AS class_name, gc.schedule_date, gc.start_time, gc.end_time, gc.instructor,
           u.first_name, u.last_name, u.profile_image, u.membership_category,
           m.member_id
    FROM class_bookings cb
    JOIN gym_classes gc ON cb.class_id = gc.id
    JOIN users u ON cb.user_id = u.id
    LEFT JOIN memberships m ON u.id = m.user_id AND m.status = 'active'
    WHERE $where
    ORDER BY cb.booked_at DESC
");
$stmt->execute($params);
$pending_bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-7xl mx-auto">
        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center mb-10 gap-6">
            <div>
                <h1 class="text-4xl font-bold text-gray-800">Class Booking Approvals</h1>
                <p class="text-gray-600 mt-2">Review and approve/reject pending class bookings</p>
            </div>
            <div class="bg-white px-6 py-4 rounded-xl shadow-lg text-center">
                <span class="text-3xl font-bold text-indigo-600"><?= count($pending_bookings) ?></span>
                <p class="text-gray-600">Pending Requests</p>
            </div>
        </div>

        <?= $message ?>

        <!-- Filters -->
        <div class="bg-white rounded-2xl shadow-xl p-6 mb-8">
            <form method="GET" class="flex flex-col sm:flex-row gap-4">
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" 
                       placeholder="Search by member name, ID, or class name..."
                       class="flex-1 px-5 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500">
                <button type="submit" 
                        class="bg-indigo-600 hover:bg-indigo-700 text-white px-8 py-3 rounded-xl transition font-medium">
                    Search
                </button>
            </form>
        </div>

        <!-- Pending Bookings Table -->
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden">
            <?php if (empty($pending_bookings)): ?>
                <div class="p-12 text-center text-gray-500 text-xl">
                    No pending booking requests at the moment. 🎉
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-max">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Member</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Class</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Schedule</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Requested At</th>
                                <th class="px-6 py-5 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($pending_bookings as $booking): 
                                $class_date = date('F j, Y', strtotime($booking['schedule_date']));
                                $class_time = date('g:i A', strtotime($booking['start_time'])) . ' - ' . 
                                              date('g:i A', strtotime($booking['end_time']));
                                $session = "$class_date • $class_time";
                            ?>
                                <tr class="hover:bg-gray-50 transition">
                                    <td class="px-6 py-5 whitespace-nowrap">
                                        <div class="flex items-center gap-4">
                                            <img src="<?= htmlspecialchars($booking['profile_image'] ?: '../assets/default-avatar.png') ?>" 
                                                 class="w-12 h-12 rounded-full object-cover border-2 border-gray-200">
                                            <div>
                                                <div class="font-medium text-gray-900">
                                                    <?= htmlspecialchars($booking['first_name'] . ' ' . $booking['last_name']) ?>
                                                </div>
                                                <div class="text-sm text-gray-500">
                                                    ID: <?= htmlspecialchars($booking['member_id'] ?? 'N/A') ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-5">
                                        <div class="font-medium text-gray-900"><?= htmlspecialchars($booking['class_name']) ?></div>
                                        <div class="text-sm text-gray-600">with <?= htmlspecialchars($booking['instructor']) ?></div>
                                    </td>
                                    <td class="px-6 py-5">
                                        <div class="font-medium"><?= $session ?></div>
                                    </td>
                                    <td class="px-6 py-5 text-sm text-gray-600">
                                        <?= date('M j, Y g:i A', strtotime($booking['booked_at'])) ?>
                                    </td>
                                    <td class="px-6 py-5 text-center">
                                        <div class="flex flex-col sm:flex-row gap-3 justify-center">
                                            <form method="POST" class="inline-block">
                                                <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                                                <input type="hidden" name="action" value="approve">
                                                <button type="submit" 
                                                        class="bg-green-600 hover:bg-green-700 text-white px-6 py-2 rounded-lg font-medium transition shadow">
                                                    Approve
                                                </button>
                                            </form>

                                            <form method="POST" class="inline-block" onsubmit="return confirm('Reject this booking?')">
                                                <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                                                <input type="hidden" name="action" value="reject">
                                                <input type="text" name="reason" placeholder="Reason (required)" required
                                                       class="px-3 py-2 border border-gray-300 rounded-lg text-sm w-48 mb-2 sm:mb-0 sm:mr-2">
                                                <button type="submit" 
                                                        class="bg-red-600 hover:bg-red-700 text-white px-6 py-2 rounded-lg font-medium transition shadow">
                                                    Reject
                                                </button>
                                            </form>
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

<?php require '../includes/footer.php'; ?>