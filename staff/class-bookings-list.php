<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

$staff_id = $_SESSION['user_id'];
$message = '';

// ── PAGINATION SETTINGS ──────────────────────────────────────────────────────
$per_page   = 10;
$page       = max(1, (int)($_GET['page'] ?? 1));
$offset     = ($page - 1) * $per_page;

// ── HANDLE ACTIONS ───────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = (int)($_POST['booking_id'] ?? 0);
    $action     = $_POST['action'] ?? '';

    $stmt = $pdo->prepare("
        SELECT
            cb.*,
            gc.name AS class_name,
            gc.schedule_date,
            gc.start_time,
            gc.end_time,
            gc.instructor,
            u.id AS user_id,
            u.first_name,
            u.last_name,
            u.email,
            u.member_id
        FROM class_bookings cb
        JOIN gym_classes gc ON cb.class_id = gc.id
        JOIN users u ON cb.user_id = u.id
        WHERE cb.id = ?
    ");
    $stmt->execute([$booking_id]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        $message = '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-5 rounded-xl mb-8">Booking not found.</div>';
    } else {
        $class_time = date('g:i A', strtotime($booking['start_time'])) . ' – ' .
                      date('g:i A', strtotime($booking['end_time']));
        $class_date = date('F j, Y', strtotime($booking['schedule_date']));
        $session    = "$class_date at $class_time";

        if ($action === 'approve' && $booking['status'] === 'pending') {
            $pdo->prepare("UPDATE class_bookings SET status = 'confirmed', approved_by = ?, approved_at = NOW() WHERE id = ?")
                ->execute([$staff_id, $booking_id]);

            $msg = "Your booking for <strong>{$booking['class_name']}</strong> on <strong>{$session}</strong> has been approved! 💪";
            $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, created_at) VALUES (?, 'Booking Approved', ?, 'success', NOW())")
                ->execute([$booking['user_id'], $msg]);

            $message = '<div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-5 rounded-xl mb-8">Booking approved successfully.</div>';

        } elseif ($action === 'reject' && $booking['status'] === 'pending') {
            $reason = trim($_POST['reason'] ?? '');
            if ($reason === '') {
                $message = '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-5 rounded-xl mb-8">Rejection reason is required.</div>';
            } else {
                $pdo->prepare("UPDATE class_bookings SET status = 'rejected', rejected_reason = ?, approved_by = ?, approved_at = NOW() WHERE id = ?")
                    ->execute([$reason, $staff_id, $booking_id]);

                $msg = "Your booking for <strong>{$booking['class_name']}</strong> on {$session} was rejected.<br>Reason: {$reason}";
                $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, created_at) VALUES (?, 'Booking Rejected', ?, 'error', NOW())")
                    ->execute([$booking['user_id'], $msg]);

                $message = '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-5 rounded-xl mb-8">Booking rejected.</div>';
            }

        } elseif ($action === 'cancel' && $booking['status'] === 'confirmed') {
            $pdo->prepare("UPDATE class_bookings SET status = 'cancelled', cancelled_by = ?, cancelled_at = NOW() WHERE id = ?")
                ->execute([$staff_id, $booking_id]);

            $msg = "Your booking for <strong>{$booking['class_name']}</strong> on {$session} has been cancelled by staff.";
            $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, created_at) VALUES (?, 'Booking Cancelled', ?, 'warning', NOW())")
                ->execute([$booking['user_id'], $msg]);

            $message = '<div class="bg-orange-100 border-l-4 border-orange-500 text-orange-700 p-5 rounded-xl mb-8">Booking cancelled by staff.</div>';

        } else {
            $message = '<div class="bg-gray-100 border-l-4 border-gray-500 text-gray-700 p-5 rounded-xl mb-8">Invalid action or booking status.</div>';
        }
    }
}

// ── FILTERS ──────────────────────────────────────────────────────────────────
$search    = trim($_GET['search'] ?? '');
$status    = $_GET['status'] ?? 'all';
$date_from = $_GET['date_from'] ?? '';
$date_to   = $_GET['date_to'] ?? date('Y-m-d');

$where  = "1=1";
$params = [];

if ($status !== 'all') {
    $where .= " AND cb.status = ?";
    $params[] = $status;
}
if ($search !== '') {
    $like = "%$search%";
    $where .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.member_id LIKE ? OR gc.name LIKE ?)";
    $params = array_merge($params, [$like, $like, $like, $like]);
}
if ($date_from) {
    $where .= " AND gc.schedule_date >= ?";
    $params[] = $date_from;
}
if ($date_to) {
    $where .= " AND gc.schedule_date <= ?";
    $params[] = $date_to;
}

// ── COUNT TOTAL FOR PAGINATION ──────────────────────────────────────────────
$count_stmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM class_bookings cb
    JOIN gym_classes gc ON cb.class_id = gc.id
    JOIN users u ON cb.user_id = u.id
    WHERE $where
");
$count_stmt->execute($params);
$total_bookings = $count_stmt->fetchColumn();
$total_pages    = max(1, ceil($total_bookings / $per_page));

