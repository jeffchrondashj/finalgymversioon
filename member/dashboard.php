<?php

date_default_timezone_set('Asia/Manila');
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

$user_id = $_SESSION['user_id'] ?? null;

if (!$user_id) {
    header('Location: ../login.php');
    exit;
}

// ── Fetch user profile ──────────────────────────────
try {
    $stmt = $pdo->prepare("SELECT first_name, last_name, birthdate, gender, address, nationality,contact_number FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $profile = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    $profile = [];
}

// ── Check if profile is complete ────────────────────
$required_fields = ['first_name', 'last_name', 'birthdate', 'gender', 'address', 'nationality','contact_number'];
$missing_fields = [];

foreach ($required_fields as $field) {
    if (empty($profile[$field])) {
        $missing_fields[] = $field;
    }
}

$profile_complete = empty($missing_fields);

// ── If profile incomplete, show lock screen ────────
if (!$profile_complete):
    
    
    // ── Today's Workout Plans Count ────────────────────
try {
    $today = date('l'); // Monday, Tuesday, etc.

    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM member_workout_plans 
        WHERE user_id = ? 
          AND day_of_week = ?
    ");
    $stmt->execute([$user_id, $today]);
    $today_workouts = (int)$stmt->fetchColumn();

} catch (PDOException $e) {
    error_log("Workout count error: " . $e->getMessage());
    $today_workouts = 0;
}
?>


<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-3xl mx-auto">
        <div class="bg-red-500 text-white rounded-3xl shadow-2xl p-12 text-center">
            <h2 class="text-4xl font-bold mb-6">Profile Incomplete</h2>
            <p class="text-2xl mb-6 opacity-90">
                Please complete your profile to use the gym system.
            </p>
            <?php if (!empty($missing_fields)): ?>
                <p class="text-xl mb-6 opacity-80">
                    Missing fields: <?= implode(', ', array_map(fn($f) => ucwords(str_replace('_', ' ', $f)), $missing_fields)) ?>
                </p>
            <?php endif; ?>
            <a href="profile.php?mode=edit" class="inline-block bg-yellow-200 text-red-500 font-black text-2xl px-12 py-6 rounded-3xl hover:bg-blue-100 transition shadow-2xl">
                Complete Profile →
            </a>
        </div>
    </div>
</main>
<?php
    // Stop further execution
    exit;
endif;

// ── Fetch current active membership ─────────────────
try {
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
} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    $membership = null;
}

$is_day_pass = $membership && $membership['plan_type'] === 'day-pass';

if ($is_day_pass) {
    $is_active = $membership
              && strtotime($membership['start_date']) <= time()
              && time() < strtotime('tomorrow');

    $expiry_display = 'Today at 11:59 PM';
    $days_left      = $is_active ? 'Today only' : 'Expired';
} else {
    $is_active      = $membership && strtotime($membership['expires_at']) >= time();
    $expiry_display = $membership ? date('F j, Y', strtotime($membership['expires_at'])) : null;
   $days_left = $membership
    ? ceil((strtotime($membership['expires_at']) - time() - 86400) / 86400) . ' day(s)'
    : null;
}

// ── Weekly class bookings count ────────────────────
try {
    $week_start = date('Y-m-d', strtotime('monday this week'));
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM class_bookings
        WHERE user_id = ?
          AND status IN ('pending', 'confirmed')
          AND DATE(booked_at) >= ?
    ");
    $stmt->execute([$user_id, $week_start]);
    $weekly_bookings = $stmt->fetchColumn();
} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    $weekly_bookings = 0;
}

