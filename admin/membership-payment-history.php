<?php
ob_start();
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

if (!in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

// ── Filters ────────────────────────────────────────────────────────────────
$search              = trim($_GET['search'] ?? '');
$status_filter       = $_GET['status'] ?? 'all';
$payment_method_filter = $_GET['payment_method'] ?? 'all';
$date_from           = $_GET['date_from'] ?? date('Y-m-01');
$date_to             = $_GET['date_to'] ?? date('Y-m-d');

$where   = "1=1";
$params  = [];

if ($status_filter !== 'all') {
    $where .= " AND mr.status = ?";
    $params[] = $status_filter;
}
if ($payment_method_filter !== 'all') {
    $where .= " AND mr.payment_method = ?";
    $params[] = $payment_method_filter;
}
if ($search !== '') {
    $where .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.member_id LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like]);
}
if ($date_from !== '') {
    $where .= " AND DATE(mr.requested_at) >= ?";
    $params[] = $date_from;
}
if ($date_to !== '') {
    $where .= " AND DATE(mr.requested_at) <= ?";
    $params[] = $date_to;
}

// ── Fetch Transactions ─────────────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT
        mr.id,
        mr.requested_at,
        mr.amount,
        mr.payment_method,
        mr.status,
        mr.approved_at,
        u.first_name,
        u.last_name,
        u.email,
        u.membership_category,
        u.member_id,
        p.display_name AS plan_name,
        COALESCE(CONCAT(a.first_name, ' ', a.last_name), 'Auto (PayMongo)') AS approved_by
    FROM membership_requests mr
    JOIN users u ON mr.user_id = u.id
    JOIN membership_plans p ON mr.plan_id = p.id
    LEFT JOIN users a ON mr.approved_by = a.id
    WHERE $where
    ORDER BY mr.requested_at DESC
");
$stmt->execute($params);
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ── Calculate Stats (only APPROVED) ───────────────────────────────────────
$approved_total          = 0;
$approved_online         = 0;
$approved_cash           = 0;
$approved_revenue_total  = 0.0;
$approved_revenue_online = 0.0;
$approved_revenue_cash   = 0.0;

foreach ($transactions as $tx) {
    if ($tx['status'] === 'approved') {
        $approved_total++;
        $approved_revenue_total += (float)$tx['amount'];

        if ($tx['payment_method'] === 'paymongo') {
            $approved_online++;
            $approved_revenue_online += (float)$tx['amount'];
        } elseif ($tx['payment_method'] === 'cash') {
            $approved_cash++;
            $approved_revenue_cash += (float)$tx['amount'];
        }
    }
}

