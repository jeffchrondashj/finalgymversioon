<?php
// Session & Role Check
if (!isset($_SESSION['user_id'], $_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../../login.php');
    exit;
}

require_once '../config/database.php';

$current_page = basename($_SERVER['PHP_SELF']);
$user_id = $_SESSION['user_id'];

// Fetch user info
$stmt = $pdo->prepare("SELECT first_name, last_name, profile_image FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Default image
$profile_image = '../assets/profile_image/default-avatar.png';

// 1) Fetch active profile image from profile_images table
$img_stmt = $pdo->prepare("
    SELECT filename
    FROM profile_images
    WHERE user_id = ? AND is_active = 1
    ORDER BY created_at DESC
    LIMIT 1
");
$img_stmt->execute([$user_id]);
$activeImage = $img_stmt->fetchColumn();

$upload_dir = __DIR__ . '/../uploads/profile-photo/';
$upload_url = '../uploads/profile-photo/';

// If active image exists, use it
if ($activeImage && file_exists($upload_dir . $activeImage)) {
    $profile_image = $upload_url . htmlspecialchars($activeImage);
}
// 2) If not found, use old profile_image from users table (fallback)
elseif (!empty($user['profile_image']) && file_exists($upload_dir . $user['profile_image'])) {
    $profile_image = $upload_url . htmlspecialchars($user['profile_image']);
}

$full_name = htmlspecialchars($user['first_name'] . ' ' . $user['last_name']);
?>


<nav id="sidebar"
     class="bg-gray-900 text-white w-72 min-h-screen fixed left-0 top-16 bottom-0 z-40 
            -translate-x-full lg:translate-x-0 transition-transform duration-300 
            flex flex-col overflow-y-auto">
    <!-- CONTENT -->
    <div class="flex-1 px-6 py-8 space-y-6">
        <!-- PROFILE HEADER -->
        <div class="text-center">
            <div class="mx-auto w-20 h-20 rounded-full overflow-hidden border-8 border-gray-200 shadow-xl">
                <img src="<?= $profile_image ?>"
                     alt="Profile Photo"
                     class="w-full h-full object-cover"
                     onerror="this.onerror=null; this.src='../assets/profile_image/default-avatar.png';">
            </div>

            <h2 class="mt-2 text-xl font-bold"><?= $full_name ?></h2>
            <p class="text-sm opacity-70 capitalize"><?= $_SESSION['user_role'] ?></p>

            <div class="h-1 w-full bg-gradient-to-r from-indigo-500 to-purple-600 mt-6 rounded-full"></div>
        </div>

        <!-- DASHBOARD -->
        <a href="dashboard.php"
           class="<?= $current_page === 'dashboard.php' ? 'bg-indigo-600 shadow-lg' : 'hover:bg-gray-800' ?>
                  flex items-center gap-4 py-4 px-5 rounded-xl transition">
            <span class="font-semibold text-lg">Dashboard</span>
        </a>

        <!-- MEMBERS -->
        <div class="space-y-2">
            <button onclick="toggleGroup('members-group')"
                    class="w-full flex justify-between items-center py-4 px-5 rounded-xl hover:bg-gray-800">
                <span class="font-semibold text-lg">Members</span>
                <svg id="members-chevron" class="w-5 h-5 transition-transform" fill="none" stroke="currentColor"
                     viewBox="0 0 24 24">
                    <path stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>

            <div id="members-group" class="hidden pl-8 space-y-2">
               <a href="attendance.php" target="_blank"        class="block py-2.5 hover:text-indigo-400 transition">Check-in Attendance</a>
                    <a href="live-count.php" target="_blank"        class="block py-2.5 hover:text-indigo-400 transition">Live Attendance Count</a>
                    <a href="membership-list.php"                   class="block py-2.5 hover:text-indigo-400 transition">Active Members</a>
                    <a href="view_member_profile.php"               class="block py-2.5 hover:text-indigo-400 transition">Member Profiles</a>
                    <a href="view_member_workout_plan.php"          class="block py-2.5 hover:text-indigo-400 transition">Workout Plans</a>
                    <a href="view_member_progress.php"        class="block py-2.5 hover:text-indigo-400 transition">Member Progress</a>
                    <a href="class-bookings-list.php"              class="block py-2.5 hover:text-indigo-400 transition">Class Bookings</a>
            </div>
        </div>

        <!-- Manage group -->
        <div class="space-y-2">
            <button onclick="toggleGroup('manage-group')"
                    class="w-full flex justify-between items-center py-4 px-5 rounded-xl hover:bg-gray-800">
                <span class="font-semibold text-lg">Manage</span>
                <svg id="manage-chevron" class="w-5 h-5 transition-transform" fill="none" stroke="currentColor"
                     viewBox="0 0 24 24">
                    <path stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>

            <div id="manage-group" class="hidden pl-8 space-y-2">
                <a href="manage_announcements.php"  class="block py-2.5 hover:text-indigo-400 transition">Announcements</a>
                   <a href="manage-coaches.php"  class="block py-2.5 hover:text-indigo-400 transition">Coaches</a>
                    <a href="manage_plans.php"          class="block py-2.5 hover:text-indigo-400 transition">Membership Plans</a>
                    <a href="manage_workout_plans.php"  class="block py-2.5 hover:text-indigo-400 transition">Workout Plans</a>
                    <a href="manage-class.php"          class="block py-2.5 hover:text-indigo-400 transition">Gym Classes</a>
                    <a href="manage-users.php"          class="block py-2.5 hover:text-indigo-400 transition">Users</a>
                     <a href="backup.php" target="_blank"         class="block py-2.5 hover:text-indigo-400 transition">Backup</a>
            </div>
        </div>

        <!-- approval -->
        <div class="space-y-2">
            <button onclick="toggleGroup('approval-group')"
                    class="w-full flex justify-between items-center py-4 px-5 rounded-xl hover:bg-gray-800">
                <span class="font-semibold text-lg">Pending Approval</span>
                <svg id="approval-chevron" class="w-5 h-5 transition-transform" fill="none" stroke="currentColor"
                     viewBox="0 0 24 24">
                    <path stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>

            <div id="approval-group" class="hidden pl-8 space-y-2">
                 <a href="book-approval.php"            class="block py-2.5 hover:text-indigo-400 transition">Class Bookings</a>
                    <a href="membership_requests.php"      class="block py-2.5 hover:text-indigo-400 transition">Membership Requests</a>
            </div>
        </div>

           <!-- CLASSES -->
        <div class="space-y-2">
            <button onclick="toggleGroup('history-group')"
                    class="w-full flex justify-between items-center py-4 px-5 rounded-xl hover:bg-gray-800">
                <span class="font-semibold text-lg">History</span>
                <svg id="hsitory-chevron" class="w-5 h-5 transition-transform" fill="none" stroke="currentColor"
                     viewBox="0 0 24 24">
                    <path stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>

            <div id="history-group" class="hidden pl-8 space-y-2">
                <a href="class-booking-payment-history.php"            class="block py-2.5 hover:text-indigo-400 transition">Bookings History</a>
                    <a href="membership-payment-history.php"      class="block py-2.5 hover:text-indigo-400 transition">Membership History</a>
                    <a href="attendance-history.php"      class="block py-2.5 hover:text-indigo-400 transition">Attendance History</a>
            </div>
        </div>
        

        <!-- report -->
        <div class="space-y-2">
            <button onclick="toggleGroup('report-group')"
                    class="w-full flex justify-between items-center py-4 px-5 rounded-xl hover:bg-gray-800">
                <span class="font-semibold text-lg">Reports</span>
                <svg id="report-chevron" class="w-5 h-5 transition-transform" fill="none" stroke="currentColor"
                     viewBox="0 0 24 24">
                    <path stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>

            <div id="report-group" class="hidden pl-8 space-y-2">
                <a href="attendance_report.php" target="_blank"
                   class="block py-2 hover:text-indigo-400">Attendance Report</a>
                <a href="class-booking-report.php" target="_blank"
                   class="block py-2 hover:text-indigo-400">Class Booking Report</a>
                <a href="membership_payment_report.php" target="_blank"
                   class="block py-2 hover:text-indigo-400">Membership Payment Report</a>
            </div>
        </div>
        
       <!-- cms -->
        <div class="space-y-2">
            <button onclick="toggleGroup('cms-group')"
                    class="w-full flex justify-between items-center py-4 px-5 rounded-xl hover:bg-gray-800">
                <span class="font-semibold text-lg">Landing Page</span>
                <svg id="cms-chevron" class="w-5 h-5 transition-transform" fill="none" stroke="currentColor"
                     viewBox="0 0 24 24">
                    <path stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>

            <div id="cms-group" class="hidden pl-8 space-y-2">
                <a href="site_settings.php"     class="block py-2.5 hover:text-indigo-400 transition">General Settings</a>
                    <a href="manage-faqs.php"       class="block py-2.5 hover:text-indigo-400 transition">FAQs</a>
                    <a href="manage-services.php"   class="block py-2.5 hover:text-indigo-400 transition">Services</a>
                    <a href="why-us.php"            class="block py-2.5 hover:text-indigo-400 transition">Why Choose Us</a>
                    <a href="hero-carousel.php"     class="block py-2.5 hover:text-indigo-400 transition">Hero Carousel</a>
                     <a href="manage-contact-submission.php"     class="block py-2.5 hover:text-indigo-400 transition">Contact Messages</a>
                     <a href="testimony_approval.php"    class="block py-2.5 hover:text-indigo-400 transition">Testimony Approval</a>
            </div>
        </div

        <!-- NOTIFICATIONS -->
        <a href="notification.php"
           class="<?= $current_page === 'notification.php' ? 'bg-gray-800' : 'hover:bg-gray-800' ?>
                  flex items-center py-4 px-5 rounded-xl transition">
            <span class="font-semibold text-lg">Notifications</span>
        </a>

        <!-- PROFILE -->
        <a href="profile.php"
           class="<?= $current_page === 'profile.php' ? 'bg-gray-800' : 'hover:bg-gray-800' ?>
                  flex items-center py-4 px-5 rounded-xl transition">
            <span class="font-semibold text-lg">My Profile</span>
        </a>
    </div>
        
        
<div><br> <br></div>
 
</nav>

<script>
function toggleGroup(id) {
    const group = document.getElementById(id);
    const chevron = document.getElementById(id.replace('-group', '-chevron'));

    group.classList.toggle('hidden');
    chevron.classList.toggle('rotate-180');
}
</script>
