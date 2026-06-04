<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';
//good

// Access control
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

$is_admin = $_SESSION['user_role'] === 'admin';

$success = '';
$error   = '';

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

    // Validation
    if (empty($name) || empty($schedule_date) || empty($start_time) || empty($end_time)) {
        $error = "Required fields missing (name, date, start time, end time).";
    } elseif (strtotime($end_time) <= strtotime($start_time)) {
        $error = "End time must be after start time.";
    } elseif ($capacity < 1) {
        $error = "Capacity must be at least 1.";
    } elseif ($price < 0) {
        $error = "Price cannot be negative.";
    } else {
        try {
            if ($class_id) {
                // UPDATE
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
                // INSERT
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
                $success = "New class added successfully.";

                // Optional: notify members (kept as-is, but consider moving to a queue/job in production)
                try {
                    $members = $pdo->query("
                        SELECT id FROM users 
                        WHERE role = 'member' 
                        AND (status IS NULL OR status = 'active')
                    ")->fetchAll(PDO::FETCH_COLUMN);

                    if ($members) {
                        $class_date_fmt = date('F j, Y', strtotime($schedule_date));
                        $time_range = (new DateTime($start_time))->format('g:i A') . ' – ' .
                                      (new DateTime($end_time))->format('g:i A');
                        $title   = "New Class: $name";
                        $message = "A new class '$name' led by $instructor is now scheduled for $class_date_fmt at $time_range.\n"
                                 . "Capacity: $capacity | Price: ₱" . number_format($price, 2);

                        $notif_stmt = $pdo->prepare("
                            INSERT INTO notifications (user_id, title, message, type, is_read, created_at)
                            VALUES (?, ?, ?, 'info', 0, NOW())
                        ");
                        foreach ($members as $uid) {
                            $notif_stmt->execute([$uid, $title, $message]);
                        }
                    }
                } catch (Exception $e) {
                    error_log("Notification failed: " . $e->getMessage());
                }
            }
        } catch (PDOException $e) {
            $error = "Database error occurred.";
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
        error_log($e->getMessage());
    }
}

// ────────────────────────────────────────────────
// FETCH FILTERS & CLASSES
// ────────────────────────────────────────────────
$search       = trim($_GET['search']       ?? '');
$filter_month = trim($_GET['filter_month'] ?? '');
$filter_date  = trim($_GET['filter_date']  ?? '');

// Build WHERE clause
$where  = [];
$params = [];

if ($search !== '') {
    $where[] = "(name LIKE ? OR instructor LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

// Month filter takes priority over single date
if ($filter_month !== '') {
   $where[] = "DATE_FORMAT(schedule_date, '%Y-%m') = ? COLLATE utf8mb4_unicode_ci";
    $params[] = $filter_month;
} elseif ($filter_date !== '') {
    $where[] = "schedule_date = ?";
    $params[] = $filter_date;
} else {
    // Default: future classes only
    $where[] = "schedule_date >= CURDATE()";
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

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-7xl mx-auto">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-8">
            <div>
                <h1 class="text-3xl lg:text-4xl font-bold">Manage Classes</h1>
                <?php
                $subtitle = "Create, edit and schedule gym classes";
                if ($filter_month) {
                    $subtitle = "Classes in " . date('F Y', strtotime($filter_month . '-01'));
                } elseif ($filter_date) {
                    $subtitle = "Classes on " . date('F j, Y', strtotime($filter_date));
                } elseif ($search) {
                    $subtitle = "Search results for “" . htmlspecialchars($search) . "”";
                } else {
                    $subtitle = "Upcoming classes";
                }
                ?>
                <p class="text-gray-600 mt-1"><?= $subtitle ?></p>
            </div>
            <button onclick="openModal()"
                    class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-3 rounded-xl shadow transition font-medium">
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
        <form method="GET" class="bg-white p-6 rounded-2xl shadow mb-8 grid gap-5 md:grid-cols-4">
            <div>
                <label for="search" class="block mb-1.5 text-sm font-medium text-gray-700">Search</label>
                <input type="text" name="search" id="search"
                       value="<?= htmlspecialchars($search) ?>"
                       placeholder="Class name or instructor..."
                       class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label for="filter_month" class="block mb-1.5 text-sm font-medium text-gray-700">Month</label>
                <input type="month" name="filter_month" id="filter_month"
                       value="<?= htmlspecialchars($filter_month) ?>"
                       class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label for="filter_date" class="block mb-1.5 text-sm font-medium text-gray-700">Exact date (optional)</label>
                <input type="date" name="filter_date" id="filter_date"
                       value="<?= htmlspecialchars($filter_date) ?>"
                       class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div class="flex items-end gap-3">
                <button type="submit" class="flex-1 bg-gray-800 hover:bg-gray-900 text-white py-3 rounded-xl font-medium transition">
                    Filter
                </button>
                <a href="?" class="text-gray-600 hover:text-gray-800 text-sm underline whitespace-nowrap">
                    Clear
                </a>
            </div>
        </form>

        <!-- CLASS CARDS -->
        <?php if (empty($classes)): ?>
            <div class="text-center py-16 text-gray-500 bg-gray-50 rounded-2xl">
                No classes found matching your criteria.
            </div>
        <?php else: ?>
            <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
            <?php foreach ($classes as $class):
                $start    = new DateTime($class['start_time']);
                $end      = new DateTime($class['end_time']);
                $interval = $start->diff($end);
                $duration = ($interval->h ? $interval->h . 'h ' : '') . $interval->i . 'min';
            ?>
                <div class="bg-white rounded-2xl shadow hover:shadow-xl transition overflow-hidden">
                    <div class="bg-gradient-to-r from-indigo-600 to-blue-600 text-white p-6">
                        <h3 class="text-xl font-bold"><?= htmlspecialchars($class['name']) ?></h3>
                        <p class="opacity-90 mt-1"><?= htmlspecialchars($class['instructor']) ?></p>
                    </div>
                    <div class="p-6 space-y-4">
                        <p class="text-gray-700"><?= htmlspecialchars($class['description'] ?: 'No description provided.') ?></p>

                        <div class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                            <div><strong>Date:</strong><br><?= date('F j, Y', strtotime($class['schedule_date'])) ?></div>
                            <div><strong>Time:</strong><br><?= $start->format('g:i A') ?> – <?= $end->format('g:i A') ?></div>
                            <div><strong>Duration:</strong><br><?= $duration ?></div>
                            <div><strong>Capacity:</strong><br><?= $class['capacity'] ?> spots</div>
                        </div>

                        <p class="text-lg font-bold text-green-600 mt-2">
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
                    <label for="name" class="block mb-1 font-medium text-gray-700">Class Name *</label>
                    <input name="name" id="name" required placeholder="e.g. Yoga Flow, HIIT Blast"
                           class="w-full border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label for="instructor" class="block mb-1 font-medium text-gray-700">Instructor *</label>
                    <input name="instructor" id="instructor" required
                           class="w-full border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label for="price" class="block mb-1 font-medium text-gray-700">Price (₱) *</label>
                    <input name="price" id="price" type="number" step="0.01" min="0" value="0" required
                           class="w-full border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label for="capacity" class="block mb-1 font-medium text-gray-700">Max Capacity *</label>
                    <input name="capacity" id="capacity" type="number" min="1" value="20" required
                           class="w-full border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label for="schedule_date" class="block mb-1 font-medium text-gray-700">Date *</label>
                    <input name="schedule_date" id="schedule_date" type="date" required
                           class="w-full border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label for="start_time" class="block mb-1 font-medium text-gray-700">Start Time *</label>
                    <input name="start_time" id="start_time" type="time" required
                           class="w-full border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label for="end_time" class="block mb-1 font-medium text-gray-700">End Time *</label>
                    <input name="end_time" id="end_time" type="time" required
                           class="w-full border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label for="recurring" class="block mb-1 font-medium text-gray-700">Recurrence</label>
                    <select name="recurring" id="recurring"
                            class="w-full border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="none">One-time</option>
                        <option value="weekly">Weekly</option>
                        <option value="monthly">Monthly</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label for="description" class="block mb-1 font-medium text-gray-700">Description</label>
                    <textarea name="description" id="description" rows="4"
                              placeholder="Class level, intensity, what to bring, target audience..."
                              class="w-full border border-gray-300 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row gap-4 mt-8">
                <button name="save_class"
                        class="flex-1 bg-blue-600 hover:bg-blue-700 text-white py-3 rounded-xl font-medium transition">
                    Save Class
                </button>
                <button type="button" onclick="closeModal()"
                        class="flex-1 bg-gray-200 hover:bg-gray-300 py-3 rounded-xl transition font-medium">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(classData = null) {
    document.getElementById('classModal').classList.remove('hidden');
    const form = document.getElementById('classForm');
    form.reset();

    const title = document.getElementById('modalTitle');
    if (classData) {
        title.textContent = 'Edit Class';
        document.getElementById('class_id').value      = classData.id || '';
        document.getElementById('name').value          = classData.name || '';
        document.getElementById('description').value   = classData.description || '';
        document.getElementById('price').value         = classData.price ?? '0';
        document.getElementById('instructor').value    = classData.instructor || '';
        document.getElementById('capacity').value      = classData.capacity ?? '20';
        document.getElementById('schedule_date').value = classData.schedule_date || '';
        document.getElementById('start_time').value    = (classData.start_time || '').slice(0,5);
        document.getElementById('end_time').value      = (classData.end_time || '').slice(0,5);
        document.getElementById('recurring').value     = classData.recurring || 'none';
    } else {
        title.textContent = 'Add New Class';
        document.getElementById('schedule_date').value = new Date().toISOString().split('T')[0];
        document.getElementById('capacity').value = '20';
        document.getElementById('price').value = '0';
        document.getElementById('recurring').value = 'none';
    }
}

function closeModal() {
    document.getElementById('classModal').classList.add('hidden');
}

document.getElementById('classModal').addEventListener('click', e => {
    if (e.target === e.currentTarget) closeModal();
});
</script>

<?php require '../includes/footer.php'; ?>