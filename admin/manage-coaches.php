<?php
// manage-coaches.php - Admin Coach Management (Super Red Metallic Fitness Gym)
// Features: profile photo, big specialty image, verified badge, reorder, CSRF, SweetAlert, etc.
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

// ────────────────────────────────────────────────
// Constants & Configuration
// ────────────────────────────────────────────────
define('COACH_UPLOAD_DIR', $_SERVER['DOCUMENT_ROOT'] . '/uploads/coaches/');
define('COACH_UPLOAD_URL', '/uploads/coaches/');
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB
define('ALLOWED_EXT', ['jpg', 'jpeg', 'png', 'webp']);

if (!is_dir(COACH_UPLOAD_DIR)) {
    mkdir(COACH_UPLOAD_DIR, 0755, true);
}

// CSRF protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Pagination
$per_page = 10;
$page     = max(1, (int)($_GET['page'] ?? 1));
$offset   = ($page - 1) * $per_page;

$total = $pdo->query("SELECT COUNT(*) FROM coaches")->fetchColumn();
$pages = ceil($total / $per_page);

// ────────────────────────────────────────────────
// Handle POST actions
// ────────────────────────────────────────────────
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6">Security error: Invalid CSRF token.</div>';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'save_coach') {
            $id             = (int)($_POST['id'] ?? 0);
            $name           = trim($_POST['name'] ?? '');
            $role           = trim($_POST['role'] ?? '');
            $bio            = trim($_POST['bio'] ?? '');
            $facebook       = trim($_POST['facebook'] ?? '');
            $instagram      = trim($_POST['instagram'] ?? '');
            $sort_order     = max(1, (int)($_POST['sort_order'] ?? 50));
            $is_active      = isset($_POST['is_active']) ? 1 : 0;
            $is_verified    = isset($_POST['is_verified']) ? 1 : 0;
            $photo_path     = $_POST['existing_photo'] ?? '';
            $specialty_path = $_POST['existing_specialty_image'] ?? '';

            // Basic validation
            if (empty($name)) {
                $message = '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6">Name is required.</div>';
            } elseif (empty($role)) {
                $message = '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6">Role is required.</div>';
            } else {
                // Handle profile photo upload
                if (!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['photo'];
                    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    if (in_array($ext, ALLOWED_EXT) && $file['size'] <= MAX_FILE_SIZE) {
                        $safe_name = preg_replace('/[^a-zA-Z0-9-_]/', '', pathinfo($file['name'], PATHINFO_FILENAME));
                        $filename  = time() . '_avatar_' . substr(md5(uniqid()), 0, 8) . '_' . $safe_name . '.' . $ext;
                        $dest = COACH_UPLOAD_DIR . $filename;
                        if (move_uploaded_file($file['tmp_name'], $dest)) {
                            $photo_path = COACH_UPLOAD_URL . $filename;
                            if ($id > 0 && !empty($_POST['existing_photo'])) {
                                $old = $_SERVER['DOCUMENT_ROOT'] . $_POST['existing_photo'];
                                if (file_exists($old)) @unlink($old);
                            }
                        }
                    }
                }

                // Handle big specialty image upload
                if (!empty($_FILES['specialty_image']['name']) && $_FILES['specialty_image']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['specialty_image'];
                    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    if (in_array($ext, ALLOWED_EXT) && $file['size'] <= MAX_FILE_SIZE) {
                        $safe_name = preg_replace('/[^a-zA-Z0-9-_]/', '', pathinfo($file['name'], PATHINFO_FILENAME));
                        $filename  = time() . '_spec_' . substr(md5(uniqid()), 0, 8) . '_' . $safe_name . '.' . $ext;
                        $dest = COACH_UPLOAD_DIR . $filename;
                        if (move_uploaded_file($file['tmp_name'], $dest)) {
                            $specialty_path = COACH_UPLOAD_URL . $filename;
                            if ($id > 0 && !empty($_POST['existing_specialty_image'])) {
                                $old = $_SERVER['DOCUMENT_ROOT'] . $_POST['existing_specialty_image'];
                                if (file_exists($old)) @unlink($old);
                            }
                        }
                    }
                }

                if (empty($message)) {
                    if ($id > 0) {
                        $stmt = $pdo->prepare("
                            UPDATE coaches 
                            SET name = ?, role = ?, bio = ?, photo = ?, specialty_image = ?, 
                                facebook = ?, instagram = ?, sort_order = ?, is_active = ?, is_verified = ?, 
                                updated_at = NOW()
                            WHERE id = ?
                        ");
                        $stmt->execute([$name, $role, $bio, $photo_path, $specialty_path, $facebook, $instagram, $sort_order, $is_active, $is_verified, $id]);
                        $message = '<div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6">Coach updated successfully.</div>';
                    } else {
                        $stmt = $pdo->prepare("
                            INSERT INTO coaches 
                            (name, role, bio, photo, specialty_image, facebook, instagram, sort_order, is_active, is_verified, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                        ");
                        $stmt->execute([$name, $role, $bio, $photo_path, $specialty_path, $facebook, $instagram, $sort_order, $is_active, $is_verified]);
                        $message = '<div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6">Coach added successfully.</div>';
                    }

                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                }
            }
        }

        // ── Reordering ───────────────────────────────────────────────
        elseif ($action === 'update_order') {
            $data = json_decode(file_get_contents('php://input'), true);
            if (isset($data['items']) && is_array($data['items'])) {
                $stmt = $pdo->prepare("UPDATE coaches SET sort_order = ? WHERE id = ?");
                $pdo->beginTransaction();
                try {
                    foreach ($data['items'] as $item) {
                        $stmt->execute([(int)$item['sort'], (int)$item['id']]);
                    }
                    $pdo->commit();
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true]);
                    exit;
                } catch (Exception $e) {
                    $pdo->rollBack();
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false]);
                    exit;
                }
            }
        }
    }
}

