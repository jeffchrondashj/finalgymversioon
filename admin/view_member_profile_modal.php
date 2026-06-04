<?php
// admin/view_member_profile_modal.php
// Loaded via fetch into modal on membership_requests.php etc.

require_once '../config/database.php';

session_start();
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    http_response_code(403);
    exit("<div class='p-8 text-center text-red-600 font-medium'>Access denied</div>");
}

$member_id = $_GET['id'] ?? null;
if (!$member_id || !is_numeric($member_id)) {
    exit("<div class='p-8 text-center text-red-600 font-medium'>Invalid member ID</div>");
}

try {
    $stmt = $pdo->prepare("
        SELECT u.*,
               pi.filename AS profile_image,
               FLOOR(DATEDIFF(CURDATE(), u.birthdate) / 365.25) AS calculated_age
        FROM users u
        LEFT JOIN profile_images pi
            ON pi.user_id = u.id AND pi.is_active = 1
        WHERE u.id = ?
    ");
    $stmt->execute([$member_id]);
    $member = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$member) {
        exit("<div class='p-8 text-center text-red-600 font-medium'>Member not found</div>");
    }
} catch (Exception $e) {
    exit("<div class='p-8 text-center text-red-600 font-medium'>Database error</div>");
}

// Current academic year (August start convention)
$current_academic_year = (date('n') >= 8)
    ? date('Y') . '-' . (date('Y') + 1)
    : (date('Y') - 1) . '-' . date('Y');
