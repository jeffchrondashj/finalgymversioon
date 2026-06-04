<?php
ob_start();
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';
//polish and updated 1/27
// ── Helpers ───────────────────────────────────────────────────────────────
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

// ── Auth check (admin or staff only) ─────────────────────────────────────
if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'])) {
    redirect('../login.php');
}

$admin_id = $_SESSION['user_id'];
$flash = getFlash();
$days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];

// ── CREATE / UPDATE PLAN ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_plan'])) {
    if (!validate_csrf($_POST['csrf_token'] ?? '')) {
        flash('error', 'Invalid CSRF token.');
        redirect('create_workout_routines_plans.php');
    }

    $plan_id     = !empty($_POST['plan_id']) ? (int)$_POST['plan_id'] : null;
    $name        = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $level       = $_POST['level'] ?? 'intermediate';
    $goal        = trim($_POST['goal'] ?? '');
    $is_active   = isset($_POST['is_active']) ? 1 : 0;

    if (empty($name)) {
        flash('error', 'Plan name is required.');
    } else {
        if ($plan_id) {
            // Update
            $stmt = $pdo->prepare("
                UPDATE workout_plans 
                SET name = ?, description = ?, level = ?, goal = ?, is_active = ?, updated_at = NOW()
                WHERE id = ? AND created_by = ?
            ");
            $stmt->execute([$name, $description, $level, $goal, $is_active, $plan_id, $admin_id]);
            flash('success', 'Plan updated successfully.');
        } else {
            // Create
            $stmt = $pdo->prepare("
                INSERT INTO workout_plans 
                (name, description, level, goal, created_by, is_active, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$name, $description, $level, $goal, $admin_id, $is_active]);
            $plan_id = $pdo->lastInsertId();
            flash('success', 'New plan created.');
        }
    }
    redirect($plan_id ? "create_workout_routines_plans.php?edit=$plan_id" : 'create_workout_routines_plans.php');
}

// ── ADD / UPDATE EXERCISE ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_exercise'])) {
    if (!validate_csrf($_POST['csrf_token'] ?? '')) {
        flash('error', 'Invalid CSRF token.');
        redirect('create_workout_routines_plans.php');
    }

    $plan_id       = (int)($_POST['plan_id'] ?? 0);
    $exercise_id   = !empty($_POST['exercise_id']) ? (int)$_POST['exercise_id'] : null;
    $day           = $_POST['day_of_week'] ?? '';
    $exercise_name = trim($_POST['exercise_name'] ?? '');
    $sets          = !empty($_POST['sets']) ? (int)$_POST['sets'] : null;
    $reps          = trim($_POST['reps'] ?? '');
    $rest          = !empty($_POST['rest_seconds']) ? (int)$_POST['rest_seconds'] : null;
    $notes         = trim($_POST['notes'] ?? '');
    $order         = (int)($_POST['order'] ?? 99);

    if ($plan_id <= 0 || empty($exercise_name) || !in_array($day, $days)) {
        flash('error', 'Invalid data. Day and exercise name are required.');
    } else {
        if ($exercise_id) {
            $stmt = $pdo->prepare("
                UPDATE workout_plan_exercises 
                SET day_of_week = ?, exercise_name = ?, sets = ?, reps = ?, rest_seconds = ?, notes = ?, `order` = ?
                WHERE id = ? AND plan_id = ?
            ");
            $stmt->execute([$day, $exercise_name, $sets, $reps, $rest, $notes, $order, $exercise_id, $plan_id]);
            flash('success', 'Exercise updated.');
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO workout_plan_exercises 
                (plan_id, day_of_week, exercise_name, sets, reps, rest_seconds, notes, `order`) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$plan_id, $day, $exercise_name, $sets, $reps, $rest, $notes, $order]);
            flash('success', 'Exercise added.');
        }
    }
    redirect("create_workout_routines_plans.php?edit=$plan_id");
}

