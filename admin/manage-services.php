<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

if (!in_array($_SESSION['user_role'], ['admin'])) {
    header('Location: ../login.php');
    exit;
}

// Handle form submissions (Add / Edit)
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $service_title = trim($_POST['service_title'] ?? '');
    $service_desc  = trim($_POST['service_desc'] ?? '');
    $sort_order    = (int)($_POST['sort_order'] ?? 10);
    $id            = isset($_POST['id']) ? (int)$_POST['id'] : 0;

    if (empty($service_title) || empty($service_desc)) {
        $message = '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6">Service title and description are required.</div>';
    } else {
        if ($id > 0) {
            // UPDATE
            $stmt = $pdo->prepare("
                UPDATE services 
                SET service_title = ?, service_desc = ?, sort_order = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$service_title, $service_desc, $sort_order, $id]);
            $message = '<div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6">Service updated successfully.</div>';
        } else {
            // INSERT
            $stmt = $pdo->prepare("
                INSERT INTO services 
                (service_title, service_desc, sort_order, created_at, updated_at)
                VALUES (?, ?, ?, NOW(), NOW())
            ");
            $stmt->execute([$service_title, $service_desc, $sort_order]);
            $message = '<div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6">New service added successfully.</div>';
        }
    }
}

// Handle delete
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = (int)$_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM services WHERE id = ?");
    $stmt->execute([$delete_id]);
    $message = '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6">Service deleted successfully.</div>';
}

// Fetch all services, sorted
$stmt = $pdo->query("SELECT * FROM services ORDER BY sort_order ASC, id DESC");
$services = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Edit mode
$edit_service = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM services WHERE id = ?");
    $stmt->execute([$edit_id]);
    $edit_service = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full min-h-screen">
    <div class="max-w-7xl mx-auto py-6">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between mb-8 gap-4">
            <h1 class="text-3xl font-bold text-gray-800">Services Management</h1>
            <a href="?add=new" class="bg-indigo-600 hover:bg-indigo-700 text-white px-6 py-3 rounded-lg font-medium transition shadow-sm">
                + Add New Service
            </a>
        </div>

        <?php if ($message): echo $message; endif; ?>

        <!-- Form: Add / Edit -->
        <?php if (isset($_GET['add']) || $edit_service): 
            $is_edit = $edit_service !== null;
            $service = $edit_service ?? [];
        ?>
            <div class="bg-white shadow-md rounded-xl p-6 mb-10 border border-gray-200">
                <h2 class="text-2xl font-semibold mb-6">
                    <?= $is_edit ? 'Edit Service #' . $service['id'] : 'Add New Service' ?>
                </h2>

                <form method="POST" class="grid grid-cols-1 gap-6">
                    <?php if ($is_edit): ?>
                        <input type="hidden" name="id" value="<?= $service['id'] ?>">
                    <?php endif; ?>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Service Title <span class="text-red-600">*</span></label>
                        <input type="text" name="service_title" required 
                               value="<?= htmlspecialchars($service['service_title'] ?? '') ?>" 
                               placeholder="e.g. Residential Plumbing, Emergency Repairs, Pipe Installation"
                               class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Description <span class="text-red-600">*</span></label>
                        <textarea name="service_desc" rows="6" required 
                                  class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                  placeholder="Detailed description of the service (what it includes, benefits, etc.)"><?= htmlspecialchars($service['service_desc'] ?? '') ?></textarea>
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Display Order</label>
                        <input type="number" name="sort_order" min="0" 
                               value="<?= htmlspecialchars($service['sort_order'] ?? 10) ?>" 
                               class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <p class="text-sm text-gray-500 mt-1">Lower numbers appear first in the list.</p>
                    </div>

                    <div class="flex gap-4 mt-6">
                        <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white px-8 py-3 rounded-lg font-medium transition">
                            <?= $is_edit ? 'Update Service' : 'Save Service' ?>
                        </button>
                        <a href="manage-services.php" class="bg-gray-300 hover:bg-gray-400 px-8 py-3 rounded-lg font-medium transition">
                            Cancel
                        </a>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- List of services -->
        <div class="bg-white shadow-md rounded-xl overflow-hidden border border-gray-200">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Order</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Service Title</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description Preview</th>
                            <th class="px-6 py-4 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($services)): ?>
                            <tr>
                                <td colspan="4" class="px-6 py-10 text-center text-gray-500">
                                    No services added yet. Create your first service!
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($services as $svc): ?>
                                <tr class="hover:bg-gray-50 transition">
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                                        <?= $svc['sort_order'] ?>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="text-sm font-medium text-gray-900"><?= htmlspecialchars($svc['service_title']) ?></div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="text-sm text-gray-600 line-clamp-3 max-w-2xl">
                                            <?= htmlspecialchars(substr($svc['service_desc'], 0, 180)) . (strlen($svc['service_desc']) > 180 ? '...' : '') ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                        <a href="?edit=<?= $svc['id'] ?>" class="text-indigo-600 hover:text-indigo-900 mr-4">
                                            Edit
                                        </a>
                                        <a href="?delete=<?= $svc['id'] ?>" 
                                           onclick="return confirm('Delete this service? This action cannot be undone.');"
                                           class="text-red-600 hover:text-red-900">
                                            Delete
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</main>

<?php require '../includes/footer.php'; ?>