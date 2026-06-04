<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

if ($_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

// Quick stats
$today_revenue = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid' AND DATE(approved_at)=CURDATE()")->fetchColumn();
$this_month_revenue = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid' AND MONTH(approved_at)=MONTH(NOW()) AND YEAR(approved_at)=YEAR(NOW())")->fetchColumn();
$total_members = $pdo->query("SELECT COUNT(*) FROM users WHERE role='member'")->fetchColumn();
$active_members = $pdo->query("SELECT COUNT(*) FROM users WHERE role='member' AND plan_expires_at > NOW()")->fetchColumn();
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-7xl mx-auto">
        <h1 class="text-4xl font-bold text-gray-800 mb-4">Reports Dashboard</h1>
        <p class="text-gray-600 mb-12">Select a report to view detailed analytics and revenue</p>

        <!-- Quick Stats -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-8 mb-16">
            <div class="bg-gradient-to-br from-blue-500 to-indigo-600 text-white rounded-2xl shadow-2xl p-8">
                <p class="text-blue-100 text-lg">Today's Revenue</p>
                <p class="text-5xl font-black mt-4">₱<?= number_format($today_revenue, 2) ?></p>
            </div>
            <div class="bg-gradient-to-br from-green-500 to-emerald-600 text-white rounded-2xl shadow-2xl p-8">
                <p class="text-green-100 text-lg">This Month</p>
                <p class="text-5xl font-black mt-4">₱<?= number_format($this_month_revenue, 2) ?></p>
            </div>
            <div class="bg-gradient-to-br from-purple-500 to-pink-600 text-white rounded-2xl shadow-2xl p-8">
                <p class="text-purple-100 text-lg">Total Members</p>
                <p class="text-5xl font-black mt-4"><?= $total_members ?></p>
            </div>
            <div class="bg-gradient-to-br from-orange-500 to-red-600 text-white rounded-2xl shadow-2xl p-8">
                <p class="text-orange-100 text-lg">Active Members</p>
                <p class="text-5xl font-black mt-4"><?= $active_members ?></p>
            </div>
        </div>

        <!-- Report Selection Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-10">
            <a href="class-payment-report.php" class="block bg-white rounded-3xl shadow-2xl p-10 hover:shadow-3xl transition transform hover:-translate-y-2">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-3xl font-bold text-gray-800">Class Payment Report</h3>
                    <svg class="w-16 h-16 text-purple-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                </div>
                <p class="text-gray-600 text-lg">Revenue from paid gym classes (by date, member, category)</p>
            </a>

            <a href="membership-payment-report.php" class="block bg-white rounded-3xl shadow-2xl p-10 hover:shadow-3xl transition transform hover:-translate-y-2">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-3xl font-bold text-gray-800">Membership Payment Report</h3>
                    <svg class="w-16 h-16 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
                <p class="text-gray-600 text-lg">Membership renewals and purchases (Regular vs Student breakdown)</p>
            </a>

            <a href="class-booking-report.php" class="block bg-white rounded-3xl shadow-2xl p-10 hover:shadow-3xl transition transform hover:-translate-y-2">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-3xl font-bold text-gray-800">Class Booking Report</h3>
                    <svg class="w-16 h-16 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                    </svg>
                </div>
                <p class="text-gray-600 text-lg">All class bookings with status, payment method, and member details</p>
            </a>

            <a href="membership-approval-report.php" class="block bg-white rounded-3xl shadow-2xl p-10 hover:shadow-3xl transition transform hover:-translate-y-2">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-3xl font-bold text-gray-800">Membership Approval Report</h3>
                    <svg class="w-16 h-16 text-yellow-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
                <p class="text-gray-600 text-lg">Track pending and approved cash membership payments</p>
            </a>
        </div>
    </div>
</main>

<?php require '../includes/footer.php'; ?>