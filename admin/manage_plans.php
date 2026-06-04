<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';
//done ui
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


<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-7xl mx-auto">

<div class="flex justify-between mb-8">
    <h1 class="text-3xl font-bold">Manage Membership Plans</h1>
   <button 
  onclick="openModal()" 
  class="bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 px-4 rounded shadow">
  + Add New Plan
</button>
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
<div id="planModal" class="hidden fixed inset-0 bg-black/70 flex items-center justify-center z-50 px-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[92vh] overflow-y-auto">
        <div class="p-6 md:p-8">
            <div class="flex items-center justify-between mb-6">
                <h2 id="modalTitle" class="text-2xl font-bold text-gray-800">Add New Plan</h2>
                <button type="button" onclick="closeModal()" class="text-gray-500 hover:text-gray-800 text-2xl leading-none">&times;</button>
            </div>

            <form method="POST" id="planForm">
                <input type="hidden" name="id" id="planId">

                <!-- Category -->
                <div class="mb-5">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Plan Category <span class="text-red-500">*</span></label>
                    <select name="plan_category" id="planCategory" onchange="toggleCategory()" class="input w-full" required>
                        <option value="base">Base Membership</option>
                        <option value="extension">Extension Only</option>
                    </select>
                </div>

                <!-- Plan Type (disabled for extensions) -->
                <div class="mb-5">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Plan Type</label>
                    <select name="name" id="planName" class="input w-full">
                        <option value="day-pass">Day Pass</option>
                        <option value="weekly-pass">Weekly Pass</option>
                        <option value="monthly-pass">Monthly Pass</option>
                        <option value="custom">Custom</option>
                    </select>
                </div>

                <!-- Display Name -->
                <div class="mb-5">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Display Name <span class="text-red-500">*</span></label>
                    <input type="text" name="display_name" id="displayName" class="input w-full" required placeholder="e.g. Monthly Unlimited">
                </div>

                <!-- Description -->
                <div class="mb-5">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                    <textarea name="description" id="description" rows="3" class="input w-full" placeholder="Brief description of what this plan offers..."></textarea>
                </div>

                <!-- Price -->
                <div class="mb-5">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Regular Price (₱) <span class="text-red-500">*</span></label>
                    <input type="number" name="regular_price" id="regularPrice" step="0.01" min="0" class="input w-full" required placeholder="0.00">
                </div>

                <!-- Student Discount -->
                <div class="mb-5">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Student Discount (%)</label>
                    <input type="number" name="student_discount_percent" id="studentDiscount" step="0.1" min="0" max="100" class="input w-full" value="0">
                </div>

                <!-- Duration -->
                <div class="mb-5">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Duration (days) <span class="text-red-500">*</span></label>
                    <input type="number" name="duration_days" id="durationDays" min="1" class="input w-full" required value="7">
                </div>

                <!-- Color -->
                <div class="mb-6">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Color Theme (Tailwind class)</label>
                    <input type="text" name="color_class" id="colorClass" class="input w-full" value="bg-gradient-to-br from-indigo-500 to-purple-600" placeholder="e.g. bg-gradient-to-br from-blue-600 to-teal-500">
                </div>

                <!-- Buttons -->
                <div class="flex gap-4">
                    <button type="submit" class="btn-primary flex-1 py-3 font-medium">Save Plan</button>
                    <button type="button" onclick="closeModal()" class="btn-secondary flex-1 py-3 font-medium">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// ────────────────────────────────────────────────
function openModal() {
    const modal = document.getElementById('planModal');
    modal.classList.remove('hidden');
    
    // Reset form for ADD mode
    document.getElementById('modalTitle').textContent = 'Add New Plan';
    document.getElementById('planForm').reset();
    
    // Default values
    document.getElementById('planId').value = '';
    document.getElementById('planCategory').value = 'base';
    document.getElementById('planName').value = 'monthly-pass';
    document.getElementById('displayName').value = '';
    document.getElementById('description').value = '';
    document.getElementById('regularPrice').value = '';
    document.getElementById('studentDiscount').value = '0';
    document.getElementById('durationDays').value = '30';
    document.getElementById('colorClass').value = 'bg-gradient-to-br from-indigo-500 to-purple-600';

    toggleCategory();
}

// ────────────────────────────────────────────────
function closeModal() {
    document.getElementById('planModal').classList.add('hidden');
}

// ────────────────────────────────────────────────
function toggleCategory() {
    const category = document.getElementById('planCategory').value;
    const nameSelect = document.getElementById('planName');

    if (category === 'extension') {
        nameSelect.disabled = true;
        nameSelect.value = 'extension';
    } else {
        nameSelect.disabled = false;
        // Keep whatever value was there (usually set by editPlan)
    }
}

// ────────────────────────────────────────────────
function editPlan(plan) {
    openModal();

    document.getElementById('modalTitle').textContent = `Edit Plan: ${plan.display_name || plan.name || 'Untitled'}`;

    document.getElementById('planId').value                  = plan.id || '';
    document.getElementById('planCategory').value            = plan.plan_category || 'base';
    document.getElementById('planName').value                = plan.name || 'custom';
    document.getElementById('displayName').value             = plan.display_name || '';
    document.getElementById('description').value             = plan.description || '';
    document.getElementById('regularPrice').value            = Number(plan.regular_price).toFixed(2) || '';
    document.getElementById('studentDiscount').value         = plan.student_discount_percent || '0';
    document.getElementById('durationDays').value            = plan.duration_days || '7';
    document.getElementById('colorClass').value              = plan.color_class || 'bg-gradient-to-br from-indigo-500 to-purple-600';

    toggleCategory(); // Apply disabled logic & force extension name if needed
}
</script>
<?php require '../includes/footer.php'; ?>