// ── FETCH BOOKINGS ──────────────────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT
        cb.id,
        cb.booked_at,
        cb.status,
        cb.rejected_reason,
        gc.name           AS class_name,
        gc.schedule_date,
        gc.start_time,
        gc.end_time,
        gc.instructor,
        u.first_name,
        u.last_name,
        u.member_id,
        pi.filename       AS profile_image
    FROM class_bookings cb
    JOIN gym_classes gc ON cb.class_id = gc.id
    JOIN users u ON cb.user_id = u.id
    LEFT JOIN profile_images pi
           ON pi.user_id = u.id
          AND pi.is_active = 1
          AND pi.created_at = (
              SELECT MAX(created_at)
              FROM profile_images
              WHERE user_id = u.id AND is_active = 1
          )
    WHERE $where
    ORDER BY cb.booked_at DESC
    LIMIT ? OFFSET ?
");
$params[] = $per_page;
$params[] = $offset;
$stmt->execute($params);
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="pt-20 px-4 sm:px-6 lg:ml-72 min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto pb-12">

        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-6 mb-10">
            <div>
                <h1 class="text-3xl md:text-4xl font-bold text-gray-900">Member Class Bookings</h1>
                <p class="text-gray-600 mt-2">Review and manage all class reservations</p>
            </div>
            <div class="bg-white px-8 py-5 rounded-2xl shadow-md text-center min-w-[180px]">
                <div class="text-4xl font-bold text-indigo-600"><?= $total_bookings ?></div>
                <div class="text-gray-600 mt-1">Total Bookings</div>
            </div>
        </div>

        <?= $message ?>

        <!-- FILTERS -->
   <!-- FILTERS -->
<div class="bg-white rounded-2xl shadow-xl p-6 mb-8">
    <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1.5">Search</label>
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" 
                   placeholder="Name, ID or Class" 
                   class="w-full px-5 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1.5">Status</label>
            <select name="status" class="w-full px-5 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 bg-white">
                <?php foreach (['all','pending','confirmed','rejected','cancelled'] as $s): ?>
                    <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>>
                        <?= ucfirst($s) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1.5">From Date</label>
            <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>" 
                   class="w-full px-5 py-3 border border-gray-300 rounded-xl">
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1.5">To Date</label>
            <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>" 
                   class="w-full px-5 py-3 border border-gray-300 rounded-xl">
        </div>

        <div class="flex items-end">
            <button type="submit" 
                    class="w-full px-6 py-3 bg-indigo-600 hover:bg-indigo-700 text-white font-medium rounded-xl shadow transition focus:outline-none focus:ring-2 focus:ring-indigo-400 focus:ring-offset-2">
                Apply Filters
            </button>
        </div>
    </form>
