<?php
// Session & Role Check
if (!isset($_SESSION['user_id'], $_SESSION['user_role']) || $_SESSION['user_role'] !== 'member') {
    header('Location: ../../login.php');
    exit;
}

require_once '../config/database.php';

$current_page = basename($_SERVER['PHP_SELF']);
$user_id = $_SESSION['user_id'];

// Fetch user info
$stmt = $pdo->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Filesystem path (server check)
$upload_dir = __DIR__ . '/../uploads/profile-photo/';

// URL path (browser)
$upload_url = '../uploads/profile-photo/';

// Default image
$profile_image = $upload_url . 'default-avatar.png';

// Fetch active profile image from profile_images table
$img_stmt = $pdo->prepare("
    SELECT filename
    FROM profile_images
    WHERE user_id = ? AND is_active = 1
    ORDER BY created_at DESC
    LIMIT 1
");
$img_stmt->execute([$user_id]);
$activeImage = $img_stmt->fetchColumn();

if ($activeImage && file_exists($upload_dir . $activeImage)) {
    $profile_image = $upload_url . htmlspecialchars($activeImage);
}

$full_name = htmlspecialchars($user['first_name'] . ' ' . $user['last_name']);
?>

<nav id="sidebar"
     class="bg-gray-900 text-white w-72 min-h-screen fixed left-0 top-16 bottom-0 overflow-y-auto
            transform -translate-x-full lg:translate-x-0 transition-transform duration-300 z-30 flex flex-col">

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
                <span class="font-semibold text-lg">Membership</span>
                <svg id="members-chevron" class="w-5 h-5 transition-transform" fill="none" stroke="currentColor"
                     viewBox="0 0 24 24">
                    <path stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>

            <div id="members-group" class="hidden pl-8 space-y-2">
                <a href="membership-details.php"
                   class="block py-2 hover:text-indigo-400">Membership Details</a>
                <a href="attendance-history.php"
                   class="block py-2 hover:text-indigo-400">Attendance History</a>
            </div>
        </div>

        <!-- CLASSES -->
        <div class="space-y-2">
            <button onclick="toggleGroup('classes-group')"
                    class="w-full flex justify-between items-center py-4 px-5 rounded-xl hover:bg-gray-800">
                <span class="font-semibold text-lg">Classes</span>
                <svg id="classes-chevron" class="w-5 h-5 transition-transform" fill="none" stroke="currentColor"
                     viewBox="0 0 24 24">
                    <path stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>

            <div id="classes-group" class="hidden pl-8 space-y-2">
                <a href="book-class.php" class="block py-2 hover:text-indigo-400">Manage Classes</a>
                <a href="my-class.php" class="block py-2 hover:text-indigo-400">My Classes</a>
                
            </div>
        </div>

        <!-- TRAINING -->
        <div class="space-y-2">
            <button onclick="toggleGroup('training-group')"
                    class="w-full flex justify-between items-center py-4 px-5 rounded-xl hover:bg-gray-800">
                <span class="font-semibold text-lg">Training Plans</span>
                <svg id="training-chevron" class="w-5 h-5 transition-transform" fill="none" stroke="currentColor"
                     viewBox="0 0 24 24">
                    <path stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>

            <div id="training-group" class="hidden pl-8 space-y-2">
                <a href="member_workout_routines_plan.php"
                   class="block py-2 hover:text-indigo-400">My Workout Plans</a>
                <a href="progress.php"
                   class="block py-2 hover:text-indigo-400">My Progress</a>
            </div>
        </div>
           <a href="my_testimony.php"
           class="<?= $current_page === 'my_testimony.php' ? 'bg-gray-800' : 'hover:bg-gray-800' ?>
                  flex items-center py-4 px-5 rounded-xl transition">
            <span class="font-semibold text-lg">My Testimony</span>
        </a>
  <a href="view_coaches.php"
           class="<?= $current_page === 'view_coaches.php' ? 'bg-gray-800' : 'hover:bg-gray-800' ?>
                  flex items-center py-4 px-5 rounded-xl transition">
            <span class="font-semibold text-lg">Gym Coaches</span>
        </a>
        <a href="transaction_history.php"
           class="<?= $current_page === 'transaction_history.php' ? 'bg-gray-800' : 'hover:bg-gray-800' ?>
                  flex items-center py-4 px-5 rounded-xl transition">
            <span class="font-semibold text-lg">Transaction History</span>
        </a>

        <!-- NOTIFICATIONS -->
        <a href="notification.php"
           class="<?= $current_page === 'notification.php' ? 'bg-gray-800' : 'hover:bg-gray-800' ?>
                  flex items-center py-4 px-5 rounded-xl transition">
            <span class="font-semibold text-lg">Notifications</span>
        </a>

        <a href="announcement.php"
           class="<?= $current_page === 'announcement.php' ? 'bg-gray-800' : 'hover:bg-gray-800' ?>
                  flex items-center py-4 px-5 rounded-xl transition">
            <span class="font-semibold text-lg">Announcement</span>
        </a>

        <!-- PROFILE -->
        <a href="profile.php"
           class="<?= $current_page === 'profile.php' ? 'bg-gray-800' : 'hover:bg-gray-800' ?>
                  flex items-center py-4 px-5 rounded-xl transition">
            <span class="font-semibold text-lg">My Profile</span>
        </a>
    </div>
  <br> <br>
</nav>

<script>
function toggleGroup(id) {
    const group = document.getElementById(id);
    const chevron = document.getElementById(id.replace('-group', '-chevron'));

    group.classList.toggle('hidden');
    chevron.classList.toggle('rotate-180');
}
</script>
