<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

// Access Control
if (!in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

$message = '';
$selected_member = null;
$assigned_plan = null;
$personal_plan = [];
$membership_status = null;
$expiry_display = null;

// Days of week
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

// Search for member
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['search'])) {
    $search = trim($_GET['search']);
    if (!empty($search)) {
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

        $like = "%$search%";
        $stmt->execute([$like, $like, $like]);
        $selected_member = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($selected_member) {
            $uid = $selected_member['id'];

            // Check current membership status
            $stmt = $pdo->prepare("
                SELECT m.id, m.expires_at, p.name AS plan_name
                FROM memberships m
                JOIN membership_plans p ON m.plan_id = p.id
                WHERE m.user_id = ?
                  AND m.status = 'active'
                  AND (
                    p.name != 'day-pass' AND m.expires_at >= CURDATE()
                    OR p.name = 'day-pass' AND DATE(m.start_date) = CURDATE()
                  )
                LIMIT 1
            ");
            $stmt->execute([$uid]);
            $active_membership = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($active_membership) {
                $membership_status = 'Active';
                if ($active_membership['plan_name'] === 'day-pass') {
                    $expiry_display = 'Today only (until 11:59 PM)';
                } else {
                    $expiry_display = 'Expires on ' . date('F j, Y', strtotime($active_membership['expires_at']));
                }
            } else {
                $membership_status = 'Expired / Inactive';
                $expiry_display = 'No active membership';
            }

            // 1. Get Assigned Workout Plan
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
                    $assigned_plan['exercises'][$day] = array_filter($assigned_exercises, fn($ex) => $ex['day_of_week'] === $day);
                }
            }

            // 2. Get Member's Personal Custom Plan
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
            $message = '<div class="bg-red-100 text-red-800 p-4 rounded-lg mb-6">No member found with that name or ID.</div>';
        }
    }
}
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-7xl mx-auto">
        <h1 class="text-3xl font-bold text-gray-800 mb-4">View Member Workout Plans</h1>
        <p class="text-gray-600 mb-8">Search for a member to see their assigned and personal workout routines</p>

        <?= $message ?>

        <!-- Search Form -->
        <div class="bg-white rounded-2xl shadow-xl p-8 mb-12">
            <h2 class="text-2xl font-bold text-gray-800 mb-6">Search Member</h2>
            <form method="GET" class="max-w-2xl mx-auto">
                <div class="flex flex-col md:flex-row gap-4">
                    <input type="text" name="search" value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" 
                           placeholder="Member Name or Member ID (e.g., John or 000123)"
                           class="flex-1 px-6 py-4 border-2 border-gray-300 rounded-xl focus:border-indigo-600 focus:outline-none text-lg">
                    <button type="submit"
                            class="bg-indigo-600 text-white px-10 py-4 rounded-xl font-bold hover:bg-indigo-700 transition shadow-lg">
                        Search
                    </button>
                </div>
            </form>
        </div>

        <?php if ($selected_member): ?>

            <?php
            // Profile image logic from profile_images table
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

            <!-- Member Header + Membership Status -->
            <div class="bg-gradient-to-r from-indigo-600 to-purple-700 text-white rounded-3xl shadow-2xl p-10 mb-12">
                <div class="flex flex-col md:flex-row items-center gap-8">
                    <img src="<?= $profileImage ?>" 
                         class="w-40 h-40 rounded-full object-cover border-8 border-white shadow-xl">
                    <div>
                        <h2 class="text-4xl font-bold mb-2">
                            <?= htmlspecialchars($selected_member['first_name'] . ' ' . $selected_member['last_name']) ?>
                        </h2>
                        <div class="flex flex-col sm:flex-row sm:items-center gap-4 mb-4">
                            <p class="text-xl opacity-90">
                                <?= ucfirst(htmlspecialchars($selected_member['membership_category'])) ?> Member • 
                                <?= htmlspecialchars($selected_member['current_plan_name'] ?? 'No Active Membership') ?>
                            </p>
                            <span class="inline-block px-5 py-2 rounded-full text-lg font-semibold <?= $membership_status === 'Active' ? 'bg-green-500' : 'bg-red-500' ?>">
                                <?= $membership_status ?>
                            </span>
                        </div>
                        <p class="text-xl font-black tracking-wider font-mono">
                            Member ID: <?= htmlspecialchars($selected_member['member_id'] ?? 'N/A') ?>
                        </p>
                        <?php if ($expiry_display): ?>
                            <p class="text-lg opacity-90 mt-2">
                                <strong>Membership:</strong> <?= $expiry_display ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Personal Custom Plan -->
            <div class="bg-white rounded-2xl shadow-xl overflow-hidden">
                <div class="p-6 border-b bg-gray-50">
                    <h2 class="text-2xl font-bold text-gray-800">Member's Personal Custom Plan</h2>
                </div>

                <?php 
                $has_personal = false;
                foreach ($personal_plan as $day_ex) {
                    if (!empty($day_ex)) $has_personal = true;
                }
                ?>

                <?php if (!$has_personal): ?>
                    <div class="p-12 text-center text-gray-500">
                        <p class="text-xl">This member hasn't created any personal workout entries yet.</p>
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 p-6">
                        <?php foreach ($days as $day): ?>
                            <?php if (!empty($personal_plan[$day])): ?>
                                <div class="bg-white rounded-2xl shadow-lg overflow-hidden border-t-4 <?= $day === date('l') ? 'border-indigo-500' : 'border-gray-300' ?>">
                                    <div class="bg-gray-800 text-white px-6 py-4">
                                        <h3 class="text-xl font-bold"><?= $day ?></h3>
                                    </div>
                                    <div class="p-6">
                                        <div class="space-y-4">
                                            <?php foreach ($personal_plan[$day] as $ex): ?>
                                                <div class="bg-gray-50 rounded-xl p-5">
                                                    <h4 class="font-bold text-lg mb-2"><?= htmlspecialchars($ex['exercise_name']) ?></h4>
                                                    <div class="grid grid-cols-2 gap-3 text-sm">
                                                        <?php if ($ex['sets']): ?>
                                                            <div><span class="font-semibold">Sets:</span> <?= $ex['sets'] ?></div>
                                                        <?php endif; ?>
                                                        <?php if ($ex['reps']): ?>
                                                            <div><span class="font-semibold">Reps:</span> <?= htmlspecialchars($ex['reps']) ?></div>
                                                        <?php endif; ?>
                                                        <?php if ($ex['weight']): ?>
                                                            <div><span class="font-semibold">Weight:</span> <?= number_format($ex['weight'], 1) ?> kg</div>
                                                        <?php endif; ?>
                                                        <?php if ($ex['rest_seconds']): ?>
                                                            <div><span class="font-semibold">Rest:</span> <?= $ex['rest_seconds'] ?>s</div>
                                                        <?php endif; ?>
                                                    </div>
                                                    <?php if ($ex['notes']): ?>
                                                        <p class="text-sm text-gray-600 mt-3 italic">"<?= htmlspecialchars($ex['notes']) ?>"</p>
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
