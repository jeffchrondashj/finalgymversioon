<?php
require '../includes/header.php';

require '../config/database.php';

if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

$message = '';

// ── Pagination ───────────────────────────────────────────────────────────────
$per_page = 12;
$page     = max(1, (int)($_GET['page'] ?? 1));
$offset   = ($page - 1) * $per_page;

// ── Filters ──────────────────────────────────────────────────────────────────
$search         = trim($_GET['search'] ?? '');
$status         = $_GET['status'] ?? 'all';
$payment_method = $_GET['payment_method'] ?? 'all';
$date_from      = $_GET['date_from'] ?? date('Y-m-01'); // first day of current month
$date_to        = $_GET['date_to']   ?? date('Y-m-d');   // today

$where  = "1=1";
$params = [];

if ($status !== 'all') {
    $where .= " AND cb.status = ?";
    $params[] = $status;
}
if ($payment_method !== 'all') {
    $where .= " AND cb.payment_method = ?";
    $params[] = $payment_method;
}
if ($search !== '') {
    $like = "%$search%";
    $where .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.member_id LIKE ? OR gc.name LIKE ? OR a.first_name LIKE ? OR a.last_name LIKE ?)";
    $params = array_merge($params, [$like, $like, $like, $like, $like, $like]);
}
if ($date_from) {
    $where .= " AND gc.schedule_date >= ?";
    $params[] = $date_from;
}
if ($date_to) {
    $where .= " AND gc.schedule_date <= ?";
    $params[] = $date_to;
}

// ── Count total for pagination ──────────────────────────────────────────────
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM class_bookings cb 
                             JOIN gym_classes gc ON cb.class_id = gc.id 
                             JOIN users u ON cb.user_id = u.id 
                             LEFT JOIN users a ON cb.approved_by = a.id 
                             WHERE $where");
$count_stmt->execute($params);
$total_records = $count_stmt->fetchColumn();
$total_pages   = max(1, ceil($total_records / $per_page));

