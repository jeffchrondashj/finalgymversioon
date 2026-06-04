<?php
declare(strict_types=1);

require '../includes/header.php';
require '../config/database.php';
include 'sidebar.php';

// ────────────────────────────────────────────────
// ACCESS CONTROL
// ────────────────────────────────────────────────
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

$isAdmin = ($_SESSION['user_role'] === 'admin');

// ────────────────────────────────────────────────
// CSRF Token Generation
// ────────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ────────────────────────────────────────────────
// CONFIGURATION
// ────────────────────────────────────────────────
$uploadDir     = __DIR__ . '/uploads/profile-photo/';
$uploadUrl     = '../uploads/profile-photo/';
$allowedTypes  = ['jpg', 'jpeg', 'png', 'gif'];
$maxFileSize   = 2 * 1024 * 1024; // 2MB

$perPage       = 10;
$currentPage   = max(1, (int)($_GET['page'] ?? 1));
$offset        = ($currentPage - 1) * $perPage;

$message = '';

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0775, true);
}

// ────────────────────────────────────────────────
// HELPERS
// ────────────────────────────────────────────────
function getInitials(array $user): string
{
    $first = !empty($user['first_name']) ? mb_substr($user['first_name'], 0, 1) : '';
    $last  = !empty($user['last_name'])  ? mb_substr($user['last_name'],  0, 1) : '';
    $initials = strtoupper($first . $last);
    return $initials ?: 'U';
}

// ────────────────────────────────────────────────
// CREATE NEW USER (POST handling) — only members by default
// ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_user'])) {
    $errors = [];

    // CSRF validation
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $errors[] = "Security validation failed. Please try again.";
    } else {
        $first_name       = trim($_POST['first_name'] ?? '');
        $last_name        = trim($_POST['last_name'] ?? '');
        $email            = trim($_POST['email'] ?? '');
        $password         = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $role             = 'member'; // ← Staff can only create members

        // Server-side validation
        if (empty($first_name))       $errors[] = "First name is required.";
        if (empty($last_name))        $errors[] = "Last name is required.";
        if (empty($email))            $errors[] = "Email is required.";
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format.";
        if (strlen($password) < 8)    $errors[] = "Password must be at least 8 characters.";
        if ($password !== $confirm_password) $errors[] = "Passwords do not match.";

        // Check if email already exists
        $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $check->execute([$email]);
        if ($check->fetch()) {
            $errors[] = "This email is already registered.";
        }

        if (empty($errors)) {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            try {
                $stmt = $pdo->prepare("
                    INSERT INTO users 
                    (first_name, last_name, email, password, role, created_at) 
                    VALUES (?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([$first_name, $last_name, $email, $hashedPassword, $role]);

                $message = '<div class="text-green-700">Member created successfully!</div>';

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            } catch (PDOException $e) {
                $errors[] = "Database error: " . $e->getMessage();
            }
        }
    }

    if (!empty($errors)) {
        $message = '<div class="text-red-700">' . implode('<br>', $errors) . '</div>';
    }
}

// ────────────────────────────────────────────────
// DELETE USER
// ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    $user_id = (int)($_POST['user_id'] ?? 0);

    if ($user_id <= 0) {
        $message = '<div class="text-red-700">Invalid user ID.</div>';
    } elseif ($user_id === (int)$_SESSION['user_id']) {
        $message = '<div class="text-red-700">You cannot delete yourself.</div>';
    } else {
        // Optional: prevent staff from deleting admins (extra safety)
        if (!$isAdmin) {
            $checkRole = $pdo->prepare("SELECT role FROM users WHERE id = ?");
            $checkRole->execute([$user_id]);
            $targetRole = $checkRole->fetchColumn();
            if ($targetRole !== 'member') {
                $message = '<div class="text-red-700">You do not have permission to delete this user.</div>';
                goto skip_delete;
            }
        }

        try {
            $pdo->prepare("DELETE FROM profile_images WHERE user_id = ?")->execute([$user_id]);
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$user_id]);

            $message = '<div class="text-green-700">User deleted successfully.</div>';
        } catch (PDOException $e) {
            $message = '<div class="text-red-700">Error deleting user: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    }
    skip_delete:;
}

// ────────────────────────────────────────────────
// SEARCH & FILTER — only members
// ────────────────────────────────────────────────
$search = trim($_GET['search'] ?? '');

$where  = ["u.role = 'member'"];   // ← Forced: only members
$params = [];

if ($search !== '') {
    $where[] = "(u.member_id LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like, $like]);
}

$whereClause = 'WHERE ' . implode(' AND ', $where);

