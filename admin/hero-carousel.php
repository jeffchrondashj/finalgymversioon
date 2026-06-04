<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

if (!in_array($_SESSION['user_role'] ?? '', ['admin'])) {
    header('Location: ../login.php');
    exit;
}

$upload_dir = '../uploads/hero/';
$upload_url = '/uploads/hero/'; // adjust if your public path is different
$max_size   = 5 * 1024 * 1024; // 5MB

// Pagination
$per_page = 10;
$page     = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset   = ($page - 1) * $per_page;

$total_stmt = $pdo->query("SELECT COUNT(*) FROM hero_carousel");
$total      = $total_stmt->fetchColumn();
$pages      = ceil($total / $per_page);

// ─────────────────────────────────────────────────────────────────────────────
// Handle form submissions (Add / Edit)
// ─────────────────────────────────────────────────────────────────────────────
$message = '';
$errors  = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_slide') {
    $title       = trim($_POST['title'] ?? '');
    $subtitle    = trim($_POST['subtitle'] ?? '');
    $button_text = trim($_POST['button_text'] ?? '');
    $button_link = trim($_POST['button_link'] ?? '');
    $sort_order  = filter_var($_POST['sort_order'] ?? 10, FILTER_VALIDATE_INT) ?: 10;
    $is_active   = isset($_POST['is_active']) ? 1 : 0;
    $id          = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $image_path  = $_POST['existing_image'] ?? '';

    // Server-side validation
    if (empty($title)) {
        $errors[] = "Title is required.";
    }
    if (mb_strlen($title) > 120) {
        $errors[] = "Title is too long (max 120 characters).";
    }

    if ($id === 0 && empty($_FILES['image']['name'])) {
        $errors[] = "Hero image is required when creating a new slide.";
    }

    if (!empty($button_link) && !filter_var($button_link, FILTER_VALIDATE_URL)) {
        $errors[] = "Button link must be a valid URL (or leave empty).";
    }

    if ($sort_order < 1) $sort_order = 1;

    // Image handling
    if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['image'];
        $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];

        if (!in_array($ext, $allowed)) {
            $errors[] = "Only JPG, JPEG, PNG, GIF files are allowed.";
        } elseif ($file['size'] > $max_size) {
            $errors[] = "Image file is too large (maximum 5 MB).";
        } else {
            $filename = time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            $destination = $upload_dir . $filename;

            if (move_uploaded_file($file['tmp_name'], $destination)) {
                $image_path = $upload_url . $filename;

                if ($id > 0 && !empty($_POST['existing_image'])) {
                    $old_path = $_SERVER['DOCUMENT_ROOT'] . $_POST['existing_image'];
                    if (file_exists($old_path) && is_file($old_path)) {
                        @unlink($old_path);
                    }
                }
            } else {
                $errors[] = "Failed to save uploaded image.";
            }
        }
    }

    if (empty($errors)) {
        if ($id > 0) {
            // UPDATE
            $stmt = $pdo->prepare("
                UPDATE hero_carousel
                SET title       = ?,
                    subtitle    = ?,
                    image       = ?,
                    button_text = ?,
                    button_link = ?,
                    sort_order  = ?,
                    is_active   = ?,
                    updated_at  = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$title, $subtitle, $image_path, $button_text, $button_link, $sort_order, $is_active, $id]);
            $message = '<div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded">Slide updated successfully.</div>';
        } else {
            // INSERT
            $stmt = $pdo->prepare("
                INSERT INTO hero_carousel
                (title, subtitle, image, button_text, button_link, sort_order, is_active, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$title, $subtitle, $image_path, $button_text, $button_link, $sort_order, $is_active]);
            $message = '<div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded">New slide created successfully.</div>';
        }
    } else {
        $message = '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded">';
        $message .= '<strong>Please fix the following:</strong><ul class="list-disc pl-5 mt-2">';
        foreach ($errors as $err) $message .= "<li>" . htmlspecialchars($err) . "</li>";
        $message .= '</ul></div>';
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// Handle delete
// ─────────────────────────────────────────────────────────────────────────────
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = (int)$_GET['delete'];
    $stmt = $pdo->prepare("SELECT image FROM hero_carousel WHERE id = ?");
    $stmt->execute([$delete_id]);
    $img = $stmt->fetchColumn();

    $stmt = $pdo->prepare("DELETE FROM hero_carousel WHERE id = ?");
    $stmt->execute([$delete_id]);

    if ($img) {
        $old_file = $_SERVER['DOCUMENT_ROOT'] . $img;
        if (file_exists($old_file)) @unlink($old_file);
    }

    $message = '<div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded">Slide deleted successfully.</div>';
}