// ── DELETE PLAN / EXERCISE ────────────────────────────────────────────────
if (isset($_GET['delete_plan'])) {
    $del_id = (int)$_GET['delete_plan'];
    if ($del_id > 0) {
        $stmt = $pdo->prepare("DELETE FROM workout_plans WHERE id = ? AND created_by = ?");
        $stmt->execute([$del_id, $admin_id]);
        // Also clean up exercises (optional - CASCADE would be better in DB)
        $pdo->prepare("DELETE FROM workout_plan_exercises WHERE plan_id = ?")->execute([$del_id]);
        flash('success', 'Plan and its exercises deleted.');
    }
    redirect('create_workout_routines_plans.php');
}

if (isset($_GET['delete_exercise'])) {
    $del_id = (int)$_GET['delete_exercise'];
    if ($del_id > 0) {
        $stmt = $pdo->prepare("DELETE FROM workout_plan_exercises WHERE id = ?");
        $stmt->execute([$del_id]);
        flash('success', 'Exercise removed.');
    }
    redirect($_SERVER['HTTP_REFERER'] ?? 'create_workout_routines_plans.php');
}

// ── FETCH DATA ────────────────────────────────────────────────────────────
$plans = $pdo->prepare("
    SELECT p.*, COUNT(e.id) as exercise_count,
           GROUP_CONCAT(DISTINCT e.day_of_week ORDER BY FIELD(e.day_of_week, 'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday')) as days
    FROM workout_plans p
    LEFT JOIN workout_plan_exercises e ON p.id = e.plan_id
    WHERE p.created_by = ?
    GROUP BY p.id
    ORDER BY p.name
");
$plans->execute([$admin_id]);
$plans = $plans->fetchAll(PDO::FETCH_ASSOC);

$edit_plan = null;
$edit_exercise = null;

if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM workout_plans WHERE id = ? AND created_by = ?");
    $stmt->execute([$edit_id, $admin_id]);
    $edit_plan = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (isset($_GET['edit_ex']) && $edit_plan) {
    $ex_id = (int)$_GET['edit_ex'];
    $stmt = $pdo->prepare("SELECT * FROM workout_plan_exercises WHERE id = ? AND plan_id = ?");
    $stmt->execute([$ex_id, $edit_plan['id']]);
    $edit_exercise = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<main class="pt-20 px-4 sm:px-6 lg:ml-72 w-full transition-all duration-300">
    <div class="max-w-7xl mx-auto">

        <h1 class="text-3xl font-bold text-gray-900 mb-2">Create & Manage Workout Plans</h1>
        <p class="text-gray-600 mb-8">Build weekly templates that members can browse and apply</p>

        <?php if ($flash): ?>
        <div class="mb-8 p-4 rounded-xl <?= $flash['type'] === 'success' ? 'bg-green-50 border border-green-200 text-green-800' : 'bg-red-50 border border-red-200 text-red-800' ?>">
            <?= htmlspecialchars($flash['message']) ?>
        </div>
        <?php endif; ?>

        <!-- Plan Form -->
        <div class="bg-white rounded-2xl shadow-lg p-8 mb-12">
            <h2 class="text-2xl font-bold mb-6">
                <?= $edit_plan ? 'Edit Plan: ' . htmlspecialchars($edit_plan['name']) : 'Create New Workout Plan' ?>
            </h2>

            <form method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <?php if ($edit_plan): ?>
                    <input type="hidden" name="plan_id" value="<?= $edit_plan['id'] ?>">
                <?php endif; ?>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Plan Name <span class="text-red-600">*</span></label>
                    <input type="text" name="name" required value="<?= htmlspecialchars($edit_plan['name'] ?? '') ?>"
                           class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Goal / Focus</label>
                    <input type="text" name="goal" value="<?= htmlspecialchars($edit_plan['goal'] ?? '') ?>"
                           placeholder="e.g. Strength, Hypertrophy, Fat Loss" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Difficulty Level</label>
                    <select name="level" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none">
                        <option value="beginner"    <?= ($edit_plan['level'] ?? '') === 'beginner'    ? 'selected' : '' ?>>Beginner</option>
                        <option value="intermediate"<?= ($edit_plan['level'] ?? 'intermediate') === 'intermediate' ? 'selected' : '' ?>>Intermediate</option>
                        <option value="advanced"    <?= ($edit_plan['level'] ?? '') === 'advanced'    ? 'selected' : '' ?>>Advanced</option>
                    </select>
                </div>

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Description</label>
                    <textarea name="description" rows="4" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none"><?= htmlspecialchars($edit_plan['description'] ?? '') ?></textarea>
                </div>

                <div class="flex items-center">
                    <input type="checkbox" name="is_active" id="is_active" <?= ($edit_plan['is_active'] ?? 1) ? 'checked' : '' ?>
                           class="w-5 h-5 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                    <label for="is_active" class="ml-3 text-sm font-medium text-gray-700">Active – visible to members</label>
                </div>

                <div class="flex items-center gap-6">
                    <button type="submit" name="save_plan" class="bg-blue-600 hover:bg-blue-700 text-white px-8 py-3 rounded-xl font-semibold shadow transition">
                        <?= $edit_plan ? 'Update Plan' : 'Create Plan' ?>
                    </button>
                    <?php if ($edit_plan): ?>
                        <a href="create_workout_routines_plans.php" class="text-gray-600 hover:text-gray-800">Cancel Edit</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- All Plans List -->
        <div class="bg-white rounded-2xl shadow-lg overflow-hidden mb-12">
            <div class="p-6 border-b bg-gray-50">
                <h2 class="text-2xl font-bold text-gray-900">Your Created Plans</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-max">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase">Name</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase">Level</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase">Goal</th>
                            <th class="px-6 py-4 text-center text-xs font-semibold text-gray-700 uppercase">Exercises</th>
                            <th class="px-6 py-4 text-center text-xs font-semibold text-gray-700 uppercase">Days</th>
                            <th class="px-6 py-4 text-center text-xs font-semibold text-gray-700 uppercase">Status</th>
                            <th class="px-6 py-4 text-center text-xs font-semibold text-gray-700 uppercase">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php if (empty($plans)): ?>
                            <tr><td colspan="7" class="text-center py-12 text-gray-500">No plans created yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($plans as $p): ?>
                                <tr class="hover:bg-gray-50 transition">
                                    <td class="px-6 py-5 font-medium"><?= htmlspecialchars($p['name']) ?></td>
                                    <td class="px-6 py-5 capitalize"><?= htmlspecialchars($p['level']) ?></td>
                                    <td class="px-6 py-5"><?= htmlspecialchars($p['goal'] ?: '—') ?></td>
                                    <td class="px-6 py-5 text-center"><?= $p['exercise_count'] ?></td>
                                    <td class="px-6 py-5 text-center"><?= $p['days'] ?: '—' ?></td>
                                    <td class="px-6 py-5 text-center">
                                        <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full <?= $p['is_active'] ? 'bg-green-100 text-green-800' : 'bg-gray-200 text-gray-700' ?>">
                                            <?= $p['is_active'] ? 'Active' : 'Draft' ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-5 text-center">
                                        <a href="?edit=<?= $p['id'] ?>" class="text-blue-600 hover:text-blue-800 mr-3" title="Edit">
                                            <svg class="w-5 h-5 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </a>
                                        <a href="?delete_plan=<?= $p['id'] ?>" onclick="return confirm('Delete plan and all exercises?')" class="text-red-600 hover:text-red-800" title="Delete">
                                            <svg class="w-5 h-5 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Exercise Management (when editing a plan) -->
        <?php if ($edit_plan): ?>
        <div class="bg-white rounded-2xl shadow-lg p-8">

            <h2 class="text-2xl font-bold mb-6">Exercises in: <?= htmlspecialchars($edit_plan['name']) ?></h2>

            <!-- Add / Edit Exercise Form -->
            <form method="POST" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-12 pb-10 border-b">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="plan_id" value="<?= $edit_plan['id'] ?>">
                <?php if ($edit_exercise): ?>
                    <input type="hidden" name="exercise_id" value="<?= $edit_exercise['id'] ?>">
                <?php endif; ?>

                <div>
                    <label class="block text-sm font-medium mb-2">Day <span class="text-red-600">*</span></label>
                    <select name="day_of_week" required class="w-full px-4 py-3 border rounded-lg focus:ring-2 focus:ring-blue-500">
                        <?php foreach ($days as $d): ?>
                            <option value="<?= $d ?>" <?= ($edit_exercise['day_of_week'] ?? '') === $d ? 'selected' : '' ?>><?= $d ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="md:col-span-2 lg:col-span-3">
                    <label class="block text-sm font-medium mb-2">Exercise Name <span class="text-red-600">*</span></label>
                    <input type="text" name="exercise_name" required value="<?= htmlspecialchars($edit_exercise['exercise_name'] ?? '') ?>"
                           placeholder="e.g. Barbell Bench Press" class="w-full px-4 py-3 border rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium mb-2">Sets</label>
                    <input type="number" name="sets" min="1" value="<?= htmlspecialchars($edit_exercise['sets'] ?? '') ?>"
                           class="w-full px-4 py-3 border rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium mb-2">Reps</label>
                    <input type="text" name="reps" value="<?= htmlspecialchars($edit_exercise['reps'] ?? '') ?>"
                           placeholder="8-12 or 4×6" class="w-full px-4 py-3 border rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium mb-2">Rest (seconds)</label>
                    <input type="number" name="rest_seconds" min="0" value="<?= htmlspecialchars($edit_exercise['rest_seconds'] ?? '') ?>"
                           placeholder="90-120" class="w-full px-4 py-3 border rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>

                <div class="lg:col-span-3">
                    <label class="block text-sm font-medium mb-2">Position in Day</label>
                    <input type="number" name="order" min="1" max="999" value="<?= htmlspecialchars($edit_exercise['order'] ?? 99) ?>"
                           class="w-24 px-4 py-3 border rounded-lg focus:ring-2 focus:ring-blue-500">
                    <span class="ml-3 text-sm text-gray-500">Lower number = earlier in workout</span>
                </div>

                <div class="lg:col-span-3">
                    <label class="block text-sm font-medium mb-2">Notes / Cues</label>
                    <textarea name="notes" rows="3" placeholder="Keep back flat, full range, controlled eccentric"
                              class="w-full px-4 py-3 border rounded-lg focus:ring-2 focus:ring-blue-500"><?= htmlspecialchars($edit_exercise['notes'] ?? '') ?></textarea>
                </div>

                <div class="lg:col-span-3 text-right">
                    <button type="submit" name="save_exercise" class="bg-green-600 hover:bg-green-700 text-white px-8 py-3 rounded-xl font-semibold shadow transition">
                        <?= $edit_exercise ? 'Update Exercise' : 'Add Exercise' ?>
                    </button>
                </div>
            </form>

            <!-- Exercises grouped by day -->
            <h3 class="text-xl font-bold mb-6">Current Exercises</h3>

            <?php
            $stmt = $pdo->prepare("
                SELECT * FROM workout_plan_exercises 
                WHERE plan_id = ? 
                ORDER BY FIELD(day_of_week, 'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), `order`, id
            ");
            $stmt->execute([$edit_plan['id']]);
            $exercises = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $ex_by_day = [];
            foreach ($exercises as $ex) {
                $ex_by_day[$ex['day_of_week']][] = $ex;
            }

            if (empty($exercises)): ?>
                <p class="text-gray-500 text-center py-10">No exercises added yet.</p>
            <?php else: ?>
                <?php foreach ($days as $day): ?>
                    <?php if (!empty($ex_by_day[$day])): ?>
                        <div class="mb-10">
                            <h4 class="text-lg font-semibold text-gray-800 mb-4 pb-2 border-b"><?= $day ?></h4>
                            <div class="space-y-4">
                                <?php foreach ($ex_by_day[$day] as $ex): ?>
                                    <div class="bg-gray-50 rounded-xl p-5 hover:bg-gray-100 transition group flex flex-col sm:flex-row justify-between items-start">
                                        <div class="flex-1">
                                            <div class="flex items-baseline gap-4">
                                                <h5 class="font-semibold text-lg"><?= htmlspecialchars($ex['exercise_name']) ?></h5>

                                                <!-- Inline order edit -->
                                                <form method="POST" class="inline-flex items-center gap-2 text-sm">
                                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                                    <input type="hidden" name="plan_id" value="<?= $edit_plan['id'] ?>">
                                                    <input type="hidden" name="exercise_id" value="<?= $ex['id'] ?>">
                                                    <input type="hidden" name="save_exercise" value="1">
                                                    <input type="hidden" name="day_of_week" value="<?= $ex['day_of_week'] ?>">
                                                    <input type="hidden" name="exercise_name" value="<?= htmlspecialchars($ex['exercise_name']) ?>">
                                                    <input type="hidden" name="sets" value="<?= htmlspecialchars($ex['sets'] ?? '') ?>">
                                                    <input type="hidden" name="reps" value="<?= htmlspecialchars($ex['reps'] ?? '') ?>">
                                                    <input type="hidden" name="rest_seconds" value="<?= htmlspecialchars($ex['rest_seconds'] ?? '') ?>">
                                                    <input type="hidden" name="notes" value="<?= htmlspecialchars($ex['notes'] ?? '') ?>">

                                                    <label class="text-gray-600 font-medium">Pos:</label>
                                                    <input type="number" name="order" min="1" max="999" value="<?= $ex['order'] ?? 99 ?>"
                                                           class="w-16 px-2 py-1 text-center border rounded text-sm focus:ring-blue-500">
                                                    <button type="submit" class="text-blue-600 hover:text-blue-800 text-xs font-medium">save</button>
                                                </form>
                                            </div>

                                            <div class="flex flex-wrap gap-2 mt-2 text-sm">
                                                <?php if ($ex['sets']): ?><span class="px-2 py-1 bg-gray-200 rounded">Sets: <?= $ex['sets'] ?></span><?php endif; ?>
                                                <?php if ($ex['reps']): ?><span class="px-2 py-1 bg-gray-200 rounded">Reps: <?= htmlspecialchars($ex['reps']) ?></span><?php endif; ?>
                                                <?php if ($ex['rest_seconds']): ?><span class="px-2 py-1 bg-gray-200 rounded">Rest: <?= $ex['rest_seconds'] ?>s</span><?php endif; ?>
                                            </div>

                                            <?php if ($ex['notes']): ?>
                                                <p class="mt-2 text-sm italic text-gray-600">“<?= htmlspecialchars($ex['notes']) ?>”</p>
                                            <?php endif; ?>
                                        </div>

                                        <div class="flex gap-3 mt-4 sm:mt-0 opacity-70 group-hover:opacity-100 transition">
                                            <a href="?edit=<?= $edit_plan['id'] ?>&edit_ex=<?= $ex['id'] ?>" class="text-blue-600 hover:text-blue-800">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            </a>
                                            <a href="?delete_exercise=<?= $ex['id'] ?>" onclick="return confirm('Remove this exercise?')" class="text-red-600 hover:text-red-800">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endif; ?>

        </div>
        <?php endif; ?>

    </div>
</main>

<?php require '../includes/footer.php'; ?>