// ────────────────────────────────────────────────
// PAGINATION – TOTAL COUNT
// ────────────────────────────────────────────────
$countSql = "SELECT COUNT(*) FROM users u $whereClause";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalRows   = (int) $countStmt->fetchColumn();
$totalPages  = max(1, (int) ceil($totalRows / $perPage));

// ────────────────────────────────────────────────
// FETCH USERS — only members
// ────────────────────────────────────────────────
$sql = "
    SELECT 
        u.id,
        u.member_id,
        u.first_name,
        u.last_name,
        u.email,
        u.role,
        u.created_at,
        pi.filename AS profile_image
    FROM users u
    LEFT JOIN profile_images pi 
        ON pi.user_id = u.id 
       AND pi.is_active = 1
    $whereClause
    ORDER BY u.created_at DESC
    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($sql);
$stmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset,  PDO::PARAM_INT);

foreach ($params as $index => $value) {
    $stmt->bindValue($index + 1, $value, PDO::PARAM_STR);
}

$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="pt-20 px-6 lg:ml-72 min-h-screen">
    <div class="max-w-7xl mx-auto">

        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">Manage Members</h1>
                <p class="text-gray-600 mt-1 text-sm">
                    <?php if ($isAdmin): ?>
                        Admin view: only member accounts are shown here
                    <?php else: ?>
                        Staff view: you can only manage member accounts
                    <?php endif; ?>
                </p>
            </div>
            <button 
                type="button" 
                class="px-6 py-2.5 bg-green-600 text-white font-medium rounded-lg hover:bg-green-700 transition shadow-sm"
                onclick="openCreateModal()"
            >
                + Create New Member
            </button>
        </div>

        <?php if ($message): ?>
            <div class="mb-6 p-4 <?= strpos($message, 'successfully') !== false ? 'bg-green-50 border-green-200 text-green-800' : 'bg-red-50 border-red-200 text-red-800' ?> border rounded-lg">
                <?= $message ?>
            </div>
        <?php endif; ?>

        <!-- SEARCH (no role filter anymore) -->
        <form method="GET" class="mb-8 flex flex-wrap gap-4 items-end">
            <div class="flex-1 min-w-[280px]">
                <input type="search" name="search" value="<?= htmlspecialchars($search) ?>"
                       placeholder="Member ID, name, email..."
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            </div>
            <button type="submit" class="px-6 py-2.5 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition">
                Search
            </button>
        </form>

        <!-- USERS TABLE -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full min-w-max divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Profile</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Member ID</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Name</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Email</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Joined</th>
                            <th class="px-6 py-4 text-center text-xs font-semibold text-gray-600 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        <?php foreach ($users as $user): 
                            $initials = getInitials($user);
                            $avatar = $user['profile_image']
                                ? $uploadUrl . htmlspecialchars($user['profile_image'])
                                : "https://ui-avatars.com/api/?name={$initials}&background=6b7280&color=fff&size=128";
                            $fullName = trim($user['first_name'] . ' ' . $user['last_name']);
                        ?>
                        <tr class="hover:bg-gray-50 transition">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <img src="<?= $avatar ?>" alt="Profile" class="w-10 h-10 rounded-full object-cover ring-1 ring-gray-200">
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap font-mono text-sm text-gray-600">
                                <?= htmlspecialchars($user['member_id'] ?? '—') ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-gray-900">
                                <?= htmlspecialchars($fullName) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-gray-600">
                                <?= htmlspecialchars($user['email']) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-gray-600 text-sm">
                                <?= date('M j, Y', strtotime($user['created_at'])) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-center text-sm">
                                <?php if ($user['id'] !== $_SESSION['user_id']): ?>
                                    <button 
                                        type="button"
                                        class="text-red-600 hover:text-red-800 font-medium transition"
                                        onclick="openDeleteModal(<?= $user['id'] ?>, '<?= htmlspecialchars(addslashes($fullName)) ?>')"
                                    >
                                        Delete
                                    </button>
                                <?php else: ?>
                                    <span class="text-gray-400 font-medium">You</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>

                        <?php if (empty($users)): ?>
                        <tr>
                            <td colspan="6" class="px-6 py-16 text-center text-gray-500">
                                No members found matching your search.
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- PAGINATION -->
        <?php if ($totalPages > 1): ?>
        <div class="mt-8 flex justify-center gap-2 flex-wrap">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>"
                   class="px-4 py-2 rounded-lg text-sm font-medium transition
                        <?= $i === $currentPage 
                            ? 'bg-blue-600 text-white shadow-sm' 
                            : 'bg-white border border-gray-300 text-gray-700 hover:bg-gray-50' ?>">
                    <?= $i ?>
                </a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>

    </div>