// ─────────────────────────────────────────────────────────────────────────────
// Fetch slides (still sorted by sort_order)
$stmt = $pdo->prepare("
    SELECT * FROM hero_carousel
    ORDER BY sort_order ASC, id DESC
    LIMIT ? OFFSET ?
");
$stmt->execute([$per_page, $offset]);
$slides = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Edit mode
$edit_slide = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM hero_carousel WHERE id = ?");
    $stmt->execute([$edit_id]);
    $edit_slide = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full min-h-screen">
    <div class="max-w-7xl mx-auto py-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between mb-8 gap-4">
            <h1 class="text-3xl font-bold text-gray-800">Hero Carousel Management</h1>
            <a href="?add=new" class="bg-indigo-600 hover:bg-indigo-700 text-white px-6 py-3 rounded-lg font-medium transition shadow-sm">
                + Add New Slide
            </a>
        </div>

        <?php if ($message): echo $message; endif; ?>

        <!-- Add / Edit Form -->
        <?php if (isset($_GET['add']) || $edit_slide):
            $is_edit = $edit_slide !== null;
            $slide = $edit_slide ?? [];
        ?>
            <div class="bg-white shadow-md rounded-xl p-6 mb-10 border border-gray-200">
                <h2 class="text-2xl font-semibold mb-6">
                    <?= $is_edit ? 'Edit Slide #' . $slide['id'] : 'Add New Hero Slide' ?>
                </h2>

                <form method="POST" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-2 gap-6" id="slide-form">
                    <input type="hidden" name="action" value="save_slide">
                    <?php if ($is_edit): ?>
                        <input type="hidden" name="id" value="<?= $slide['id'] ?>">
                        <input type="hidden" name="existing_image" value="<?= htmlspecialchars($slide['image'] ?? '') ?>">
                    <?php endif; ?>

                    <div class="md:col-span-2">
                        <label class="block text-gray-700 font-medium mb-2">
                            Title <span class="text-red-600">*</span>
                        </label>
                        <input type="text" name="title" required minlength="3" maxlength="120"
                               value="<?= htmlspecialchars($slide['title'] ?? '') ?>"
                               class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-gray-700 font-medium mb-2">Subtitle</label>
                        <input type="text" name="subtitle" maxlength="200"
                               value="<?= htmlspecialchars($slide['subtitle'] ?? '') ?>"
                               class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-gray-700 font-medium mb-2">
                            Hero Image <?= !$is_edit ? '<span class="text-red-600">*</span>' : '' ?>
                        </label>
                        <div id="dropzone" class="border-2 border-dashed border-gray-300 rounded-lg p-6 text-center cursor-pointer hover:border-indigo-500 transition">
                            <input type="file" name="image" id="image-input" accept="image/jpeg,image/png,image/gif" class="hidden">
                            <p class="text-gray-600">Drag & drop or click to upload (JPG/PNG/GIF, max 5MB)</p>
                            <?php if ($is_edit && !empty($slide['image'])): ?>
                                <img src="<?= htmlspecialchars($slide['image']) ?>" alt="Current slide" class="mt-4 max-h-48 mx-auto rounded shadow-sm">
                            <?php endif; ?>
                            <img id="preview" class="mt-4 max-h-48 mx-auto rounded hidden object-cover">
                        </div>
                        <p id="file-error" class="text-red-600 text-sm mt-2 hidden"></p>
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Button Text (optional)</label>
                        <input type="text" name="button_text" maxlength="60"
                               value="<?= htmlspecialchars($slide['button_text'] ?? '') ?>"
                               class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Button Link (optional)</label>
                        <input type="url" name="button_link" placeholder="https://example.com"
                               value="<?= htmlspecialchars($slide['button_link'] ?? '') ?>"
                               class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Sort Order</label>
                        <input type="number" name="sort_order" min="1"
                               value="<?= htmlspecialchars($slide['sort_order'] ?? 10) ?>"
                               class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>

                    <div class="flex items-center">
                        <input type="checkbox" name="is_active" id="is_active" value="1"
                               <?= (! $is_edit || !empty($slide['is_active'])) ? 'checked' : '' ?>
                               class="h-5 w-5 text-indigo-600 focus:ring-indigo-500 border-gray-300 rounded">
                        <label for="is_active" class="ml-2 text-gray-700 font-medium">Active / Visible</label>
                    </div>

                    <div class="md:col-span-2 flex gap-4 mt-6">
                        <button type="submit" id="submit-btn"
                                class="bg-indigo-600 hover:bg-indigo-700 text-white px-8 py-3 rounded-lg font-medium transition disabled:opacity-50 disabled:cursor-not-allowed">
                            <?= $is_edit ? 'Update Slide' : 'Save New Slide' ?>
                        </button>
                        <a href="hero-carousel.php"
                           class="bg-gray-300 hover:bg-gray-400 px-8 py-3 rounded-lg font-medium transition inline-flex items-center">
                            Cancel
                        </a>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- Slides list – NO reordering -->
        <div class="bg-white shadow-md rounded-xl overflow-hidden border border-gray-200 mb-8">
            <div class="p-6 border-b">
                <h2 class="text-xl font-semibold">Current Slides</h2>
                <p class="text-sm text-gray-500 mt-1">Order is controlled by the "Sort Order" number (lower = appears first)</p>
            </div>
            <div class="divide-y divide-gray-200 min-h-[100px]">
                <?php if (empty($slides)): ?>
                    <div class="p-10 text-center text-gray-500">
                        No slides yet. Add your first slide above.
                    </div>
                <?php else: ?>
                    <?php foreach ($slides as $slide): ?>
                        <div class="p-4 flex items-center gap-4 hover:bg-gray-50 transition">
                            <img src="<?= htmlspecialchars($slide['image']) ?>" alt="" class="w-16 h-12 object-cover rounded">
                            <div class="flex-1">
                                <div class="font-medium"><?= htmlspecialchars($slide['title']) ?></div>
                                <?php if ($slide['subtitle']): ?>
                                    <div class="text-sm text-gray-500"><?= htmlspecialchars($slide['subtitle']) ?></div>
                                <?php endif; ?>
                                <div class="text-xs text-gray-600 mt-1">
                                    Sort: <?= $slide['sort_order'] ?>
                                </div>
                            </div>
                            <div>
                                <?php if ($slide['is_active']): ?>
                                    <span class="px-2 py-1 text-xs bg-green-100 text-green-800 rounded-full">Active</span>
                                <?php else: ?>
                                    <span class="px-2 py-1 text-xs bg-gray-100 text-gray-800 rounded-full">Hidden</span>
                                <?php endif; ?>
                            </div>
                            <div class="flex gap-3">
                                <a href="?edit=<?= $slide['id'] ?>" class="text-indigo-600 hover:text-indigo-800">Edit</a>
                                <a href="?delete=<?= $slide['id'] ?>"
                                   onclick="return confirm('Delete this slide permanently?');"
                                   class="text-red-600 hover:text-red-800">Delete</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Pagination -->
        <?php if ($pages > 1): ?>
            <div class="flex justify-center gap-2 mt-6 flex-wrap">
                <?php for ($i = 1; $i <= $pages; $i++): ?>
                    <a href="?page=<?= $i ?>"
                       class="px-4 py-2 rounded-lg <?= $page === $i ? 'bg-indigo-600 text-white' : 'bg-gray-200 hover:bg-gray-300' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<!-- JavaScript: only image preview + basic form validation (no Sortable) -->
<script>
const dropzone   = document.getElementById('dropzone');
const fileInput  = document.getElementById('image-input');
const preview    = document.getElementById('preview');
const errorEl    = document.getElementById('file-error');
const form       = document.getElementById('slide-form');
const submitBtn  = document.getElementById('submit-btn');
const titleInput = form?.querySelector('input[name="title"]');

function handleFile(file) {
    errorEl.classList.add('hidden');
    errorEl.textContent = '';

    if (!file.type.startsWith('image/')) {
        errorEl.textContent = 'Only image files allowed (JPG, PNG, GIF)';
        errorEl.classList.remove('hidden');
        return;
    }
    if (file.size > 5 * 1024 * 1024) {
        errorEl.textContent = 'File too large (max 5MB)';
        errorEl.classList.remove('hidden');
        return;
    }

    const reader = new FileReader();
    reader.onload = e => {
        preview.src = e.target.result;
        preview.classList.remove('hidden');
    };
    reader.readAsDataURL(file);
}

if (dropzone && fileInput) {
    dropzone.addEventListener('click', () => fileInput.click());

    ['dragover', 'dragenter'].forEach(evt => {
        dropzone.addEventListener(evt, e => {
            e.preventDefault();
            dropzone.classList.add('border-indigo-500', 'bg-indigo-50');
        });
    });

    ['dragleave', 'drop'].forEach(evt => {
        dropzone.addEventListener(evt, e => {
            e.preventDefault();
            dropzone.classList.remove('border-indigo-500', 'bg-indigo-50');
        });
    });

    dropzone.addEventListener('drop', e => {
        e.preventDefault();
        const file = e.dataTransfer.files[0];
        if (file) {
            fileInput.files = e.dataTransfer.files;
            handleFile(file);
        }
    });

    fileInput.addEventListener('change', e => {
        const file = e.target.files[0];
        if (file) handleFile(file);
    });
}

function checkFormValidity() {
    if (!form || !submitBtn) return;

    const titleOk = titleInput?.value.trim().length >= 3;
    let imageOk   = <?= json_encode(!!$is_edit) ?>;

    if (!imageOk) {
        imageOk = fileInput?.files?.length > 0 || (preview && preview.src);
    }

    submitBtn.disabled = !(titleOk && imageOk);
}

if (form) {
    form.addEventListener('input', checkFormValidity);
    form.addEventListener('change', checkFormValidity);
    checkFormValidity();
}
</script>

<?php require '../includes/footer.php'; ?>