$total_records = count($transactions);
$total_revenue_all = array_sum(array_column($transactions, 'amount')); // still useful for overall view
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-7xl mx-auto">

        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center mb-10 gap-6">
            <div>
                <h1 class="text-4xl font-bold text-gray-800">Membership Payment History</h1>
                <p class="text-gray-600 mt-2">Track all membership purchases and payments</p>
            </div>
            <div class="bg-white px-6 py-4 rounded-xl shadow-lg text-center">
                <span class="text-3xl font-bold text-indigo-600"><?= $total_records ?></span>
                <p class="text-gray-600">Total Records</p>
            </div>
        </div>

        <!-- Filters -->
        <div class="bg-white rounded-2xl shadow-xl p-6 mb-8">
            <form method="GET" class="grid grid-cols-1 md:grid-cols-5 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Search</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>"
                           placeholder="Name / Member ID..." class="w-full px-5 py-3 border rounded-xl focus:ring-2 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                    <select name="status" class="w-full px-5 py-3 border rounded-xl focus:ring-2 focus:ring-indigo-500">
                        <option value="all">All</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Payment Method</label>
                    <select name="payment_method" class="w-full px-5 py-3 border rounded-xl focus:ring-2 focus:ring-indigo-500">
                        <option value="all">All</option>
                        <option value="paymongo">Online</option>
                        <option value="cash">Cash</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">From Date</label>
                    <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>"
                           class="w-full px-5 py-3 border rounded-xl focus:ring-2 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">To Date</label>
                    <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>"
                           class="w-full px-5 py-3 border rounded-xl focus:ring-2 focus:ring-indigo-500">
                </div>
            </form>
        </div>

        <!-- Quick Stats - Focused on APPROVED -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-6 mb-10">
            <div class="bg-white p-6 rounded-2xl shadow-lg text-center">
                <p class="text-4xl font-black text-indigo-600"><?= $approved_total ?></p>
                <p class="text-gray-600 mt-2">Approved Transactions</p>
            </div>
            <div class="bg-white p-6 rounded-2xl shadow-lg text-center">
                <p class="text-4xl font-black text-blue-600"><?= $approved_online ?></p>
                <p class="text-gray-600 mt-2">Approved Online</p>
            </div>
            <div class="bg-white p-6 rounded-2xl shadow-lg text-center">
                <p class="text-4xl font-black text-orange-600"><?= $approved_cash ?></p>
                <p class="text-gray-600 mt-2">Approved Cash</p>
            </div>
            <div class="bg-white p-6 rounded-2xl shadow-lg text-center">
                <p class="text-4xl font-black text-green-600">₱<?= number_format($approved_revenue_total, 2) ?></p>
                <p class="text-gray-600 mt-2">Approved Revenue</p>
            </div>
            <div class="bg-white p-6 rounded-2xl shadow-lg text-center">
                <p class="text-4xl font-black text-purple-600"><?= $total_records ?></p>
                <p class="text-gray-600 mt-2">Total Records (all statuses)</p>
            </div>
        </div>

        <!-- Transactions Table -->
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden">
            <?php if (empty($transactions)): ?>
                <div class="p-12 text-center text-gray-500 text-xl">
                    No membership payments found matching your filters.
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-max">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Member</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Member ID</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Plan</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Method</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Approved By</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($transactions as $tx): ?>
                                <tr class="hover:bg-gray-50 transition">
                                    <td class="px-6 py-5 text-sm text-gray-600">
                                        <?= date('M j, Y g:i A', strtotime($tx['requested_at'])) ?>
                                    </td>
                                    <td class="px-6 py-5 whitespace-nowrap">
                                        <div class="flex items-center gap-3">
                                            <div class="w-10 h-10 bg-gradient-to-br from-indigo-500 to-purple-600 rounded-full flex items-center justify-center text-white font-bold">
                                                <?= strtoupper(substr($tx['first_name'] ?? '', 0, 1) . substr($tx['last_name'] ?? '', 0, 1)) ?>
                                            </div>
                                            <div>
                                                <div class="font-medium text-gray-900">
                                                    <?= htmlspecialchars($tx['first_name'] . ' ' . $tx['last_name']) ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-5 font-mono text-sm font-bold text-indigo-600">
                                        <?= htmlspecialchars($tx['member_id'] ?? 'N/A') ?>
                                    </td>
                                    <td class="px-6 py-5">
                                        <?= htmlspecialchars($tx['plan_name']) ?>
                                    </td>
                                    <td class="px-6 py-5 font-bold <?= $tx['amount'] == 0 ? 'text-green-600' : 'text-purple-600' ?>">
                                        ₱<?= number_format($tx['amount'], 2) ?>
                                    </td>
                                    <td class="px-6 py-5 capitalize">
                                        <span class="px-3 py-1 text-xs rounded-full
                                            <?= $tx['payment_method'] === 'paymongo' ? 'bg-blue-100 text-blue-800' : 'bg-yellow-100 text-yellow-800' ?>">
                                            <?= $tx['payment_method'] === 'paymongo' ? 'Online' : 'Cash' ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-5">
                                        <span class="px-3 py-1 text-xs rounded-full
                                            <?= $tx['status'] === 'approved' ? 'bg-green-100 text-green-800' :
                                                ($tx['status'] === 'pending' ? 'bg-yellow-100 text-yellow-800' :
                                                'bg-red-100 text-red-800') ?>">
                                            <?= ucfirst($tx['status']) ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-5 text-sm text-gray-600">
                                        <?= htmlspecialchars($tx['approved_by']) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Footer summary -->
                <div class="p-6 bg-gray-50 border-t flex flex-col sm:flex-row justify-between items-center text-lg">
                    <div class="text-gray-700">
                        Showing <strong><?= $total_records ?></strong> records
                        <?php if ($approved_total > 0): ?>
                            — <strong><?= $approved_total ?></strong> approved (₱<?= number_format($approved_revenue_total, 2) ?>)
                        <?php endif; ?>
                    </div>
                    <div class="font-bold text-green-700 mt-3 sm:mt-0">
                        Total Revenue (all): ₱<?= number_format($total_revenue_all, 2) ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    </div>
</main>

<?php
ob_end_flush();
require '../includes/footer.php';
?>