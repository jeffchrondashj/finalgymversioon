<?php
ob_start();
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

// Helpers
function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

// Image resize function (GD)
function resizeAndSaveImage($sourcePath, $destPath, $maxWidth = 1600, $maxHeight = 1600, $jpegQuality = 88) {
    if (!file_exists($sourcePath)) return false;
    list($origWidth, $origHeight, $type) = getimagesize($sourcePath);
    $ratio = min($maxWidth / $origWidth, $maxHeight / $origHeight, 1);
    $newWidth  = (int)($origWidth * $ratio);
    $newHeight = (int)($origHeight * $ratio);
    if ($ratio >= 1) return copy($sourcePath, $destPath);
    $dst = imagecreatetruecolor($newWidth, $newHeight);
    if ($type === IMAGETYPE_PNG) {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 255, 255, 255, 127);
        imagefilledrectangle($dst, 0, 0, $newWidth, $newHeight, $transparent);
    }
    switch ($type) {
        case IMAGETYPE_JPEG: $src = imagecreatefromjpeg($sourcePath); break;
        case IMAGETYPE_PNG:  $src = imagecreatefrompng($sourcePath); break;
        case IMAGETYPE_GIF:  $src = imagecreatefromgif($sourcePath); break;
        default: return false;
    }
    if (!$src) return false;
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);
    $success = false;
    switch ($type) {
        case IMAGETYPE_JPEG: $success = imagejpeg($dst, $destPath, $jpegQuality); break;
        case IMAGETYPE_PNG:  $success = imagepng($dst, $destPath, 7); break;
        case IMAGETYPE_GIF:  $success = imagegif($dst, $destPath); break;
    }
    imagedestroy($src);
    imagedestroy($dst);
    return $success;
}

// ── BARANGAYS DATA ───────────────────────────────────────────────────────────
$barangaysByMunicipality = [
    'Olongapo City' => [
        'Barangay Asinan',
        'Barangay Banicain',
        'Barangay Barretto',
        'Barangay East Bajac-bajac',
        'Barangay East Tapinac',
        'Barangay Gordon Heights',
        'Barangay Kalaklan',
        'Barangay Mabayuan',
        'Barangay New Asinan',
        'Barangay New Banicain',
        'Barangay New Cabalan',
        'Barangay New Iram',
        'Barangay New Kalalake',
        'Barangay Old Cabalan',
        'Barangay Pag-asa',
        'Barangay Santa Rita',
        'Barangay West Bajac-bajac',
        'Barangay West Tapinac'
    ],
    'Subic' => [
        'Barangay Asinan',
        'Barangay Baraca',
        'Barangay Batangas',
        'Barangay Calapacuan',
        'Barangay Calapandayan',
        'Barangay Castillejos Proper',
        'Barangay Cawilan',
        'Barangay Ilwas',
        'Barangay Mangan',
        'Barangay Matain',
        'Barangay Naugsol',
        'Barangay Pamatawan',
        'Barangay San Isidro',
        'Barangay San Rafael',
        'Barangay Santa Cruz',
        'Barangay Santa Lucia',
        'Barangay Santa Maria',
        'Barangay Santo Tomas',
        'Barangay Wawandue'
    ],
    'Castillejos' => [
        'Barangay Aguil',
        'Barangay Apalit',
        'Barangay Balog-Balog',
        'Barangay Banawen',
        'Barangay Bulatao',
        'Barangay Burgos',
        'Barangay Capotulan',
        'Barangay Del Pilar',
        'Barangay Looc',
        'Barangay Magsaysay',
        'Barangay Nagbalete',
        'Barangay Nagbunga',
        'Barangay San Jose',
        'Barangay San Juan',
        'Barangay San Nicolas',
        'Barangay San Rafael',
        'Barangay Santa Cruz',
        'Barangay Santo Niño',
        'Barangay Santo Tomas'
    ],
    'San Marcelino' => [
        'Barangay Agustin',
        'Barangay Consuelo',
        'Barangay Dakil',
        'Barangay Gino',
        'Barangay Iba',
        'Barangay Laure',
        'Barangay Linasin',
        'Barangay Linusungan',
        'Barangay Lucero',
        'Barangay Maligaya',
        'Barangay Novo',
        'Barangay Paudpod',
        'Barangay Pio',
        'Barangay Porac',
        'Barangay San Antonio',
        'Barangay San Guillermo',
        'Barangay San Isidro',
        'Barangay San Marcelino Poblacion',
        'Barangay Santa Fe',
        'Barangay Tambal'
    ]
];

// CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user_id = $_SESSION['user_id'] ?? null;
$mode = $_GET['mode'] ?? 'view';

