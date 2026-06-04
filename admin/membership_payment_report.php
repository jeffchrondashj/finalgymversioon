<?php
/**
 * Membership Payment Report - Admin & Staff Only
 * Focus: All transactions (with emphasis on APPROVED for revenue)
 * Shows PayMongo Payment ID for online payments
 * Updated: February 2026
 */
require '../includes/header.php';
require '../config/database.php';

session_start();

// ── Security Check ────────────────────────────────────────────────
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

// ── Pagination & Filters ──────────────────────────────────────────
$perPageOptions = [10, 25, 50, 100];
$perPage = (int)($_GET['per_page'] ?? 25);
$perPage = in_array($perPage, $perPageOptions) ? $perPage : 25;

$page   = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

$filters = [
    'search'         => trim($_GET['search'] ?? ''),
    'status'         => $_GET['status'] ?? 'all',
    'payment_method' => $_GET['payment_method'] ?? 'all',
    'category'       => $_GET['category'] ?? 'all',
    'date_from'      => $_GET['date_from'] ?? date('Y-m-01'),
    'date_to'        => $_GET['date_to'] ?? date('Y-m-d'),
];

// Normalize empty dates
$filters['date_from'] = $filters['date_from'] ?: date('Y-m-01');
$filters['date_to']   = $filters['date_to']   ?: date('Y-m-d');

// ── Build WHERE clause ────────────────────────────────────────────
$where  = "1=1";
$params = [];

if ($filters['status'] !== 'all') {
    $where .= " AND mr.status = ?";
    $params[] = $filters['status'];
}
if ($filters['payment_method'] !== 'all') {
    $where .= " AND mr.payment_method = ?";
    $params[] = $filters['payment_method'];
}
if ($filters['category'] !== 'all') {
    $where .= " AND u.membership_category = ?";
    $params[] = $filters['category'];
}
if ($filters['search'] !== '') {
    $like = "%{$filters['search']}%";
    $where .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.member_id LIKE ? OR p.name LIKE ? OR mr.paymongo_payment_id LIKE ?)";
    $params = array_merge($params, [$like, $like, $like, $like, $like, $like]);
}
if ($filters['date_from']) {
    $where .= " AND DATE(mr.requested_at) >= ?";
    $params[] = $filters['date_from'];
}
if ($filters['date_to']) {
    $where .= " AND DATE(mr.requested_at) <= ?";
    $params[] = $filters['date_to'];
}

// ── Total matching records count ──────────────────────────────────
$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM membership_requests mr
    JOIN users u ON mr.user_id = u.id
    JOIN membership_plans p ON mr.plan_id = p.id
    WHERE $where
");
$countStmt->execute($params);
$totalRecords = (int) $countStmt->fetchColumn();
$totalPages   = max(1, ceil($totalRecords / $perPage));

// ── Fetch paginated data ──────────────────────────────────────────
try {
    $sql = "
        SELECT
            mr.id,
            mr.requested_at,
            mr.amount,
            mr.payment_method,
            mr.status,
            mr.paymongo_session_id,
            mr.paymongo_payment_id,
            u.first_name,
            u.last_name,
            u.email,
            u.member_id,
            u.membership_category,
            p.name AS plan_name,
            COALESCE(CONCAT(a.first_name, ' ', a.last_name), 'Auto (PayMongo)') AS approved_by
        FROM membership_requests mr
        JOIN users u ON mr.user_id = u.id
        JOIN membership_plans p ON mr.plan_id = p.id
        LEFT JOIN users a ON mr.approved_by = a.id
        WHERE $where
        ORDER BY mr.requested_at DESC
        LIMIT ? OFFSET ?
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([...$params, $perPage, $offset]);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $transactions = [];
    $error = "Database error: " . htmlspecialchars($e->getMessage());
}

// ── APPROVED-only calculations ────────────────────────────────────
$approvedTx     = array_filter($transactions, fn($t) => ($t['status'] ?? '') === 'approved');
$approved_count = count($approvedTx);
$total_revenue  = array_sum(array_column($approvedTx, 'amount'));

$onlineTx       = array_filter($approvedTx, fn($t) => ($t['payment_method'] ?? '') === 'paymongo');
$online_count   = count($onlineTx);
$revenue_online = array_sum(array_column($onlineTx, 'amount'));

$revenue_cash   = $total_revenue - $revenue_online;
$cash_count     = $approved_count - $online_count;