// ────────────────────────────────────────────────
// Handle Delete
// ────────────────────────────────────────────────
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = (int)$_GET['delete'];

    $stmt = $pdo->prepare("SELECT photo, specialty_image FROM coaches WHERE id = ?");
    $stmt->execute([$delete_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("DELETE FROM coaches WHERE id = ?");
    $success = $stmt->execute([$delete_id]);

    if ($success) {
        foreach (['photo', 'specialty_image'] as $key) {
            if (!empty($row[$key])) {
                $path = $_SERVER['DOCUMENT_ROOT'] . $row[$key];
                if (file_exists($path)) @unlink($path);
            }
        }
    }

    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['success' => $success]);
        exit;
    }

    $message = $success
        ? '<div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6">Coach deleted successfully.</div>'
        : '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6">Delete failed.</div>';

    header("Location: manage-coaches.php?page=$page");
    exit;
}

// ────────────────────────────────────────────────
// Fetch coaches
// ────────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT * FROM coaches 
    ORDER BY sort_order ASC, id DESC 
    LIMIT ? OFFSET ?
");
$stmt->execute([$per_page, $offset]);
$coaches = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Edit mode
$edit_coach = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM coaches WHERE id = ?");
    $stmt->execute([$edit_id]);
    $edit_coach = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<!-- Dependencies -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>


