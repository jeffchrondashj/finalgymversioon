<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';
//polish and updated 1/27
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'staff') {
    header('Location: ../login.php');
    exit;
}

$user_role = $_SESSION['user_role'];

// ── Basic Stats ──────────────────────────────────────────
$total_members = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'member'")->fetchColumn();

$active_memberships = $pdo->query("
    SELECT COUNT(*) 
    FROM memberships m
    JOIN membership_plans p ON m.plan_id = p.id
    WHERE m.status = 'active'
      AND (
        p.name != 'day-pass' AND m.expires_at >= CURDATE()
        OR p.name = 'day-pass' AND DATE(m.start_date) = CURDATE()
      )
")->fetchColumn();

$current_in_gym = $pdo->query("
    SELECT COUNT(*) 
    FROM attendance 
    WHERE DATE(check_in) = CURDATE()
      AND (check_out IS NULL OR check_out > NOW())
")->fetchColumn();

$pending_payments  = $pdo->query("SELECT COUNT(*) FROM membership_requests WHERE status = 'pending'")->fetchColumn();
$pending_bookings  = $pdo->query("SELECT COUNT(*) FROM class_bookings WHERE status = 'pending'")->fetchColumn();

$today_revenue = $pdo->query("
    SELECT COALESCE(SUM(amount), 0) 
    FROM membership_requests 
    WHERE status IN ('approved', 'completed') 
      AND DATE(approved_at) = CURDATE()
")->fetchColumn();

// ── This Month Revenue ───────────────────────────────────
$this_month_revenue = $pdo->query("
    SELECT COALESCE(SUM(amount), 0)
    FROM membership_requests
    WHERE status IN ('approved', 'completed')
      AND approved_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
      AND approved_at < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)
")->fetchColumn();

// ── 6-Month Active Memberships ──────────────────────────
$monthly_active = $pdo->query("
    WITH RECURSIVE months AS (
        SELECT DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01') AS month_start
        UNION ALL
        SELECT DATE_ADD(month_start, INTERVAL 1 MONTH)
        FROM months
        WHERE month_start < DATE_FORMAT(CURDATE(), '%Y-%m-01')
    )
    SELECT 
        DATE_FORMAT(m.month_start, '%b %Y') AS label,
        COUNT(ms.id) AS count
    FROM months m
    LEFT JOIN memberships ms
        ON ms.start_date <= LAST_DAY(m.month_start)
        AND (ms.expires_at IS NULL OR ms.expires_at >= m.month_start)
        AND ms.status != 'cancelled'
        AND (ms.cancelled_at IS NULL OR ms.cancelled_at > m.month_start)
    GROUP BY m.month_start
    ORDER BY m.month_start
")->fetchAll(PDO::FETCH_ASSOC);

// ── 6-Month Revenue Trend (by approval/payment month) ───
$monthly_revenue = $pdo->query("
    WITH RECURSIVE months AS (
        SELECT DATE_SUB(CURDATE(), INTERVAL 5 MONTH) AS month_start
        UNION ALL
        SELECT DATE_ADD(month_start, INTERVAL 1 MONTH)
        FROM months 
        WHERE month_start <= CURDATE()
    )
    SELECT 
        DATE_FORMAT(m.month_start, '%b %Y') AS label,
        COALESCE((
            SELECT SUM(mr.amount)
            FROM membership_requests mr
            WHERE mr.status IN ('approved', 'completed')
              AND mr.approved_at >= m.month_start
              AND mr.approved_at < DATE_ADD(m.month_start, INTERVAL 1 MONTH)
        ), 0) AS revenue
    FROM months m
    ORDER BY m.month_start
")->fetchAll(PDO::FETCH_ASSOC);

// ── Recent Activity (last 10) ───────────────────────────
$recent = $pdo->query("
    SELECT 'membership' AS type, 
           u.first_name, u.last_name, 
           mp.display_name AS detail, 
           mr.amount, 
           mr.approved_at AS time
    FROM membership_requests mr
    JOIN users u ON mr.user_id = u.id
    JOIN membership_plans mp ON mr.plan_id = mp.id
    WHERE mr.status IN ('approved', 'completed')
    
    UNION ALL
    
    SELECT 'booking' AS type, 
           u.first_name, u.last_name, 
           gc.name AS detail, 
           0 AS amount, 
           cb.booked_at AS time
    FROM class_bookings cb
    JOIN users u ON cb.user_id = u.id
    JOIN gym_classes gc ON cb.class_id = gc.id
    WHERE cb.status = 'confirmed'
    
    ORDER BY time DESC 
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

// ── Today's Check-ins (basic version) ───────────────────
$recent_checkins = $pdo->query("
    SELECT u.first_name, u.last_name, a.check_in
    FROM attendance a
    JOIN users u ON a.member_id = u.id
    WHERE DATE(a.check_in) = CURDATE()
    ORDER BY a.check_in DESC
    LIMIT 12
")->fetchAll(PDO::FETCH_ASSOC);


?>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<main class="pt-16 px-4 sm:px-6 lg:px-8 min-h-screen lg:ml-72 bg-gray-50">
    <div class="max-w-7xl mx-auto pb-10">

        <header class="mb-8">
            <h1 class="text-2xl sm:text-3xl lg:text-4xl font-bold text-gray-900">Admin Dashboard</h1>
            <p class="mt-1.5 text-gray-600 text-sm sm:text-base">
                <?= date('l, F j, Y') ?> • Gym Overview
            </p>
        </header>

        <?php if (!empty($announcements)): ?>
        <div class="mb-12">
            <h2 class="text-xl sm:text-2xl font-bold text-gray-800 mb-6 flex items-center gap-2">
                📢 Latest Announcements
            </h2>
            <div class="space-y-6">
                <?php foreach ($announcements as $ann): ?>
                <div class="bg-gradient-to-r from-indigo-50 to-purple-50 border-l-4 border-indigo-500 rounded-r-2xl p-5 sm:p-6 shadow hover:shadow-lg transition">
                    <div class="flex justify-between items-start gap-4 mb-2">
                        <h3 class="text-lg sm:text-xl font-bold text-gray-800">
                            <?= htmlspecialchars($ann['title']) ?>
                        </h3>
                        <span class="text-xs text-gray-500 bg-white px-3 py-1 rounded-full whitespace-nowrap">
                            <?= date('M j, Y', strtotime($ann['created_at'])) ?>
                        </span>
                    </div>
                    <p class="text-gray-700 leading-relaxed text-sm sm:text-base">
                        <?= nl2br(htmlspecialchars($ann['message'])) ?>
                    </p>
                    <p class="text-xs sm:text-sm text-gray-500 mt-4">
                        Posted by <strong><?= htmlspecialchars($ann['first_name'] . ' ' . $ann['last_name']) ?></strong>
                    </p>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="text-center mt-8">
                <a href="announcements.php" class="text-indigo-600 font-semibold hover:underline">
                    View all announcements →
                </a>
            </div>
        </div>
        <?php endif; ?>

        <!-- Stats Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4 sm:gap-6 mb-10">
            <div class="bg-gradient-to-br from-blue-600 to-indigo-700 text-white rounded-xl shadow p-5 sm:p-6">
                <p class="text-blue-100 text-xs uppercase font-medium">Total Members</p>
                <p class="text-3xl sm:text-4xl font-bold mt-1"><?= number_format($total_members) ?></p>
            </div>

            <div class="bg-gradient-to-br from-green-600 to-emerald-700 text-white rounded-xl shadow p-5 sm:p-6">
                <p class="text-green-100 text-xs uppercase font-medium">Active Memberships</p>
                <p class="text-3xl sm:text-4xl font-bold mt-1"><?= number_format($active_memberships) ?></p>
            </div>

            <div class="bg-gradient-to-br from-cyan-600 to-teal-700 text-white rounded-xl shadow p-5 sm:p-6">
                <p class="text-cyan-100 text-xs uppercase font-medium">Currently in Gym</p>
                <p class="text-3xl sm:text-4xl font-bold mt-1"><?= number_format($current_in_gym) ?></p>
            </div>

            <div class="bg-gradient-to-br from-purple-600 to-pink-700 text-white rounded-xl shadow p-5 sm:p-6">
                <p class="text-purple-100 text-xs uppercase font-medium">Pending Actions</p>
                <p class="text-3xl sm:text-4xl font-bold mt-1"><?= $pending_payments + $pending_bookings ?></p>
                <?php if ($pending_payments || $pending_bookings): ?>
                <p class="text-xs mt-1 opacity-90">
                    <?= $pending_payments ?> payments • <?= $pending_bookings ?> bookings
                </p>
                <?php endif; ?>
            </div>

            <div class="bg-gradient-to-br from-amber-600 to-orange-700 text-white rounded-xl shadow p-5 sm:p-6">
                <p class="text-amber-100 text-xs uppercase font-medium">Today's Revenue</p>
                <p class="text-3xl sm:text-4xl font-bold mt-1">₱<?= number_format($today_revenue, 2) ?></p>
            </div>

            <div class="bg-gradient-to-br from-indigo-600 to-violet-800 text-white rounded-xl shadow p-5 sm:p-7">
                <p class="text-indigo-100 text-xs uppercase font-medium">This Month Revenue</p>
                <p class="text-3xl sm:text-4xl font-bold mt-1">₱<?= number_format($this_month_revenue, 2) ?></p>
                <p class="text-xs mt-1 opacity-90"><?= date('M Y') ?></p>
            </div>
        </div>

        <!-- Charts -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-10">
            <div class="bg-white rounded-xl shadow p-5 sm:p-6">
                <h2 class="text-lg sm:text-xl font-bold text-gray-800 mb-4">Active Members – Last 6 Months</h2>
                <div class="h-64 sm:h-72">
                    <canvas id="membersChart"></canvas>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow p-5 sm:p-6">
                <h2 class="text-lg sm:text-xl font-bold text-gray-800 mb-4">Revenue by Payment Month – Last 6 Months</h2>
                <div class="h-64 sm:h-72">
                    <canvas id="revenueChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Recent Activity + Today's Check-ins -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

            <!-- Recent Activity -->
            <div class="bg-white rounded-xl shadow p-5 sm:p-6">
                <h2 class="text-lg sm:text-xl font-bold text-gray-800 mb-4">Recent Activity</h2>

                <?php if (empty($recent)): ?>
                <div class="text-center py-12 text-gray-500">
                    <svg class="w-12 h-12 mx-auto mb-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <p class="font-medium">No recent activity yet</p>
                    <p class="text-sm mt-1">Approved payments & confirmed bookings appear here</p>
                </div>
                <?php else: ?>
                <div class="space-y-3 max-h-[420px] overflow-y-auto">
                    <?php foreach ($recent as $item): ?>
                    <div class="flex items-start gap-3 py-3 border-b last:border-0 hover:bg-gray-50 transition-colors">
                        <div class="w-9 h-9 rounded-full shrink-0 <?= $item['type'] === 'membership' ? 'bg-green-100 text-green-700' : 'bg-purple-100 text-purple-700' ?> flex items-center justify-center">
                            <?php if ($item['type'] === 'membership'): ?>
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path d="M4 4a2 2 0 00-2 2v1h16V6a2 2 0 00-2-2H4zM4 9v7a2 2 0 002 2h12a2 2 0 002-2V9H4z"/></svg>
                            <?php else: ?>
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path d="M6 2a1 1 0 00-1 1v1H4a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-1V3a1 1 0 10-2 0v1H7V3a1 1 0 00-2 0z"/></svg>
                            <?php endif; ?>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="font-medium text-gray-900 text-sm truncate">
                                <?= htmlspecialchars($item['first_name'] . ' ' . $item['last_name']) ?>
                            </p>
                            <p class="text-xs text-gray-600 mt-0.5">
                                <?= $item['type'] === 'membership'
                                    ? 'Purchased <strong>' . htmlspecialchars($item['detail']) . '</strong>'
                                    : 'Booked <strong>' . htmlspecialchars($item['detail']) . '</strong>' ?>
                            </p>
                        </div>
                        <div class="text-xs text-gray-500 whitespace-nowrap">
                            <?= date('g:i A', strtotime($item['time'])) ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Today's Check-ins -->
            <div class="bg-white rounded-xl shadow p-5 sm:p-6">
                <h2 class="text-lg sm:text-xl font-bold text-gray-800 mb-4">Today's Check-ins</h2>

                <?php if (empty($recent_checkins)): ?>
                <div class="text-center py-12 text-gray-500">
                    <svg class="w-12 h-12 mx-auto mb-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <p class="font-medium">No check-ins today yet</p>
                </div>
                <?php else: ?>
                <div class="space-y-3 max-h-[420px] overflow-y-auto">
                    <?php foreach ($recent_checkins as $check): ?>
                    <div class="flex items-center justify-between py-3 border-b last:border-0 hover:bg-gray-50 transition-colors">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 bg-cyan-100 text-cyan-700 rounded-full flex items-center justify-center">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM7 9a3 3 0 116 0 3 3 0 01-6 0z" clip-rule="evenodd"/></svg>
                            </div>
                            <p class="font-medium text-gray-900 text-sm">
                                <?= htmlspecialchars($check['first_name'] . ' ' . $check['last_name']) ?>
                            </p>
                        </div>
                        <span class="text-xs text-gray-500">
                            <?= date('g:i A', strtotime($check['check_in'])) ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

        </div>

    </div>
</main>

<script>
// Chart shared options
const baseOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: false } },
    scales: {
        y: { beginAtZero: true, grid: { color: '#e5e7eb' } },
        x:  { grid: { display: false } }
    }
};

// Active Members Chart
new Chart(document.getElementById('membersChart'), {
    type: 'line',
    data: {
        labels: [<?= implode(',', array_map(fn($m) => "'{$m['label']}'", $monthly_active)) ?>],
        datasets: [{
            label: 'Active Members',
            data: [<?= implode(',', array_column($monthly_active, 'count')) ?>],
            borderColor: '#4f46e5',
            backgroundColor: 'rgba(79, 70, 229, 0.15)',
            tension: 0.3,
            fill: true
        }]
    },
    options: baseOptions
});

// Revenue Chart
new Chart(document.getElementById('revenueChart'), {
    type: 'bar',
    data: {
        labels: [<?= implode(',', array_map(fn($m) => "'{$m['label']}'", $monthly_revenue)) ?>],
        datasets: [{
            label: 'Revenue (₱)',
            data: [<?= implode(',', array_column($monthly_revenue, 'revenue')) ?>],
            backgroundColor: 'rgba(245, 158, 11, 0.6)',
            borderColor: '#f59e0b',
            borderWidth: 1,
            borderRadius: 6
        }]
    },
    options: {
        ...baseOptions,
        scales: {
            ...baseOptions.scales,
            y: {
                ...baseOptions.scales.y,
                ticks: { callback: v => '₱' + Number(v).toLocaleString() }
            }
        }
    }
});
</script>

<?php require '../includes/footer.php'; ?>