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
    $title       = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $sort_order  = (int)($_POST['sort_order'] ?? 10);
    $id          = isset($_POST['id']) ? (int)$_POST['id'] : 0;

    if (empty($title) || empty($description)) {
        $message = '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6">Title and description are required.</div>';
    } else {
        if ($id > 0) {
            // UPDATE
            $stmt = $pdo->prepare("
                UPDATE why_us 
                SET title = ?, description = ?, sort_order = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$title, $description, $sort_order, $id]);
            $message = '<div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6">Benefit block updated successfully.</div>';
        } else {
            // INSERT
            $stmt = $pdo->prepare("
                INSERT INTO why_us 
                (title, description, sort_order, created_at, updated_at)
                VALUES (?, ?, ?, NOW(), NOW())
            ");
            $stmt->execute([$title, $description, $sort_order]);
            $message = '<div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6">New benefit block added successfully.</div>';
        }
    }
}

// Handle delete
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = (int)$_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM why_us WHERE id = ?");
    $stmt->execute([$delete_id]);
    $message = '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6">Benefit block deleted successfully.</div>';
}

// Fetch all blocks, sorted
$stmt = $pdo->query("SELECT * FROM why_us ORDER BY sort_order ASC, id DESC");
$blocks = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Edit mode
$edit_block = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM why_us WHERE id = ?");
    $stmt->execute([$edit_id]);
    $edit_block = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full min-h-screen">
    <div class="max-w-7xl mx-auto py-6">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between mb-8 gap-4">
            <h1 class="text-3xl font-bold text-gray-800">Why Choose Us / Benefits Management</h1>
            <a href="?add=new" class="bg-indigo-600 hover:bg-indigo-700 text-white px-6 py-3 rounded-lg font-medium transition shadow-sm">
                + Add New Benefit
            </a>
        </div>

        <?php if ($message): echo $message; endif; ?>

        <!-- Form: Add / Edit -->
        <?php if (isset($_GET['add']) || $edit_block): 
            $is_edit = $edit_block !== null;
            $block = $edit_block ?? [];
        ?>
            <div class="bg-white shadow-md rounded-xl p-6 mb-10 border border-gray-200">
                <h2 class="text-2xl font-semibold mb-6">
                    <?= $is_edit ? 'Edit Benefit Block #' . $block['id'] : 'Add New Benefit Block' ?>
                </h2>

                <form method="POST" id="benefitForm" class="grid grid-cols-1 gap-6">
                    <?php if ($is_edit): ?>
                        <input type="hidden" name="id" value="<?= $block['id'] ?>">
                    <?php endif; ?>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Title <span class="text-red-600">*</span></label>
                        <input type="text" name="title" required 
                               value="<?= htmlspecialchars($block['title'] ?? '') ?>" 
                               placeholder="e.g. Fast Delivery, 24/7 Support, Best Prices"
                               class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Description <span class="text-red-600">*</span></label>
                        <textarea name="description" rows="5" required 
                                  class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                  placeholder="Explain the benefit in 1-3 sentences..."><?= htmlspecialchars($block['description'] ?? '') ?></textarea>
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Sort Order</label>
                        <input type="number" name="sort_order" min="0" 
                               value="<?= htmlspecialchars($block['sort_order'] ?? 10) ?>" 
                               class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <p class="text-sm text-gray-500 mt-1">Lower numbers appear first.</p>
                    </div>

                    <div class="flex gap-4 mt-6">
                        <button type="button" id="confirmSaveBtn"
                                class="bg-indigo-600 hover:bg-indigo-700 text-white px-8 py-3 rounded-lg font-medium transition"
                                data-action="save"
                                data-message="<?= $is_edit ? 'Update this benefit block?' : 'Save this new benefit block?' ?>">
                            <?= $is_edit ? 'Update Benefit' : 'Save New Benefit' ?>
                        </button>
                        <a href="why-us.php" class="bg-gray-300 hover:bg-gray-400 px-8 py-3 rounded-lg font-medium transition">
                            Cancel
                        </a>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- List of existing blocks -->
        <div class="bg-white shadow-md rounded-xl overflow-hidden border border-gray-200">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Sort</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Title</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description</th>
                            <th class="px-6 py-4 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($blocks)): ?>
                            <tr>
                                <td colspan="4" class="px-6 py-10 text-center text-gray-500">
                                    No benefit blocks yet. Add your first one!
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($blocks as $block): ?>
                                <tr class="hover:bg-gray-50 transition">
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                                        <?= $block['sort_order'] ?>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="text-sm font-medium text-gray-900"><?= htmlspecialchars($block['title']) ?></div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="text-sm text-gray-600 line-clamp-3 max-w-xl">
                                            <?= htmlspecialchars($block['description']) ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                        <a href="?edit=<?= $block['id'] ?>" class="text-indigo-600 hover:text-indigo-900 mr-4">
                                            Edit
                                        </a>
                                        <a href="#" 
                                           class="text-red-600 hover:text-red-900 confirm-delete"
                                           data-id="<?= $block['id'] ?>"
                                           data-title="<?= htmlspecialchars($block['title']) ?>">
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