<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-7xl mx-auto">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between mb-8 gap-4">
            <h1 class="text-3xl font-bold text-gray-900">Manage Coaches</h1>
            <a href="?add=new" class="inline-flex items-center px-6 py-3 bg-red-600 hover:bg-red-700 text-white font-medium rounded-lg shadow transition">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Add Coach
            </a>
        </div>

        <?php if ($message): echo $message; endif; ?>

        <!-- Add / Edit Form -->
        <?php if (isset($_GET['add']) || $edit_coach):
            $is_edit = $edit_coach !== null;
            $coach = $edit_coach ?? [];
        ?>
            <div class="bg-white shadow rounded-xl border border-gray-200 p-6 mb-10">
                <h2 class="text-2xl font-semibold mb-6 text-gray-800">
                    <?= $is_edit ? 'Edit Coach #' . $coach['id'] : 'Add New Coach' ?>
                </h2>

                <form method="POST" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-2 gap-6" id="coach-form">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="save_coach">
                    <?php if ($is_edit): ?>
                        <input type="hidden" name="id" value="<?= $coach['id'] ?>">
                        <input type="hidden" name="existing_photo" value="<?= htmlspecialchars($coach['photo'] ?? '') ?>">
                        <input type="hidden" name="existing_specialty_image" value="<?= htmlspecialchars($coach['specialty_image'] ?? '') ?>">
                    <?php endif; ?>

                    <div class="md:col-span-2">
                        <label class="block text-gray-700 font-medium mb-2">Full Name <span class="text-red-600">*</span></label>
                        <input type="text" name="name" required value="<?= htmlspecialchars($coach['name'] ?? '') ?>"
                               class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-red-500 transition">
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-gray-700 font-medium mb-2">Role / Title <span class="text-red-600">*</span></label>
                        <input type="text" name="role" required value="<?= htmlspecialchars($coach['role'] ?? '') ?>"
                               placeholder="e.g. Head Coach, Muay Thai Specialist"
                               class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-red-500 transition">
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-gray-700 font-medium mb-2">Short Bio</label>
                        <textarea name="bio" rows="4" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-red-500 transition"><?= htmlspecialchars($coach['bio'] ?? '') ?></textarea>
                        <p class="text-sm text-gray-500 mt-1">2–4 sentences recommended</p>
                    </div>

                    <!-- Profile Photo -->
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Profile Photo (avatar)</label>
                        <div id="dropzone-photo" class="border-2 border-dashed border-gray-300 rounded-xl p-6 text-center cursor-pointer hover:border-red-500 bg-gray-50 transition">
                            <input type="file" name="photo" id="photo-input" accept="image/*" class="hidden">
                            <svg class="mx-auto h-10 w-10 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                            </svg>
                            <p class="mt-2 text-sm text-gray-600">Click or drag profile photo (square recommended)</p>
                            <p id="selected-photo" class="mt-2 text-sm text-red-600 hidden"></p>
                            <?php if ($is_edit && !empty($coach['photo'])): ?>
                                <img src="<?= htmlspecialchars($coach['photo']) ?>?v=<?= time() ?>" class="mt-4 w-24 h-24 mx-auto rounded-full object-cover shadow-md">
                            <?php endif; ?>
                            <img id="preview-photo" class="mt-4 w-24 h-24 mx-auto rounded-full object-cover hidden shadow-md">
                        </div>
                    </div>

                    <!-- Specialty Image (big) -->
                    <div class="md:col-span-2">
                        <label class="block text-gray-700 font-medium mb-2">Specialty Showcase Image <span class="text-sm font-normal text-gray-500">(large photo)</span></label>
                        <div id="dropzone-spec" class="border-2 border-dashed border-gray-300 rounded-xl p-8 text-center cursor-pointer hover:border-red-500 bg-gray-50 transition">
                            <input type="file" name="specialty_image" id="spec-input" accept="image/*" class="hidden">
                            <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <p class="mt-3 text-gray-600">Upload big specialty photo (1200×800 or wider recommended)</p>
                            <p class="text-sm text-gray-500 mt-1">max 5MB • JPG/PNG/WEBP</p>
                            <p id="selected-spec" class="mt-3 text-sm text-red-600 font-medium hidden"></p>
                            <?php if ($is_edit && !empty($coach['specialty_image'])): ?>
                                <img src="<?= htmlspecialchars($coach['specialty_image']) ?>?v=<?= time() ?>" class="mt-6 max-h-64 w-full object-cover rounded-lg shadow-md">
                            <?php endif; ?>
                            <img id="preview-spec" class="mt-6 max-h-64 w-full object-cover rounded-lg shadow-md hidden">
                        </div>
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Facebook URL</label>
                        <input type="url" name="facebook" value="<?= htmlspecialchars($coach['facebook'] ?? '') ?>"
                               placeholder="https://facebook.com/..." class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500">
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Instagram Username</label>
                        <div class="flex">
                            <span class="inline-flex items-center px-3 bg-gray-100 border border-r-0 border-gray-300 rounded-l-lg text-gray-500">@</span>
                            <input type="text" name="instagram" value="<?= htmlspecialchars($coach['instagram'] ?? '') ?>"
                                   placeholder="username" class="flex-1 px-4 py-3 border border-gray-300 rounded-r-lg focus:ring-2 focus:ring-red-500">
                        </div>
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Display Order</label>
                        <input type="number" name="sort_order" min="1" value="<?= htmlspecialchars($coach['sort_order'] ?? 50) ?>"
                               class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500">
                    </div>

                    <div class="flex items-center gap-6">
                        <div class="flex items-center">
                            <input type="checkbox" name="is_active" id="is_active" value="1" class="h-5 w-5 text-red-600 focus:ring-red-500 border-gray-300 rounded"
                                   <?= (!$is_edit || $coach['is_active']) ? 'checked' : '' ?>>
                            <label for="is_active" class="ml-2 text-gray-700 font-medium">Active</label>
                        </div>

                        <div class="flex items-center">
                            <input type="checkbox" name="is_verified" id="is_verified" value="1" class="h-5 w-5 text-blue-600 focus:ring-blue-500 border-gray-300 rounded"
                                   <?= ($is_edit && $coach['is_verified']) ? 'checked' : '' ?>>
                            <label for="is_verified" class="ml-2 text-gray-700 font-medium">Verified Coach</label>
                        </div>
                    </div>

                    <div class="md:col-span-2 flex gap-4 mt-6">
                        <button type="submit" class="px-8 py-3 bg-red-600 hover:bg-red-700 text-white font-medium rounded-lg shadow transition">
                            <?= $is_edit ? 'Update Coach' : 'Save Coach' ?>
                        </button>
                        <a href="manage-coaches.php" class="px-8 py-3 bg-gray-200 hover:bg-gray-300 text-gray-800 font-medium rounded-lg transition" id="cancel-btn">
                            Cancel
                        </a>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- Coaches List -->
        <div class="bg-white shadow rounded-xl border border-gray-200 overflow-hidden">
            <div class="p-6 border-b">
                <h2 class="text-xl font-semibold text-gray-800">Current Coaches (drag to reorder)</h2>
            </div>

            <div id="sortable-list" class="divide-y divide-gray-100">
                <?php if (empty($coaches)): ?>
                    <div class="p-12 text-center text-gray-500">No coaches added yet.</div>
                <?php else: ?>
                    <?php foreach ($coaches as $coach): ?>
                        <div class="p-5 flex flex-col sm:flex-row sm:items-center gap-5 hover:bg-gray-50 transition group" data-id="<?= $coach['id'] ?>">
                            <div class="cursor-move text-gray-400 hover:text-gray-600 self-start sm:self-center">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16"/>
                                </svg>
                            </div>

                            <div class="relative flex-shrink-0">
                                <img src="<?= htmlspecialchars($coach['photo'] ?: '/assets/placeholder-coach.jpg') ?>?v=<?= time() ?>"
                                     class="w-16 h-16 rounded-full object-cover border-2 border-gray-100 shadow-sm">
                                <?php if (!$coach['is_active']): ?>
                                    <div class="absolute inset-0 bg-black bg-opacity-40 rounded-full flex items-center justify-center text-xs text-white font-bold">HIDDEN</div>
                                <?php endif; ?>
                            </div>

                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <div class="font-medium text-gray-900 truncate"><?= htmlspecialchars($coach['name']) ?></div>
                                    <?php if ($coach['is_verified']): ?>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                            <svg class="w-3.5 h-3.5 mr-1" fill="currentColor" viewBox="0 0 20 20">
                                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM4.5 7.5a.5.5 0 011 0v5a.5.5 0 01-1 0v-5zm3 0a.5.5 0 011 0v5a.5.5 0 01-1 0v-5z" clip-rule="evenodd"/>
                                                <path d="M10 5a5 5 0 015 5v5a5 5 0 01-10 0v-5a5 5 0 015-5z"/>
                                            </svg>
                                            Verified
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-sm text-red-600"><?= htmlspecialchars($coach['role']) ?></div>
                            </div>

                            <?php if (!empty($coach['specialty_image'])): ?>
                                <div class="hidden sm:block flex-shrink-0">
                                    <img src="<?= htmlspecialchars($coach['specialty_image']) ?>?v=<?= time() ?>"
                                         class="w-32 h-20 object-cover rounded shadow-sm border border-gray-200">
                                </div>
                            <?php endif; ?>

                            <div class="flex items-center gap-4 sm:ml-auto whitespace-nowrap">
                                <a href="?edit=<?= $coach['id'] ?>" class="text-red-600 hover:text-red-800 font-medium">Edit</a>
                                <button type="button" class="text-red-600 hover:text-red-800 font-medium delete-btn"
                                        data-id="<?= $coach['id'] ?>"
                                        data-name="<?= htmlspecialchars($coach['name']) ?>">Delete</button>
                            </div>

                            <?php if (!empty($coach['specialty_image'])): ?>
                                <div class="sm:hidden w-full mt-3">
                                    <img src="<?= htmlspecialchars($coach['specialty_image']) ?>?v=<?= time() ?>"
                                         class="w-full h-40 object-cover rounded shadow-sm">
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Pagination -->
        <?php if ($pages > 1): ?>
            <div class="flex justify-center gap-2 mt-8 flex-wrap">
                <?php for ($i = 1; $i <= $pages; $i++): ?>
                    <a href="?page=<?= $i ?>" class="px-4 py-2 rounded-lg font-medium <?= $page === $i ? 'bg-red-600 text-white' : 'bg-gray-100 hover:bg-gray-200 text-gray-700' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>

    </div>
