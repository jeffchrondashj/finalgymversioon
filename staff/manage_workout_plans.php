<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

if (!in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

$admin_id = $_SESSION['user_id'];
$message = '';

// === CREATE / UPDATE PLAN ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_plan'])) {
    $plan_id = $_POST['plan_id'] ?? null;
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $level = $_POST['level'];
    $goal = trim($_POST['goal']);
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($name)) {
        $message = '<div class="bg-red-100 text-red-800 p-4 rounded-lg mb-6">Plan name is required.</div>';
    } else {
        if ($plan_id) {
            // Update
            $stmt = $pdo->prepare("UPDATE workout_plans SET name=?, description=?, level=?, goal=?, is_active=? WHERE id=?");
            $stmt->execute([$name, $description, $level, $goal, $is_active, $plan_id]);
            $message = '<div class="bg-green-100 text-green-800 p-4 rounded-lg mb-6">Plan updated!</div>';
        } else {
            // Create new
            $stmt = $pdo->prepare("INSERT INTO workout_plans (name, description, level, goal, created_by, is_active) VALUES (?,?,?,?,?,?)");
            $stmt->execute([$name, $description, $level, $goal, $admin_id, $is_active]);
            $plan_id = $pdo->lastInsertId();
            $message = '<div class="bg-green-100 text-green-800 p-4 rounded-lg mb-6">New plan created!</div>';
        }
    }
}

// === ADD / EDIT EXERCISE ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_exercise'])) {
    $plan_id = (int)$_POST['plan_id'];
    $exercise_id = $_POST['exercise_id'] ?? null;
    $day = $_POST['day_of_week'];
    $exercise_name = trim($_POST['exercise_name']);
    $sets = !empty($_POST['sets']) ? (int)$_POST['sets'] : null;
    $reps = trim($_POST['reps'] ?? '');
    $weight = trim($_POST['weight_suggested'] ?? '');
    $rest = !empty($_POST['rest_seconds']) ? (int)$_POST['rest_seconds'] : null;
    $notes = trim($_POST['notes'] ?? '');
    $order = (int)($_POST['order'] ?? 0);

    if (empty($exercise_name) || empty($day)) {
        $message = '<div class="bg-red-100 text-red-800 p-4 rounded-lg mb-6">Exercise name and day are required.</div>';
    } else {
        if ($exercise_id) {
            $stmt = $pdo->prepare("UPDATE workout_plan_exercises SET day_of_week=?, exercise_name=?, sets=?, reps=?, weight_suggested=?, rest_seconds=?, notes=?, `order`=? WHERE id=? AND plan_id=?");
            $stmt->execute([$day, $exercise_name, $sets, $reps, $weight, $rest, $notes, $order, $exercise_id, $plan_id]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO workout_plan_exercises (plan_id, day_of_week, exercise_name, sets, reps, weight_suggested, rest_seconds, notes, `order`) VALUES (?,?,?,?,?,?,?,?,?)");
            $stmt->execute([$plan_id, $day, $exercise_name, $sets, $reps, $weight, $rest, $notes, $order]);
        }
        $message = '<div class="bg-green-100 text-green-800 p-4 rounded-lg mb-6">Exercise saved!</div>';
    }
}

// === DELETE PLAN / EXERCISE ===
if (isset($_GET['delete_plan'])) {
    $del_id = (int)$_GET['delete_plan'];
    $stmt = $pdo->prepare("DELETE FROM workout_plans WHERE id = ?");
    $stmt->execute([$del_id]);
    $message = '<div class="bg-green-100 text-green-800 p-4 rounded-lg mb-6">Plan deleted.</div>';
}

if (isset($_GET['delete_exercise'])) {
    $del_id = (int)$_GET['delete_exercise'];
    $stmt = $pdo->prepare("DELETE FROM workout_plan_exercises WHERE id = ?");
    $stmt->execute([$del_id]);
    $message = '<div class="bg-green-100 text-green-800 p-4 rounded-lg mb-6">Exercise removed.</div>';
}

