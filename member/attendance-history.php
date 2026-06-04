<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

$user_id = $_SESSION['user_id'] ?? null;

if (!$user_id) {
    header('Location: ../login.php');
    exit;
}

date_default_timezone_set('Asia/Manila');

// === Pagination Setup ===
$per_page = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $per_page;

// === Filters ===
$filter_month = $_GET['month'] ?? ''; // Format: YYYY-MM
$search_date_from = $_GET['date_from'] ?? '';
$search_date_to = $_GET['date_to'] ?? '';

// Build WHERE clause
$where = "a.member_id IN (SELECT id FROM memberships WHERE user_id = ?)";
$params = [$user_id];

if ($filter_month !== '') {
    $where .= " AND DATE_FORMAT(a.check_in, '%Y-%m') = ?";
    $params[] = $filter_month;
}

if ($search_date_from !== '') {
    $where .= " AND DATE(a.check_in) >= ?";
    $params[] = $search_date_from;
}

if ($search_date_to !== '') {
    $where .= " AND DATE(a.check_in) <= ?";
    $params[] = $search_date_to;
}

// === Count total records for pagination ===
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance a WHERE $where");
$count_stmt->execute($params);
$total_records = $count_stmt->fetchColumn();
$total_pages = ceil($total_records / $per_page);

// === Fetch attendance records ===
$stmt = $pdo->prepare("
    SELECT a.check_in, a.check_out,
           TIMESTAMPDIFF(MINUTE, a.check_in, IFNULL(a.check_out, NOW())) AS duration_minutes
    FROM attendance a
    WHERE $where
    ORDER BY a.check_in DESC
    LIMIT ? OFFSET ?
");
$params[] = $per_page;
$params[] = $offset;
$stmt->execute($params);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Generate month dropdown options (last 12 months + current)
$months = [];
$current = new DateTime();
for ($i = 0; $i < 12; $i++) {
    $month = clone $current;
    $month->modify("-$i months");
    $value = $month->format('Y-m');
    $label = $month->format('F Y');
    $months[$value] = $label;
}
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-6xl mx-auto">
        <h1 class="text-3xl font-bold text-gray-800 mb-2">My Attendance History</h1>
        <p class="text-gray-600 mb-8">View your check-in and check-out records</p>

        <!-- Filters -->
        <div class="bg-white rounded-2xl shadow-xl p-6 mb-10">
            <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-6">
                <!-- Filter by Month -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Month</label>
                    <select name="month" class="w-full px-4 py-3 border rounded-xl focus:ring-2 focus:ring-indigo-500">
                        <option value="">All Time</option>
                        <?php foreach ($months as $value => $label): ?>
                            <option value="<?= $value ?>" <?= $filter_month === $value ? 'selected' : '' ?>>
                                <?= $label ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- From Date -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">From Date</label>
                    <input type="date" name="date_from" value="<?= htmlspecialchars($search_date_from) ?>" 
                           class="w-full px-4 py-3 border rounded-xl focus:ring-2 focus:ring-indigo-500">
                </div>

                <!-- To Date -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">To Date</label>
                    <input type="date" name="date_to" value="<?= htmlspecialchars($search_date_to) ?>" 
                           class="w-full px-4 py-3 border rounded-xl focus:ring-2 focus:ring-indigo-500">
                </div>

                <!-- Submit -->
                <div class="flex items-end">
                    <button type="submit" 
                            class="w-full bg-indigo-600 hover:bg-indigo-700 text-white px-8 py-3 rounded-xl font-medium transition">
                        Filter
                    </button>
                </div>
            </form>
        </div>

        <!-- Attendance Table -->
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden">
            <?php if (empty($records)): ?>
                <div class="p-12 text-center text-gray-500 text-xl">
                    No attendance records found for the selected period.
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase">Check-In</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase">Check-Out</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase">Duration</th>
                                <th class="px-6 py-5 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($records as $record): 
                                $check_in = new DateTime($record['check_in']);
                                $check_out = $record['check_out'] ? new DateTime($record['check_out']) : null;
                                $duration = $check_out ? $check_in->diff($check_out) : null;
                                $status = $check_out ? 'Completed' : 'Still in Gym';
                                $status_class = $check_out ? 'bg-green-100 text-green-800' : 'bg-blue-100 text-blue-800';
                            ?>
                                <tr class="hover:bg-gray-50 transition">
                                    <td class="px-6 py-5 text-sm font-medium">
                                        <?= $check_in->format('M j, Y') ?>
                                    </td>
                                    <td class="px-6 py-5 text-sm">
                                        <?= $check_in->format('g:i A') ?>
                                    </td>
                                    <td class="px-6 py-5 text-sm">
                                        <?= $check_out ? $check_out->format('g:i A') : '<span class="text-blue-600 font-medium">Still in Gym</span>' ?>
                                    </td>
                                    <td class="px-6 py-5 text-sm font-medium">
                                        <?php if ($duration): ?>
                                            <?= $duration->h ?>h <?= $duration->i ?>m
                                        <?php else: ?>
                                            Ongoing
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-5">
                                        <span class="px-3 py-1 text-xs font-semibold rounded-full <?= $status_class ?>">
                                            <?= $status ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="p-6 flex justify-center gap-3">
                        <?php if ($page > 1): ?>
                            <a href="?page=<?= $page - 1 ?>&month=<?= urlencode($filter_month) ?>&date_from=<?= urlencode($search_date_from) ?>&date_to=<?= urlencode($search_date_to) ?>"
                               class="px-5 py-2 bg-gray-200 hover:bg-gray-300 rounded-lg transition">
                                ← Previous
                            </a>
                        <?php endif; ?>

                        <span class="px-5 py-2 bg-indigo-100 text-indigo-800 rounded-lg font-medium">
                            Page <?= $page ?> of <?= $total_pages ?>
                        </span>

                        <?php if ($page < $total_pages): ?>
                            <a href="?page=<?= $page + 1 ?>&month=<?= urlencode($filter_month) ?>&date_from=<?= urlencode($search_date_from) ?>&date_to=<?= urlencode($search_date_to) ?>"
                               class="px-5 py-2 bg-gray-200 hover:bg-gray-300 rounded-lg transition">
                                Next →
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php require '../includes/footer.php'; ?>