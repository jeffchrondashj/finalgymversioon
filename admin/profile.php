<?php
ob_start();
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

$user_id = $_SESSION['user_id'];
$mode = $_GET['mode'] ?? 'view';
$message = '';
$toast_type = 'success';
$errors = [];

// ── Fetch user data ──────────────────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT *, 
    FLOOR(DATEDIFF(CURDATE(), birthdate) / 365.25) AS calculated_age 
    FROM users WHERE id = ?
");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    header('Location: ../../login.php');
    exit;
}

// ── Active profile image ─────────────────────────────────────────────────────
$img_stmt = $pdo->prepare("
    SELECT filename FROM profile_images 
    WHERE user_id = ? AND is_active = 1 
    ORDER BY created_at DESC LIMIT 1
");
$img_stmt->execute([$user_id]);
$activeImage = $img_stmt->fetchColumn();

$profile_image_url = $activeImage
    ? "../uploads/profile-photo/" . htmlspecialchars($activeImage)
    : "../assets/profile_image/default-avatar.png";

// ── Parse stored address for pre-selection ──────────────────────────────────
$address = trim($user['address'] ?? '');
$selected_municipality = '';
$selected_barangay     = '';
$street_address        = '';

if ($address) {
    $parts = array_map('trim', explode(',', $address));
    $count = count($parts);

    // Expected format: Barangay [, Street parts], Municipality, Zambales
    if ($count >= 3 && str_ends_with(strtolower($parts[$count-1]), 'zambales')) {
        $selected_municipality = $parts[$count-2];
        $selected_barangay     = $parts[0];

        // Street is everything between barangay and municipality
        if ($count > 3) {
            $street_parts   = array_slice($parts, 1, $count - 3);
            $street_address = implode(', ', $street_parts);
        }
    } elseif ($count >= 2 && str_ends_with(strtolower($parts[$count-1]), 'zambales')) {
        // Barangay, Municipality, Zambales
        $selected_barangay     = $parts[0];
        $selected_municipality = $parts[1];
    } else {
        // fallback - unknown format
        $street_address = $address;
    }
}

// ── Handle form submission ──────────────────────────────────────────────────
if ($mode === 'edit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $first_name     = trim($_POST['first_name']     ?? '');
        $middle_name    = trim($_POST['middle_name']    ?? '');
        $last_name      = trim($_POST['last_name']      ?? '');
        $suffix         = trim($_POST['suffix']         ?? '');
        $birthdate      = $_POST['birthdate']           ?: null;
        $barangay       = trim($_POST['barangay']       ?? '');
        $municipality   = trim($_POST['municipality']   ?? '');
        $street         = trim($_POST['street_address'] ?? '');
        $nationality    = trim($_POST['nationality']    ?? '');
        $gender         = $_POST['gender']              ?? null;
        $contact_raw    = trim($_POST['contact_number'] ?? '');
        $contact_number = preg_replace('/[^0-9]/', '', $contact_raw);

        // Basic validation
        if (empty($first_name))     $errors['first_name']     = "First name is required.";
        if (empty($last_name))      $errors['last_name']      = "Last name is required.";
        if (empty($contact_number)) $errors['contact_number'] = "Contact number is required.";
        elseif (strlen($contact_number) !== 11 || !str_starts_with($contact_number, '09')) {
            $errors['contact_number'] = "Must be valid PH mobile (09XXXXXXXXX).";
        }
        if (empty($municipality))   $errors['municipality']   = "Municipality is required.";
        if (empty($barangay))       $errors['barangay']       = "Barangay is required.";

        if (!empty($errors)) {
            $message    = "Please correct the highlighted fields.";
            $toast_type = 'error';
        } else {
            // Build clean address
            $full_address = $barangay;
            if ($street) $full_address .= ', ' . $street;
            $full_address .= ', ' . $municipality . ', Zambales';

            // Profile photo upload (your existing logic)
            if (!empty($_FILES['profile_image']['name']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['profile_image'];
                $allowed = ['jpg','jpeg','png','gif'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

                if (in_array($ext, $allowed) && $file['size'] <= 5*1024*1024) {
                    $new_filename = "profile_{$user_id}_" . time() . ".{$ext}";
                    $upload_path  = "../uploads/profile-photo/{$new_filename}";

                    if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                        $pdo->prepare("UPDATE profile_images SET is_active = 0 WHERE user_id = ? AND is_active = 1")->execute([$user_id]);
                        $pdo->prepare("INSERT INTO profile_images (user_id, filename, is_active, created_at) VALUES (?, ?, 1, NOW())")
                            ->execute([$user_id, $new_filename]);
                    }
                }
            }

            // Update user
            $stmt = $pdo->prepare("UPDATE users SET 
                first_name = ?, middle_name = ?, last_name = ?, suffix = ?,
                birthdate = ?, address = ?, nationality = ?, gender = ?, contact_number = ?
                WHERE id = ?");
            $stmt->execute([
                $first_name, $middle_name, $last_name, $suffix,
                $birthdate, $full_address, $nationality, $gender,
                $contact_number, $user_id
            ]);

            header("Location: ?mode=view&updated=1");
            exit;
        }
    } catch (Exception $e) {
        $message    = "Something went wrong. Please try again.";
        $toast_type = 'error';
    }
}

if (isset($_GET['updated'])) {
    $message    = "Profile updated successfully!";
    $toast_type = 'success';
}
?>

<!-- Toast notification -->
<?php if ($message): ?>
<div id="toast" class="fixed top-6 right-6 z-50 max-w-sm w-full transform transition-all duration-300 translate-y-[-150%]">
    <div class="flex items-center gap-3 px-5 py-4 rounded-xl shadow-2xl text-white <?= $toast_type === 'success' ? 'bg-green-600' : 'bg-red-600' ?>">
        <svg class="w-6 h-6 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <?php if ($toast_type === 'success'): ?>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
            <?php else: ?>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            <?php endif; ?>
        </svg>
        <span class="font-medium"><?= htmlspecialchars($message) ?></span>
    </div>
</div>
<script>
    const toast = document.getElementById('toast');
    setTimeout(() => toast?.classList.add('translate-y-0'), 100);
    setTimeout(() => {
        toast?.classList.remove('translate-y-0');
        toast?.classList.add('translate-y-[-150%]');
        setTimeout(() => toast?.remove(), 400);
    }, 3800);
</script>
<?php endif; ?>

<!-- Confirm modal -->
<div id="confirmSaveModal" class="fixed inset-0 bg-black/60 hidden flex items-center justify-center z-50">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full mx-4 p-6 transform scale-95 transition">
        <h3 class="text-xl font-bold text-gray-800 mb-3">Save Changes?</h3>
        <p class="text-gray-600 mb-6">This will update your profile information.</p>
        <div class="flex justify-end gap-4">
            <button id="cancelSave" type="button" class="px-6 py-3 rounded-lg border border-gray-300 hover:bg-gray-100 transition">Cancel</button>
            <button id="confirmSave" type="button" class="px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">Save</button>
        </div>
    </div>
</div>

<main class="min-h-screen bg-gray-50 pt-20 px-4 sm:px-6 transition-all duration-300 lg:pl-72 2xl:px-12 2xl:max-w-[1600px] 2xl:mx-auto">
    <div class="max-w-6xl mx-auto">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-6 mb-10">
            <h1 class="text-3xl md:text-4xl font-bold text-gray-900">My Profile</h1>
            <?php if ($mode === 'view'): ?>
                <a href="?mode=edit" class="inline-flex items-center px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-xl shadow-md transition">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                    Edit Profile
                </a>
            <?php else: ?>
                <a href="?mode=view" class="inline-flex items-center px-6 py-3 bg-gray-600 hover:bg-gray-700 text-white font-medium rounded-xl shadow-md transition">Cancel</a>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12">
            <!-- Photo & name -->
            <div class="lg:col-span-4 text-center lg:text-left">
                <div class="inline-block relative group">
                    <div class="w-48 h-48 md:w-56 md:h-56 rounded-full overflow-hidden border-8 border-white shadow-2xl ring-1 ring-gray-200">
                        <img id="profilePreview" src="<?= $profile_image_url ?>" alt="Profile" class="w-full h-full object-cover" onerror="this.src='../assets/profile_image/default-avatar.png'">
                    </div>
                    <?php if ($mode === 'edit'): ?>
                    <label for="profile_image" class="absolute bottom-4 right-4 bg-blue-600 text-white p-3 rounded-full cursor-pointer shadow-lg hover:bg-blue-700 transition hover:scale-110">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z M15 13a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        <input type="file" id="profile_image" name="profile_image" accept="image/*" class="hidden">
                    </label>
                    <?php endif; ?>
                </div>

                <h2 class="mt-6 text-2xl md:text-3xl font-bold text-gray-900">
                    <?= htmlspecialchars(trim($user['first_name'] . ' ' . ($user['middle_name'] ? $user['middle_name'][0] . '. ' : '') . $user['last_name'] . ($user['suffix'] ? ' ' . $user['suffix'] : ''))) ?>
                </h2>
                <p class="mt-1 text-lg text-gray-600 capitalize font-medium"><?= htmlspecialchars($_SESSION['user_role'] ?? 'User') ?></p>
                <p class="text-sm text-gray-500 mt-1">Joined <?= date('F Y', strtotime($user['created_at'])) ?></p>
            </div>

            <!-- Details -->
            <div class="lg:col-span-8">
                <div class="bg-white rounded-2xl shadow-xl border border-gray-100 overflow-hidden">
                    <?php if ($mode === 'edit'): ?>
                    <form id="profileForm" method="POST" enctype="multipart/form-data">
                    <?php endif; ?>

                    <div class="p-8 md:p-10 space-y-8">
                        <!-- Names row -->
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-5">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">First Name <span class="text-red-500">*</span></label>
                                <?php if ($mode === 'edit'): ?>
                                    <input type="text" name="first_name" required maxlength="50" value="<?= htmlspecialchars($user['first_name'] ?? '') ?>" class="w-full px-4 py-3 border <?= isset($errors['first_name'])?'border-red-500':'border-gray-300' ?> rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition">
                                    <?php if (isset($errors['first_name'])): ?><p class="mt-1 text-sm text-red-600"><?= htmlspecialchars($errors['first_name']) ?></p><?php endif; ?>
                                <?php else: ?>
                                    <p class="text-lg font-semibold text-gray-900"><?= htmlspecialchars($user['first_name'] ?: '—') ?></p>
                                <?php endif; ?>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Middle Name</label>
                                <?php if ($mode === 'edit'): ?>
                                    <input type="text" name="middle_name" maxlength="50" value="<?= htmlspecialchars($user['middle_name'] ?? '') ?>" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition">
                                <?php else: ?>
                                    <p class="text-lg text-gray-700"><?= htmlspecialchars($user['middle_name'] ?: '—') ?></p>
                                <?php endif; ?>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Last Name <span class="text-red-500">*</span></label>
                                <?php if ($mode === 'edit'): ?>
                                    <input type="text" name="last_name" required maxlength="50" value="<?= htmlspecialchars($user['last_name'] ?? '') ?>" class="w-full px-4 py-3 border <?= isset($errors['last_name'])?'border-red-500':'border-gray-300' ?> rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition">
                                    <?php if (isset($errors['last_name'])): ?><p class="mt-1 text-sm text-red-600"><?= htmlspecialchars($errors['last_name']) ?></p><?php endif; ?>
                                <?php else: ?>
                                    <p class="text-lg font-semibold text-gray-900"><?= htmlspecialchars($user['last_name'] ?: '—') ?></p>
                                <?php endif; ?>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Suffix</label>
                                <?php if ($mode === 'edit'): ?>
                                    <input type="text" name="suffix" maxlength="10" value="<?= htmlspecialchars($user['suffix'] ?? '') ?>" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition">
                                <?php else: ?>
                                    <p class="text-lg text-gray-700"><?= htmlspecialchars($user['suffix'] ?: '—') ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Email -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Email Address</label>
                            <div class="px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-gray-800">
                                <?= htmlspecialchars($user['email']) ?>
                            </div>
                            <p class="mt-1.5 text-xs text-gray-500">Cannot be changed</p>
                        </div>

                        <!-- Contact + Birthdate + Age -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div class="relative">
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Contact Number <span class="text-red-500">*</span></label>
                                <?php if ($mode === 'edit'): ?>
                                    <input type="tel" name="contact_number" id="contact_number" required maxlength="11" minlength="11"
                                           placeholder="09123456789" inputmode="numeric" pattern="[0-9]*"
                                           value="<?= htmlspecialchars($user['contact_number'] ?? '') ?>"
                                           class="w-full px-4 py-3 border <?= isset($errors['contact_number'])?'border-red-500':'border-gray-300' ?> rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 font-mono tracking-wide transition">
                                    <p class="mt-1.5 text-xs <?= isset($errors['contact_number'])?'text-red-600':'text-gray-500' ?>" id="contact-help">
                                        11 digits only — starts with 09
                                    </p>
                                    <?php if (isset($errors['contact_number'])): ?>
                                        <p class="mt-1 text-sm text-red-600"><?= htmlspecialchars($errors['contact_number']) ?></p>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <p class="text-lg font-mono font-semibold text-gray-900 tracking-wide">
                                        <?= $user['contact_number'] ? htmlspecialchars($user['contact_number']) : '—' ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Birthdate <span class="text-red-500">*</span></label>
                                <?php if ($mode === 'edit'): ?>
                                    <input type="date" name="birthdate" required value="<?= htmlspecialchars($user['birthdate'] ?? '') ?>" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition">
                                <?php else: ?>
                                    <p class="text-lg text-gray-700"><?= $user['birthdate'] ? date('F j, Y', strtotime($user['birthdate'])) : '—' ?></p>
                                <?php endif; ?>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Age</label>
                                <div class="inline-block px-5 py-3 bg-blue-50 text-blue-700 font-bold text-lg rounded-xl">
                                    <?= $user['calculated_age'] !== null ? $user['calculated_age'] . ' years' : 'Not set' ?>
                                </div>
                            </div>
                        </div>

                        <!-- Gender + Nationality -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Gender <span class="text-red-500">*</span></label>
                                <?php if ($mode === 'edit'): ?>
                                    <select name="gender" required class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition">
                                        <option value="">Select...</option>
                                        <option value="male"   <?= strtolower($user['gender'] ?? '') === 'male'   ? 'selected' : '' ?>>Male</option>
                                        <option value="female" <?= strtolower($user['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                                        <option value="other"  <?= strtolower($user['gender'] ?? '') === 'other'  ? 'selected' : '' ?>>Other</option>
                                    </select>
                                <?php else: ?>
                                    <p class="text-lg text-gray-700 capitalize"><?= htmlspecialchars($user['gender'] ?: '—') ?></p>
                                <?php endif; ?>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Nationality <span class="text-red-500">*</span></label>
                                <?php if ($mode === 'edit'): ?>
                                    <input type="text" name="nationality" required maxlength="50" value="<?= htmlspecialchars($user['nationality'] ?? 'Filipino') ?>" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition">
                                <?php else: ?>
                                    <p class="text-lg text-gray-700"><?= htmlspecialchars($user['nationality'] ?: 'Filipino') ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Address -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Address <span class="text-red-500">*</span></label>

                            <?php if ($mode === 'edit'): ?>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                    <div>
                                        <select name="municipality" id="municipality" required
                                                class="w-full px-4 py-3 border <?= isset($errors['municipality'])?'border-red-500':'border-gray-300' ?> rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition">
                                            <option value="">Select Municipality *</option>
                                            <option value="Olongapo City"   <?= $selected_municipality === 'Olongapo City'   ? 'selected' : '' ?>>Olongapo City</option>
                                            <option value="Subic"           <?= $selected_municipality === 'Subic'           ? 'selected' : '' ?>>Subic</option>
                                            <option value="Castillejos"     <?= $selected_municipality === 'Castillejos'     ? 'selected' : '' ?>>Castillejos</option>
                                        </select>
                                        <?php if (isset($errors['municipality'])): ?>
                                            <p class="mt-1 text-sm text-red-600"><?= htmlspecialchars($errors['municipality']) ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <select name="barangay" id="barangay" required
                                                class="w-full px-4 py-3 border <?= isset($errors['barangay'])?'border-red-500':'border-gray-300' ?> rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition">
                                            <option value="">Select Barangay *</option>
                                        </select>
                                        <?php if (isset($errors['barangay'])): ?>
                                            <p class="mt-1 text-sm text-red-600"><?= htmlspecialchars($errors['barangay']) ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <textarea name="street_address" rows="2" placeholder="House No., Street, Subdivision (optional)"
                                          class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition"><?= htmlspecialchars($street_address) ?></textarea>

                                <p class="mt-1.5 text-xs text-gray-500">Province is set to Zambales</p>
                            <?php else: ?>
                                <div class="text-lg text-gray-700 whitespace-pre-line">
                                    <?= nl2br(htmlspecialchars($address ?: '—')) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($mode === 'edit'): ?>
                        <!-- Photo upload -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Profile Photo <span class="text-gray-400">(max 5MB)</span></label>
                            <input type="file" name="profile_image" accept="image/*" class="w-full px-4 py-3 border-2 border-dashed rounded-lg file:mr-4 file:py-2 file:px-6 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                        </div>

                        <!-- Save button -->
                        <div class="pt-6 border-t border-gray-100 flex justify-end">
                            <button type="button" id="showConfirmSave" class="px-10 py-4 bg-blue-600 hover:bg-blue-700 text-white font-semibold text-lg rounded-xl shadow-lg transition hover:scale-[1.02]">
                                Save Changes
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
// ── Barangay cascading + pre-selection ──────────────────────────────────────
const barangays = {
    "Olongapo City": ["Asinan","Banicain","Barreto","East Bajac-Bajac","East Tapinac","Gordon Heights","Kalaklan","Mabayuan","New Cabalan","New Ilalim","New Kababae","New Kalalake","Old Cabalan","Pag-asa","Santa Rita","West Bajac-Bajac","West Tapinac"],
    "Subic": ["Aningway-Sacatihan","Asinan (Poblacion)","Asinan Proper","Baraca-Camachile (Poblacion)","Calapacuan","Calapandayan (Poblacion)","Cawag","Ilwas (Poblacion)","Mangan-Vaca","Matain","Pamatawan","San Isidro","Sto. Tomas","Wawandue (Poblacion)"],
    "Castillejos": ["Balaybay","Buenavista","Del Pilar","Looc","Magsaysay","Nagbayan","Nagbunga","San Agustin","San Jose (Poblacion)","San Juan (Poblacion)","San Nicolas","San Pablo","San Roque","Santa Maria"]
};

const munSelect = document.getElementById('municipality');
const brgySelect = document.getElementById('barangay');

function populateBarangays(mun) {
    brgySelect.innerHTML = '<option value="">Select Barangay *</option>';
    if (barangays[mun]) {
        barangays[mun].forEach(brgy => {
            const opt = document.createElement('option');
            opt.value = brgy;
            opt.textContent = brgy;
            if (brgy === "<?= htmlspecialchars($selected_barangay ?? '', ENT_QUOTES) ?>") {
                opt.selected = true;
            }
            brgySelect.appendChild(opt);
        });
    }
}

munSelect.addEventListener('change', () => populateBarangays(munSelect.value));

// Run once on load if municipality is pre-selected
if (munSelect.value) {
    populateBarangays(munSelect.value);
}

// ── Contact number strict input ─────────────────────────────────────────────
const contactInput = document.getElementById('contact_number');
const helpText = document.getElementById('contact-help');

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
            helpText.textContent = "11 digits — starts with 09";
            helpText.className = "mt-1.5 text-xs text-gray-500";
        } else if (val.length === 11 && val.startsWith('09')) {
            this.classList.remove('border-red-500');
            this.classList.add('border-green-500');
            helpText.textContent = "Valid ✓";
            helpText.className = "mt-1.5 text-xs text-green-600 font-medium";
        } else {
            this.classList.add('border-red-500');
            this.classList.remove('border-green-500');
            helpText.textContent = val.length < 11 ? `Need ${11 - val.length} more digit${11 - val.length === 1 ? '' : 's'}` : "Must start with 09";
            helpText.className = "mt-1.5 text-xs text-red-600 font-medium";
        }
    });
}

// ── Form validation before modal ────────────────────────────────────────────
document.getElementById('showConfirmSave')?.addEventListener('click', () => {
    let valid = true;
    document.querySelectorAll('#profileForm [required]').forEach(el => {
        if (!el.value.trim()) {
            valid = false;
            el.classList.add('border-red-500');
        } else {
            el.classList.remove('border-red-500');
        }
    });

    if (contactInput && !/^09\d{9}$/.test(contactInput.value)) {
        valid = false;
        contactInput.classList.add('border-red-500');
    }

    if (valid) {
        document.getElementById('confirmSaveModal')?.classList.remove('hidden');
    } else {
        alert("Please fill in all required (*) fields correctly.");
    }
});

// Modal controls
document.getElementById('cancelSave')?.addEventListener('click', () => document.getElementById('confirmSaveModal')?.classList.add('hidden'));
document.getElementById('confirmSave')?.addEventListener('click', () => document.getElementById('profileForm')?.submit());
document.getElementById('confirmSaveModal')?.addEventListener('click', e => {
    if (e.target === e.currentTarget) e.currentTarget.classList.add('hidden');
});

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