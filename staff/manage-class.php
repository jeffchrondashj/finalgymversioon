<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';
//to productions
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

$is_admin   = $_SESSION['user_role'] === 'admin';
$success    = '';
$error      = '';

// ────────────────────────────────────────────────
// HANDLE FORM SUBMISSION (ADD / EDIT)
// ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_class'])) {
    $class_id      = !empty($_POST['class_id']) ? (int)$_POST['class_id'] : null;
    $name          = trim($_POST['name'] ?? '');
    $description   = trim($_POST['description'] ?? '');
    $price         = filter_var($_POST['price'] ?? 0, FILTER_VALIDATE_FLOAT) ?: 0;
    $instructor    = trim($_POST['instructor'] ?? '');
    $schedule_date = $_POST['schedule_date'] ?? '';
    $start_time    = $_POST['start_time'] ?? '';
    $end_time      = $_POST['end_time'] ?? '';
    $capacity      = (int)($_POST['capacity'] ?? 10);
    $recurring     = $_POST['recurring'] ?? 'none';

    // Basic validation
    if (empty($name) || empty($schedule_date) || empty($start_time) || empty($end_time)) {
        $error = "Required fields are missing (name, date, start time, end time).";
    } elseif (strtotime($end_time) <= strtotime($start_time)) {
        $error = "End time must be after start time.";
    } elseif ($capacity < 1) {
        $error = "Capacity must be at least 1.";
    } elseif ($price < 0) {
        $error = "Price cannot be negative.";
    } else {
        try {
            if ($class_id) {
                // ── UPDATE ───────────────────────────────────────
                $stmt = $pdo->prepare("
                    UPDATE gym_classes SET
                        name = ?, description = ?, price = ?, instructor = ?,
                        schedule_date = ?, start_time = ?, end_time = ?,
                        capacity = ?, recurring = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $name, $description, $price, $instructor,
                    $schedule_date, $start_time, $end_time,
                    $capacity, $recurring, $class_id
                ]);

                $success = "Class updated successfully.";
            } else {
                // ── INSERT NEW CLASS ─────────────────────────────
                $stmt = $pdo->prepare("
                    INSERT INTO gym_classes
                    (name, description, price, instructor, schedule_date, start_time, end_time, capacity, recurring)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $name, $description, $price, $instructor,
                    $schedule_date, $start_time, $end_time,
                    $capacity, $recurring
                ]);

                $new_class_id = $pdo->lastInsertId();
                $success = "New class added successfully.";

                // ── NOTIFY ALL MEMBERS ───────────────────────────
                try {
                    $members = $pdo->query("
                        SELECT id 
                        FROM users 
                        WHERE role = 'member' 
                        AND (status IS NULL OR status = 'active')
                    ")->fetchAll(PDO::FETCH_COLUMN);

                    if ($members) {
                        $class_date_fmt = date('F j, Y', strtotime($schedule_date));
                        $time_range     = (new DateTime($start_time))->format('g:i A') . ' – ' .
                                          (new DateTime($end_time))->format('g:i A');

                        $title   = "New Class: $name";
                        $message = "A new class '$name' led by $instructor is now scheduled for $class_date_fmt at $time_range.\n"
                                 . "Capacity: $capacity | Price: ₱" . number_format($price, 2);

                        $notif_stmt = $pdo->prepare("
                            INSERT INTO notifications 
                            (user_id, title, message, type, is_read, created_at)
                            VALUES (?, ?, ?, 'info', 0, NOW())
                        ");

                        foreach ($members as $uid) {
                            $notif_stmt->execute([$uid, $title, $message]);
                        }
                    }
                } catch (Exception $e) {
                    error_log("Notification send failed: " . $e->getMessage());
                    // We don't show this error to user
                }
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
            error_log($e->getMessage());
        }
    }
}

