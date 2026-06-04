<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

$user_id = $_SESSION['user_id'] ?? null;

if (!$user_id) {
    header('Location: ../login.php');
    exit;
}

// ── Fetch Transactions ─────────────────────────────────────────────────────
$stmt = $pdo->prepare("
    -- Membership transactions
    SELECT 
        'membership' AS type,
        m.id AS transaction_id,
        m.created_at AS transaction_date,
        p.display_name AS description,
        m.amount_paid AS amount,
        m.payment_method,
        m.status,
        NULL AS class_name,
        NULL AS schedule_date,
        NULL AS start_time,
        NULL AS end_time
    FROM memberships m
    JOIN membership_plans p ON m.plan_id = p.id
    WHERE m.user_id = ?

    UNION ALL

    -- Class booking transactions
    SELECT 
        'class_booking' AS type,
        cb.id AS transaction_id,
        cb.booked_at AS transaction_date,
        gc.name AS description,
        gc.price AS amount,
        cb.payment_method,
        cb.status,
        gc.name AS class_name,
        gc.schedule_date,
        gc.start_time,
        gc.end_time
    FROM class_bookings cb
    JOIN gym_classes gc ON cb.class_id = gc.id
    WHERE cb.user_id = ?

    ORDER BY transaction_date DESC
");
$stmt->execute([$user_id, $user_id]);
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ── Quick calculations ─────────────────────────────────────────────────────
$total_spent = 0;
$membership_count = 0;
$booking_count = 0;

foreach ($transactions as $tx) {
    if ($tx['status'] === 'active' || $tx['status'] === 'confirmed') {
        $total_spent += (float)$tx['amount'];
    }
    if ($tx['type'] === 'membership') $membership_count++;
    if ($tx['type'] === 'class_booking') $booking_count++;
}
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-7xl mx-auto">

        <!-- Header + Stats -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-6 mb-10">
            <div>
                <h1 class="text-3xl sm:text-4xl font-bold text-gray-900">Transaction History</h1>
                <p class="mt-2 text-gray-600">Your memberships, class bookings & payments in one place</p>
            </div>
            <?php if (!empty($transactions)): ?>
            <div class="bg-white rounded-xl shadow-sm px-6 py-5 text-center min-w-[180px]">
                <p class="text-3xl font-bold text-indigo-600">₱<?= number_format($total_spent, 2) ?></p>
                <p class="text-sm text-gray-600 mt-1">Total Spent</p>
            </div>
            <?php endif; ?>
        </div>

        <!-- Quick Stats Cards (small) -->
        <?php if (!empty($transactions)): ?>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-5 mb-10">
            <div class="bg-white rounded-xl shadow-sm p-5 text-center border border-gray-100">
                <p class="text-2xl font-bold text-purple-600"><?= $membership_count ?></p>
                <p class="text-sm text-gray-600 mt-1">Memberships</p>
            </div>
            <div class="bg-white rounded-xl shadow-sm p-5 text-center border border-gray-100">
                <p class="text-2xl font-bold text-indigo-600"><?= $booking_count ?></p>
                <p class="text-sm text-gray-600 mt-1">Class Bookings</p>
            </div>
            <div class="bg-white rounded-xl shadow-sm p-5 text-center border border-gray-100">
                <p class="text-2xl font-bold text-emerald-600"><?= count($transactions) ?></p>
                <p class="text-sm text-gray-600 mt-1">Total Records</p>
            </div>
        </div>
        <?php endif; ?>

        <?php if (empty($transactions)): ?>
            <div class="bg-white border border-gray-200 rounded-2xl p-12 text-center shadow-sm">
                <svg class="w-20 h-20 text-gray-300 mx-auto mb-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <h3 class="text-xl font-semibold text-gray-700 mb-2">No transactions yet</h3>
                <p class="text-gray-500 mb-8 max-w-md mx-auto">
                    Start exploring memberships or book your first class to see your activity here.
                </p>
                <div class="flex flex-col sm:flex-row gap-4 justify-center">
                    <a href="buy_membership.php" class="inline-flex items-center px-6 py-3 bg-indigo-600 hover:bg-indigo-700 text-white font-medium rounded-xl shadow transition">
                        Get a Membership
                    </a>
                    <a href="book-class.php" class="inline-flex items-center px-6 py-3 bg-purple-600 hover:bg-purple-700 text-white font-medium rounded-xl shadow transition">
                        Book a Class
                    </a>
                </div>
            </div>
        <?php else: ?>
            <!-- Transactions Table -->
            <div class="bg-white rounded-2xl shadow overflow-hidden border border-gray-100">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px]">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Date</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Type</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Description</th>
                                <th class="px-6 py-4 text-right text-xs font-semibold text-gray-500 uppercase tracking-wider">Amount</th>
                                <th class="px-6 py-4 text-center text-xs font-semibold text-gray-500 uppercase tracking-wider">Payment</th>
                                <th class="px-6 py-4 text-center text-xs font-semibold text-gray-500 uppercase tracking-wider">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <?php foreach ($transactions as $tx): 
                                $is_free = $tx['amount'] == 0;
                                $status = strtolower($tx['status'] ?? 'unknown');
                                $status_map = [
                                    'active'     => ['bg-emerald-100 text-emerald-800', 'Active'],
                                    'confirmed'  => ['bg-green-100 text-green-800', 'Confirmed'],
                                    'pending'    => ['bg-amber-100 text-amber-800', 'Pending'],
                                    'rejected'   => ['bg-red-100 text-red-800', 'Rejected'],
                                    'cancelled'  => ['bg-gray-100 text-gray-700', 'Cancelled'],
                                    'expired'    => ['bg-orange-100 text-orange-800', 'Expired'],
                                    'unknown'    => ['bg-gray-100 text-gray-600', 'Unknown']
                                ];
                                $status_class = $status_map[$status][0] ?? 'bg-gray-100 text-gray-700';
                                $status_text  = $status_map[$status][1] ?? ucfirst($status);

                                $payment_method = $tx['payment_method'] ?? 'N/A';
                                $method_class = str_contains($payment_method, 'paymongo') || str_contains($payment_method, 'online')
                                    ? 'bg-blue-100 text-blue-800'
                                    : (str_contains($payment_method, 'cash') 
                                        ? 'bg-amber-100 text-amber-800' 
                                        : 'bg-gray-100 text-gray-700');
                            ?>
                            <tr class="hover:bg-gray-50/70 transition-colors">
                                <td class="px-6 py-4 text-sm text-gray-600 whitespace-nowrap">
                                    <?= date('M j, Y • g:i A', strtotime($tx['transaction_date'])) ?>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full
                                        <?= $tx['type'] === 'membership' ? 'bg-purple-100 text-purple-800' : 'bg-indigo-100 text-indigo-800' ?>">
                                        <?= $tx['type'] === 'membership' ? 'Membership' : 'Class' ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="font-medium text-gray-900">
                                        <?= htmlspecialchars($tx['description']) ?>
                                    </div>
                                    <?php if ($tx['type'] === 'class_booking' && $tx['schedule_date']): ?>
                                        <div class="text-sm text-gray-500 mt-1">
                                            <?= date('M j, Y', strtotime($tx['schedule_date'])) ?> • 
                                            <?= date('g:i A', strtotime($tx['start_time'])) ?> – 
                                            <?= date('g:i A', strtotime($tx['end_time'])) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 text-right font-medium">
                                    <?php if ($is_free): ?>
                                        <span class="text-emerald-600 font-semibold">FREE</span>
                                    <?php else: ?>
                                        ₱<?= number_format($tx['amount'], 2) ?>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full <?= $method_class ?>">
                                        <?= ucfirst(str_replace('_', ' ', $payment_method)) ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex px-4 py-1 text-xs font-semibold rounded-full <?= $status_class ?>">
                                        <?= $status_text ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Table Footer Summary -->
                <div class="bg-gray-50 px-6 py-4 border-t text-sm text-gray-600 flex flex-col sm:flex-row justify-between items-center gap-4">
                    <div>
                        Showing <strong><?= count($transactions) ?></strong> transactions
                    </div>
                    <div class="font-medium text-indigo-700">
                        Total spent (confirmed/active): ₱<?= number_format($total_spent, 2) ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Call to Action -->
        <div class="mt-12 flex flex-col sm:flex-row gap-5 justify-center">
            <a href="buy_membership.php" 
               class="inline-flex items-center justify-center px-8 py-4 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-xl shadow-lg transition transform hover:scale-[1.02] focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                Buy or Renew Membership
            </a>
            <a href="book-class.php" 
               class="inline-flex items-center justify-center px-8 py-4 bg-purple-600 hover:bg-purple-700 text-white font-semibold rounded-xl shadow-lg transition transform hover:scale-[1.02] focus:outline-none focus:ring-2 focus:ring-purple-500 focus:ring-offset-2">
                Book Your Next Class
            </a>
        </div>

    </div>
</main>

<?php require '../includes/footer.php'; ?>