<!-- Confirmation Modal -->
<div id="confirmModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 hidden">
    <div class="bg-white rounded-xl shadow-2xl max-w-md w-full mx-4 p-6">
        <h3 class="text-xl font-semibold text-gray-800 mb-4" id="modalTitle">Confirm Action</h3>
        <p class="text-gray-600 mb-8" id="modalMessage">Are you sure you want to proceed?</p>
        
        <div class="flex justify-end gap-4">
            <button id="modalCancel" class="px-6 py-2.5 bg-gray-200 hover:bg-gray-300 rounded-lg font-medium transition">
                Cancel
            </button>
            <button id="modalConfirm" class="px-6 py-2.5 bg-red-600 hover:bg-red-700 text-white rounded-lg font-medium transition">
                Confirm
            </button>
        </div>
    </div>
</div>

<!-- JavaScript for Modal -->
<script>
document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('confirmModal');
    const modalTitle = document.getElementById('modalTitle');
    const modalMessage = document.getElementById('modalMessage');
    const btnCancel = document.getElementById('modalCancel');
    const btnConfirm = document.getElementById('modalConfirm');

    let currentAction = null;
    let currentUrl = null;
    let currentForm = null;

    // Close modal
    function closeModal() {
        modal.classList.add('hidden');
        currentAction = null;
        currentUrl = null;
        currentForm = null;
    }

    btnCancel.addEventListener('click', closeModal);

    // Handle delete links
    document.querySelectorAll('.confirm-delete').forEach(link => {
        link.addEventListener('click', (e) => {
            e.preventDefault();
            const id = link.dataset.id;
            const title = link.dataset.title;

            modalTitle.textContent = 'Delete Benefit Block';
            modalMessage.textContent = `Are you sure you want to delete "${title}"? This action cannot be undone.`;
            btnConfirm.classList.remove('bg-green-600', 'hover:bg-green-700');
            btnConfirm.classList.add('bg-red-600', 'hover:bg-red-700');
            btnConfirm.textContent = 'Delete';

            currentAction = 'delete';
            currentUrl = `?delete=${id}`;

            modal.classList.remove('hidden');
        });
    });

    // Handle save/update button
    const saveBtn = document.getElementById('confirmSaveBtn');
    if (saveBtn) {
        saveBtn.addEventListener('click', () => {
            const action = saveBtn.dataset.action;
            const msg = saveBtn.dataset.message;

            modalTitle.textContent = action === 'save' ? 'Save Confirmation' : 'Update Confirmation';
            modalMessage.textContent = msg;
            btnConfirm.classList.remove('bg-red-600', 'hover:bg-red-700');
            btnConfirm.classList.add('bg-green-600', 'hover:bg-green-700');
            btnConfirm.textContent = 'Confirm';

            currentAction = 'save';
            currentForm = document.getElementById('benefitForm');

            modal.classList.remove('hidden');
        });
    }

    // Confirm action
    btnConfirm.addEventListener('click', () => {
        if (currentAction === 'delete' && currentUrl) {
            window.location.href = currentUrl;
        } else if (currentAction === 'save' && currentForm) {
            currentForm.submit();
        }
        closeModal();
    });

    // Close on outside click or ESC
    modal.addEventListener('click', (e) => {
        if (e.target === modal) closeModal();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeModal();
    });
});
</script>

<?php require '../includes/footer.php'; ?>