$pending_count  = count(array_filter($transactions, fn($t) => ($t['status'] ?? '') === 'pending'));
$rejected_count = count(array_filter($transactions, fn($t) => ($t['status'] ?? '') === 'rejected'));
?>

<main class="min-h-screen bg-gray-50/70 pt-16 pb-20 px-4 sm:px-6 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-10">

        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-6">
            <div>
                <h1 class="text-3xl sm:text-4xl font-bold tracking-tight text-gray-900">Membership Payments Report</h1>
                <p class="mt-2 text-base text-gray-600">
                    <?= date('F d, Y') ?> • <strong><?= number_format($totalRecords) ?></strong> total records
                </p>
            </div>
            <div class="bg-white px-8 py-6 rounded-2xl shadow-xl border border-gray-100 text-center min-w-[240px]">
                <div class="text-6xl font-extrabold text-indigo-600"><?= number_format($totalRecords) ?></div>
                <div class="mt-1 text-sm font-semibold text-gray-600 uppercase tracking-wider">Total Records</div>
            </div>
        </div>

        <!-- Filters -->
        <div class="bg-white rounded-2xl shadow border border-gray-100 overflow-hidden">
            <div class="p-6 lg:p-8">
                <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-5">
                    <div class="lg:col-span-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Search</label>
                        <input type="text" name="search" value="<?= htmlspecialchars($filters['search']) ?>"
                               placeholder="Name, Email, Member ID, Plan, PayMongo ID..."
                               class="block w-full rounded-xl border-gray-300 px-4 py-3 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Status</label>
                        <select name="status" class="block w-full rounded-xl border-gray-300 px-4 py-3 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="all">All Status</option>
                            <option value="pending"   <?= $filters['status'] === 'pending'   ? 'selected' : '' ?>>Pending</option>
                            <option value="approved"  <?= $filters['status'] === 'approved'  ? 'selected' : '' ?>>Approved</option>
                            <option value="rejected"  <?= $filters['status'] === 'rejected'  ? 'selected' : '' ?>>Rejected</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Method</label>
                        <select name="payment_method" class="block w-full rounded-xl border-gray-300 px-4 py-3 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="all">All Methods</option>
                            <option value="cash"      <?= $filters['payment_method'] === 'cash'      ? 'selected' : '' ?>>Cash</option>
                            <option value="paymongo"  <?= $filters['payment_method'] === 'paymongo'  ? 'selected' : '' ?>>Online (PayMongo)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Category</label>
                        <select name="category" class="block w-full rounded-xl border-gray-300 px-4 py-3 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="all">All Categories</option>
                            <option value="regular" <?= $filters['category'] === 'regular' ? 'selected' : '' ?>>Regular</option>
                            <option value="student" <?= $filters['category'] === 'student' ? 'selected' : '' ?>>Student</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">From</label>
                        <input type="date" name="date_from" value="<?= htmlspecialchars($filters['date_from']) ?>"
                               class="block w-full rounded-xl border-gray-300 px-4 py-3 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">To</label>
                        <input type="date" name="date_to" value="<?= htmlspecialchars($filters['date_to']) ?>"
                               class="block w-full rounded-xl border-gray-300 px-4 py-3 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    </div>
                    <div class="lg:col-span-7 flex flex-wrap items-end gap-4 pt-4 lg:justify-end">
                        <button type="submit" class="px-8 py-3 bg-indigo-600 hover:bg-indigo-700 text-white font-medium rounded-xl shadow transition">
                            Apply Filters
                        </button>
                        <a href="membership_payment_report.php" class="px-8 py-3 bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium rounded-xl border transition">
                            Clear
                        </a>
                        <?php if ($totalRecords > 0): ?>
                        <a href="export_payment_to_csv.php?<?= http_build_query($filters) ?>"
                           class="px-8 py-3 bg-emerald-600 hover:bg-emerald-700 text-white font-medium rounded-xl shadow transition">
                            Export CSV
                        </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <?php if (isset($error)): ?>
        <div class="bg-red-50 border-l-4 border-red-500 p-6 rounded-xl text-red-800 shadow">
            <?= $error ?>
        </div>
        <?php endif; ?>

        <!-- KPI Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-5 lg:gap-6">
            <div class="bg-white rounded-2xl shadow border p-6 text-center hover:shadow-lg transition">
                <p class="text-4xl font-bold text-indigo-600"><?= number_format($approved_count) ?></p>
                <p class="mt-2 text-sm font-medium text-gray-600">Approved</p>
            </div>
            <div class="bg-white rounded-2xl shadow border p-6 text-center hover:shadow-lg transition">
                <p class="text-4xl font-bold text-green-600">₱<?= number_format($total_revenue, 2) ?></p>
                <p class="mt-2 text-sm font-medium text-gray-600">Approved Revenue</p>
            </div>
            <div class="bg-white rounded-2xl shadow border p-6 text-center hover:shadow-lg transition">
                <p class="text-4xl font-bold text-blue-600"><?= number_format($online_count) ?></p>
                <p class="mt-2 text-sm font-medium text-gray-600">Online Approved</p>
            </div>
            <div class="bg-white rounded-2xl shadow border p-6 text-center hover:shadow-lg transition">
                <p class="text-4xl font-bold text-amber-600"><?= number_format($cash_count) ?></p>
                <p class="mt-2 text-sm font-medium text-gray-600">Cash Approved</p>
            </div>
            <div class="bg-white rounded-2xl shadow border p-6 text-center hover:shadow-lg transition">
                <p class="text-4xl font-bold text-yellow-600"><?= number_format($pending_count) ?></p>
                <p class="mt-2 text-sm font-medium text-gray-600">Pending</p>
            </div>
            <div class="bg-white rounded-2xl shadow border p-6 text-center hover:shadow-lg transition">
                <p class="text-4xl font-bold text-red-600"><?= number_format($rejected_count) ?></p>
                <p class="mt-2 text-sm font-medium text-gray-600">Rejected</p>
            </div>
        </div>

        <!-- Revenue Breakdown -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
            <div class="bg-gradient-to-br from-indigo-50 to-white rounded-2xl shadow border-l-4 border-indigo-500 p-7 text-center">
                <p class="text-4xl font-bold text-indigo-700">₱<?= number_format($total_revenue, 2) ?></p>
                <p class="mt-2 text-base font-medium text-gray-700">Total Approved Revenue</p>
            </div>
            <div class="bg-gradient-to-br from-blue-50 to-white rounded-2xl shadow border-l-4 border-blue-500 p-7 text-center">
                <p class="text-4xl font-bold text-blue-700">₱<?= number_format($revenue_online, 2) ?></p>
                <p class="mt-2 text-base font-medium text-gray-700">Online (PayMongo)</p>
            </div>
            <div class="bg-gradient-to-br from-amber-50 to-white rounded-2xl shadow border-l-4 border-amber-500 p-7 text-center">
                <p class="text-4xl font-bold text-amber-700">₱<?= number_format($revenue_cash, 2) ?></p>
                <p class="mt-2 text-base font-medium text-gray-700">Cash</p>
            </div>
        </div>

        <!-- Transactions Table -->
        <div class="bg-white rounded-2xl shadow border border-gray-100 overflow-hidden mt-10">
            <?php if (empty($transactions)): ?>
                <div class="py-24 px-8 text-center text-gray-600 text-lg">
                    No matching records found.<br>
                    <span class="text-base mt-3 block text-gray-500">Try adjusting filters or check other pages.</span>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Date</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Member</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Member ID</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Plan</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Amount</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Method</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">PayMongo Payment ID</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Approved By</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <?php foreach ($transactions as $tx): 
                                $method = strtolower($tx['payment_method'] ?? '');
                                $isOnline = $method === 'paymongo';
                            ?>
                            <tr class="hover:bg-indigo-50/30 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                    <?= date('M d, Y • g:i A', strtotime($tx['requested_at'] ?? 'now')) ?>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="font-medium text-gray-900">
                                        <?= htmlspecialchars($tx['first_name'] . ' ' . $tx['last_name'] ?? '—') ?>
                                    </div>
                                    <div class="text-xs text-gray-500 mt-0.5"><?= htmlspecialchars($tx['email'] ?? '—') ?></div>
                                </td>
                                <td class="px-6 py-4 text-sm font-mono font-semibold text-indigo-600">
                                    <?= htmlspecialchars($tx['member_id'] ?? '—') ?>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-700">
                                    <?= htmlspecialchars($tx['plan_name'] ?? '—') ?>
                                </td>
                                <td class="px-6 py-4 text-sm font-bold <?= $tx['amount'] > 0 ? 'text-purple-700' : 'text-emerald-600' ?>">
                                    ₱<?= number_format($tx['amount'] ?? 0, 2) ?>
                                </td>
                                <td class="px-6 py-4">
                                    <?php if ($isOnline): ?>
                                        <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                                            Online (PayMongo)
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full bg-amber-100 text-amber-800">
                                            <?= ucfirst($method ?: '—') ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 text-sm font-mono text-gray-700 <?= $isOnline ? 'font-medium' : '' ?>">
                                    <?= $isOnline && !empty($tx['paymongo_payment_id'])
                                        ? htmlspecialchars($tx['paymongo_payment_id'])
                                        : ($isOnline ? '<span class="text-gray-400">— (session only)</span>' : '—') ?>
                                </td>
                                <td class="px-6 py-4">
                                    <?php
                                    $status = strtolower($tx['status'] ?? 'unknown');
                                    $statusClass = match($status) {
                                        'approved'  => 'bg-green-100 text-green-800',
                                        'pending'   => 'bg-yellow-100 text-yellow-800',
                                        'rejected'  => 'bg-red-100 text-red-800',
                                        default     => 'bg-gray-100 text-gray-700',
                                    };
                                    ?>
                                    <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full <?= $statusClass ?>">
                                        <?= ucfirst($status) ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-700">
                                    <?= htmlspecialchars($tx['approved_by'] ?? '—') ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination & Summary -->
                <div class="px-6 py-5 bg-gray-50 border-t flex flex-col sm:flex-row sm:items-center justify-between gap-4 text-sm text-gray-700">
                    <div>
                        Showing <strong><?= $offset + 1 ?></strong>–<strong><?= min($offset + $perPage, $totalRecords) ?></strong>
                        of <strong><?= number_format($totalRecords) ?></strong>
                    </div>

                    <div class="flex items-center gap-4">
                        <label class="whitespace-nowrap">Rows per page:</label>
                        <select onchange="window.location='?<?= http_build_query(array_merge($filters, ['page' => 1])) ?>&per_page='+this.value"
                                class="rounded-lg border-gray-300 py-1.5 text-sm focus:ring-indigo-500">
                            <?php foreach ($perPageOptions as $opt): ?>
                                <option value="<?= $opt ?>" <?= $perPage === $opt ? 'selected' : '' ?>><?= $opt ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Pagination links (same as before) -->
                    <div class="flex gap-2 flex-wrap justify-center">
                        <?php if ($page > 1): 
                            $prev = http_build_query(array_merge($filters, ['page' => $page - 1, 'per_page' => $perPage]));
                        ?>
                            <a href="?<?= $prev ?>" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Previous</a>
                        <?php endif; ?>

                        <?php
                        $range = 2;
                        $start = max(1, $page - $range);
                        $end   = min($totalPages, $page + $range);

                        if ($start > 1):
                            $q1 = http_build_query(array_merge($filters, ['page' => 1, 'per_page' => $perPage]));
                        ?>
                            <a href="?<?= $q1 ?>" class="px-4 py-2 border rounded-lg hover:bg-gray-50">1</a>
                            <?php if ($start > 2): ?><span class="px-3 py-2">...</span><?php endif; ?>
                        <?php endif; ?>

                        <?php for ($i = $start; $i <= $end; $i++):
                            $q = http_build_query(array_merge($filters, ['page' => $i, 'per_page' => $perPage]));
                            $active = $i === $page ? 'bg-indigo-600 text-white border-indigo-600' : 'border-gray-300 hover:bg-gray-50';
                        ?>
                            <a href="?<?= $q ?>" class="px-4 py-2 border rounded-lg <?= $active ?>"><?= $i ?></a>
                        <?php endfor; ?>

                        <?php if ($end < $totalPages):
                            $qlast = http_build_query(array_merge($filters, ['page' => $totalPages, 'per_page' => $perPage]));
                        ?>
                            <?php if ($end < $totalPages - 1): ?><span class="px-3 py-2">...</span><?php endif; ?>
                            <a href="?<?= $qlast ?>" class="px-4 py-2 border rounded-lg hover:bg-gray-50"><?= $totalPages ?></a>
                        <?php endif; ?>

                        <?php if ($page < $totalPages):
                            $next = http_build_query(array_merge($filters, ['page' => $page + 1, 'per_page' => $perPage]));
                        ?>
                            <a href="?<?= $next ?>" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Next</a>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Summary Footer -->
                <div class="px-6 py-5 bg-gray-50 border-t text-right">
                    <div class="text-lg font-semibold text-gray-800">
                        Approved Revenue (this page):
                        <span class="text-2xl font-bold text-indigo-700 ml-2">₱<?= number_format($total_revenue, 2) ?></span>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php require '../includes/footer.php'; ?>