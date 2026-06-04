<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

// ────────────────────────────────────────────────
// CSRF protection
// ────────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$message_type = 'success'; // success | error

// Fetch current settings
try {
    $stmt = $pdo->query("SELECT * FROM site_settings LIMIT 1");
    $settings = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    $message = "Database error: " . htmlspecialchars($e->getMessage());
    $message_type = 'error';
}

// ────────────────────────────────────────────────
// Handle form submission
// ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "Invalid CSRF token. Please refresh the page and try again.";
        $message_type = 'error';
    } else {
        $data = [
            'site_description' => trim($_POST['site_description'] ?? ''),
            'about_us'         => trim($_POST['about_us'] ?? ''),
            'address'          => trim($_POST['address'] ?? ''),
            'contact_email'    => trim($_POST['contact_email'] ?? ''),
            'contact_phone'    => trim($_POST['contact_phone'] ?? ''),
            'facebook'         => trim($_POST['facebook'] ?? ''),
            'instagram'        => trim($_POST['instagram'] ?? ''),
            'twitter'          => trim($_POST['twitter'] ?? ''),
            'about_image'      => $settings['about_image'] ?? null,
        ];

        // ── Image upload handling ───────────────────────────────
        $uploadDir = '../uploads/about-us/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        if (!empty($_FILES['about_image']['name'])) {
            $maxSize = 3 * 1024 * 1024; // 3MB
            $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

            $file = $_FILES['about_image'];
            if ($file['error'] === UPLOAD_ERR_OK) {
                if ($file['size'] > $maxSize) {
                    $message = "Image is too large (max 3MB).";
                    $message_type = 'error';
                } elseif (!in_array($file['type'], $allowed)) {
                    $message = "Only JPG, PNG, GIF, WEBP allowed.";
                    $message_type = 'error';
                } else {
                    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                    $newName = time() . '_' . uniqid() . '.' . strtolower($ext);
                    $target = $uploadDir . $newName;

                    if (move_uploaded_file($file['tmp_name'], $target)) {
                        // Optional: delete old image
                        if (!empty($data['about_image']) && file_exists($uploadDir . $data['about_image'])) {
                            @unlink($uploadDir . $data['about_image']);
                        }
                        $data['about_image'] = $newName;
                    } else {
                        $message = "Failed to save uploaded image.";
                        $message_type = 'error';
                    }
                }
            } else {
                $message = "Upload error: " . $file['error'];
                $message_type = 'error';
            }
        }

        // ── Save to database if no errors so far ────────────────
        if (!$message) {
            try {
                if ($settings && !empty($settings['id'])) {
                    // Update
                    $sql = "UPDATE site_settings SET
                            site_description = :site_description,
                            about_us         = :about_us,
                            address          = :address,
                            contact_email    = :contact_email,
                            contact_phone    = :contact_phone,
                            facebook         = :facebook,
                            instagram        = :instagram,
                            twitter          = :twitter,
                            about_image      = :about_image
                        WHERE id = :id";
                    $data['id'] = $settings['id'];
                } else {
                    // Insert
                    $sql = "INSERT INTO site_settings
                        (site_description, about_us, address, contact_email, contact_phone, facebook, instagram, twitter, about_image)
                        VALUES (:site_description, :about_us, :address, :contact_email, :contact_phone, :facebook, :instagram, :twitter, :about_image)";
                }

                $stmt = $pdo->prepare($sql);
                $stmt->execute($data);

                $message = $settings ? "Settings updated successfully!" : "Settings saved successfully!";
                $message_type = 'success';

                // Refresh data
                $stmt = $pdo->query("SELECT * FROM site_settings LIMIT 1");
                $settings = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            } catch (PDOException $e) {
                $message = "Failed to save settings: " . htmlspecialchars($e->getMessage());
                $message_type = 'error';
            }
        }
    }

    // Refresh CSRF token after successful POST
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>