// ── Fetch bookings with active profile image ────────────────────────────────
try {
    $stmt = $pdo->prepare("
        SELECT
            cb.id, cb.booked_at, cb.status, cb.payment_method, cb.amount, cb.paymongo_payment_id,
            cb.approved_by,
            gc.name AS class_name, gc.schedule_date, gc.start_time, gc.end_time, gc.instructor,
            u.first_name, u.last_name, u.member_id,
            pi.filename AS profile_image,
            COALESCE(CONCAT(a.first_name, ' ', a.last_name), 'System') AS approved_by_display
        FROM class_bookings cb
        JOIN gym_classes gc ON cb.class_id = gc.id
        JOIN users u ON cb.user_id = u.id
        LEFT JOIN users a ON cb.approved_by = a.id
        LEFT JOIN profile_images pi 
               ON pi.user_id = u.id 
              AND pi.is_active = 1 
              AND pi.created_at = (SELECT MAX(created_at) FROM profile_images WHERE user_id = u.id AND is_active = 1)
        WHERE $where
        ORDER BY cb.booked_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([...$params, $per_page, $offset]);
    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $bookings = [];
    $message = '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-5 rounded-xl mb-6">Database error: ' . htmlspecialchars($e->getMessage()) . '</div>';
}

// ── Summary calculations ─────────────────────────────────────────────────────
$total_count    = count($bookings);
$total_revenue  = array_sum(array_column($bookings, 'amount'));
$confirmed_count = count(array_filter($bookings, fn($b) => $b['status'] === 'confirmed'));
$cash_count     = count(array_filter($bookings, fn($b) => $b['payment_method'] === 'cash'));
?>

<main class="pt-20 px-4 sm:px-6 min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto pb-12 space-y-8">

        <!-- Header + Total -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-6">
            <div>
                <h1 class="text-3xl md:text-4xl font-bold text-gray-900">Class Booking Payments</h1>
                <p class="mt-2 text-gray-600">Track payments & bookings • <?= date('F d, Y') ?></p>
            </div>
            <div class="bg-white px-8 py-6 rounded-2xl shadow-md text-center min-w-[180px]">
                <div class="text-4xl font-extrabold text-indigo-600"><?= number_format($total_records) ?></div>
                <div class="text-sm text-gray-600 mt-1">Total Records</div>
            </div>
        </div>

        <?= $message ?>

        <!-- Filters -->
        <div class="bg-white rounded-2xl shadow-xl p-6">
            <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4 items-end">
                <div class="lg:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Search</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>"
                           placeholder="Member / ID / Class / Approved by..."
                           class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Status</label>
                    <select name="status" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-indigo-500 bg-white">
                        <option value="all">All Status</option>
                        <option value="pending"   <?= $status === 'pending'   ? 'selected' : '' ?>>Pending</option>
                        <option value="confirmed" <?= $status === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
                        <option value="rejected"  <?= $status === 'rejected'  ? 'selected' : '' ?>>Rejected</option>
                        <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Payment Method</label>
                    <select name="payment_method" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-indigo-500 bg-white">
                        <option value="all">All Methods</option>
                        <option value="cash"   <?= $payment_method === 'cash'   ? 'selected' : '' ?>>Cash</option>
                        <option value="online" <?= $payment_method === 'online' ? 'selected' : '' ?>>Online</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">From Date</label>
                    <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>"
                           class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">To Date</label>
                    <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>"
                           class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-indigo-500">
                </div>
          <div class="flex flex-row items-center gap-2 lg:col-span-6 mt-3">
    <button type="submit" class="px-6 py-3 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-medium shadow-sm transition">
        Apply Filters
    </button>
    <a href="class-booking-payments.php" class="px-6 py-3 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-xl font-medium transition">
        Clear
    </a>
    <?php if ($total_records > 0): ?>
    <a href="export_class_bookings_to_csv.php?<?= http_build_query($_GET) ?>"
       class="px-6 py-3 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-medium shadow-sm transition flex items-center gap-2">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
        </svg>
        Export CSV
    </a>
    <?php endif; ?>
</div>>
            </form>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
            <div class="bg-white p-6 rounded-xl shadow text-center">
                <p class="text-3xl font-bold text-indigo-600"><?= number_format($total_records) ?></p>
                <p class="text-sm text-gray-600 mt-2">Total Bookings</p>
            </div>
            <div class="bg-white p-6 rounded-xl shadow text-center">
                <p class="text-3xl font-bold text-emerald-600"><?= number_format($confirmed_count) ?></p>
                <p class="text-sm text-gray-600 mt-2">Confirmed</p>
            </div>
            <div class="bg-white p-6 rounded-xl shadow text-center">
                <p class="text-3xl font-bold text-green-600">₱<?= number_format($total_revenue, 2) ?></p>
                <p class="text-sm text-gray-600 mt-2">Total Revenue</p>
            </div>
            <div class="bg-white p-6 rounded-xl shadow text-center">
                <p class="text-3xl font-bold text-orange-600"><?= number_format($cash_count) ?></p>
                <p class="text-sm text-gray-600 mt-2">Cash Payments</p>
            </div>
        </div>

        <!-- Table -->
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden">
            <?php if (empty($bookings)): ?>
                <div class="p-16 text-center text-gray-600 text-lg">
                    No records found matching your filters.
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Member</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Member ID</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Class</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Schedule</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Amount</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Payment</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Approved By</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Booked At</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($bookings as $b): 
                                $img_src = $b['profile_image'] 
                                    ? "../uploads/profile-photo/" . htmlspecialchars($b['profile_image']) 
                                    : "../assets/default-avatar.png";
                            ?>
                            <tr class="hover:bg-indigo-50/40 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-3">
                                        <img src="<?= $img_src ?>" alt="" class="w-10 h-10 rounded-full object-cover border border-gray-200 shadow-sm">
                                        <div class="font-medium text-gray-900">
                                            <?= htmlspecialchars($b['first_name'] . ' ' . $b['last_name']) ?>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 font-mono text-indigo-600 font-semibold">
                                    <?= htmlspecialchars($b['member_id'] ?? '—') ?>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="font-medium"><?= htmlspecialchars($b['class_name']) ?></div>
                                    <div class="text-sm text-gray-600 mt-1">with <?= htmlspecialchars($b['instructor'] ?: '—') ?></div>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-700">
                                    <?= date('M j, Y', strtotime($b['schedule_date'])) ?><br>
                                    <span class="text-gray-500"><?= date('g:i A', strtotime($b['start_time'])) ?> – <?= date('g:i A', strtotime($b['end_time'])) ?></span>
                                </td>
                                <td class="px-6 py-4 font-bold <?= $b['amount'] <= 0 ? 'text-green-600' : 'text-purple-700' ?>">
                                    <?= $b['amount'] <= 0 ? 'FREE' : '₱' . number_format($b['amount'], 2) ?>
                                </td>
                                <td class="px-6 py-4">
                                    <?= $b['payment_method'] === 'online' ? 'Online (PayMongo)' : 'Cash' ?>
                                    <?php if ($b['payment_method'] === 'online' && $b['paymongo_payment_id']): ?>
                                        <div class="text-xs text-gray-500 mt-1">Ref: <?= htmlspecialchars($b['paymongo_payment_id']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4">
                                    <?php
                                    $status_map = [
                                        'confirmed' => ['bg-green-100 text-green-800 border-green-300', 'Confirmed'],
                                        'pending'   => ['bg-yellow-100 text-yellow-800 border-yellow-300', 'Pending'],
                                        'rejected'  => ['bg-red-100 text-red-800 border-red-300', 'Rejected'],
                                        'cancelled' => ['bg-gray-100 text-gray-800 border-gray-300', 'Cancelled'],
                                    ];
                                    $st = $status_map[$b['status']] ?? ['bg-gray-100 text-gray-800', ucfirst($b['status'])];
                                    ?>
                                    <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full border <?= $st[0] ?>">
                                        <?= $st[1] ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-700">
                                    <?= htmlspecialchars($b['approved_by_display']) ?>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-600 whitespace-nowrap">
                                    <?= date('M j, Y • g:i A', strtotime($b['booked_at'])) ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <div class="px-6 py-5 border-t border-gray-200 flex flex-col sm:flex-row justify-between items-center gap-4">
                    <div class="text-sm text-gray-600">
                        Showing <strong><?= $offset + 1 ?>–<?= min($offset + $per_page, $total_records) ?></strong> of <strong><?= number_format($total_records) ?></strong>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap justify-center">
                        <a href="?<?= http_build_query(array_merge($_GET, ['page' => max(1, $page-1)])) ?>"
                           class="px-4 py-2 border border-gray-300 rounded-lg text-sm <?= $page <= 1 ? 'opacity-50 pointer-events-none' : 'hover:bg-gray-50' ?>">
                            ← Prev
                        </a>

                        <?php
                        $range = 2;
                        $start = max(1, $page - $range);
                        $end   = min($total_pages, $page + $range);

                        if ($start > 1): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => 1])) ?>" class="px-4 py-2 border border-gray-300 rounded-lg text-sm hover:bg-gray-50">1</a>
                            <?php if ($start > 2): ?><span class="px-2 text-gray-500">...</span><?php endif; ?>
                        <?php endif; ?>

                        <?php for ($i = $start; $i <= $end; $i++): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"
                               class="px-4 py-2 border rounded-lg text-sm <?= $i === $page ? 'bg-indigo-600 text-white border-indigo-600' : 'border-gray-300 hover:bg-gray-50' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>

                        <?php if ($end < $total_pages): ?>
                            <?php if ($end < $total_pages - 1): ?><span class="px-2 text-gray-500">...</span><?php endif; ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $total_pages])) ?>" class="px-4 py-2 border border-gray-300 rounded-lg text-sm hover:bg-gray-50"><?= $total_pages ?></a>
                        <?php endif; ?>

                        <a href="?<?= http_build_query(array_merge($_GET, ['page' => min($total_pages, $page+1)])) ?>"
                           class="px-4 py-2 border border-gray-300 rounded-lg text-sm <?= $page >= $total_pages ? 'opacity-50 pointer-events-none' : 'hover:bg-gray-50' ?>">
                            Next →
                        </a>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Total Revenue Footer -->
                <div class="p-6 bg-gray-50 border-t text-right text-lg font-bold text-gray-800">
                    Total Revenue: <span class="text-indigo-700 text-2xl ml-3">₱<?= number_format($total_revenue, 2) ?></span>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php require '../includes/footer.php'; ?>