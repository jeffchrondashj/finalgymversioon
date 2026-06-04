<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

// ── Security ─────────────────────────────────────
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

/* =====================================================
   ANNOUNCEMENTS
===================================================== */
$stmt = $pdo->query("
    SELECT a.*, u.first_name, u.last_name
    FROM announcements a
    JOIN users u ON a.created_by = u.id
    ORDER BY a.created_at DESC
    LIMIT 3
");
$announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   DASHBOARD STATISTICS
===================================================== */

$total_members = $pdo->query("
    SELECT COUNT(*) FROM users WHERE role = 'member'
")->fetchColumn();

$active_memberships = $pdo->query("
    SELECT COUNT(*)
    FROM memberships
    WHERE status = 'active'
      AND (expires_at IS NULL OR expires_at >= CURDATE())
")->fetchColumn();

$current_in_gym = $pdo->query("
    SELECT COUNT(*)
    FROM attendance
    WHERE DATE(check_in) = CURDATE()
      AND (check_out IS NULL OR check_out > NOW())
")->fetchColumn();

$pending_payments = $pdo->query("
    SELECT COUNT(*) FROM membership_requests WHERE status = 'pending'
")->fetchColumn();

$pending_bookings = $pdo->query("
    SELECT COUNT(*) FROM class_bookings WHERE status = 'pending'
")->fetchColumn();

$pending_actions = $pending_payments + $pending_bookings;

$today_revenue = $pdo->query("
    SELECT COALESCE(SUM(amount),0)
    FROM membership_requests
    WHERE status IN ('approved','completed')
      AND DATE(approved_at) = CURDATE()
")->fetchColumn();

$this_month_revenue = $pdo->query("
    SELECT COALESCE(SUM(amount),0)
    FROM membership_requests
    WHERE status IN ('approved','completed')
      AND approved_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
      AND approved_at < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)
")->fetchColumn();

/* =====================================================
   PASS TYPE STATISTICS
===================================================== */

// Day Pass started today
$day_pass_today = $pdo->query("
    SELECT COUNT(*)
    FROM memberships m
    JOIN membership_plans p ON m.plan_id = p.id
    WHERE p.name = 'day-pass'
      AND m.status = 'active'
      AND DATE(m.start_date) = CURDATE()
")->fetchColumn();

// Weekly Pass currently active
$weekly_pass_active = $pdo->query("
    SELECT COUNT(*)
    FROM memberships m
    JOIN membership_plans p ON m.plan_id = p.id
    WHERE p.name = 'weekly-pass'
      AND m.status = 'active'
      AND (m.expires_at IS NULL OR m.expires_at >= CURDATE())
")->fetchColumn();

// Monthly Pass currently active
$monthly_pass_active = $pdo->query("
    SELECT COUNT(*)
    FROM memberships m
    JOIN membership_plans p ON m.plan_id = p.id
    WHERE p.name = 'monthly-pass'
      AND m.status = 'active'
      AND (m.expires_at IS NULL OR m.expires_at >= CURDATE())
")->fetchColumn();

/* =====================================================
   LAST 6 MONTHS – ACTIVE MEMBERS
===================================================== */

$monthly_active_chart = $pdo->query("
    WITH RECURSIVE months AS (
        SELECT DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH) AS month_start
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
        AND ms.status = 'active'
    GROUP BY m.month_start
    ORDER BY m.month_start
")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   LAST 6 MONTHS – REVENUE
===================================================== */

$monthly_revenue_chart = $pdo->query("
    WITH RECURSIVE months AS (
        SELECT DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH) AS month_start
        UNION ALL
        SELECT DATE_ADD(month_start, INTERVAL 1 MONTH)
        FROM months
        WHERE month_start < DATE_FORMAT(CURDATE(), '%Y-%m-01')
    )
    SELECT
        DATE_FORMAT(m.month_start, '%b %Y') AS label,
        COALESCE(SUM(mr.amount),0) AS revenue
    FROM months m
    LEFT JOIN membership_requests mr
        ON mr.status IN ('approved','completed')
        AND mr.approved_at >= m.month_start
        AND mr.approved_at < DATE_ADD(m.month_start, INTERVAL 1 MONTH)
    GROUP BY m.month_start
    ORDER BY m.month_start
")->fetchAll(PDO::FETCH_ASSOC);



?>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<main class="pt-16 px-4 sm:px-6 lg:px-8 min-h-screen lg:ml-72 bg-gray-50">
<div class="container mx-auto pb-10 max-w-7xl">

<header class="mb-8">
    <h1 class="text-3xl font-bold text-gray-900">Admin Dashboard</h1>
    <p class="text-gray-600"><?= date('l, F j, Y') ?> • Gym Overview</p>
</header>

<!-- =======================
     STAT CARDS
======================= -->
<section class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-6 mb-10">


<div class="bg-white rounded-xl shadow p-6 border-t-4 border-blue-600">
    <p class="text-xs font-semibold uppercase text-blue-700">Total Members</p>
    <p class="text-4xl font-bold mt-2"><?= number_format($total_members) ?></p>
</div>

<div class="bg-white rounded-xl shadow p-6 border-t-4 border-emerald-600">
    <p class="text-xs font-semibold uppercase text-emerald-700">Active Memberships</p>
    <p class="text-4xl font-bold mt-2"><?= number_format($active_memberships) ?></p>
</div>

<div class="bg-white rounded-xl shadow p-6 border-t-4 border-cyan-600">
    <p class="text-xs font-semibold uppercase text-cyan-700">In Gym Now</p>
    <p class="text-4xl font-bold mt-2"><?= number_format($current_in_gym) ?></p>
</div>

<div class="bg-white rounded-xl shadow p-6 border-t-4 border-amber-600">
    <p class="text-xs font-semibold uppercase text-amber-700">Pending Actions</p>
    <p class="text-4xl font-bold mt-2"><?= number_format($pending_actions) ?></p>
</div>

<div class="bg-white rounded-xl shadow p-6 border-t-4 border-violet-600">
    <p class="text-xs font-semibold uppercase text-violet-700">Today's Revenue</p>
    <p class="text-4xl font-bold mt-2">₱<?= number_format($today_revenue,2) ?></p>
</div>

<div class="bg-white rounded-xl shadow p-6 border-t-4 border-pink-600">
    <p class="text-xs font-semibold uppercase text-pink-700">This Month</p>
    <p class="text-4xl font-bold mt-2">₱<?= number_format($this_month_revenue,2) ?></p>
</div>

<div class="bg-white rounded-xl shadow p-6 border-t-4 border-red-600">
    <p class="text-xs font-semibold uppercase text-red-700">Day Pass (Today)</p>
    <p class="text-4xl font-bold mt-2"><?= number_format($day_pass_today) ?></p>
</div>

<div class="bg-white rounded-xl shadow p-6 border-t-4 border-orange-600">
    <p class="text-xs font-semibold uppercase text-orange-700">Weekly Pass Active</p>
    <p class="text-4xl font-bold mt-2"><?= number_format($weekly_pass_active) ?></p>
</div>

<div class="bg-white rounded-xl shadow p-6 border-t-4 border-indigo-600">
    <p class="text-xs font-semibold uppercase text-indigo-700">Monthly Pass Active</p>
    <p class="text-4xl font-bold mt-2"><?= number_format($monthly_pass_active) ?></p>
</div>

</section>

<!-- =======================
     CHARTS
======================= -->
<section class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-10">

<div class="bg-white rounded-xl shadow p-6">
    <h2 class="text-xl font-bold mb-4">Active Members – Last 6 Months</h2>
    <div class="h-72">
        <canvas id="membersChart"></canvas>
    </div>
</div>

<div class="bg-white rounded-xl shadow p-6">
    <h2 class="text-xl font-bold mb-4">Revenue – Last 6 Months</h2>
    <div class="h-72">
        <canvas id="revenueChart"></canvas>
    </div>
</div>

</section>

</div>
</main>

<script>
const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: false } },
    scales: { y: { beginAtZero: true }, x: { grid: { display: false } } }
};

new Chart(document.getElementById('membersChart'), {
    type: 'line',
    data: {
        labels: <?= json_encode(array_column($monthly_active_chart,'label')) ?>,
        datasets: [{
            data: <?= json_encode(array_column($monthly_active_chart,'count')) ?>,
            borderColor: '#4f46e5',
            backgroundColor: 'rgba(79,70,229,0.15)',
            fill: true,
            tension: 0.4
        }]
    },
    options: chartOptions
});

new Chart(document.getElementById('revenueChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_column($monthly_revenue_chart,'label')) ?>,
        datasets: [{
            data: <?= json_encode(array_column($monthly_revenue_chart,'revenue')) ?>,
            backgroundColor: 'rgba(245,158,11,0.6)',
            borderRadius: 6
        }]
    },
    options: chartOptions
});
</script>

<?php require '../includes/footer.php'; ?>