// ── Upcoming classes ───────────────────────────────
try {
    $stmt = $pdo->prepare("
        SELECT cb.*, gc.name, gc.schedule_day, gc.schedule_time, gc.instructor
        FROM class_bookings cb
        JOIN gym_classes gc ON cb.class_id = gc.id
        WHERE cb.user_id = ?
          AND cb.status = 'confirmed'
          AND STR_TO_DATE(CONCAT(gc.schedule_day, ' ', gc.schedule_time), '%W %h:%i %p') >= NOW()
        ORDER BY FIELD(gc.schedule_day, 'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'),
                 gc.schedule_time
        LIMIT 5
    ");
    $stmt->execute([$user_id]);
    $upcoming = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    $upcoming = [];
}
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-6xl mx-auto">
        <h1 class="text-4xl font-bold text-gray-800 mb-8">
            Welcome back, <?= htmlspecialchars($_SESSION['full_name'] ?? 'Member') ?>! 💪
        </h1>

        <!-- No Active Plan -->
        <?php if (!$is_active): ?>
            <div class="bg-gradient-to-br from-red-500 to-pink-600 text-white rounded-3xl shadow-2xl p-12 text-center">
                <h2 class="text-4xl font-bold mb-6">No Active Membership</h2>
                <p class="text-2xl mb-10 opacity-90">
                    You need an active plan to access classes, bookings, and gym facilities.
                </p>
                <a href="buy_membership.php" class="inline-block bg-white text-pink-600 font-black text-2xl px-12 py-6 rounded-3xl hover:bg-gray-100 transition shadow-2xl">
                    Buy a Plan Now →
                </a>
                <p class="mt-8 text-xl opacity-80">
                    Unlock full access — Day Pass, Weekly, or Monthly options available!
                </p>
            </div>

        <?php else: ?>
            <!-- Active Membership Card -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-12">
                <!-- Main Membership Card -->
    <div class="<?= htmlspecialchars($membership['color_class']) ?> text-white rounded-2xl sm:rounded-3xl shadow-xl sm:shadow-2xl p-5 sm:p-7 md:p-9 relative overflow-hidden">
        <!-- Plan badge - top-left on small screens, top-right on larger -->
   
        <!-- Display Name → Moved to the VERY TOP, biggest & boldest -->
        <h3 class="text-2xl xs:text-3xl sm:text-4xl md:text-5xl font-black mb-2 sm:mb-3 leading-tight tracking-tight">
            <?= htmlspecialchars($membership['display_name']) ?>
        </h3>

        <!-- Secondary heading (smaller now) -->
        <h2 class="text-lg xs:text-xl sm:text-2xl font-bold mb-4 sm:mb-6 opacity-90">
            Your Current Plan
        </h2>

        <!-- Info rows - always stacked -->
        <div class="space-y-5 sm:space-y-7 mb-6 sm:mb-8">
            <div>
                <p class="text-white/75 text-sm xs:text-base mb-1">Valid Until</p>
                <p class="text-xl xs:text-2xl sm:text-3xl font-bold"><?= $expiry_display ?></p>
                <p class="text-base xs:text-lg mt-1"><?= $days_left ?></p>
            </div>
            
            <div>
                <p class="text-white/75 text-sm xs:text-base mb-1">Amount Paid</p>
                <p class="text-xl xs:text-2xl sm:text-3xl font-bold">₱<?= number_format($membership['amount_paid'], 2) ?></p>
            </div>
        </div>

        <!-- Upgrade / Motivation block -->
        <?php if ($is_day_pass): ?>
            <div class="bg-black/25 backdrop-blur-sm rounded-xl sm:rounded-2xl p-5 sm:p-7 mt-5 sm:mt-7">
                <h4 class="text-lg xs:text-xl sm:text-2xl font-bold mb-2 sm:mb-3">💡 Loving your session?</h4>
                <p class="text-sm xs:text-base sm:text-lg mb-4 sm:mb-6 leading-relaxed">
                    Upgrade to Weekly or Monthly for better value & unlimited visits!
                </p>
                <a href="buy_membership.php" 
                   class="inline-flex items-center justify-center w-full sm:w-auto bg-white text-indigo-700 font-semibold text-base sm:text-lg px-8 py-4 sm:px-10 sm:py-5 rounded-xl sm:rounded-2xl hover:bg-gray-100 active:bg-gray-200 transition transform active:scale-[0.98] touch-manipulation shadow-lg">
                    See Longer Plans →
                </a>
            </div>
        <?php else: ?>
            <div class="bg-green-500/20 backdrop-blur-sm rounded-xl sm:rounded-2xl p-5 sm:p-7 mt-5 sm:mt-7 text-center sm:text-left">
                <p class="text-base xs:text-lg sm:text-xl leading-relaxed font-medium">
                    You're doing great! Keep it up 💪
                </p>
            </div>
        <?php endif; ?>
    </div>
                <!-- Weekly Bookings -->
                <div class="bg-white rounded-3xl shadow-2xl p-10 text-center">
                    <p class="text-gray-600 text-xl mb-6">Classes Booked This Week</p>
                    <p class="text-8xl font-black text-purple-600"><?= $weekly_bookings ?></p>
                    <p class="text-gray-600 text-lg mt-6">Out of 3 allowed</p>
                    <a href="book-class.php" class="mt-10 inline-block bg-gradient-to-r from-purple-600 to-indigo-600 text-white font-bold text-xl px-10 py-6 rounded-2xl shadow-xl hover:shadow-2xl transition">
                        Book a Class
                    </a>
                </div>
                <div class="bg-white rounded-3xl shadow-2xl p-10 text-center">
    <p class="text-gray-600 text-xl mb-6">Today's Workout Plans</p>
    <p class="text-8xl font-black text-red-600"><?= $today_workouts ?></p>
    <p class="text-gray-600 text-lg mt-6">
        <?= date('l') ?>
    </p>
    <a href="member_workout_routines_plan.php" 
       class="mt-10 inline-block bg-gradient-to-r from-red-500 to-pink-600 text-white font-bold text-xl px-10 py-6 rounded-2xl shadow-xl hover:shadow-2xl transition">
        View Workouts
    </a>
</div>
            </div>

            <!-- Upcoming Classes -->
            <div class="bg-white rounded-3xl shadow-2xl p-10">
                <div class="flex justify-between items-center mb-8">
                    <h2 class="text-3xl font-bold text-gray-800">Your Upcoming Classes</h2>
                    <a href="my-classes.php" class="text-blue-600 font-semibold hover:underline">View All →</a>
                </div>

                <?php if (empty($upcoming)): ?>
                    <div class="text-center py-16">
                        <p class="text-2xl text-gray-500">No classes booked yet this week.</p>
                        <a href="book-class.php" class="mt-6 inline-block bg-blue-600 text-white px-8 py-4 rounded-xl font-bold hover:bg-blue-700 transition">
                            Explore Classes
                        </a>
                    </div>
                <?php else: ?>
                    <div class="space-y-6">
                        <?php foreach ($upcoming as $class): ?>
                            <div class="bg-gradient-to-r from-indigo-50 to-purple-50 rounded-2xl p-8 flex flex-col md:flex-row items-center justify-between gap-6">
                                <div class="flex items-center gap-6">
                                    <div class="w-20 h-20 bg-gradient-to-br from-indigo-500 to-purple-600 rounded-2xl flex flex-col items-center justify-center text-white font-bold">
                                        <span class="text-3xl"><?= date('d', strtotime("next " . $class['schedule_day'])) ?></span>
                                        <span class="text-sm uppercase"><?= substr($class['schedule_day'], 0, 3) ?></span>
                                    </div>
                                    <div>
                                        <h3 class="text-2xl font-bold text-gray-800"><?= htmlspecialchars($class['name']) ?></h3>
                                        <p class="text-lg text-gray-600">with <?= htmlspecialchars($class['instructor']) ?></p>
                                        <p class="text-gray-700 mt-2">
                                            <?= $class['schedule_day'] ?> at <?= date('g:i A', strtotime($class['schedule_time'])) ?>
                                        </p>
                                    </div>
                                </div>
                                <span class="bg-green-100 text-green-800 px-8 py-4 rounded-full font-bold text-lg">
                                    Confirmed
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php require '../includes/footer.php'; ?>