</main>

<script>
// ────────────────────────────────────────────────
// Image Preview (both dropzones)
// ────────────────────────────────────────────────
function setupDropzone(dropId, inputId, previewId, nameId) {
    const drop = document.getElementById(dropId);
    const input = document.getElementById(inputId);
    const preview = document.getElementById(previewId);
    const nameEl = document.getElementById(nameId);

    if (!drop || !input) return;

    drop.addEventListener('click', () => input.click());

    ['dragover', 'dragenter'].forEach(evt => drop.addEventListener(evt, e => {
        e.preventDefault();
        drop.classList.add('border-red-500', 'bg-red-50');
    }));

    ['dragleave', 'drop'].forEach(evt => drop.addEventListener(evt, e => {
        e.preventDefault();
        drop.classList.remove('border-red-500', 'bg-red-50');
    }));

    drop.addEventListener('drop', e => {
        e.preventDefault();
        const file = e.dataTransfer.files[0];
        if (file && file.type.startsWith('image/')) handleFile(file, preview, nameEl);
    });

    input.addEventListener('change', e => {
        const file = e.target.files[0];
        if (file && file.type.startsWith('image/')) handleFile(file, preview, nameEl);
    });
}

function handleFile(file, preview, nameEl) {
    if (file.size > 5 * 1024 * 1024) {
        alert('File too large (max 5MB)');
        return;
    }

    nameEl.textContent = `Selected: ${file.name}`;
    nameEl.classList.remove('hidden');

    const reader = new FileReader();
    reader.onload = e => {
        preview.src = e.target.result;
        preview.classList.remove('hidden');
    };
    reader.readAsDataURL(file);
}

