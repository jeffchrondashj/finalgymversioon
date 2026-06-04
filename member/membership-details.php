<?php
//done for finalization

require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

// AUTH CHECK
$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) {
    header('Location: ../login.php');
    exit;
}
// FETCH ACTIVE MEMBERSHIP (member_id from users table)
$stmt = $pdo->prepare("
    SELECT 
        m.*,
        u.member_id,
        p.display_name,
        p.description,
        p.duration_days,
        p.color_class,
        p.name AS plan_name
    FROM memberships m
    JOIN users u ON m.user_id = u.id
    JOIN membership_plans p ON m.plan_id = p.id
    WHERE m.user_id = ?
      AND m.status = 'active'
      AND (
            (p.name != 'day-pass' AND m.expires_at >= CURDATE())
            OR
            (p.name = 'day-pass' AND DATE(m.start_date) = CURDATE())
      )
    ORDER BY m.start_date DESC
    LIMIT 1
");
$stmt->execute([$user_id]);
$membership = $stmt->fetch(PDO::FETCH_ASSOC);
// After $membership = $stmt->fetch(PDO::FETCH_ASSOC);

// Prevent undefined variable warnings
$expiry_display = '';     // default empty
$days_left = 'No active membership';
$is_day_pass = false;

if ($membership) {
    $expires = new DateTime($membership['expires_at']);
    $today = new DateTime();
    
    $interval = $today->diff($expires);
    
    $expiry_display = $expires->format('F j, Y') . ' at 11:59 PM';
    
    if ($membership['plan_name'] === 'day-pass' || $interval->days === 0) {
        $is_day_pass = true;
        $days_left = 'Today only (until 11:59 PM)';
    } else {
        $days_left = $interval->days . ' day' . ($interval->days !== 1 ? 's' : '') . ' left';
    }
}

?>

<!-- QRious CDN -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrious/4.0.2/qrious.min.js"
        crossorigin="anonymous"
        referrerpolicy="no-referrer"></script>

<main class="pt-24 px-4 sm:px-6 lg:ml-72 w-full min-h-screen transition-all duration-300 bg-gray-50">
<div class="max-w-4xl mx-auto pb-12">

    <!-- HEADER -->
    <header class="mb-8 text-center sm:text-left">
        <h1 class="text-2xl sm:text-4xl font-extrabold text-gray-900">
            My Membership
        </h1>
        <p class="text-sm sm:text-base text-gray-500 mt-1">
            Your digital access card and membership details
        </p>
    </header>


    <?php if (!$membership): ?>

        <!-- NO MEMBERSHIP -->
        <section class="bg-yellow-50 border-l-4 border-yellow-400 rounded-2xl p-6 sm:p-8 text-center shadow-sm">
            <h2 class="text-xl sm:text-2xl font-bold text-yellow-900">
                No Active Membership
            </h2>

            <p class="text-gray-700 mt-2 text-sm sm:text-base">
                Purchase a plan to start your fitness journey.
            </p>

            <a href="buy_membership.php"
               class="inline-block mt-5 px-6 py-3 bg-blue-600 text-white font-semibold rounded-xl hover:bg-blue-700 transition">
                Buy a Plan
            </a>
        </section>


    <?php else: ?>

        <!-- DIGITAL ACCESS CARD -->
        <section class="bg-white rounded-3xl shadow-lg p-6 sm:p-10 text-center">

            <h2 class="text-xl sm:text-2xl font-bold text-gray-800 mb-6">
                Digital Access Card
            </h2>

            <div class="bg-gradient-to-br from-indigo-600 to-purple-700 text-white rounded-3xl p-6 sm:p-10 shadow-md inline-block w-full sm:w-auto">
                <p class="text-xs sm:text-sm text-indigo-200 uppercase tracking-wide">
                    Member ID
                </p>

                <p class="text-xl sm:text-4xl font-extrabold break-all mt-1 mb-6">
                    <?= htmlspecialchars($membership['member_id']) ?>
                </p>

                <!-- QR CODE -->
                <canvas id="qrcode"
                        class="bg-white rounded-2xl mx-auto w-40 h-40 sm:w-56 sm:h-56"></canvas>

                <p class="text-xs sm:text-sm text-indigo-100 mt-4">
                    Scan at front desk for entry
                </p>
            </div>

            <p class="text-xs text-gray-400 mt-3">
                Tip: Screenshot your QR code for faster access
            </p>
        </section>


        <!-- MEMBERSHIP INFO CARD -->
        <section class="<?= htmlspecialchars($membership['color_class']) ?> text-white rounded-3xl shadow-lg p-6 sm:p-10 mt-8 relative overflow-hidden">

            <div class="absolute top-0 right-0 bg-black bg-opacity-25 px-4 py-2 text-xs sm:text-sm font-semibold rounded-bl-3xl">
                <?= ucwords(str_replace('-', ' ', htmlspecialchars($membership['plan_name']))) ?>
            </div>

            <div class="mb-6">
                <h2 class="text-xl sm:text-3xl font-bold">
                    <?= htmlspecialchars($membership['display_name']) ?>
                </h2>

                <p class="text-xs sm:text-sm opacity-90">
                    Member since <?= date('F Y', strtotime($membership['start_date'])) ?>
                </p>
            </div>


            <!-- DETAILS -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="bg-gray-500 bg-opacity-10 backdrop-blur rounded-2xl p-4 text-center">
                    <p class="text-xs opacity-80">Valid Until</p>
                    <p class="text-lg sm:text-xl font-bold"><?= $expiry_display ?></p>
                    <p class="text-xs sm:text-sm"><?= $days_left ?></p>
                </div>

                <div class="bg-gray-500 bg-opacity-10 backdrop-blur rounded-2xl p-4 text-center">
                    <p class="text-xs opacity-80">Member ID</p>
                    <p class="text-sm sm:text-lg font-bold break-all">
                        <?= htmlspecialchars($membership['member_id']) ?>
                    </p>
                </div>
            </div>


            <!-- DAY PASS / STATUS -->
            <div class="mt-4">
                <?php if ($is_day_pass): ?>
                    <div class="bg-yellow-400 bg-opacity-25 rounded-2xl p-5 text-center">
                        <p class="text-base sm:text-lg font-bold mb-3">
                            Day Pass Active
                        </p>
                        <a href="buy_membership.php"
                           class="inline-block bg-white text-purple-700 font-bold px-5 py-2 rounded-xl hover:bg-gray-100 transition">
                            Upgrade Plan →
                        </a>
                    </div>
                <?php else: ?>
                    <div class="bg-white bg-opacity-10 rounded-2xl p-4 text-center">
                        <p class="text-sm sm:text-base font-medium">
                            You’re all set 💪 Keep going!
                        </p>
                    </div>
                <?php endif; ?>
            </div>

        </section>


        <!-- BENEFITS -->
        <?php if (!empty(trim($membership['description']))): ?>
        <section class="bg-white rounded-2xl shadow-sm p-6 sm:p-8 mt-8">
            <h3 class="text-lg sm:text-xl font-bold text-gray-800 mb-4">
                What’s Included
            </h3>

            <ul class="space-y-3">
                <?php foreach (array_filter(array_map('trim', explode("\n", $membership['description']))) as $benefit): ?>
                    <li class="flex items-start gap-2">
                        <span class="text-green-600 font-bold">✔</span>
                        <span class="text-gray-700 text-sm sm:text-base">
                            <?= htmlspecialchars($benefit) ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php endif; ?>


        <!-- ACTIONS -->
        <section class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-8">
            <a href="buy_membership.php"
               class="bg-blue-600 text-white py-3 rounded-xl font-semibold text-center hover:bg-blue-700 transition">
                Renew / Upgrade
            </a>

            <a href="transaction_history.php"
               class="bg-gray-100 text-gray-800 py-3 rounded-xl font-semibold text-center hover:bg-gray-200 transition">
                View Transactions
            </a>
        </section>


        <!-- QR GENERATOR -->
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const canvas = document.getElementById('qrcode');
                if (!canvas) return;

                const size = window.innerWidth < 640 ? 160 : 220;

                new QRious({
                    element: canvas,
                    value: "<?= addslashes($membership['member_id']) ?>",
                    size: size,
                    level: 'H',
                    background: '#ffffff',
                    foreground: '#111827'
                });
            });
        </script>

    <?php endif; ?>

</div>
</main>

<?php require '../includes/footer.php'; ?>