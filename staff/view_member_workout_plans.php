<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';
//polish and updated 1/27
// Access Control – only admin/staff
if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

$message = '';
$selected_member = null;
$assigned_plan = null;
$personal_plan = [];
$membership_status = 'Expired / Inactive';
$expiry_display = 'No active membership';
$days_left = 'No active membership';
$current_plan_display = 'No Active Membership';
$plan_color_class = 'bg-gray-500';

// Days of week
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

// Handle member search
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['search'])) {
    $search = trim($_GET['search']);
    $like   = "%$search%";

    // Search member (basic info + current plan display name)
    $stmt = $pdo->prepare("
        SELECT u.id, u.first_name, u.last_name, u.membership_category,
               u.member_id, p.display_name AS current_plan_name
        FROM users u
        LEFT JOIN memberships m ON u.id = m.user_id AND m.status = 'active'
        LEFT JOIN membership_plans p ON m.plan_id = p.id
        WHERE u.first_name LIKE ? OR u.last_name LIKE ? OR u.member_id LIKE ?
        ORDER BY u.first_name ASC
        LIMIT 1
    ");
    $stmt->execute([$like, $like, $like]);
    $selected_member = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($selected_member) {
        $uid = $selected_member['id'];

        // ── Improved: Fetch active membership with more fields ───────────────────────────────
        $stmt = $pdo->prepare("
            SELECT 
                m.id, m.start_date, m.expires_at,
                p.display_name, p.name AS plan_name, p.color_class
            FROM memberships m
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
        $stmt->execute([$uid]);
        $active_membership = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($active_membership) {
            $membership_status    = 'Active';
            $current_plan_display = $active_membership['display_name'] ?: $active_membership['plan_name'];
            $plan_color_class     = $active_membership['color_class'] ?: 'bg-indigo-600';

            $expires = new DateTime($active_membership['expires_at']);
            $today   = new DateTime();
            $interval = $today->diff($expires);

            $expiry_display = $expires->format('F j, Y') . ' at 11:59 PM';

            if (stripos($active_membership['plan_name'], 'day') !== false || $interval->days === 0) {
                $days_left = 'Today only (until 11:59 PM)';
            } else {
                $days_left = $interval->days . ' day' . ($interval->days !== 1 ? 's' : '') . ' left';
            }
        } else {
            // Optional: fallback to most recent plan name (uncomment if desired)

            $stmt_recent = $pdo->prepare("
                SELECT p.display_name, p.name
                FROM memberships m
                JOIN membership_plans p ON m.plan_id = p.id
                WHERE m.user_id = ?
                ORDER BY COALESCE(m.expires_at, m.start_date) DESC
                LIMIT 1
            ");
            $stmt_recent->execute([$uid]);
            $recent = $stmt_recent->fetch(PDO::FETCH_ASSOC);
            if ($recent) {
                $current_plan_display = $recent['display_name'] ?: $recent['name'];
                $days_left = 'Expired – last plan';
            }
            
        }

        // 1. Assigned Workout Plan
        $stmt = $pdo->prepare("
            SELECT wp.id, wp.name, wp.description, wp.level, wp.goal
            FROM member_assigned_plans map
            JOIN workout_plans wp ON map.plan_id = wp.id
            WHERE map.user_id = ? AND map.is_active = 1
            LIMIT 1
        ");
        $stmt->execute([$uid]);
        $assigned = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($assigned) {
            $assigned_plan = $assigned;
            $plan_id = $assigned['id'];

            $stmt = $pdo->prepare("
                SELECT * FROM workout_plan_exercises 
                WHERE plan_id = ? 
                ORDER BY day_of_week, `order`, id
            ");
            $stmt->execute([$plan_id]);
            $assigned_exercises = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $assigned_plan['exercises'] = [];
            foreach ($days as $day) {
                $assigned_plan['exercises'][$day] = array_filter(
                    $assigned_exercises,
                    fn($ex) => $ex['day_of_week'] === $day
                );
            }
        }

        // 2. Personal Custom Plan (member's own entries)
        foreach ($days as $day) {
            $stmt = $pdo->prepare("
                SELECT * FROM member_workout_plans 
                WHERE user_id = ? AND day_of_week = ?
                ORDER BY id
            ");
            $stmt->execute([$uid, $day]);
            $personal_plan[$day] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } else {
        $message = '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 rounded-lg mb-6">No member found with that name or ID.</div>';
    }
}
?>

<main class="pt-20 px-4 sm:px-6 lg:ml-72 w-full transition-all duration-300">
    <div class="max-w-7xl mx-auto">

        <h1 class="text-3xl font-bold text-gray-900 mb-2">View Member Workout Plans</h1>
        <p class="text-gray-600 mb-8">Search for a member to view their assigned plan and custom workouts</p>

        <?= $message ?>

        <!-- Search Form -->
        <div class="bg-white rounded-2xl shadow-xl p-8 mb-12">
            <h2 class="text-2xl font-bold text-gray-800 mb-6">Find Member</h2>
            <form method="GET" class="max-w-2xl mx-auto">
                <div class="flex flex-col md:flex-row gap-4">
                    <input type="text" name="search" 
                           value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" 
                           placeholder="Name or Member ID (e.g. John, 000123)"
                           class="flex-1 px-6 py-4 border-2 border-gray-300 rounded-xl focus:border-indigo-600 focus:ring-2 focus:ring-indigo-200 outline-none text-lg transition">
                    <button type="submit"
                            class="bg-indigo-600 text-white px-10 py-4 rounded-xl font-semibold hover:bg-indigo-700 active:bg-indigo-800 transition shadow-md">
                        Search
                    </button>
                </div>
            </form>
        </div>

        <?php if ($selected_member): ?>

            <?php
            // Profile picture
            $profileImage = '../assets/profile_image/default-avatar.png';
            $img_stmt = $pdo->prepare("
                SELECT filename 
                FROM profile_images 
                WHERE user_id = ? AND is_active = 1 
                ORDER BY created_at DESC 
                LIMIT 1
            ");
            $img_stmt->execute([$selected_member['id']]);
            $activeImage = $img_stmt->fetchColumn();
            if ($activeImage) {
                $profileImage = '../uploads/profile-photo/' . htmlspecialchars($activeImage);
            }
            ?>

            <!-- Member Profile Header -->
            <div class="bg-gradient-to-r from-indigo-600 to-purple-700 text-white rounded-3xl shadow-2xl p-8 md:p-10 mb-12">
                <div class="flex flex-col md:flex-row items-center gap-8">
                    <img src="<?= $profileImage ?>" alt="Profile"
                         class="w-40 h-40 rounded-full object-cover border-8 border-white shadow-xl">

                    <div>
                        <h2 class="text-4xl font-bold mb-3">
                            <?= htmlspecialchars($selected_member['first_name'] . ' ' . $selected_member['last_name']) ?>
                        </h2>

                        <div class="flex flex-wrap items-center gap-4 mb-4">
                            <p class="text-xl opacity-95">
                                <?= ucfirst(htmlspecialchars($selected_member['membership_category'] ?? 'Member')) ?> • 
                                <span class="font-semibold"><?= htmlspecialchars($current_plan_display) ?></span>
                            </p>

                            <span class="inline-block px-5 py-2 rounded-full text-lg font-semibold <?= $membership_status === 'Active' ? 'bg-green-500' : 'bg-red-500' ?>">
                                <?= $membership_status ?>
                            </span>

                            <?php if ($membership_status === 'Active'): ?>
                                <span class="inline-block px-4 py-1 rounded-full text-sm font-medium <?= htmlspecialchars($plan_color_class) ?> text-white">
                                    <?= htmlspecialchars($current_plan_display) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="space-y-2 text-lg opacity-90">
                            <p><strong>Member ID:</strong> <?= htmlspecialchars($selected_member['member_id'] ?? 'N/A') ?></p>
                            <p><strong>Membership:</strong> <?= htmlspecialchars($days_left) ?>
                                <?php if ($membership_status === 'Active' && !$days_left === 'Today only (until 11:59 PM)'): ?>
                                    <span class="opacity-80">(expires <?= htmlspecialchars($expiry_display) ?>)</span>
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Personal Custom Plan Section -->
            <div class="bg-white rounded-2xl shadow-xl overflow-hidden mb-12">
                <div class="p-6 border-b bg-gray-50">
                    <h2 class="text-2xl font-bold text-gray-800">Member's Personal Custom Plan</h2>
                    <p class="text-gray-600 mt-1">Workouts manually created by the member</p>
                </div>

                <?php
                $has_personal = false;
                foreach ($personal_plan as $exercises) {
                    if (!empty($exercises)) $has_personal = true;
                }
                ?>

                <?php if (!$has_personal): ?>
                    <div class="p-12 text-center text-gray-500">
                        <p class="text-xl">No personal workout entries created yet.</p>
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 p-6">
                        <?php foreach ($days as $day): ?>
                            <?php if (!empty($personal_plan[$day])): ?>
                                <div class="bg-white rounded-2xl shadow-lg overflow-hidden border-t-4 <?= $day === date('l') ? 'border-indigo-500' : 'border-gray-200' ?>">
                                    <div class="bg-gray-800 text-white px-6 py-4">
                                        <h3 class="text-xl font-bold"><?= $day ?></h3>
                                    </div>
                                    <div class="p-6">
                                        <div class="space-y-5">
                                            <?php foreach ($personal_plan[$day] as $ex): ?>
                                                <div class="bg-gray-50 rounded-xl p-5 border border-gray-200">
                                                    <h4 class="font-bold text-lg mb-3 text-gray-800"><?= htmlspecialchars($ex['exercise_name']) ?></h4>
                                                    <div class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                                                        <?php if ($ex['sets']): ?>
                                                            <div><span class="font-semibold text-gray-700">Sets:</span> <?= $ex['sets'] ?></div><?php endif; ?>
                                                        <?php if ($ex['reps']): ?>
                                                            <div><span class="font-semibold text-gray-700">Reps:</span> <?= htmlspecialchars($ex['reps']) ?></div><?php endif; ?>
                                                        <?php if ($ex['weight']): ?>
                                                            <div><span class="font-semibold text-gray-700">Weight:</span> <?= number_format($ex['weight'], 1) ?> kg</div><?php endif; ?>
                                                        <?php if ($ex['rest_seconds']): ?>
                                                            <div><span class="font-semibold text-gray-700">Rest:</span> <?= $ex['rest_seconds'] ?>s</div><?php endif; ?>
                                                    </div>
                                                    <?php if (!empty($ex['notes'])): ?>
                                                        <p class="text-sm text-gray-600 mt-3 italic border-l-4 border-gray-300 pl-3">
                                                            <?= htmlspecialchars($ex['notes']) ?>
                                                        </p>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

        <?php endif; ?>

    </div>
</main>

<?php require '../includes/footer.php'; ?>