// ────────────────────────────────────────────────
// HANDLE DELETE (ADMIN ONLY)
// ────────────────────────────────────────────────
if ($is_admin && isset($_POST['delete_class']) && !empty($_POST['class_id'])) {
    try {
        $pdo->prepare("DELETE FROM gym_classes WHERE id = ?")
            ->execute([(int)$_POST['class_id']]);
        $success = "Class deleted successfully.";
    } catch (PDOException $e) {
        $error = "Could not delete class.";
    }
}
// ────────────────────────────────────────────────
// FETCH & FILTER CLASSES
// ────────────────────────────────────────────────
$search      = trim($_GET['search'] ?? '');
$filter_date = $_GET['filter_date'] ?? '';

$where  = [];
$params = [];

/**
 * If NO filter date → hide past classes
 * If filter date IS set → allow past dates
 */
if ($filter_date === '') {
    $where[] = 'schedule_date >= CURDATE()';
}

if ($search !== '') {
    $where[] = '(name LIKE ? OR instructor LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($filter_date !== '') {
    $where[] = 'schedule_date = ?';
    $params[] = $filter_date;
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT * 
    FROM gym_classes
    $where_sql
    ORDER BY schedule_date ASC, start_time ASC
");
$stmt->execute($params);
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="pt-20 px-4 lg:ml-72 w-full">
<div class="max-w-7xl mx-auto">

    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-8">
        <div>
            <h1 class="text-3xl lg:text-4xl font-bold">Manage Classes</h1>
            <p class="text-gray-600 mt-1">Create, edit and schedule gym classes</p>
        </div>
        <button onclick="openModal()" 
                class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-3 rounded-xl shadow transition">
            + Add New Class
        </button>
    </div>

    <?php if ($error): ?>
        <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 rounded-xl mb-6">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 rounded-xl mb-6">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <!-- FILTERS -->
    <form method="GET" class="bg-white p-6 rounded-2xl shadow mb-8 grid gap-4 md:grid-cols-3">
        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>"
               placeholder="Search by class name or instructor..."
               class="px-4 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
        
        <input type="date" name="filter_date" value="<?= htmlspecialchars($filter_date) ?>"
               class="px-4 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
        
        <button type="submit" class="bg-gray-800 hover:bg-gray-900 text-white rounded-xl transition">
            Filter
        </button>
    </form>

    <!-- CLASS CARDS -->
    <?php if (empty($classes)): ?>
        <div class="text-center py-12 text-gray-500">
            No upcoming classes found matching your criteria.
        </div>
    <?php else: ?>
    <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
    <?php foreach ($classes as $class): 
        $start = new DateTime($class['start_time']);
        $end   = new DateTime($class['end_time']);
        $interval = $start->diff($end);
        $duration = ($interval->h ? $interval->h . 'h ' : '') . $interval->i . 'min';
    ?>
        <div class="bg-white rounded-2xl shadow hover:shadow-xl transition overflow-hidden">
            <div class="bg-gradient-to-r from-indigo-600 to-blue-600 text-white p-6">
                <h3 class="text-xl font-bold"><?= htmlspecialchars($class['name']) ?></h3>
                <p class="opacity-90 mt-1"><?= htmlspecialchars($class['instructor']) ?></p>
            </div>

            <div class="p-6 space-y-3">
                <p class="text-gray-700"><?= htmlspecialchars($class['description'] ?: 'No description provided.') ?></p>
                
                <div class="grid grid-cols-2 gap-2 text-sm">
                    <div><strong>Date:</strong><br><?= date('F j, Y', strtotime($class['schedule_date'])) ?></div>
                    <div><strong>Time:</strong><br><?= $start->format('g:i A') ?> – <?= $end->format('g:i A') ?></div>
                    <div><strong>Duration:</strong><br><?= $duration ?></div>
                    <div><strong>Capacity:</strong><br><?= $class['capacity'] ?> spots</div>
                </div>

                <p class="text-xl font-bold text-green-600 mt-4">
                    ₱<?= number_format($class['price'], 2) ?>
                </p>

                <div class="flex gap-3 mt-6">
                    <button onclick='openModal(<?= json_encode($class, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                            class="flex-1 bg-blue-600 hover:bg-blue-700 text-white py-2.5 rounded-lg transition">
                        Edit
                    </button>

                    <?php if ($is_admin): ?>
                    <form method="POST" onsubmit="return confirm('Delete this class permanently?')" class="flex-1">
                        <input type="hidden" name="class_id" value="<?= $class['id'] ?>">
                        <button type="submit" name="delete_class"
                                class="w-full bg-red-600 hover:bg-red-700 text-white py-2.5 rounded-lg transition">
                            Delete
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>

</div>
</main>

<!-- ── MODAL ──────────────────────────────────────────────── -->
<div id="classModal" class="hidden fixed inset-0 bg-black/60 flex items-center justify-center z-50 px-4">
    <div class="bg-white rounded-2xl p-6 md:p-8 w-full max-w-2xl max-h-[90vh] overflow-y-auto">
        <h2 id="modalTitle" class="text-2xl font-bold mb-6">Add New Class</h2>

        <form method="POST" id="classForm">
            <input type="hidden" name="class_id" id="class_id">

            <div class="grid md:grid-cols-2 gap-5">
                <div class="md:col-span-2">
                    <input name="name" id="name" required 
                           placeholder="Class name (e.g. Yoga Flow, HIIT Blast)" 
                           class="w-full border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <input name="instructor" id="instructor" required placeholder="Instructor name" 
                       class="border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">

                <input name="price" id="price" type="number" step="0.01" min="0" value="0" required 
                       class="border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">

                <input name="capacity" id="capacity" type="number" min="1" value="20" required 
                       class="border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">

                <input name="schedule_date" id="schedule_date" type="date" required 
                       class="border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">

                <input name="start_time" id="start_time" type="time" required 
                       class="border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">

                <input name="end_time" id="end_time" type="time" required 
                       class="border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">

                <select name="recurring" id="recurring" 
                        class="border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="none">One-time event</option>
                    <option value="weekly">Weekly recurring</option>
                    <option value="monthly">Monthly recurring</option>
                </select>

                <textarea name="description" id="description" rows="4" 
                          placeholder="Class description, level, what to bring, etc..." 
                          class="border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 md:col-span-2"></textarea>
            </div>

            <div class="flex flex-col sm:flex-row gap-4 mt-8">
                <button name="save_class" 
                        class="flex-1 bg-blue-600 hover:bg-blue-700 text-white py-3 rounded-xl font-medium transition">
                    Save Class
                </button>
                <button type="button" onclick="closeModal()" 
                        class="flex-1 bg-gray-200 hover:bg-gray-300 py-3 rounded-xl transition">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(classData = null) {
    const modal = document.getElementById('classModal');
    const form  = document.getElementById('classForm');
    const title = document.getElementById('modalTitle');

    modal.classList.remove('hidden');
    form.reset();

    if (classData) {
        title.textContent = 'Edit Class';
        document.getElementById('class_id').value      = classData.id || '';
        document.getElementById('name').value          = classData.name || '';
        document.getElementById('description').value   = classData.description || '';
        document.getElementById('price').value         = classData.price || '0';
        document.getElementById('instructor').value    = classData.instructor || '';
        document.getElementById('schedule_date').value = classData.schedule_date || '';
        document.getElementById('start_time').value    = classData.start_time || '';
        document.getElementById('end_time').value      = classData.end_time || '';
        document.getElementById('capacity').value      = classData.capacity || '20';
        document.getElementById('recurring').value     = classData.recurring || 'none';
    } else {
        title.textContent = 'Add New Class';
        document.getElementById('schedule_date').value = new Date().toISOString().split('T')[0];
    }
}

function closeModal() {
    document.getElementById('classModal').classList.add('hidden');
}

// Optional: close modal when clicking outside
document.getElementById('classModal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});
</script>

<?php require '../includes/footer.php'; ?>
