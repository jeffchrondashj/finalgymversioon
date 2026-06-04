<?php
// admin/view_profile_member.php
// Read-only member profile viewer for admin
ob_start();
require '../includes/header.php';  // ← Change to your admin header if different
include 'sidebar.php'; // ← Admin sidebar
require '../config/database.php';

// Security: Only admins (adjust condition to your actual role system)
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

// Get member_id from URL
$member_id = filter_input(INPUT_GET, 'member_id', FILTER_VALIDATE_INT);

if (!$member_id || $member_id <= 0) {
    $_SESSION['admin_message'] = ['type' => 'error', 'text' => 'Invalid member ID.'];
    header('Location: members.php');
    exit;
}

// Fetch member data
$stmt = $pdo->prepare("SELECT *, 
    FLOOR(DATEDIFF(CURDATE(), birthdate) / 365.25) AS calculated_age 
    FROM users 
    WHERE id = ?");
$stmt->execute([$member_id]);
$member = $stmt->fetch();

if (!$member) {
    $_SESSION['admin_message'] = ['type' => 'error', 'text' => 'Member not found.'];
    header('Location: members.php');
    exit;
}

// Calculate current academic year (Philippine school year logic)
$current_academic_year = (date('n') >= 8)
    ? date('Y') . '-' . (date('Y') + 1)
    : (date('Y') - 1) . '-' . date('Y');

$membership_category = $member['membership_category'] ?? 'Regular';
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-5xl mx-auto">

        <!-- Header / Navigation -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-8 gap-4">
            <div>
                <h1 class="text-3xl font-bold text-gray-800">
                    Member Profile
                </h1>
                <p class="text-gray-600 mt-1">
                    #<?= htmlspecialchars($member_id) ?> • 
                    <?= htmlspecialchars($member['first_name'] . ' ' . $member['last_name']) ?>
                </p>
            </div>
            <div class="flex flex-wrap gap-3">
                <a href="members.php" class="bg-gray-600 text-white px-6 py-3 rounded-lg hover:bg-gray-700 transition shadow">
                    ← Back to Members
                </a>
                <!-- Optional: link to edit if you have an edit page -->
                <!-- <a href="edit_member.php?id=<?= $member_id ?>" class="bg-blue-600 text-white px-6 py-3 rounded-lg hover:bg-blue-700 transition shadow">Edit Profile</a> -->
            </div>
        </div>

        <!-- Messages -->
        <?php if (isset($_SESSION['admin_message'])): ?>
            <div class="mb-6 px-6 py-4 rounded-lg <?= $_SESSION['admin_message']['type'] === 'error' ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' ?>">
                <?= htmlspecialchars($_SESSION['admin_message']['text']) ?>
            </div>
            <?php unset($_SESSION['admin_message']); ?>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-10">

            <!-- Left column - Photo & Summary -->
            <div class="text-center lg:text-left">
                <div class="mx-auto lg:mx-0 w-56 h-56 rounded-full overflow-hidden border-8 border-gray-200 shadow-xl">
                    <img src="<?= $member['profile_image'] 
                        ? '../uploads/' . htmlspecialchars($member['profile_image']) 
                        : '../assets/profile_image/default-avatar.png' ?>"
                         alt="Profile Photo"
                         class="w-full h-full object-cover"
                         onerror="this.src='../assets/profile_image/default-avatar.png';">
                </div>

                <h2 class="mt-6 text-2xl font-bold text-gray-800">
                    <?= htmlspecialchars(trim(
                        $member['first_name'] . ' ' .
                        ($member['middle_name'] ? $member['middle_name'][0] . '. ' : '') .
                        $member['last_name'] .
                        ($member['suffix'] ? ' ' . $member['suffix'] : '')
                    )) ?>
                </h2>

                <p class="text-lg text-gray-600 capitalize mt-1">
                    <?= htmlspecialchars($member['user_role'] ?? 'Member') ?>
                </p>

                <div class="mt-3 inline-block px-4 py-1 rounded-full text-sm font-medium
                    <?php
                    if ($membership_category === 'Student') echo 'bg-green-100 text-green-800';
                    elseif ($membership_category === 'Senior') echo 'bg-purple-100 text-purple-800';
                    elseif ($membership_category === 'PWD') echo 'bg-orange-100 text-orange-800';
                    else echo 'bg-blue-100 text-blue-800';
                    ?>">
                    <?= htmlspecialchars($membership_category) ?> Member
                </div>

                <?php if ($membership_category === 'Student'): ?>
                    <p class="text-sm text-gray-600 mt-2">
                        Academic Year: <?= htmlspecialchars($current_academic_year) ?>
                    </p>
                <?php endif; ?>

                <p class="text-sm text-gray-500 mt-3">
                    Member since <?= date('F Y', strtotime($member['created_at'] ?? 'now')) ?>
                </p>
            </div>

            <!-- Right column - Details -->
            <div class="lg:col-span-2">
                <div class="bg-white rounded-2xl shadow-lg p-8 space-y-7">

                    <!-- Personal Information -->
                    <div>
                        <h3 class="text-xl font-semibold text-gray-800 mb-4">Personal Information</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-600">First Name</label>
                                <p class="mt-1 text-lg"><?= htmlspecialchars($member['first_name'] ?: '—') ?></p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-600">Middle Name</label>
                                <p class="mt-1 text-lg"><?= htmlspecialchars($member['middle_name'] ?: '—') ?></p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-600">Last Name</label>
                                <p class="mt-1 text-lg font-semibold"><?= htmlspecialchars($member['last_name'] ?: '—') ?></p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-600">Suffix</label>
                                <p class="mt-1 text-lg"><?= htmlspecialchars($member['suffix'] ?: '—') ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Contact & Identity -->
                    <div class="pt-6 border-t">
                        <h3 class="text-xl font-semibold text-gray-800 mb-4">Contact & Identity</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-600">Email Address</label>
                                <p class="mt-1 text-lg"><?= htmlspecialchars($member['email'] ?: '—') ?></p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-600">Nationality</label>
                                <p class="mt-1 text-lg"><?= htmlspecialchars($member['nationality'] ?: 'Filipino') ?></p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-600">Gender</label>
                                <p class="mt-1 text-lg capitalize"><?= htmlspecialchars($member['gender'] ?: '—') ?></p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-600">Birthdate</label>
                                <p class="mt-1 text-lg">
                                    <?= $member['birthdate'] ? date('F j, Y', strtotime($member['birthdate'])) : '—' ?>
                                </p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-600">Age</label>
                                <p class="mt-1 text-lg font-bold text-blue-600">
                                    <?= $member['calculated_age'] ? $member['calculated_age'] . ' years old' : 'Not set' ?>
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Membership -->
                    <div class="pt-6 border-t">
                        <h3 class="text-xl font-semibold text-gray-800 mb-4">Membership</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-600">Category</label>
                                <p class="mt-1 text-lg font-medium capitalize"><?= htmlspecialchars($membership_category) ?></p>
                            </div>
                            <?php if ($membership_category === 'Student'): ?>
                                <div>
                                    <label class="block text-sm font-medium text-gray-600">Academic Year</label>
                                    <p class="mt-1 text-lg"><?= htmlspecialchars($current_academic_year) ?></p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Student ID (if applicable) -->
                    <?php if ($membership_category === 'Student'): ?>
                        <div class="pt-6 border-t">
                            <h3 class="text-xl font-semibold text-gray-800 mb-4">Student Verification</h3>
                            <div>
                                <label class="block text-sm font-medium text-gray-600 mb-2">Student / School ID</label>
                                <?php if ($member['student_id_image']): ?>
                                    <a href="../uploads/student_ids/<?= htmlspecialchars($member['student_id_image']) ?>" 
                                       target="_blank" 
                                       class="inline-flex items-center text-blue-600 hover:text-blue-800 font-medium">
                                        View Uploaded Student ID →
                                    </a>
                                <?php else: ?>
                                    <p class="text-gray-500 italic">No student ID document uploaded</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Address -->
                    <div class="pt-6 border-t">
                        <h3 class="text-xl font-semibold text-gray-800 mb-4">Address</h3>
                        <p class="text-lg text-gray-700 whitespace-pre-line">
                            <?= nl2br(htmlspecialchars($member['address'] ?: '—')) ?>
                        </p>
                    </div>

                </div>
            </div>
        </div>
    </div>
</main>
<?php
ob_end_flush();
require '../includes/footer.php';
?>