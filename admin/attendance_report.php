<?php
require '../includes/header.php';
require '../config/database.php';

if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

date_default_timezone_set('Asia/Manila');

// ── Filters ────────────────────────────────────────────────────────────────
$start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
$end_date   = $_GET['end_date']   ?? date('Y-m-d');
$search     = trim($_GET['search'] ?? '');
$plan_filter = $_GET['plan'] ?? 'all';

$where = "DATE(a.check_in) BETWEEN ? AND ?";
$params = [$start_date, $end_date];

if ($search !== '') {
    $like = "%$search%";
    $where .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.member_id LIKE ?)";
    $params = array_merge($params, [$like, $like, $like]);
}

if ($plan_filter !== 'all') {
    $where .= " AND m.plan_id = ?";
    $params[] = $plan_filter;
}

// ── Fetch membership plans for filter dropdown ─────────────────────────────
$plans_stmt = $pdo->query("SELECT id, display_name FROM membership_plans ORDER BY display_name");
$plans = $plans_stmt->fetchAll(PDO::FETCH_ASSOC);

// ── Fetch attendance records with active profile image ─────────────────────
$stmt = $pdo->prepare("
    SELECT
        a.*,
        u.member_id,
        u.first_name,
        u.last_name,
        u.profile_image AS legacy_profile_image,
        u.membership_category,
        p.display_name AS plan_name,
        pi.filename AS active_profile_filename
    FROM attendance a
    JOIN memberships m ON a.member_id = m.id
    JOIN users u ON m.user_id = u.id
    JOIN membership_plans p ON m.plan_id = p.id
    LEFT JOIN profile_images pi 
        ON u.id = pi.user_id 
        AND pi.is_active = 1
    WHERE $where
    ORDER BY a.check_in DESC
");
$stmt->execute($params);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ── Statistics ─────────────────────────────────────────────────────────────
$total_checkins = count($records);
$unique_members = count(array_unique(array_column($records, 'member_id')));

$today_stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE DATE(check_in) = CURDATE()");
$today_stmt->execute();
$today_count = $today_stmt->fetchColumn();

// Profile image paths
$default_avatar = '../assets/profile_image/default-avatar.png';
$upload_url = '../uploads/profile-photo/';
?>

<main class="pt-20 px-4 sm:px-6 w-full transition-all duration-300">
    <div class="max-w-7xl mx-auto space-y-8">
        <!-- Header -->
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-6">
            <div>
                <h1 class="text-3xl md:text-4xl font-bold text-gray-900">Attendance History</h1>
                <p class="text-gray-600 mt-2">Track member gym check-ins and check-outs</p>
            </div>
            <div class="bg-white px-8 py-6 rounded-2xl shadow text-center min-w-[220px]">
                <p class="text-xl font-semibold text-gray-800">Today: <span class="text-indigo-600"><?= $today_count ?></span></p>
                <p class="text-sm text-gray-600 mt-2">
                    <?= number_format($total_checkins) ?> records • <?= $unique_members ?> unique members
                </p>
            </div>
        </div>

        <!-- Filters + Export -->
        <div class="bg-white rounded-2xl shadow-xl p-6">
            <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Start Date</label>
                    <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>"
                           class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">End Date</label>
                    <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>"
                           class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Membership Plan</label>
                    <select name="plan" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-indigo-500">
                        <option value="all">All Plans</option>
                        <?php foreach ($plans as $plan): ?>
                            <option value="<?= $plan['id'] ?>" <?= $plan_filter == $plan['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($plan['display_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Search (Name / Member ID)</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>"
                           placeholder="e.g. Juan Dela Cruz or MBR-001"
                           class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-indigo-500">
                </div>
                <div class="flex flex-wrap items-end gap-3 lg:col-span-5 lg:justify-end">
                    <button type="submit"
                            class="px-6 py-3 bg-indigo-600 text-white rounded-xl hover:bg-indigo-700 font-medium transition">
                        Apply Filters
                    </button>
                    <a href="attendance_report.php"
                       class="px-6 py-3 bg-gray-200 text-gray-700 rounded-xl hover:bg-gray-300 font-medium transition">
                        Clear
                    </a>
                    <?php if (!empty($records)): ?>
                    <a href="export_attendance_to_csv.php?<?= http_build_query($_GET) ?>"
                       class="px-6 py-3 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-medium transition flex items-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        Export CSV
                    </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Attendance Table -->
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden">
            <?php if (empty($records)): ?>
                <div class="p-16 text-center text-gray-600 text-lg">
                    No attendance records found for the selected period.
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase">Member</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase">Member ID</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase">Plan</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase">Check-In</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase">Check-Out</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase">Duration</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($records as $rec):
                                $check_in = new DateTime($rec['check_in']);
                                $check_out = $rec['check_out'] ? new DateTime($rec['check_out']) : null;
                                $duration = $check_out ? $check_in->diff($check_out)->format('%H:%I:%S') : 'Still in gym';

                                // Determine profile image (priority: active → legacy → default)
                                $profile_image = $default_avatar;
                                if (!empty($rec['active_profile_filename'])) {
                                    $file_path = __DIR__ . '/../uploads/profile-photo/' . $rec['active_profile_filename'];
                                    if (file_exists($file_path)) {
                                        $profile_image = $upload_url . htmlspecialchars($rec['active_profile_filename']);
                                    }
                                } elseif (!empty($rec['legacy_profile_image'])) {
                                    $file_path = __DIR__ . '/../uploads/profile-photo/' . $rec['legacy_profile_image'];
                                    if (file_exists($file_path)) {
                                        $profile_image = $upload_url . htmlspecialchars($rec['legacy_profile_image']);
                                    }
                                }
                            ?>
                                <tr class="hover:bg-indigo-50/30 transition-colors">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center gap-3">
                                            <img src="<?= $profile_image ?>"
                                                 class="w-10 h-10 rounded-full object-cover border border-gray-200"
                                                 alt="Profile">
                                            <div>
                                                <div class="font-medium text-gray-900">
                                                    <?= htmlspecialchars($rec['first_name'] . ' ' . $rec['last_name']) ?>
                                                </div>
                                                <div class="text-sm text-gray-600">
                                                    <?= ucfirst($rec['membership_category'] ?? '—') ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 font-mono text-indigo-600 font-semibold">
                                        <?= htmlspecialchars($rec['member_id'] ?? '—') ?>
                                    </td>
                                    <td class="px-6 py-4 text-gray-700">
                                        <?= htmlspecialchars($rec['plan_name']) ?>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-700">
                                        <?= $check_in->format('M j, Y • g:i A') ?>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-700">
                                        <?= $check_out ? $check_out->format('g:i A') : '<span class="text-green-600 font-medium">In Gym</span>' ?>
                                    </td>
                                    <td class="px-6 py-4 text-sm font-medium">
                                        <?= $duration ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="p-6 bg-gray-50 border-t text-right text-lg font-bold">
                    Total Check-ins: <span class="text-indigo-700 ml-2"><?= number_format($total_checkins) ?></span>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php require '../includes/footer.php'; ?>