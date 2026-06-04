<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

$message = '';

// ── Filters ──────────────────────────────────────────────────────────────────
$search              = trim($_GET['search'] ?? '');
$status_filter       = $_GET['status']         ?? 'all';
$payment_method_filter = $_GET['payment_method'] ?? 'all';
$date_from           = $_GET['date_from']      ?? '';
$date_to             = $_GET['date_to']        ?? date('Y-m-d');

$where  = "1=1";
$params = [];

if ($status_filter !== 'all') {
    $where .= " AND cb.status = ?";
    $params[] = $status_filter;
}
if ($payment_method_filter !== 'all') {
    $where .= " AND cb.payment_method = ?";
    $params[] = $payment_method_filter;
}
if ($search !== '') {
    $like = "%$search%";
    $where .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.member_id LIKE ? OR gc.name LIKE ?)";
    $params = array_merge($params, [$like, $like, $like, $like]);
}
if ($date_from !== '') {
    $where .= " AND gc.schedule_date >= ?";
    $params[] = $date_from;
}
if ($date_to !== '') {
    $where .= " AND gc.schedule_date <= ?";
    $params[] = $date_to;
}

// ── Fetch bookings with correct active profile image ────────────────────────
$stmt = $pdo->prepare("
    SELECT
        cb.id,
        cb.booked_at,
        cb.status,
        cb.payment_method,
        cb.amount,
        cb.paymongo_payment_id,
        gc.name           AS class_name,
        gc.schedule_date,
        gc.start_time,
        gc.end_time,
        gc.instructor,
        u.first_name,
        u.last_name,
        u.member_id,
        u.membership_category,
        pi.filename       AS profile_image_filename
    FROM class_bookings cb
    JOIN gym_classes gc ON cb.class_id = gc.id
    JOIN users       u  ON cb.user_id  = u.id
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
");
$stmt->execute($params);
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto pb-12">

        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center mb-10 gap-6">
            <div>
                <h1 class="text-3xl md:text-4xl font-bold text-gray-900">Class Booking Payment History</h1>
                <p class="text-gray-600 mt-2">Track all class booking payments (online & cash)</p>
            </div>
            <div class="bg-white px-8 py-5 rounded-2xl shadow-md text-center min-w-[180px]">
                <div class="text-4xl font-bold text-indigo-600"><?= count($bookings) ?></div>
                <div class="text-gray-600 mt-1">Total Transactions</div>
            </div>
        </div>

        <?= $message ?>

        <!-- Filters + Apply Button -->
        <!-- Filters -->
<div class="bg-white rounded-2xl shadow-xl p-6 mb-8">
    <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 lg:gap-5 items-end">
        
        <!-- Search -->
        <div>
            <label for="search" class="block text-sm font-medium text-gray-700 mb-1.5">Search</label>
            <input type="text" id="search" name="search" 
                   value="<?= htmlspecialchars($search ?? '') ?>"
                   placeholder="Name / Member ID / Class..."
                   class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition">
        </div>

        <!-- Status -->
        <div>
            <label for="status" class="block text-sm font-medium text-gray-700 mb-1.5">Booking Status</label>
            <select id="status" name="status" 
                    class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 bg-white">
                <option value="all" <?= ($status_filter ?? 'all') === 'all' ? 'selected' : '' ?>>All Statuses</option>
                <option value="pending"   <?= $status_filter === 'pending'   ? 'selected' : '' ?>>Pending</option>
                <option value="confirmed" <?= $status_filter === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
                <option value="rejected"  <?= $status_filter === 'rejected'  ? 'selected' : '' ?>>Rejected</option>
                <option value="cancelled" <?= $status_filter === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
            </select>
        </div>

        <!-- Payment Method -->
        <div>
            <label for="payment_method" class="block text-sm font-medium text-gray-700 mb-1.5">Payment Method</label>
            <select id="payment_method" name="payment_method" 
                    class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 bg-white">
                <option value="all" <?= ($payment_method_filter ?? 'all') === 'all' ? 'selected' : '' ?>>All Methods</option>
                <option value="online" <?= $payment_method_filter === 'online' ? 'selected' : '' ?>>Online (PayMongo)</option>
                <option value="cash"   <?= $payment_method_filter === 'cash'   ? 'selected' : '' ?>>Cash</option>
            </select>
        </div>

        <!-- Date From -->
        <div>
            <label for="date_from" class="block text-sm font-medium text-gray-700 mb-1.5">From Date</label>
            <input type="date" id="date_from" name="date_from" 
                   value="<?= htmlspecialchars($date_from ?? '') ?>"
                   class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
        </div>

        <!-- Date To + Submit -->
        <div class="flex flex-col">
            <label for="date_to" class="block text-sm font-medium text-gray-700 mb-1.5">To Date</label>
            <div class="flex gap-3">
                <input type="date" id="date_to" name="date_to" 
                       value="<?= htmlspecialchars($date_to ?? date('Y-m-d')) ?>"
                       class="flex-1 px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                <button type="submit" 
                        class="px-6 py-3 bg-indigo-600 hover:bg-indigo-700 text-white font-medium rounded-xl shadow transition focus:outline-none focus:ring-2 focus:ring-indigo-400 focus:ring-offset-2 whitespace-nowrap">
                    Apply
                </button>
            </div>
        </div>

    </form>
</div>

        <!-- Transactions Table -->
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden">
            <?php if (empty($bookings)): ?>
                <div class="p-12 text-center text-gray-500 text-xl">
                    No class booking transactions found matching your filters.
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1100px]">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Member</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Member ID</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Class</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Schedule</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Booked At</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($bookings as $b):
                                $class_date = date('M j, Y', strtotime($b['schedule_date']));
                                $class_time = date('g:i A', strtotime($b['start_time'])) . ' – ' .
                                              date('g:i A', strtotime($b['end_time']));
                                $session    = "$class_date • $class_time";

                                $img_src = $b['profile_image_filename']
                                    ? "../uploads/profile-photo/" . htmlspecialchars($b['profile_image_filename'])
                                    : "../assets/profile_image/default-avatar.png";
                            ?>
                            <tr class="hover:bg-gray-50 transition">
                                <td class="px-6 py-5 whitespace-nowrap">
                                    <div class="flex items-center gap-4">
                                        <img src="<?= $img_src ?>" alt="Member profile"
                                             class="w-10 h-10 rounded-full object-cover border-2 border-gray-200 shadow-sm">
                                        <div>
                                            <div class="font-medium text-gray-900">
                                                <?= htmlspecialchars($b['first_name'] . ' ' . $b['last_name']) ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-5 font-mono text-sm font-bold text-indigo-600">
                                    <?= htmlspecialchars($b['member_id'] ?? 'N/A') ?>
                                </td>
                                <td class="px-6 py-5">
                                    <div class="font-medium text-gray-900"><?= htmlspecialchars($b['class_name']) ?></div>
                                    <div class="text-sm text-gray-600 mt-0.5">with <?= htmlspecialchars($b['instructor'] ?: '—') ?></div>
                                </td>
                                <td class="px-6 py-5 text-gray-700">
                                    <?= $session ?>
                                </td>
                                <td class="px-6 py-5 font-bold <?= $b['amount'] == 0 ? 'text-green-600' : 'text-purple-600' ?>">
                                    <?= $b['amount'] == 0 ? 'FREE' : '₱' . number_format($b['amount'], 2) ?>
                                </td>
                                <td class="px-6 py-5 capitalize">
                                    <?= $b['payment_method'] === 'online' ? 'Online (PayMongo)' : ucfirst($b['payment_method'] ?? '—') ?>
                                    <?php if ($b['payment_method'] === 'online' && $b['paymongo_payment_id']): ?>
                                        <div class="text-xs text-gray-500 mt-1">
                                            Ref: <?= htmlspecialchars($b['paymongo_payment_id']) ?>
                                        </div>
                                    <?php endif; ?>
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
                                    <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full border <?= $cls ?>">
                                        <?= ucfirst($b['status']) ?>
                                    </span>
                                </td>
                                <td class="px-6 py-5 text-sm text-gray-600">
                                    <?= date('M j, Y g:i A', strtotime($b['booked_at'])) ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Quick Stats -->
        <div class="mt-12 grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="bg-white p-6 rounded-2xl shadow-lg text-center">
                <p class="text-4xl font-black text-indigo-600">
                    <?= count(array_filter($bookings, fn($b) => $b['status'] === 'confirmed')) ?>
                </p>
                <p class="text-gray-600 mt-2">Confirmed Bookings</p>
            </div>
            <div class="bg-white p-6 rounded-2xl shadow-lg text-center">
                <p class="text-4xl font-black text-green-600">
                    ₱<?= number_format(array_sum(array_column($bookings, 'amount')), 2) ?>
                </p>
                <p class="text-gray-600 mt-2">Total Revenue</p>
            </div>
            <div class="bg-white p-6 rounded-2xl shadow-lg text-center">
                <p class="text-4xl font-black text-orange-600">
                    <?= count(array_filter($bookings, fn($b) => $b['payment_method'] === 'cash')) ?>
                </p>
                <p class="text-gray-600 mt-2">Cash Payments</p>
            </div>
        </div>

    </div>
</main>

<?php require '../includes/footer.php'; ?>