if (!$user_id) {
    header('Location: ../login.php');
    exit;
}

// Fetch user
$stmt = $pdo->prepare("
    SELECT *,
           FLOOR(DATEDIFF(CURDATE(), birthdate) / 365.25) AS calculated_age
    FROM users WHERE id = ?
");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header('Location: ../login.php');
    exit;
}

$is_student = $user['membership_category'] === 'Student';

// Current academic year
$year = date('Y');
$month = date('n');
$current_academic_year = ($month >= 8) ? "$year-" . ($year + 1) : ($year - 1) . "-$year";

// Profile image
$profile_image = '../assets/profile_image/default-avatar.png';
$img_stmt = $pdo->prepare("
    SELECT filename FROM profile_images
    WHERE user_id = ? AND is_active = 1
    ORDER BY created_at DESC LIMIT 1
");
$img_stmt->execute([$user_id]);
$activeImage = $img_stmt->fetchColumn();
$upload_dir = __DIR__ . '/../uploads/profile-photo/';
$upload_url = '../uploads/profile-photo/';

if ($activeImage && file_exists($upload_dir . $activeImage)) {
    $profile_image = $upload_url . $activeImage;
}

// ── Parse address ────────────────────────────────────────────────────────────
$address = trim($user['address'] ?? '');
$selected_municipality = '';
$selected_barangay = '';
$street_address = '';

if ($address) {
    $parts = array_map('trim', explode(',', $address));
    $count = count($parts);
    if ($count >= 3 && str_ends_with(strtolower($parts[$count-1]), 'zambales')) {
        $selected_municipality = $parts[$count-2];
        $selected_barangay = $parts[0];
        if ($count > 3) {
            $street_parts = array_slice($parts, 1, $count - 3);
            $street_address = implode(', ', $street_parts);
        }
    } elseif ($count >= 2 && str_ends_with(strtolower($parts[$count-1]), 'zambales')) {
        $selected_barangay = $parts[0];
        $selected_municipality = $parts[1];
    } else {
        $street_address = $address;
    }
}

// ── FORM SUBMISSION ──────────────────────────────────────────────────────────
$errors = [];
$form_data = $_POST; // preserve on error

if ($mode === 'edit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // CSRF check
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            throw new Exception("Security check failed. Please refresh.");
        }
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        // Required fields (same as before)
        $first_name   = trim($_POST['first_name'] ?? '');
        $last_name    = trim($_POST['last_name'] ?? '');
        $middle_name  = trim($_POST['middle_name'] ?? '');
        $suffix       = trim($_POST['suffix'] ?? '');
        $birthdate    = !empty($_POST['birthdate']) ? trim($_POST['birthdate']) : null;
        $gender       = trim($_POST['gender'] ?? '');
        $nationality  = trim($_POST['nationality'] ?? 'Filipino');
        $municipality = trim($_POST['municipality'] ?? '');
        $barangay     = trim($_POST['barangay'] ?? '');
        $street       = trim($_POST['street_address'] ?? '');
        $contact_raw  = trim($_POST['contact_number'] ?? '');
        $contact_number = preg_replace('/[^0-9]/', '', $contact_raw);
        $category     = trim($_POST['membership_category'] ?? '');

        // Validation (unchanged)
        if (empty($first_name)) $errors['first_name'] = "First name is required.";
        if (empty($last_name)) $errors['last_name'] = "Last name is required.";
        if (empty($birthdate)) $errors['birthdate'] = "Birthdate is required.";
        if (empty($gender)) $errors['gender'] = "Gender is required.";
        if (empty($nationality)) $errors['nationality'] = "Nationality is required.";
        if (empty($municipality)) $errors['municipality'] = "Municipality is required.";
        if (empty($barangay)) $errors['barangay'] = "Barangay is required.";
        if (empty($contact_number)) $errors['contact_number'] = "Contact number is required.";
        elseif (strlen($contact_number) !== 11 || !str_starts_with($contact_number, '09')) {
            $errors['contact_number'] = "Contact must be exactly 11 digits starting with 09.";
        }

        $allowed_categories = ['Regular', 'Student', 'Senior', 'PWD'];
        if (empty($category) || !in_array($category, $allowed_categories, true)) {
            $errors['membership_category'] = "Please select a valid membership category.";
        }

        $has_student_id = !empty($user['student_id_image']);
        $uploading_student_id = !empty($_FILES['student_id_image']['name']) && $_FILES['student_id_image']['error'] === UPLOAD_ERR_OK;
        if ($category === 'Student' && !$has_student_id && !$uploading_student_id) {
            $errors['student_id_image'] = "Student ID image is required for Student membership.";
        }

        if (!empty($errors)) {
            throw new Exception("Please correct the errors below.");
        }

        // Build address
        $address_parts = array_filter([$street, $barangay, $municipality, 'Zambales']);
        $full_address = implode(', ', $address_parts);

        // Profile photo upload (unchanged)
        if (!empty($_FILES['profile_image']['name']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['profile_image'];
            if ($file['size'] > 5*1024*1024) throw new Exception("Profile photo max 5MB.");
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            if (!in_array($mime, ['image/jpeg','image/png','image/gif'], true)) {
                throw new Exception("Profile photo must be JPG, PNG or GIF.");
            }
            $ext = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/gif'=>'gif'][$mime] ?? 'jpg';
            $new_filename = "profile_{$user_id}_" . bin2hex(random_bytes(8)) . ".{$ext}";
            $upload_path = $upload_dir . $new_filename;
            if (!resizeAndSaveImage($file['tmp_name'], $upload_path)) {
                throw new Exception("Failed to process profile photo.");
            }
            $pdo->prepare("UPDATE profile_images SET is_active = 0 WHERE user_id = ? AND is_active = 1")->execute([$user_id]);
            $pdo->prepare("INSERT INTO profile_images (user_id, filename, is_active, created_at) VALUES (?, ?, 1, NOW())")
                ->execute([$user_id, $new_filename]);
        }

        // Student ID handling (unchanged)
        $student_id_filename = $user['student_id_image'] ?? null;
        if ($category === 'Student' && $uploading_student_id) {
            $file = $_FILES['student_id_image'];
            if ($file['size'] > 5*1024*1024) throw new Exception("Student ID max 5MB.");
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            if (!in_array($mime, ['image/jpeg','image/png'], true)) {
                throw new Exception("Student ID must be JPG or PNG.");
            }
            $ext = ['image/jpeg'=>'jpg', 'image/png'=>'png'][$mime];
            $new_filename = "studentid_{$user_id}_" . bin2hex(random_bytes(8)) . ".{$ext}";
            $upload_path = '../uploads/student_ids/' . $new_filename;
            if (!is_dir('../uploads/student_ids/') && !mkdir('../uploads/student_ids/', 0755, true)) {
                throw new Exception("Cannot create student IDs folder.");
            }
            if (!resizeAndSaveImage($file['tmp_name'], $upload_path)) {
                throw new Exception("Failed to process student ID.");
            }
            if ($student_id_filename && file_exists('../uploads/student_ids/' . $student_id_filename)) {
                @unlink('../uploads/student_ids/' . $student_id_filename);
            }
            $student_id_filename = $new_filename;
        } elseif ($category !== 'Student' && $student_id_filename) {
            if (file_exists('../uploads/student_ids/' . $student_id_filename)) {
                @unlink('../uploads/student_ids/' . $student_id_filename);
            }
            $student_id_filename = null;
        }

        // Update database
        $stmt = $pdo->prepare("UPDATE users SET
            first_name = ?, middle_name = ?, last_name = ?, suffix = ?,
            birthdate = ?, address = ?, nationality = ?, gender = ?,
            membership_category = ?, membership_category_updated_at = NOW(),
            student_id_image = ?, contact_number = ?
            WHERE id = ?");
        $stmt->execute([
            $first_name, $middle_name, $last_name, $suffix,
            $birthdate, $full_address, $nationality, $gender,
            $category, $student_id_filename, $contact_number, $user_id
        ]);

        header("Location: ?mode=view&updated=1");
        exit;
    } catch (Exception $e) {
        $errors['general'] = $e->getMessage();
    }
}

$success_message = isset($_GET['updated']) ? "Profile updated successfully!" : '';
?>

<!-- HTML structure + form fields with required + error handling -->
<main class=" px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <!-- Toast / Messages -->
    <?php if ($success_message || !empty($errors)): ?>
    <div id="toast" class="fixed top-4 left-4 right-4 sm:top-6 sm:right-6 sm:left-auto sm:max-w-md mx-auto z-50 transform transition-all duration-300 -translate-y-40">
        <div class="flex items-center gap-3 px-4 py-3.5 sm:px-5 sm:py-4 rounded-2xl shadow-2xl text-white <?= $success_message ? 'bg-green-600' : 'bg-red-600' ?>">
            <svg class="w-6 h-6 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <?php if ($success_message): ?>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                <?php else: ?>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                <?php endif; ?>
            </svg>
            <span class="font-medium text-sm sm:text-base">
                <?= $success_message ?: ($errors['general'] ?? 'Please correct the errors below.') ?>
            </span>
        </div>
    </div>
    <script>
        setTimeout(() => document.getElementById('toast')?.classList.remove('-translate-y-40'), 150);
        setTimeout(() => {
            const t = document.getElementById('toast');
            if (t) {
                t.classList.add('-translate-y-40');
                setTimeout(() => t.remove(), 600);
            }
        }, <?= $success_message ? 5000 : 12000 ?>);
    </script>
    <?php endif; ?>

    <!-- Confirm Modal -->
    <div id="confirmSaveModal" class="fixed inset-0 bg-black/60 hidden flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md sm:max-w-lg scale-95 transition-all duration-200">
            <div class="p-6 sm:p-8">
                <h3 class="text-xl sm:text-2xl font-bold text-gray-800 mb-3">Save Changes?</h3>
                <p class="text-gray-600 mb-6 text-sm sm:text-base">This will update your profile information.</p>
                <div class="flex flex-col sm:flex-row justify-end gap-3 sm:gap-4">
                    <button id="cancelSave" type="button" class="px-6 py-3.5 border border-gray-300 rounded-xl hover:bg-gray-50 transition min-h-[48px] text-gray-700 font-medium">Cancel</button>
                    <button id="confirmSave" type="button" class="px-6 py-3.5 bg-blue-600 text-white rounded-xl hover:bg-blue-700 transition min-h-[48px] font-medium">Save</button>
                </div>
            </div>
        </div>
    </div>

    <div class=" px-4 sm:px-6 transition-all duration-300 w-full">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-5 sm:gap-6 mb-8">
            <h1 class="text-3xl sm:text-4xl font-bold text-gray-900">My Profile</h1>
            <?php if ($mode === 'view'): ?>
                <a href="?mode=edit" class="inline-flex items-center px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-xl shadow transition min-h-[48px]">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                    Edit Profile
                </a>
            <?php else: ?>
                <a href="?mode=view" class="inline-flex items-center px-6 py-3 bg-gray-600 hover:bg-gray-700 text-white font-medium rounded-xl shadow transition min-h-[48px]">Cancel</a>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-10">
            <!-- Photo + Name -->
            <div class="lg:col-span-4 flex flex-col items-center lg:items-start">
                <div class="relative group mb-6">
                    <div class="w-44 h-44 sm:w-52 sm:h-52 md:w-56 md:h-56 rounded-full overflow-hidden border-8 border-white shadow-xl ring-1 ring-gray-200">
                        <img id="profilePreview" src="<?= e($profile_image) ?>" alt="Profile" class="w-full h-full object-cover"
                             onerror="this.src='../assets/profile_image/default-avatar.png'">
                    </div>
                    <?php if ($mode === 'edit'): ?>
                    <label for="profile_image" class="absolute bottom-0 right-0 bg-blue-600 text-white p-3.5 rounded-full cursor-pointer shadow-lg hover:bg-blue-700 transition transform hover:scale-110">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <input type="file" id="profile_image" name="profile_image" accept="image/jpeg,image/png,image/gif" class="hidden">
                    </label>
                    <?php endif; ?>
                </div>

                <h2 class="text-2xl sm:text-3xl font-bold text-gray-900 text-center lg:text-left break-words max-w-full">
                    <?= e(trim($user['first_name'] . ' ' . ($user['middle_name'] ? $user['middle_name'][0] . '. ' : '') . $user['last_name'] . ($user['suffix'] ? ' ' . $user['suffix'] : ''))) ?>
                </h2>
                <p class="mt-2 text-lg text-gray-600 capitalize font-medium"><?= e($_SESSION['user_role'] ?? 'Member') ?></p>
                <p class="text-sm text-gray-500 mt-1">Joined <?= date('F Y', strtotime($user['created_at'] ?? 'now')) ?></p>
                <?php if ($user['membership_category']): ?>
                <div class="mt-4 inline-flex px-5 py-2 bg-blue-100 text-blue-800 font-semibold rounded-full text-sm sm:text-base">
                    <?= e($user['membership_category']) ?> Member
                </div>
                <?php endif; ?>
            </div>

            <!-- Details -->
            <div class="lg:col-span-8">
                <div class="bg-white rounded-2xl shadow-xl border border-gray-100 overflow-hidden">
                    <?php if ($mode === 'edit'): ?>
                    <form id="profileForm" method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                    <?php endif; ?>

                    <div class="p-6 sm:p-8 md:p-10 space-y-7 md:space-y-8">
                        <!-- Names -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                            <div class="relative">
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">First Name *</label>
                                <?php if ($mode === 'edit'): ?>
                                    <input type="text" name="first_name" required maxlength="80" value="<?= e($form_data['first_name'] ?? $user['first_name']) ?>"
                                           class="w-full px-4 py-3.5 border <?= isset($errors['first_name'])?'border-red-500 ring-1 ring-red-500':'border-gray-300' ?> rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[48px]">
                                    <?php if (isset($errors['first_name'])): ?>
                                        <p class="mt-1 text-xs text-red-600"><?= e($errors['first_name']) ?></p>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <p class="text-lg font-semibold text-gray-900"><?= e($user['first_name'] ?: '—') ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="relative">
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Last Name *</label>
                                <?php if ($mode === 'edit'): ?>
                                    <input type="text" name="last_name" required maxlength="80" value="<?= e($form_data['last_name'] ?? $user['last_name']) ?>"
                                           class="w-full px-4 py-3.5 border <?= isset($errors['last_name'])?'border-red-500 ring-1 ring-red-500':'border-gray-300' ?> rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[48px]">
                                    <?php if (isset($errors['last_name'])): ?>
                                        <p class="mt-1 text-xs text-red-600"><?= e($errors['last_name']) ?></p>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <p class="text-lg font-semibold text-gray-900"><?= e($user['last_name'] ?: '—') ?></p>
                                <?php endif; ?>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Middle Name</label>
                                <?php if ($mode === 'edit'): ?>
                                    <input type="text" name="middle_name" maxlength="80" value="<?= e($form_data['middle_name'] ?? $user['middle_name']) ?>"
                                           class="w-full px-4 py-3.5 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[48px]">
                                <?php else: ?>
                                    <p class="text-lg text-gray-700"><?= e($user['middle_name'] ?: '—') ?></p>
                                <?php endif; ?>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Suffix</label>
                                <?php if ($mode === 'edit'): ?>
                                    <input type="text" name="suffix" maxlength="12" value="<?= e($form_data['suffix'] ?? $user['suffix']) ?>"
                                           class="w-full px-4 py-3.5 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[48px]">
                                <?php else: ?>
                                    <p class="text-lg text-gray-700"><?= e($user['suffix'] ?: '—') ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Email -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Email Address</label>
                            <div class="px-4 py-3.5 bg-gray-50 border border-gray-200 rounded-xl text-gray-800 font-medium min-h-[48px] flex items-center">
                                <?= e($user['email'] ?? '—') ?>
                            </div>
                            <p class="mt-1.5 text-xs text-gray-500">Cannot be changed</p>
                        </div>

                        <!-- Contact Number (strict) -->
                        <div class="relative">
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Contact Number *</label>
                            <?php if ($mode === 'edit'): ?>
                                <input type="tel" name="contact_number" id="contact_number" required maxlength="11" minlength="11"
                                       placeholder="09123456789" inputmode="numeric" pattern="[0-9]*"
                                       value="<?= e($form_data['contact_number'] ?? $user['contact_number'] ?? '') ?>"
                                       class="w-full px-4 py-3.5 border <?= isset($errors['contact_number'])?'border-red-500 ring-1 ring-red-500':'border-gray-300' ?> rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 font-mono tracking-wide min-h-[48px]">
                                <p class="mt-1.5 text-xs <?= isset($errors['contact_number'])?'text-red-600':'text-gray-500' ?>" id="contact-help">
                                    Exactly 11 digits — starts with 09
                                </p>
                                <?php if (isset($errors['contact_number'])): ?>
                                    <p class="mt-1 text-xs text-red-600"><?= e($errors['contact_number']) ?></p>
                                <?php endif; ?>
                            <?php else: ?>
                                <p class="text-lg font-mono font-semibold text-gray-900 tracking-wide">
                                    <?= $user['contact_number'] ? e($user['contact_number']) : '—' ?>
                                </p>
                            <?php endif; ?>
                        </div>

                        <!-- Birthdate + Age -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div class="relative">
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Birthdate *</label>
                                <?php if ($mode === 'edit'): ?>
                                    <input type="date" name="birthdate" required value="<?= e($form_data['birthdate'] ?? $user['birthdate']) ?>"
                                           class="w-full px-4 py-3.5 border <?= isset($errors['birthdate'])?'border-red-500 ring-1 ring-red-500':'border-gray-300' ?> rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[48px]">
                                    <?php if (isset($errors['birthdate'])): ?>
                                        <p class="mt-1 text-xs text-red-600"><?= e($errors['birthdate']) ?></p>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <p class="text-lg text-gray-700"><?= $user['birthdate'] ? date('F j, Y', strtotime($user['birthdate'])) : '—' ?></p>
                                <?php endif; ?>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Age</label>
                                <div class="inline-flex px-5 py-3 bg-blue-50 text-blue-700 font-bold text-lg rounded-xl">
                                    <?= $user['calculated_age'] !== null ? $user['calculated_age'] . ' years old' : 'Not set' ?>
                                </div>
                            </div>
                        </div>

                        <!-- Gender + Nationality -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div class="relative">
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Gender *</label>
                                <?php if ($mode === 'edit'): ?>
                                    <select name="gender" required class="w-full px-4 py-3.5 border <?= isset($errors['gender'])?'border-red-500 ring-1 ring-red-500':'border-gray-300' ?> rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[48px]">
                                        <option value="">Select gender</option>
                                        <option value="male"   <?= ($form_data['gender'] ?? $user['gender']) === 'male'   ? 'selected' : '' ?>>Male</option>
                                        <option value="female" <?= ($form_data['gender'] ?? $user['gender']) === 'female' ? 'selected' : '' ?>>Female</option>
                                        <option value="other"  <?= ($form_data['gender'] ?? $user['gender']) === 'other'  ? 'selected' : '' ?>>Other</option>
                                    </select>
                                    <?php if (isset($errors['gender'])): ?>
                                        <p class="mt-1 text-xs text-red-600"><?= e($errors['gender']) ?></p>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <p class="text-lg text-gray-700 capitalize"><?= e($user['gender'] ?: '—') ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="relative">
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Nationality *</label>
                                <?php if ($mode === 'edit'): ?>
                                    <input type="text" name="nationality" required maxlength="60" value="<?= e($form_data['nationality'] ?? $user['nationality'] ?: 'Filipino') ?>"
                                           class="w-full px-4 py-3.5 border <?= isset($errors['nationality'])?'border-red-500 ring-1 ring-red-500':'border-gray-300' ?> rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[48px]">
                                    <?php if (isset($errors['nationality'])): ?>
                                        <p class="mt-1 text-xs text-red-600"><?= e($errors['nationality']) ?></p>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <p class="text-lg text-gray-700"><?= e($user['nationality'] ?: 'Filipino') ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Address -->
                        <div class="relative">
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Address *</label>
                            <?php if ($mode === 'edit'): ?>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                                    <div>
                                        <select name="municipality" id="municipality" required
                                                class="w-full px-4 py-3.5 border <?= isset($errors['municipality'])?'border-red-500 ring-1 ring-red-500':'border-gray-300' ?> rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[48px]">
                                            <option value="">Select Municipality *</option>
                                            <?php foreach (['Olongapo City', 'Subic', 'Castillejos', 'San Marcelino'] as $mun): ?>
                                                <option value="<?= e($mun) ?>" <?= ($form_data['municipality'] ?? $selected_municipality) === $mun ? 'selected' : '' ?>><?= e($mun) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php if (isset($errors['municipality'])): ?>
                                            <p class="mt-1 text-xs text-red-600"><?= e($errors['municipality']) ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <select name="barangay" id="barangay" required
                                                class="w-full px-4 py-3.5 border <?= isset($errors['barangay'])?'border-red-500 ring-1 ring-red-500':'border-gray-300' ?> rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[48px]">
                                            <option value="">Select Barangay *</option>
                                        </select>
                                        <?php if (isset($errors['barangay'])): ?>
                                            <p class="mt-1 text-xs text-red-600"><?= e($errors['barangay']) ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <textarea name="street_address" rows="2" maxlength="150" placeholder="House No., Street, Subdivision..."
                                          class="w-full px-4 py-3.5 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[48px]"><?= e($form_data['street_address'] ?? $street_address) ?></textarea>

                                <p class="mt-2 text-xs text-gray-500">Province: Zambales (fixed)</p>
                            <?php else: ?>
                                <div class="text-lg text-gray-700 whitespace-pre-line break-words bg-gray-50 p-4 rounded-xl">
                                    <?= nl2br(e($user['address'] ?: '—')) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Membership Category -->
                        <div class="border-t pt-6">
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Membership Category *</label>
                            <?php if ($mode === 'edit'): ?>
                                <select name="membership_category" id="membership_category_select" required
                                        class="w-full px-4 py-3.5 border <?= isset($errors['membership_category'])?'border-red-500 ring-1 ring-red-500':'border-gray-300' ?> rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[48px]">
                                    <option value="">— Please select —</option>
                                    <option value="Regular"  <?= ($form_data['membership_category'] ?? $user['membership_category']) === 'Regular'  ? 'selected' : '' ?>>Regular</option>
                                    <option value="Student"  <?= ($form_data['membership_category'] ?? $user['membership_category']) === 'Student'  ? 'selected' : '' ?>>Student</option>
                                    <option value="Senior"   <?= ($form_data['membership_category'] ?? $user['membership_category']) === 'Senior'   ? 'selected' : '' ?>>Senior</option>
                                    <option value="PWD"      <?= ($form_data['membership_category'] ?? $user['membership_category']) === 'PWD'      ? 'selected' : '' ?>>PWD</option>
                                </select>
                                <?php if (isset($errors['membership_category'])): ?>
                                    <p class="mt-1 text-xs text-red-600"><?= e($errors['membership_category']) ?></p>
                                <?php endif; ?>
                            <?php else: ?>
                                <p class="text-xl font-bold text-gray-800 capitalize"><?= e($user['membership_category'] ?: 'Not selected') ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- Student Section -->
                        <?php if ($mode === 'edit' || $is_student): ?>
                        <div id="student-section" class="<?= $mode === 'edit' && !$is_student ? 'hidden' : '' ?> space-y-6 border-t pt-6 bg-blue-50/40 p-6 rounded-xl">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Current Academic Year</label>
                                <p class="text-lg font-medium text-gray-800"><?= e($current_academic_year) ?></p>
                            </div>

                            <div class="relative">
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">
                                    Student / School ID *
                                    <?php if ($mode === 'edit' && ($form_data['membership_category'] ?? $user['membership_category']) === 'Student'): ?>
                                        <span class="text-red-600 text-xs font-semibold">*</span>
                                    <?php endif; ?>
                                </label>

                                <?php if ($mode === 'edit'): ?>
                                    <div class="space-y-4">
                                        <?php if ($user['student_id_image']): ?>
                                        <div class="flex flex-col sm:flex-row sm:items-center gap-4 p-4 bg-white rounded-xl border border-gray-200">
                                            <div class="flex-1">
                                                <p class="text-sm font-medium text-gray-800">Current Student ID</p>
                                            </div>
                                            <div class="flex items-center gap-3 flex-wrap">
                                                <a href="../uploads/student_ids/<?= e($user['student_id_image']) ?>" target="_blank" class="text-blue-600 hover:text-blue-800 text-sm font-medium underline">View</a>
                                                <span class="text-gray-500 text-sm">or</span>
                                                <label for="student_id_image" class="cursor-pointer text-blue-600 hover:text-blue-800 text-sm font-medium">Replace</label>
                                            </div>
                                        </div>
                                        <?php endif; ?>

                                        <input type="file" name="student_id_image" id="student_id_image" accept="image/jpeg,image/png"
                                               class="w-full px-4 py-3.5 border-2 border-dashed border-gray-300 rounded-xl file:mr-4 file:py-2.5 file:px-6 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 transition min-h-[52px] <?= isset($errors['student_id_image'])?'border-red-500':'' ?>">
                                        <p class="mt-2 text-xs text-gray-500">JPG or PNG • Max 5 MB</p>

                                        <?php if (isset($errors['student_id_image'])): ?>
                                            <p class="mt-1 text-xs text-red-600"><?= e($errors['student_id_image']) ?></p>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <?php if ($user['student_id_image']): ?>
                                    <a href="../uploads/student_ids/<?= e($user['student_id_image']) ?>" target="_blank" class="inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg transition mt-2">
                                        View Student ID
                                    </a>
                                    <?php else: ?>
                                    <p class="text-gray-600 mt-1">No student ID uploaded</p>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                        <?php if ($mode === 'edit'): ?>
                        <!-- Profile Photo -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Profile Photo <span class="text-gray-400 text-xs">(max 5MB)</span></label>
                            <input type="file" name="profile_image" accept="image/jpeg,image/png,image/gif"
                                   class="w-full px-4 py-3 border-2 border-dashed border-gray-300 rounded-xl file:mr-4 file:py-2 file:px-6 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 transition">
                        </div>

                        <div class="pt-6 border-t flex justify-end">
                            <button type="button" id="showConfirmSave" class="px-8 sm:px-12 py-4 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-xl shadow-lg transition min-h-[56px] flex items-center gap-2 disabled:opacity-60">
                                <span>Save Changes</span>
                                <div class="hidden w-5 h-5 border-2 border-white border-t-transparent rounded-full animate-spin"></div>
                            </button>
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($mode === 'edit'): ?>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php if ($mode === 'edit'): ?>
<script>
// ── Toggle student section ──────────────────────────────────────────────────
const categorySelect = document.getElementById('membership_category_select');
const studentSection = document.getElementById('student-section');

function toggleStudentSection() {
    if (!categorySelect || !studentSection) return;
    const isStudent = categorySelect.value === 'Student';
    studentSection.classList.toggle('hidden', !isStudent);
}

categorySelect?.addEventListener('change', toggleStudentSection);
toggleStudentSection();

// ── Strict contact number input ─────────────────────────────────────────────
const contactInput = document.getElementById('contact_number');
const contactHelp  = document.getElementById('contact-help');

if (contactInput) {
    contactInput.addEventListener('keypress', e => {
        if (!/[0-9]/.test(String.fromCharCode(e.which || e.keyCode))) {
            e.preventDefault();
        }
    });

    contactInput.addEventListener('paste', e => {
        e.preventDefault();
        const text = (e.clipboardData || window.clipboardData).getData('text').replace(/[^0-9]/g, '').slice(0,11);
        document.execCommand('insertText', false, text);
    });

    contactInput.addEventListener('input', function() {
        let val = this.value.replace(/[^0-9]/g, '').slice(0,11);
        this.value = val;

        if (val.length === 0) {
            this.classList.remove('border-green-500','border-red-500');
            contactHelp.textContent = "11 digits — starts with 09";
            contactHelp.className = "mt-1.5 text-xs text-gray-500";
        } else if (val.length === 11 && val.startsWith('09')) {
            this.classList.remove('border-red-500');
            this.classList.add('border-green-500');
            contactHelp.textContent = "Valid ✓";
            contactHelp.className = "mt-1.5 text-xs text-green-600 font-medium";
        } else {
            this.classList.add('border-red-500');
            this.classList.remove('border-green-500');
            contactHelp.textContent = val.length < 11 ? `Need ${11 - val.length} more digit${11 - val.length === 1 ? '' : 's'}` : "Must start with 09";
            contactHelp.className = "mt-1.5 text-xs text-red-600 font-medium";
        }
    });
}

// ── Confirm save ────────────────────────────────────────────────────────────
document.getElementById('showConfirmSave')?.addEventListener('click', () => {
    document.getElementById('confirmSaveModal')?.classList.remove('hidden');
});

document.getElementById('confirmSave')?.addEventListener('click', () => {
    document.getElementById('confirmSaveModal')?.classList.add('hidden');
    const btn = document.getElementById('showConfirmSave');
    btn.disabled = true;
    btn.querySelector('span').textContent = 'Saving...';
    btn.querySelector('div')?.classList.remove('hidden');
    document.getElementById('profileForm')?.submit();
});

document.getElementById('cancelSave')?.addEventListener('click', () => {
    document.getElementById('confirmSaveModal')?.classList.add('hidden');
});

// ── Barangay population ─────────────────────────────────────────────────────
const barangays = <?= json_encode($barangaysByMunicipality) ?>;
const munSelect = document.getElementById('municipality');
const brgySelect = document.getElementById('barangay');

function populateBarangays() {
    const mun = munSelect?.value;
    if (!brgySelect) return;
    brgySelect.innerHTML = '<option value="">Select Barangay *</option>';
    if (mun && barangays[mun]) {
        barangays[mun].forEach(brgy => {
            const opt = document.createElement('option');
            opt.value = brgy;
            opt.textContent = brgy;
            if (brgy === "<?= addslashes($selected_barangay) ?>") opt.selected = true;
            brgySelect.appendChild(opt);
        });
    }
}

munSelect?.addEventListener('change', populateBarangays);
populateBarangays();

// Profile preview
document.getElementById('profile_image')?.addEventListener('change', e => {
    const file = e.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = ev => document.getElementById('profilePreview').src = ev.target.result;
        reader.readAsDataURL(file);
    }
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Select only the fields you want to restrict
    const letterOnlyFields = [
        document.querySelector('input[name="first_name"]'),
        document.querySelector('input[name="last_name"]'),
         document.querySelector('input[name="middle_name"]')
    ];

    letterOnlyFields.forEach(field => {
        if (!field) return;

        field.addEventListener('beforeinput', function(e) {
            // Allow control keys: backspace, delete, arrows, tab, etc.
            if (e.inputType === 'deleteContentBackward' || 
                e.inputType === 'deleteContentForward' ||
                e.inputType.startsWith('insertFrom')) {
                return; // allow paste / undo / etc.
            }

            // Only allow if it's a single character insertion
            if (e.data && !/^[A-Za-z]$/.test(e.data)) {
                e.preventDefault(); // block the character
            }
        });

        // Optional: also clean any pasted content (extra safety)
        field.addEventListener('input', function(e) {
            const original = e.target.value;
            const cleaned = original.replace(/[^A-Za-z]/g, '');
            if (cleaned !== original) {
                e.target.value = cleaned;
                // Optional: place cursor at end
                e.target.selectionStart = e.target.selectionEnd = cleaned.length;
            }
        });
    });
});
</script>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
</body>
</html>