<main class="pt-20 px-4 sm:px-6 lg:ml-72 min-h-screen transition-all">
    <div class="max-w-4xl mx-auto bg-white p-6 sm:p-8 rounded-lg shadow-lg">

        <h1 class="text-2xl sm:text-3xl font-bold mb-6 text-gray-800">Site Settings</h1>

        <?php if ($message): ?>
        <div class="mb-6 p-4 rounded-lg <?= $message_type === 'success' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
            <?= htmlspecialchars($message) ?>
        </div>
        <?php endif; ?>

        <form id="settingsForm" method="POST" enctype="multipart/form-data" class="space-y-6">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <!-- Site Description -->
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Site Description</label>
                <textarea name="site_description" rows="4" class="w-full border border-gray-300 rounded-md px-3 py-2 focus:ring-blue-500 focus:border-blue-500"
                ><?= htmlspecialchars($settings['site_description'] ?? '') ?></textarea>
            </div>

            <!-- About Us -->
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">About Us Content</label>
                <textarea name="about_us" rows="6" class="w-full border border-gray-300 rounded-md px-3 py-2 focus:ring-blue-500 focus:border-blue-500"
                ><?= htmlspecialchars($settings['about_us'] ?? '') ?></textarea>
            </div>

            <!-- About Image -->
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">About Section Image</label>
                <?php if (!empty($settings['about_image']) && file_exists('../uploads/about-us/' . $settings['about_image'])): ?>
                    <div class="mb-3">
                        <img src="../uploads/about-us/<?= htmlspecialchars($settings['about_image']) ?>" 
                             alt="Current About Image" class="max-h-48 object-cover rounded shadow-sm">
                    </div>
                <?php endif; ?>
                <input type="file" name="about_image" accept="image/jpeg,image/png,image/gif,image/webp" 
                       class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                <p class="mt-1 text-xs text-gray-500">Max 3MB — JPG, PNG, GIF, WEBP</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Contact Info -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Address</label>
                    <input type="text" name="address" value="<?= htmlspecialchars($settings['address'] ?? '') ?>" 
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Contact Email</label>
                    <input type="email" name="contact_email" value="<?= htmlspecialchars($settings['contact_email'] ?? '') ?>" 
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Contact Phone</label>
                    <input type="tel" name="contact_phone" value="<?= htmlspecialchars($settings['contact_phone'] ?? '') ?>" 
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
            </div>

            <!-- Social Links -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Facebook URL</label>
                    <input type="url" name="facebook" value="<?= htmlspecialchars($settings['facebook'] ?? '') ?>" 
                           placeholder="https://facebook.com/..." class="w-full border border-gray-300 rounded-md px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Instagram URL</label>
                    <input type="url" name="instagram" value="<?= htmlspecialchars($settings['instagram'] ?? '') ?>" 
                           placeholder="https://instagram.com/..." class="w-full border border-gray-300 rounded-md px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">X / Twitter URL</label>
                    <input type="url" name="twitter" value="<?= htmlspecialchars($settings['twitter'] ?? '') ?>" 
                           placeholder="https://x.com/..." class="w-full border border-gray-300 rounded-md px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
            </div>

            <div class="pt-4">
                <button type="button" 
                        onclick="showConfirmModal()"
                        class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-3 px-8 rounded-lg transition shadow-sm">
                    Save Settings
                </button>
            </div>
        </form>
    </div>
</main>

<!-- ── Confirmation Modal ─────────────────────────────────────── -->
<div id="confirmModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center hidden z-50">
    <div class="bg-white rounded-lg shadow-xl max-w-md w-full p-6 mx-4">
        <h2 class="text-xl font-semibold mb-4 text-gray-800">Confirm Changes</h2>
        <p class="text-gray-600 mb-6">Are you sure you want to save these settings? This will update the live site.</p>
        
        <div class="flex justify-end gap-4">
            <button type="button" 
                    onclick="hideConfirmModal()"
                    class="px-5 py-2.5 bg-gray-200 text-gray-800 rounded hover:bg-gray-300 transition">
                Cancel
            </button>
            <button type="button" 
                    onclick="document.getElementById('settingsForm').submit()"
                    class="px-5 py-2.5 bg-blue-600 text-white rounded hover:bg-blue-700 transition">
                Yes, Save
            </button>
        </div>
    </div>
</div>

<script>
function showConfirmModal() {
    document.getElementById('confirmModal').classList.remove('hidden');
}

function hideConfirmModal() {
    document.getElementById('confirmModal').classList.add('hidden');
}
</script>

<?php require '../includes/footer.php'; ?>