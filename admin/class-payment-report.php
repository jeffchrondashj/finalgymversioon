<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

$start = $_GET['start'] ?? date('Y-m-01');
$end = $_GET['end'] ?? date('Y-m-t');

$stmt = $pdo->prepare("
    SELECT cb.*, gc.name AS class_name, u.first_name, u.last_name, u.membership_category
    FROM class_bookings cb
    JOIN gym_classes gc ON cb.class_id = gc.id
    JOIN users u ON cb.user_id = u.id
    WHERE cb.amount > 0 AND cb.status = 'confirmed'
      AND DATE(cb.approved_at) BETWEEN ? AND ?
    ORDER BY cb.approved_at DESC
");
$stmt->execute([$start, $end]);
$payments = $stmt->fetchAll();

$total_revenue = array_sum(array_column($payments, 'amount'));
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-7xl mx-auto">
        <h1 class="text-4xl font-bold text-gray-800 mb-6">Class Payment Report</h1>

        <form method="GET" class="bg-white rounded-2xl shadow-lg p-6 mb-10">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <input type="date" name="start" value="<?= $start ?>" required class="px-6 py-4 border rounded-xl">
                <input type="date" name="end" value="<?= $end ?>" required class="px-6 py-4 border rounded-xl">
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-8 py-4 rounded-xl">Generate Report</button>
            </div>
        </form>

        <div class="bg-gradient-to-r from-teal-500 to-cyan-600 text-white rounded-3xl shadow-2xl p-10 mb-10">
            <p class="text-2xl opacity-90">Total Class Revenue</p>
            <p class="text-7xl font-black mt-4">₱<?= number_format($total_revenue, 2) ?></p>
            <p class="mt-4 text-xl">From <?= date('M j', strtotime($start)) ?> to <?= date('M j, Y', strtotime($end)) ?></p>
        </div>

        <div class="bg-white rounded-3xl shadow-2xl overflow-hidden">
            <div class="p-6 border-b flex justify-between items-center">
                <h2 class="text-2xl font-bold">Payment Details</h2>
                <a href="class-payment-report.php?start=<?= $start ?>&end=<?= $end ?>&export=csv" class="bg-green-600 hover:bg-green-700 text-white px-6 py-3 rounded-xl">Export CSV</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-4 text-left">Member</th>
                            <th class="px-6 py-4 text-left">Class</th>
                            <th class="px-6 py-4 text-left">Category</th>
                            <th class="px-6 py-4 text-left">Amount</th>
                            <th class="px-6 py-4 text-left">Date</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($payments as $p): ?>
                            <tr>
                                <td class="px-6 py-4"><?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) ?></td>
                                <td class="px-6 py-4 font-semibold"><?= htmlspecialchars($p['class_name']) ?></td>
                                <td class="px-6 py-4 capitalize"><?= $p['membership_category'] ?></td>
                                <td class="px-6 py-4 font-bold text-green-600">₱<?= number_format($p['amount'], 2) ?></td>
                                <td class="px-6 py-4"><?= date('M j, Y g:i A', strtotime($p['approved_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<?php require '../includes/footer.php'; ?>