</main>

<!-- ─── CREATE MEMBER MODAL ─────────────────────────────────────────────── -->
<div id="createModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 hidden">
    <div class="bg-white rounded-xl shadow-2xl max-w-lg w-full mx-4 overflow-hidden">
        <div class="p-6">
            <h3 class="text-xl font-semibold text-gray-900 mb-1">Create New Member</h3>
            <p class="text-gray-500 mb-6">Add a new member account.</p>

            <?php if ($message): ?>
                <div class="mb-6 p-4 <?= strpos($message, 'successfully') !== false ? 'bg-green-50 border-green-200 text-green-800' : 'bg-red-50 border-red-200 text-red-800' ?> border rounded-lg">
                    <?= $message ?>
                </div>
            <?php endif; ?>

            <form id="createUserForm" method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <input type="hidden" name="create_user" value="1">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">First Name</label>
                    <input type="text" name="first_name" id="first_name" required class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Last Name</label>
                    <input type="text" name="last_name" id="last_name" required class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                    <input type="email" name="email" id="email" required class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                    <input type="password" name="password" id="password" required minlength="8" class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Confirm Password</label>
                    <input type="password" name="confirm_password" id="confirm_password" required minlength="8" class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div class="md:col-span-2 flex justify-end gap-3 mt-4">
                    <button type="button" onclick="closeCreateModal()" class="px-5 py-2.5 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300 transition font-medium">
                        Cancel
                    </button>
                    <button type="submit" class="px-6 py-2.5 bg-green-600 text-white rounded-lg hover:bg-green-700 transition font-medium shadow-sm">
                        Create Member
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ─── DELETE CONFIRMATION MODAL ─────────────────────────────────────── -->
<div id="deleteModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 hidden">
    <div class="bg-white rounded-xl shadow-2xl max-w-md w-full mx-4 overflow-hidden">
        <div class="p-6">
            <h3 class="text-xl font-semibold text-gray-900 mb-3">Delete Member</h3>
            <p class="text-gray-600 mb-6">
                Are you sure you want to permanently delete 
                <span id="deleteUserName" class="font-medium text-gray-900"></span>?<br>
                This action cannot be undone.
            </p>

            <form id="deleteForm" method="POST">
                <input type="hidden" name="user_id" id="deleteUserId">
                <input type="hidden" name="delete_user" value="1">

                <div class="flex justify-end gap-3">
                    <button type="button" onclick="closeDeleteModal()" class="px-5 py-2.5 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300 transition font-medium">
                        Cancel
                    </button>
                    <button type="submit" class="px-5 py-2.5 bg-red-600 text-white rounded-lg hover:bg-red-700 transition font-medium shadow-sm">
                        Delete Member
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Modal Controls
function openCreateModal() {
    document.getElementById('createModal').classList.remove('hidden');
    document.getElementById('createUserForm').reset();
    const messageDiv = document.querySelector('#createModal .mb-6.p-4');
    if (messageDiv) messageDiv.remove();
}

function closeCreateModal() {
    document.getElementById('createModal').classList.add('hidden');
}

function openDeleteModal(userId, fullName) {
    document.getElementById('deleteUserId').value = userId;
    document.getElementById('deleteUserName').textContent = fullName;
    document.getElementById('deleteModal').classList.remove('hidden');
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.add('hidden');
}

document.getElementById('createModal').addEventListener('click', function(e) {
    if (e.target === this) closeCreateModal();
});

document.getElementById('deleteModal').addEventListener('click', function(e) {
    if (e.target === this) closeDeleteModal();
});

// Client-side validation
document.getElementById('createUserForm').addEventListener('submit', function(e) {
    const firstName       = document.getElementById('first_name').value.trim();
    const lastName        = document.getElementById('last_name').value.trim();
    const email           = document.getElementById('email').value.trim();
    const password        = document.getElementById('password').value;
    const confirmPassword = document.getElementById('confirm_password').value;

    let errors = [];

    if (!firstName)       errors.push('First name is required.');
    if (!lastName)        errors.push('Last name is required.');
    if (!email)           errors.push('Email is required.');
    if (!email.match(/^[\w-]+(\.[\w-]+)*@([\w-]+\.)+[a-zA-Z]{2,7}$/)) {
        errors.push('Invalid email format.');
    }
    if (password.length < 8) errors.push('Password must be at least 8 characters.');
    if (password !== confirmPassword) errors.push('Passwords do not match.');

    if (errors.length > 0) {
        e.preventDefault();
        alert(errors.join('\n'));
    }
});
</script>

<?php require '../includes/footer.php'; ?>