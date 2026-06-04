<?php
ob_start();
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

// ── Helpers ──────────────────────────────────────────
function redirect($url) {
    header("Location: $url");
    exit;
}

function flash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function csrf_token() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validate_csrf($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function getUser($pdo, $user_id) {
    $stmt = $pdo->prepare("SELECT first_name, last_name, email, member_id FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function getActiveMembership($pdo, $user_id) {
    $stmt = $pdo->prepare("
        SELECT m.id, m.expires_at, p.name AS plan_name
        FROM memberships m
        JOIN membership_plans p ON m.plan_id = p.id
        WHERE m.user_id = ?
          AND m.status = 'active'
          AND (
            (p.name != 'day-pass' AND m.expires_at >= CURDATE())
            OR (p.name = 'day-pass' AND DATE(m.start_date) = CURDATE())
          )
        LIMIT 1
    ");
    $stmt->execute([$user_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function getPersonalPlan($pdo, $user_id, $day, $limit, $offset) {
    $stmt = $pdo->prepare("
        SELECT * FROM member_workout_plans
        WHERE user_id = ? AND day_of_week = ?
        ORDER BY id DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([$user_id, $day, $limit, $offset]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function countPersonalPlan($pdo, $user_id, $day) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM member_workout_plans WHERE user_id = ? AND day_of_week = ?");
    $stmt->execute([$user_id, $day]);
    return (int)$stmt->fetchColumn();
}

function getActiveWorkoutPlans($pdo) {
    $stmt = $pdo->query("
        SELECT p.id, p.name, p.level, p.goal, p.description,
               COUNT(e.id) as exercise_count,
               GROUP_CONCAT(DISTINCT e.day_of_week ORDER BY FIELD(e.day_of_week, 'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday')) as days
        FROM workout_plans p
        LEFT JOIN workout_plan_exercises e ON p.id = e.plan_id
        WHERE p.is_active = 1
        GROUP BY p.id
        ORDER BY p.name
    ");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function applyPlanToMember($pdo, $user_id, $plan_id, $clear_existing = false) {
    if ($clear_existing) {
        $stmt = $pdo->prepare("DELETE FROM member_workout_plans WHERE user_id = ?");
        $stmt->execute([$user_id]);
    }

    $stmt = $pdo->prepare("
        INSERT INTO member_workout_plans
        (user_id, day_of_week, exercise_name, sets, reps, weight, rest_seconds, notes, is_done)
        SELECT ?, day_of_week, exercise_name, sets, reps, NULL, rest_seconds, notes, 0
        FROM workout_plan_exercises
        WHERE plan_id = ?
    ");
    $stmt->execute([$user_id, $plan_id]);

    return $stmt->rowCount();
}

// ── Auth & Data ───────────────────────────────────────
$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) redirect('../login.php');

$member = getUser($pdo, $user_id);
if (!$member) redirect('../login.php');

$active_membership = getActiveMembership($pdo, $user_id);
$has_active_membership = $active_membership !== false;

$days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
$flash = getFlash();

// ── Handle POST Actions ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf($_POST['csrf_token'] ?? '')) {
        flash('error', 'Invalid CSRF token.');
        redirect('member_workout_routines_plan.php');
    }

    // Apply admin plan
    if (isset($_POST['apply_plan'])) {
        $plan_id = (int)($_POST['plan_id'] ?? 0);
        $clear = isset($_POST['clear_existing']);
        $applied = applyPlanToMember($pdo, $user_id, $plan_id, $clear);

        if ($applied > 0) {
            flash('success', "Plan applied! $applied exercises added.");
        } else {
            flash('error', 'No exercises added (plan might be empty).');
        }
        redirect('member_workout_routines_plan.php?tab=plans');
    }

    // Add or Edit exercise
    if (isset($_POST['save_exercise'])) {
        $day = $_POST['day_of_week'] ?? '';
        $exercise = trim($_POST['exercise_name'] ?? '');
        $sets = !empty($_POST['sets']) ? (int)$_POST['sets'] : null;
        $reps = trim($_POST['reps'] ?? '');
        $weight = !empty($_POST['weight']) ? (float)$_POST['weight'] : null;
        $rest = !empty($_POST['rest_seconds']) ? (int)$_POST['rest_seconds'] : null;
        $notes = trim($_POST['notes'] ?? '');

        if (empty($exercise) || !in_array($day, $days)) {
            flash('error', 'Please select a valid day and enter exercise name.');
        } else {
            if (isset($_POST['exercise_id']) && is_numeric($_POST['exercise_id'])) {
                // Update
                $id = (int)$_POST['exercise_id'];
                $stmt = $pdo->prepare("
                    UPDATE member_workout_plans
                    SET day_of_week=?, exercise_name=?, sets=?, reps=?, weight=?, rest_seconds=?, notes=?
                    WHERE id=? AND user_id=?
                ");
                $stmt->execute([$day, $exercise, $sets, $reps, $weight, $rest, $notes, $id, $user_id]);
                flash('success', 'Exercise updated.');
            } else {
                // Insert
                $stmt = $pdo->prepare("
                    INSERT INTO member_workout_plans
                    (user_id, day_of_week, exercise_name, sets, reps, weight, rest_seconds, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$user_id, $day, $exercise, $sets, $reps, $weight, $rest, $notes]);
                flash('success', 'Exercise added.');
            }
        }

        $redirect = 'member_workout_routines_plan.php?tab=my';
        if (isset($_POST['day_of_week'])) {
            $redirect .= '&day=' . urlencode($_POST['day_of_week']);
        }
        redirect($redirect);
    }

    // Toggle done
    if (isset($_POST['toggle_done'])) {
        $id = (int)$_POST['exercise_id'];
        $done = (int)($_POST['done'] ?? 0);
        $stmt = $pdo->prepare("UPDATE member_workout_plans SET is_done=? WHERE id=? AND user_id=?");
        $stmt->execute([$done, $id, $user_id]);
        flash('success', 'Status updated.');
        redirect('member_workout_routines_plan.php?tab=my');
    }

    // Delete exercise (POST)
    if (isset($_POST['delete_exercise'])) {
        $id = (int)$_POST['delete_exercise'];
        $stmt = $pdo->prepare("DELETE FROM member_workout_plans WHERE id=? AND user_id=?");
        $stmt->execute([$id, $user_id]);
        flash('success', 'Exercise removed.');
        redirect('member_workout_routines_plan.php?tab=my');
    }
}

// ── Delete via GET (legacy support - redirect to POST version) ──
if (isset($_GET['delete_personal'])) {
    flash('info', 'Please use the delete button below the exercise.');
    redirect('member_workout_routines_plan.php?tab=my');
}

// ── Edit loading ────────────────────────────────────────────────
$edit_exercise = null;
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM member_workout_plans WHERE id = ? AND user_id = ?");
    $stmt->execute([$edit_id, $user_id]);
    $edit_exercise = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$edit_exercise) {
        flash('error', 'Exercise not found or not yours.');
        redirect('member_workout_routines_plan.php?tab=my');
    }
}

// ── Pagination & Personal Plan ──────────────────────────────────
$selected_day = $_GET['day'] ?? date('l');
if (!in_array($selected_day, $days)) $selected_day = date('l');

$limit = 8;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

$total = countPersonalPlan($pdo, $user_id, $selected_day);
$total_pages = ceil($total / $limit);

$personal_plan = getPersonalPlan($pdo, $user_id, $selected_day, $limit, $offset);

?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-7xl mx-auto">

        <!-- Hero -->
        <div class="bg-white rounded-2xl shadow-md p-6 mb-10 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h1 class="text-3xl font-extrabold text-gray-900">My Workout Plan</h1>
                <p class="text-gray-600 mt-1">Personalized training based on your membership</p>
            </div>
            <div class="bg-gray-100 rounded-xl px-6 py-4 text-center">
                <p class="text-sm text-gray-500">Member ID</p>
                <p class="text-lg font-bold text-gray-800"><?= htmlspecialchars($member['member_id'] ?? '—') ?></p>
            </div>
        </div>

        <!-- Flash -->
        <?php if ($flash): ?>
            <div class="mb-6 p-4 rounded-xl <?= $flash['type'] === 'success' ? 'bg-green-50 border border-green-200 text-green-800' : 'bg-red-50 border border-red-200 text-red-800' ?>">
                <?= htmlspecialchars($flash['message']) ?>
            </div>
        <?php endif; ?>

        <!-- Membership Warning -->
        <?php if (!$has_active_membership): ?>
            <div class="flex items-start gap-4 bg-red-50 border border-red-200 rounded-xl p-6 mb-10">
                <div class="flex-shrink-0">
                    <svg class="w-8 h-8 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>
                    </svg>
                </div>
                <div class="flex-1">
                    <h3 class="text-lg font-bold text-red-700">Membership Required</h3>
                    <p class="text-gray-700 mt-1">Renew your membership to access workout planning and tracking.</p>
                    <a href="buy_membership.php" class="inline-block mt-4 bg-red-600 text-white px-6 py-3 rounded-lg font-semibold hover:bg-red-700 transition">
                        Renew Membership
                    </a>
                </div>
            </div>
        <?php else: ?>

            <!-- Tabs -->
            <div class="mb-8 flex flex-wrap gap-2 border-b">
                <a href="?tab=my" class="px-5 py-3 font-medium <?= (!isset($_GET['tab']) || $_GET['tab']==='my') ? 'border-b-4 border-blue-600 text-blue-700' : 'text-gray-600 hover:text-gray-800' ?>">
                    My Personal Plan
                </a>
                <a href="?tab=plans" class="px-5 py-3 font-medium <?= (isset($_GET['tab']) && $_GET['tab']==='plans') ? 'border-b-4 border-blue-600 text-blue-700' : 'text-gray-600 hover:text-gray-800' ?>">
                    Browse & Apply Plans
                </a>
            </div>

            <?php if (!isset($_GET['tab']) || $_GET['tab'] === 'my'): ?>

                <!-- Add / Edit Form -->
                <div class="bg-gray-50 rounded-xl p-6 border mb-8">
                    <h3 class="text-lg font-bold text-gray-800 mb-4">
                        <?= $edit_exercise ? '✏️ Edit Exercise' : '➕ Add New Exercise' ?>
                    </h3>

                    <form method="POST" class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <?php if ($edit_exercise): ?>
                            <input type="hidden" name="exercise_id" value="<?= $edit_exercise['id'] ?>">
                        <?php endif; ?>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Day</label>
                            <select name="day_of_week" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
                                <option value="">Select Day</option>
                                <?php foreach ($days as $d): ?>
                                    <option value="<?= $d ?>" <?= ($edit_exercise['day_of_week'] ?? $selected_day) === $d ? 'selected' : '' ?>>
                                        <?= $d ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Exercise Name *</label>
                            <input type="text" name="exercise_name" required value="<?= htmlspecialchars($edit_exercise['exercise_name'] ?? '') ?>" placeholder="Bench Press" class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Sets</label>
                            <input type="number" name="sets" min="1" value="<?= htmlspecialchars($edit_exercise['sets'] ?? '') ?>" placeholder="4" class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Reps</label>
                            <input type="text" name="reps" value="<?= htmlspecialchars($edit_exercise['reps'] ?? '') ?>" placeholder="8-12 or AMRAP" class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Weight (kg)</label>
                            <input type="number" step="0.5" name="weight" value="<?= htmlspecialchars($edit_exercise['weight'] ?? '') ?>" placeholder="80" class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Rest (seconds)</label>
                            <input type="number" name="rest_seconds" value="<?= htmlspecialchars($edit_exercise['rest_seconds'] ?? '') ?>" placeholder="90" class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
                        </div>

                        <div class="md:col-span-3">
                            <label class="block text-sm font-medium text-gray-700 mb-1">Notes (optional)</label>
                            <textarea name="notes" rows="2" placeholder="Focus on form, slow eccentric..." class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500"><?= htmlspecialchars($edit_exercise['notes'] ?? '') ?></textarea>
                        </div>

                        <div class="md:col-span-3 flex justify-end gap-4 mt-4">
                            <?php if ($edit_exercise): ?>
                                <a href="member_workout_routines_plan.php?tab=my&day=<?= urlencode($selected_day) ?>" class="px-6 py-2 bg-gray-300 text-gray-800 rounded-xl hover:bg-gray-400 transition">
                                    Cancel
                                </a>
                            <?php endif; ?>
                            <button type="submit" name="save_exercise" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded-xl font-bold shadow transition">
                                <?= $edit_exercise ? 'Update Exercise' : 'Save Exercise' ?>
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Day Tabs -->
                <div class="mb-6 flex flex-wrap gap-2 overflow-x-auto">
                    <?php foreach ($days as $d): ?>
                        <a href="?tab=my&day=<?= urlencode($d) ?>" class="px-4 py-2 rounded-xl border whitespace-nowrap <?= $d === $selected_day ? 'bg-blue-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-100' ?>">
                            <?= $d ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <!-- Plan List -->
                <h2 class="text-2xl font-bold text-gray-800 mb-4">My Plan – <?= htmlspecialchars($selected_day) ?></h2>

                <?php if (empty($personal_plan)): ?>
                    <div class="bg-white rounded-2xl shadow p-8 text-center text-gray-500">
                        No exercises scheduled for this day yet.
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <?php foreach ($personal_plan as $ex): ?>
                            <div class="bg-white rounded-2xl shadow p-6 relative <?= $ex['is_done'] ? 'opacity-75 bg-green-50' : '' ?>">
                                <div class="flex justify-between items-start">
                                    <h4 class="font-semibold text-lg <?= $ex['is_done'] ? 'line-through text-gray-500' : '' ?>">
                                        <?= htmlspecialchars($ex['exercise_name']) ?>
                                    </h4>
                                    <form method="POST" class="ml-2">
                                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                        <input type="hidden" name="exercise_id" value="<?= $ex['id'] ?>">
                                        <input type="hidden" name="done" value="<?= $ex['is_done'] ? 0 : 1 ?>">
                                        <button type="submit" name="toggle_done" class="px-4 py-1 rounded-xl text-sm font-medium <?= $ex['is_done'] ? 'bg-green-600 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300' ?>">
                                            <?= $ex['is_done'] ? '✓ Done' : 'Mark Done' ?>
                                        </button>
                                    </form>
                                </div>

                                <div class="flex flex-wrap gap-2 mt-3 text-sm">
                                    <?php if ($ex['sets']): ?>
                                        <span class="px-2.5 py-1 bg-gray-100 rounded-full">Sets: <?= $ex['sets'] ?></span>
                                    <?php endif; ?>
                                    <?php if ($ex['reps']): ?>
                                        <span class="px-2.5 py-1 bg-gray-100 rounded-full">Reps: <?= htmlspecialchars($ex['reps']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($ex['weight']): ?>
                                        <span class="px-2.5 py-1 bg-gray-100 rounded-full">Weight: <?= number_format($ex['weight'], 1) ?> kg</span>
                                    <?php endif; ?>
                                    <?php if ($ex['rest_seconds']): ?>
                                        <span class="px-2.5 py-1 bg-gray-100 rounded-full">Rest: <?= $ex['rest_seconds'] ?>s</span>
                                    <?php endif; ?>
                                </div>

                                <?php if ($ex['notes']): ?>
                                    <p class="mt-3 text-sm text-gray-600 italic">"<?= htmlspecialchars($ex['notes']) ?>"</p>
                                <?php endif; ?>

                                <div class="mt-5 flex justify-between text-sm">
                                    <a href="?tab=my&edit=<?= $ex['id'] ?>&day=<?= urlencode($selected_day) ?>" class="text-blue-600 hover:underline">Edit</a>
                                    <form method="POST" class="inline" onsubmit="return confirm('Remove this exercise?');">
                                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                        <input type="hidden" name="delete_exercise" value="<?= $ex['id'] ?>">
                                        <button type="submit" class="text-red-600 hover:underline">Delete</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <div class="mt-10 flex justify-center gap-2 flex-wrap">
                            <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                                <a href="?tab=my&day=<?= urlencode($selected_day) ?>&page=<?= $p ?>"
                                   class="px-4 py-2 rounded-xl border <?= $p == $page ? 'bg-blue-600 text-white' : 'bg-white hover:bg-gray-100' ?>">
                                    <?= $p ?>
                                </a>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

            <?php else: /* tab = plans */ ?>

                <div class="bg-white rounded-2xl shadow-lg p-6">
                    <h2 class="text-2xl font-bold mb-6">Available Workout Plans</h2>

                    <?php
                    $plans = getActiveWorkoutPlans($pdo);
                    if (empty($plans)):
                    ?>
                        <p class="text-gray-500 py-12 text-center">No public workout plans available at the moment.</p>
                    <?php else: ?>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                            <?php foreach ($plans as $p): ?>
                                <div class="border rounded-xl p-6 hover:shadow-lg transition">
                                    <h3 class="font-bold text-xl mb-3"><?= htmlspecialchars($p['name']) ?></h3>
                                    <div class="flex flex-wrap gap-2 mb-4 text-sm">
                                        <span class="px-3 py-1 bg-blue-100 text-blue-800 rounded-full">Level: <?= ucfirst($p['level'] ?? '—') ?></span>
                                        <?php if ($p['goal']): ?>
                                            <span class="px-3 py-1 bg-green-100 text-green-800 rounded-full"><?= htmlspecialchars($p['goal']) ?></span>
                                        <?php endif; ?>
                                        <span class="px-3 py-1 bg-gray-200 rounded-full"><?= $p['exercise_count'] ?> exercises</span>
                                    </div>
                                    <p class="text-gray-600 mb-4 line-clamp-3"><?= htmlspecialchars($p['description'] ?: 'No description provided.') ?></p>
                                    <div class="text-sm text-gray-600 mb-5">
                                        Days: <strong><?= $p['days'] ?: '—' ?></strong>
                                    </div>
                                    <form method="POST" class="flex flex-col sm:flex-row sm:items-center gap-4">
                                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                        <input type="hidden" name="plan_id" value="<?= $p['id'] ?>">
                                        <label class="flex items-center text-sm cursor-pointer">
                                            <input type="checkbox" name="clear_existing" class="mr-2">
                                            <span>Replace current plan</span>
                                        </label>
                                        <button type="submit" name="apply_plan" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded-lg font-medium transition">
                                            Apply Plan
                                        </button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

            <?php endif; ?>

        <?php endif; ?>
    </div>
</main>

<?php require '../includes/footer.php'; ?>