?>
<!-- Modal content -->
<div class="bg-white rounded-xl shadow-2xl overflow-hidden relative">

    <!-- Close Button - Top Right Corner -->
    <button type="button" onclick="closeMemberModal()"
            class="absolute top-4 right-4 z-10 w-10 h-10 flex items-center justify-center rounded-full bg-white/90 hover:bg-white text-gray-600 hover:text-gray-900 shadow-lg hover:shadow-xl transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-indigo-500">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
        </svg>
    </button>

    <!-- Header -->
    <div class="bg-gradient-to-r from-indigo-600 to-blue-700 text-white px-6 py-5">
        <div>
            <h2 class="text-xl md:text-2xl font-bold">Member Profile</h2>
            <p class="text-indigo-100 text-sm mt-1">
                <?php if (!empty($member['member_id'])): ?>
                    Member #: <?= htmlspecialchars($member['member_id']) ?>
                <?php endif; ?>
            </p>
        </div>
    </div>

    <!-- Body -->
    <div class="p-6 md:p-8">

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

            <!-- Left column - Photo & summary -->
            <div class="text-center lg:text-left">
                <div class="inline-block w-40 h-40 md:w-48 md:h-48 rounded-full overflow-hidden border-4 border-white shadow-xl mx-auto lg:mx-0">
                    <img src="<?= $member['profile_image']
                        ? '../uploads/profile-photo/' . htmlspecialchars($member['profile_image'])
                        : '../assets/profile_image/default-avatar.png' ?>"
                         alt="Profile Photo"
                         class="w-full h-full object-cover"
                         onerror="this.src='../assets/profile_image/default-avatar.png'">
                </div>

                <h3 class="mt-5 text-xl md:text-2xl font-bold text-gray-900">
                    <?= htmlspecialchars(trim(
                        $member['first_name'] . ' ' .
                        ($member['middle_name'] ? $member['middle_name'][0] . '. ' : '') .
                        $member['last_name'] . ($member['suffix'] ? ' ' . $member['suffix'] : '')
                    )) ?>
                </h3>

                <p class="text-base text-gray-600 capitalize mt-1">
                    <?= htmlspecialchars($member['role'] ?? 'Member') ?>
                </p>

                <div class="mt-4 inline-block px-4 py-1.5 rounded-full text-sm font-semibold
                    <?php
                    $cat = $member['membership_category'] ?? 'Regular';
                    if ($cat === 'Student') echo 'bg-green-100 text-green-800';
                    else echo 'bg-blue-100 text-blue-800';
                    ?>">
                    <?= htmlspecialchars($cat) ?> Member
                </div>

                <?php if ($member['membership_category'] === 'Student'): ?>
                    <p class="mt-3 text-sm text-gray-700 font-medium">
                        <i class="fas fa-calendar-alt mr-1 text-green-600"></i>
                        Academic Year <?= htmlspecialchars($current_academic_year) ?>
                    </p>
                <?php endif; ?>

                <p class="mt-4 text-sm text-gray-500">
                    Joined <?= date('F d, Y', strtotime($member['created_at'] ?? 'now')) ?>
                </p>
            </div>

            <!-- Right column - Details -->
            <div class="lg:col-span-2 space-y-6">

                <!-- Personal Information -->
                <div class="bg-gray-50 p-5 md:p-6 rounded-xl border border-gray-200">
                    <h4 class="text-lg font-semibold text-gray-800 mb-4 flex items-center gap-2">
                        <i class="fas fa-user text-indigo-600"></i> Personal Information
                    </h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 text-sm">
                        <div>
                            <p class="text-gray-500">Email</p>
                            <p class="font-medium mt-1"><?= htmlspecialchars($member['email'] ?? '—') ?></p>
                        </div>
                         <div>
                            <p class="text-gray-500">Contact Number</p>
                            <p class="font-medium mt-1"><?= htmlspecialchars($member['contact_number'] ?? '—') ?></p>
                        </div>
                        <div>
                            <p class="text-gray-500">Gender</p>
                            <p class="font-medium mt-1 capitalize"><?= htmlspecialchars($member['gender'] ?? '—') ?></p>
                        </div>
                        <div>
                            <p class="text-gray-500">Birthdate</p>
                            <p class="font-medium mt-1">
                                <?= $member['birthdate'] ? date('F j, Y', strtotime($member['birthdate'])) : '—' ?>
                            </p>
                        </div>
                        <div>
                            <p class="text-gray-500">Age</p>
                            <p class="font-medium mt-1">
                                <?= $member['calculated_age'] ? $member['calculated_age'] . ' years' : '—' ?>
                            </p>
                        </div>
                        <div class="sm:col-span-2">
                            <p class="text-gray-500">Nationality</p>
                            <p class="font-medium mt-1"><?= htmlspecialchars($member['nationality'] ?? 'Filipino') ?></p>
                        </div>
                    </div>
                </div>

                <!-- Address -->
                <div class="bg-gray-50 p-5 md:p-6 rounded-xl border border-gray-200">
                    <h4 class="text-lg font-semibold text-gray-800 mb-4 flex items-center gap-2">
                        <i class="fas fa-home text-indigo-600"></i> Home Address
                    </h4>
                    <p class="text-gray-800 whitespace-pre-line leading-relaxed">
                        <?= nl2br(htmlspecialchars($member['address'] ?? 'Not provided')) ?>
                    </p>
                </div>

                <!-- Student ID Section -->
                <?php if ($member['membership_category'] === 'Student'): ?>
                    <div class="bg-gray-50 p-5 md:p-6 rounded-xl border border-gray-200">
                        <h4 class="text-lg font-semibold text-gray-800 mb-4 flex items-center gap-2">
                            <i class="fas fa-id-card text-indigo-600"></i> Student Verification
                        </h4>
                        <div class="flex flex-col sm:flex-row gap-6">
                            <div class="flex-1">
                                <p class="text-sm text-gray-500 mb-2">Student ID</p>
                                <?php if ($member['student_id_image']): ?>
                                    <a href="../uploads/student_ids/<?= htmlspecialchars($member['student_id_image']) ?>"
                                       target="_blank"
                                       class="inline-flex items-center px-5 py-2.5 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition text-sm">
                                        <i class="fas fa-eye mr-2"></i> View ID Image
                                    </a>
                                <?php else: ?>
                                    <p class="text-red-600 font-medium text-sm">No ID uploaded</p>
                                <?php endif; ?>
                            </div>
                            <div class="flex-1">
                                <p class="text-sm text-gray-500 mb-2">Academic Year</p>
                                <p class="text-base font-medium"><?= htmlspecialchars($current_academic_year) ?></p>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </div>

    <!-- Footer -->
    <div class="px-6 py-5 bg-gray-50 border-t flex justify-end gap-3">
        <button type="button" onclick="closeMemberModal()"
                class="px-6 py-2.5 bg-gray-700 hover:bg-gray-800 text-white rounded-lg font-medium transition-colors duration-200">
            Close
        </button>
    </div>

</div>