</div>

        <!-- TABLE -->
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden">
            <?php if (empty($bookings)): ?>
                <div class="p-12 text-center text-gray-500 text-lg">
                    No bookings found matching your filters.
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px]">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700">Member</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700">Class</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700">Schedule</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700">Status</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700">Booked</th>
                                <th class="px-6 py-4 text-center text-sm font-semibold text-gray-700">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($bookings as $b): ?>
                            <tr class="hover:bg-gray-50 transition">
                                <td class="px-6 py-5">
                                    <div class="flex items-center gap-3">
                                        <?php $img_src = $b['profile_image'] ? "../uploads/profile-photo/" . htmlspecialchars($b['profile_image']) : "../assets/default-avatar.png"; ?>
                                        <img src="<?= $img_src ?>" alt="Profile" class="w-11 h-11 rounded-full object-cover border-2 border-gray-200 shadow-sm">
                                        <div>
                                            <div class="font-medium text-gray-900"><?= htmlspecialchars($b['first_name'] . ' ' . $b['last_name']) ?></div>
                                            <div class="text-sm text-gray-500">ID: <?= htmlspecialchars($b['member_id'] ?? '—') ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-5">
                                    <div class="font-medium text-gray-900"><?= htmlspecialchars($b['class_name']) ?></div>
                                    <div class="text-sm text-gray-600 mt-0.5"><?= htmlspecialchars($b['instructor'] ?: '—') ?></div>
                                </td>
                                <td class="px-6 py-5 text-gray-700">
                                    <?= date('M j, Y', strtotime($b['schedule_date'])) ?><br>
                                    <span class="text-sm"><?= date('g:i A', strtotime($b['start_time'])) ?> – <?= date('g:i A', strtotime($b['end_time'])) ?></span>
                                </td>
                                <td class="px-6 py-5">
                                    <?php
                                    $status_classes = [
                                        'pending'   => 'bg-yellow-100 text-yellow-800 border-yellow-300',
                                        'confirmed' => 'bg-green-100 text-green-800 border-green-300',
                                        'rejected'  => 'bg-red-100 text-red-800 border-red-300',
                                        'cancelled' => 'bg-gray-100 text-gray-800 border-gray-300'
                                    ];
                                    $cls = $status_classes[$b['status']] ?? 'bg-gray-100 text-gray-800';
                                    ?>
                                    <span class="inline-flex px-3 py-1 text-sm font-medium rounded-full border <?= $cls ?>">
                                        <?= ucfirst($b['status']) ?>
                                    </span>
                                    <?php if ($b['status'] === 'rejected' && $b['rejected_reason']): ?>
                                        <div class="text-xs text-red-700 mt-1">Reason: <?= htmlspecialchars($b['rejected_reason']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-5 text-sm text-gray-600">
                                    <?= date('M j, Y • g:i A', strtotime($b['booked_at'])) ?>
                                </td>
                                <td class="px-6 py-5 text-center">
                                    <?php if ($b['status'] === 'pending'): ?>
                                        <form method="POST" class="inline-flex gap-2">
                                            <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                            <button type="submit" name="action" value="approve" class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-medium rounded-lg shadow transition">Approve</button>
                                            <button type="button" onclick="showRejectModal(<?= $b['id'] ?>)" class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg shadow transition">Reject</button>
                                        </form>
                                    <?php elseif ($b['status'] === 'confirmed'): ?>
                                        <form method="POST" class="inline">
                                            <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                            <button type="submit" name="action" value="cancel" class="px-5 py-2 bg-orange-600 hover:bg-orange-700 text-white text-sm font-medium rounded-lg shadow transition">Cancel</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-gray-400 text-sm">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- PAGINATION CONTROLS -->
                <div class="px-6 py-5 border-t border-gray-200 flex flex-col sm:flex-row justify-between items-center gap-4">
                    <div class="text-sm text-gray-600">
                        Showing <strong><?= ($offset + 1) ?>–<?= min($offset + $per_page, $total_bookings) ?></strong> of <strong><?= $total_bookings ?></strong> bookings
                    </div>

                    <?php if ($total_pages > 1): ?>
                    <div class="flex items-center gap-2">
                        <!-- Previous -->
                        <a href="?<?= http_build_query(array_merge($_GET, ['page' => max(1, $page - 1)])) ?>"
                           class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium <?= $page <= 1 ? 'opacity-50 cursor-not-allowed' : 'hover:bg-gray-50' ?>">
                            ← Previous
                        </a>

                        <?php
                        $range = 2; // show 2 pages before/after current
                        $start = max(1, $page - $range);
                        $end   = min($total_pages, $page + $range);

                        if ($start > 1): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => 1])) ?>" class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium hover:bg-gray-50">1</a>
                            <?php if ($start > 2): ?>
                                <span class="px-2 py-2 text-gray-500">...</span>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php for ($i = $start; $i <= $end; $i++): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"
                               class="px-4 py-2 border rounded-lg text-sm font-medium <?= $i === $page ? 'bg-indigo-600 text-white border-indigo-600' : 'border-gray-300 hover:bg-gray-50' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>

                        <?php if ($end < $total_pages): ?>
                            <?php if ($end < $total_pages - 1): ?>
                                <span class="px-2 py-2 text-gray-500">...</span>
                            <?php endif; ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $total_pages])) ?>" class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium hover:bg-gray-50"><?= $total_pages ?></a>
                        <?php endif; ?>

                        <!-- Next -->
                        <a href="?<?= http_build_query(array_merge($_GET, ['page' => min($total_pages, $page + 1)])) ?>"
                           class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium <?= $page >= $total_pages ? 'opacity-50 cursor-not-allowed' : 'hover:bg-gray-50' ?>">
                            Next →
                        </a>
                    </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<!-- Reject Modal (unchanged from previous version) -->
<div id="rejectModal" class="fixed inset-0 bg-black/60 hidden flex items-center justify-center z-50 px-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-6">
        <h3 class="text-xl font-bold text-gray-900 mb-4">Reject Booking</h3>
        <form method="POST" id="rejectForm">
            <input type="hidden" name="booking_id" id="rejectBookingId">
            <input type="hidden" name="action" value="reject">
            <label class="block text-sm font-medium text-gray-700 mb-2">Reason for rejection <span class="text-red-600">*</span></label>
            <textarea name="reason" rows="4" required class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-red-500 focus:border-red-500 outline-none resize-y" placeholder="e.g. Class is full, invalid membership, ..."></textarea>
            <div class="mt-6 flex justify-end gap-4">
                <button type="button" onclick="document.getElementById('rejectModal').classList.add('hidden')" class="px-6 py-3 rounded-lg border border-gray-300 hover:bg-gray-100 transition">Cancel</button>
                <button type="submit" class="px-6 py-3 bg-red-600 text-white rounded-lg hover:bg-red-700 transition font-medium">Reject</button>
            </div>
        </form>
    </div>
</div>

<script>
function showRejectModal(bookingId) {
    document.getElementById('rejectBookingId').value = bookingId;
    document.getElementById('rejectModal').classList.remove('hidden');
}
document.getElementById('rejectModal')?.addEventListener('click', e => {
    if (e.target === e.currentTarget) e.currentTarget.classList.add('hidden');
});
</script>

<?php require '../includes/footer.php'; ?>