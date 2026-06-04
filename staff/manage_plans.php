<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'])) {
    header('Location: ../../login.php');
    exit;
}

$message = '';

/* =========================================================
   HANDLE CREATE / UPDATE
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id        = !empty($_POST['id']) ? (int)$_POST['id'] : null;
    $category  = $_POST['plan_category'] ?? 'base';

    $name         = trim($_POST['name'] ?? 'custom');
    $display_name = trim($_POST['display_name']);
    $description  = trim($_POST['description']);
    $price        = (float) $_POST['regular_price'];
    $discount     = (float) $_POST['student_discount_percent'];
    $color        = $_POST['color_class'];

    // Duration logic
    if ($category === 'extension') {
        $duration_days = max(1, (int)$_POST['duration_days']);
        $name = 'extension';
    } else {
        $duration_days = ($name === 'day-pass') ? 1 : max(1, (int)$_POST['duration_days']);
    }

    if ($id) {
        $stmt = $pdo->prepare("
            UPDATE membership_plans SET
                plan_category = ?,
                name = ?,
                display_name = ?,
                description = ?,
                regular_price = ?,
                student_discount_percent = ?,
                duration_days = ?,
                color_class = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $category, $name, $display_name, $description,
            $price, $discount, $duration_days, $color, $id
        ]);
        $message = success('Plan updated successfully');
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO membership_plans
            (plan_category, name, display_name, description, regular_price,
             student_discount_percent, duration_days, color_class)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $category, $name, $display_name, $description,
            $price, $discount, $duration_days, $color
        ]);
        $message = success('New plan created successfully');
    }
}

/* =========================================================
   DELETE PLAN
========================================================= */
if (isset($_GET['delete'])) {
    $stmt = $pdo->prepare("DELETE FROM membership_plans WHERE id = ?");
    $stmt->execute([(int)$_GET['delete']]);
    $message = danger('Plan deleted permanently');
}

/* =========================================================
   FETCH PLANS
========================================================= */
$plans = $pdo->query("
    SELECT * FROM membership_plans
    ORDER BY plan_category, duration_days ASC
")->fetchAll(PDO::FETCH_ASSOC);

function success($msg) {
    return "<div class='bg-green-50 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded-r-xl'>$msg</div>";
}
function danger($msg) {
    return "<div class='bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded-r-xl'>$msg</div>";
}
?>

<main class="pt-20 px-4 lg:ml-72">
<div class="max-w-7xl mx-auto py-8">

<div class="flex justify-between mb-8">
    <h1 class="text-3xl font-bold">Manage Membership Plans</h1>
    <button onclick="openModal()" class="btn-primary">+ Add New Plan</button>
</div>

<?= $message ?>

<div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
<?php foreach ($plans as $plan):
    $student_price = $plan['regular_price'] * (1 - $plan['student_discount_percent']/100);
?>
<div class="<?= $plan['color_class'] ?> text-white p-6 rounded-2xl shadow-xl relative">

<span class="absolute top-0 right-0 text-xs bg-black/30 px-3 py-1 rounded-bl-xl">
    <?= strtoupper($plan['plan_category']) ?>
</span>

<h3 class="text-2xl font-bold mt-8"><?= htmlspecialchars($plan['display_name']) ?></h3>

<p class="text-sm mt-2 opacity-90"><?= nl2br(htmlspecialchars($plan['description'])) ?></p>

<p class="mt-4 text-sm">
<?php if ($plan['plan_category'] === 'extension'): ?>
    Extends active membership by <?= $plan['duration_days'] ?> day(s)
<?php else: ?>
    Valid for <?= $plan['duration_days'] ?> day(s)
<?php endif; ?>
</p>

<div class="mt-6 bg-white/20 p-4 rounded-xl">
    <p class="text-sm">Regular Price</p>
    <p class="text-3xl font-bold">₱<?= number_format($plan['regular_price'], 2) ?></p>
</div>

<?php if ($plan['student_discount_percent'] > 0): ?>
<div class="mt-4 bg-purple-700/40 p-4 rounded-xl">
    <p class="text-sm">Student Price</p>
    <p class="text-2xl font-bold">₱<?= number_format($student_price, 2) ?></p>
</div>
<?php endif; ?>

<div class="flex gap-3 mt-8">
    <button onclick='editPlan(<?= json_encode($plan) ?>)' class="flex-1 bg-white text-gray-900 py-2 rounded-lg">Edit</button>
    <a href="?delete=<?= $plan['id'] ?>" onclick="return confirm('Delete this plan?')" class="bg-red-600 px-4 py-2 rounded-lg">Delete</a>
</div>

</div>
<?php endforeach; ?>
</div>
</div>
</main>

<!-- MODAL -->
<div id="planModal" class="hidden fixed inset-0 bg-black/60 flex items-center justify-center">
<div class="bg-white p-8 rounded-xl w-full max-w-lg">

<h2 id="modalTitle" class="text-2xl font-bold mb-6">Add Plan</h2>

<form method="POST">
<input type="hidden" name="id" id="planId">

<label class="block mb-2">Plan Category</label>
<select name="plan_category" id="planCategory" onchange="toggleCategory()" class="input">
    <option value="base">Base Membership</option>
    <option value="extension">Extension Only</option>
</select>

<label class="block mt-4">Plan Type</label>
<select name="name" id="planName" class="input">
    <option value="day-pass">Day Pass</option>
    <option value="weekly-pass">Weekly</option>
    <option value="monthly-pass">Monthly</option>
    <option value="custom">Custom</option>
</select>

<label class="block mt-4">Display Name</label>
<input name="display_name" id="displayName" class="input" required>

<label class="block mt-4">Description</label>
<textarea name="description" id="description" class="input"></textarea>

<label class="block mt-4">Price</label>
<input type="number" name="regular_price" step="0.01" class="input" required>

<label class="block mt-4">Student Discount (%)</label>
<input type="number" name="student_discount_percent" value="0" class="input">

<label class="block mt-4">Duration (days)</label>
<input type="number" name="duration_days" id="durationDays" class="input" value="7">

<label class="block mt-4">Color Theme</label>
<input name="color_class" class="input" value="bg-gradient-to-br from-indigo-500 to-purple-600">

<div class="flex gap-4 mt-6">
<button class="btn-primary flex-1">Save</button>
<button type="button" onclick="closeModal()" class="btn-secondary flex-1">Cancel</button>
</div>
</form>
</div>
</div>

<script>
function openModal() {
    document.querySelector('#planModal').classList.remove('hidden');
}
function closeModal() {
    document.querySelector('#planModal').classList.add('hidden');
}
function toggleCategory() {
    const isExt = planCategory.value === 'extension';
    planName.disabled = isExt;
}
function editPlan(p) {
    openModal();
    planId.value = p.id;
    planCategory.value = p.plan_category;
    planName.value = p.name;
    displayName.value = p.display_name;
    description.value = p.description;
    durationDays.value = p.duration_days;
}
</script>

<?php require '../includes/footer.php'; ?>