// === FETCH ALL PLANS ===
$plans = $pdo->query("
    SELECT p.*, u.first_name, u.last_name 
    FROM workout_plans p 
    JOIN users u ON p.created_by = u.id 
    ORDER BY p.name
")->fetchAll(PDO::FETCH_ASSOC);

// === EDIT MODE ===
$edit_plan = null;
$edit_exercise = null;

if (isset($_GET['edit_plan'])) {
    $edit_id = (int)$_GET['edit_plan'];
    $stmt = $pdo->prepare("SELECT * FROM workout_plans WHERE id = ?");
    $stmt->execute([$edit_id]);
    $edit_plan = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (isset($_GET['edit_exercise'])) {
    $ex_id = (int)$_GET['edit_exercise'];
    $stmt = $pdo->prepare("SELECT * FROM workout_plan_exercises WHERE id = ?");
    $stmt->execute([$ex_id]);
    $edit_exercise = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-6xl mx-auto">
        <h1 class="text-3xl font-bold text-gray-800 mb-4">Manage Workout Plans</h1>
        <p class="text-gray-600 mb-8">Create, edit and assign weekly workout routines to members</p>

        <?= $message ?>

        <!-- Create / Edit Plan Form -->
        <div class="bg-white rounded-2xl shadow-xl p-8 mb-12">
            <h2 class="text-2xl font-bold text-gray-800 mb-6">
                <?= $edit_plan ? 'Edit Plan' : 'Create New Workout Plan' ?>
            </h2>

            <form method="POST">
                <?php if ($edit_plan): ?>
                    <input type="hidden" name="plan_id" value="<?= $edit_plan['id'] ?>">
                <?php endif; ?>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Plan Name *</label>
                        <input type="text" name="name" required value="<?= htmlspecialchars($edit_plan['name'] ?? '') ?>"
                               class="w-full px-4 py-3 border rounded-lg focus:ring-2 focus:ring-blue-500">
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Goal / Focus</label>
                        <input type="text" name="goal" placeholder="e.g. Strength, Fat Loss, Muscle Gain"
                               value="<?= htmlspecialchars($edit_plan['goal'] ?? '') ?>"
                               class="w-full px-4 py-3 border rounded-lg focus:ring-2 focus:ring-blue-500">
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Level</label>
                        <select name="level" class="w-full px-4 py-3 border rounded-lg focus:ring-2 focus:ring-blue-500">
                            <option value="beginner" <?= ($edit_plan['level'] ?? '') === 'beginner' ? 'selected' : '' ?>>Beginner</option>
                            <option value="intermediate" <?= ($edit_plan['level'] ?? 'intermediate') === 'intermediate' ? 'selected' : '' ?>>Intermediate</option>
                            <option value="advanced" <?= ($edit_plan['level'] ?? '') === 'advanced' ? 'selected' : '' ?>>Advanced</option>
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Description</label>
                        <textarea name="description" rows="4"
                                  class="w-full px-4 py-3 border rounded-lg focus:ring-2 focus:ring-blue-500"><?= htmlspecialchars($edit_plan['description'] ?? '') ?></textarea>
                    </div>

                    <div class="flex items-center">
                        <input type="checkbox" name="is_active" id="is_active" <?= ($edit_plan['is_active'] ?? 1) ? 'checked' : '' ?>
                               class="w-5 h-5 text-blue-600 rounded">
                        <label for="is_active" class="ml-3 text-sm font-medium text-gray-700">Active / Visible to members</label>
                    </div>
                </div>

                <button type="submit" name="save_plan"
                        class="bg-blue-600 text-white px-8 py-4 rounded-xl font-bold hover:bg-blue-700 transition shadow-lg">
                    <?= $edit_plan ? 'Update Plan' : 'Create Plan' ?>
                </button>

                <?php if ($edit_plan): ?>
                    <a href="manage_workout_plans.php" class="ml-4 text-gray-600 hover:underline">Cancel Edit</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- List of All Plans -->
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden mb-12">
            <div class="p-6 border-b bg-gray-50">
                <h2 class="text-2xl font-bold text-gray-800">Existing Workout Plans</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase">Plan Name</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase">Level</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase">Goal</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                            <th class="px-6 py-4 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php if (empty($plans)): ?>
                            <tr><td colspan="5" class="text-center py-12 text-gray-500">No workout plans yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($plans as $plan): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-5 font-medium"><?= htmlspecialchars($plan['name']) ?></td>
                                    <td class="px-6 py-5 capitalize"><?= htmlspecialchars($plan['level']) ?></td>
                                    <td class="px-6 py-5"><?= htmlspecialchars($plan['goal'] ?: '-') ?></td>
                                    <td class="px-6 py-5">
                                        <span class="px-3 py-1 text-xs rounded-full <?= $plan['is_active'] ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' ?>">
                                            <?= $plan['is_active'] ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-5 text-center">
                                        <div class="flex justify-center gap-4">
                                            <a href="?edit_plan=<?= $plan['id'] ?>" class="text-blue-600 hover:text-blue-800">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            </a>
                                            <a href="?delete_plan=<?= $plan['id'] ?>" onclick="return confirm('Delete this plan? All exercises will be lost.')"
                                               class="text-red-600 hover:text-red-800">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </a>
                                        </div>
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
            <div class="bg-white rounded-2xl shadow-xl p-8">
                <h2 class="text-2xl font-bold text-gray-800 mb-6">
                    Manage Exercises for: <?= htmlspecialchars($edit_plan['name']) ?>
                </h2>

                <!-- Add / Edit Exercise Form -->
                <form method="POST" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-10">
                    <input type="hidden" name="plan_id" value="<?= $edit_plan['id'] ?>">
                    <?php if ($edit_exercise): ?>
                        <input type="hidden" name="exercise_id" value="<?= $edit_exercise['id'] ?>">
                    <?php endif; ?>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Day</label>
                        <select name="day_of_week" required class="w-full px-4 py-3 border rounded-lg">
                            <?php foreach (['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $d): ?>
                                <option value="<?= $d ?>" <?= ($edit_exercise['day_of_week'] ?? '') === $d ? 'selected' : '' ?>><?= $d ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Exercise Name</label>
                        <input type="text" name="exercise_name" required value="<?= htmlspecialchars($edit_exercise['exercise_name'] ?? '') ?>"
                               class="w-full px-4 py-3 border rounded-lg">
                    </div>

                    <div class="md:col-span-2 lg:col-span-3">
                        <button type="submit" name="save_exercise"
                                class="bg-green-600 text-white px-8 py-4 rounded-xl font-bold hover:bg-green-700 transition">
                            <?= $edit_exercise ? 'Update Exercise' : 'Add Exercise' ?>
                        </button>
                    </div>
                </form>

                <!-- Current Exercises in this Plan -->
                <h3 class="text-xl font-bold text-gray-800 mb-6">Current Exercises</h3>
                <?php
                $stmt = $pdo->prepare("SELECT * FROM workout_plan_exercises WHERE plan_id = ? ORDER BY day_of_week, `order`, id");
                $stmt->execute([$edit_plan['id']]);
                $exercises = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (empty($exercises)):
                ?>
                    <p class="text-gray-500 text-center py-8">No exercises added yet.</p>
                <?php else: ?>
                    <div class="space-y-4">
                        <?php foreach ($exercises as $ex): ?>
                            <div class="bg-gray-50 rounded-xl p-5 flex justify-between items-start group">
                                <div>
                                    <p class="font-bold text-lg"><?= htmlspecialchars($ex['exercise_name']) ?></p>
                                    <p class="text-sm text-gray-600 mt-1">
                                        <?= $ex['day_of_week'] ?> • 
                                        <?= $ex['sets'] ? $ex['sets'].' sets' : '' ?> 
                                        <?= $ex['reps'] ? '× '.$ex['reps'] : '' ?> 
                                        <?= $ex['weight_suggested'] ? '@ '.$ex['weight_suggested'] : '' ?>
                                    </p>
                                    <?php if ($ex['notes']): ?>
                                        <p class="text-sm text-gray-500 mt-2 italic">"<?= htmlspecialchars($ex['notes']) ?>"</p>
                                    <?php endif; ?>
                                </div>
                                <div class="flex gap-3 opacity-0 group-hover:opacity-100 transition">
                                    <a href="?edit_plan=<?= $edit_plan['id'] ?>&edit_exercise=<?= $ex['id'] ?>" class="text-blue-600 hover:text-blue-800">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                    </a>
                                    <a href="?delete_exercise=<?= $ex['id'] ?>" onclick="return confirm('Remove this exercise?')"
                                       class="text-red-600 hover:text-red-800">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php require '../includes/footer.php'; ?>