setupDropzone('dropzone-photo', 'photo-input', 'preview-photo', 'selected-photo');
setupDropzone('dropzone-spec', 'spec-input', 'preview-spec', 'selected-spec');

// ────────────────────────────────────────────────
// Delete with SweetAlert + AJAX
// ────────────────────────────────────────────────
document.querySelectorAll('.delete-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const id = this.dataset.id;
        const name = this.dataset.name || 'this coach';

        Swal.fire({
            title: 'Delete Coach?',
            html: `Are you sure you want to permanently delete <strong>"${name}"</strong>?`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#6b7280',
            confirmButtonText: 'Yes, Delete',
            cancelButtonText: 'Cancel'
        }).then(result => {
            if (result.isConfirmed) {
                Swal.showLoading();

                fetch(`?delete=${id}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        const row = btn.closest('[data-id]');
                        row.style.transition = 'all 0.4s ease-out';
                        row.style.opacity = '0';
                        row.style.transform = 'translateX(-30px)';
                        setTimeout(() => row.remove(), 400);

                        Swal.fire({
                            icon: 'success',
                            title: 'Deleted',
                            text: 'Coach has been removed.',
                            timer: 1600,
                            showConfirmButton: false
                        });
                    } else {
                        Swal.fire('Error', 'Could not delete coach.', 'error');
                    }
                })
                .catch(() => Swal.fire('Error', 'Network error occurred.', 'error'));
            }
        });
    });
});

// ────────────────────────────────────────────────
// Sortable.js Reordering
// ────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    const list = document.getElementById('sortable-list');
    if (list && list.children.length > 0 && !list.querySelector('.p-12')) {
        new Sortable(list, {
            animation: 180,
            handle: '.cursor-move',
            onEnd: function() {
                const items = Array.from(list.children).map((el, index) => ({
                    id: el.dataset.id,
                    sort: index + 1
                }));

                fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ action: 'update_order', items })
                })
                .then(r => r.json())
                .then(data => {
                    if (!data.success) {
                        Swal.fire('Error', 'Failed to save new order.', 'error');
                    }
                })
                .catch(() => Swal.fire('Error', 'Connection failed.', 'error'));
            }
        });
    }
});

// ────────────────────────────────────────────────
// Unsaved changes warning
// ────────────────────────────────────────────────
let formDirty = false;
const form = document.getElementById('coach-form');

if (form) {
    form.querySelectorAll('input, textarea').forEach(el => {
        el.addEventListener('input', () => formDirty = true);
        el.addEventListener('change', () => formDirty = true);
    });

    document.getElementById('cancel-btn')?.addEventListener('click', e => {
        if (formDirty) {
            e.preventDefault();
            Swal.fire({
                title: 'You have unsaved changes',
                text: 'Discard changes and leave?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Yes, Discard',
                cancelButtonText: 'Stay'
            }).then(r => {
                if (r.isConfirmed) window.location = e.currentTarget.href;
            });
        }
    });

    window.addEventListener('beforeunload', e => {
        if (formDirty) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
}
</script>

<?php require '../includes/footer.php'; ?>