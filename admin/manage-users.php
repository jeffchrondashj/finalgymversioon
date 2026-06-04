<?php
declare(strict_types=1);

require '../includes/header.php';
require '../config/database.php';
include 'sidebar.php';

// ────────────────────────────────────────────────
// ACCESS CONTROL
// ────────────────────────────────────────────────
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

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
// CREATE NEW USER (POST handling)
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
        $role             = $_POST['role'] ?? 'member';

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

                $message = '<div class="text-green-700">User created successfully!</div>';

                // Regenerate CSRF token after successful submission (good practice)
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
/* ────────────────────────────────────────────────
    DELETE USER
──────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    $user_id = (int)($_POST['user_id'] ?? 0);

    if ($user_id <= 0) {
        $message = '<div class="text-red-700">Invalid user ID.</div>';
    } elseif ($user_id === (int)$_SESSION['user_id']) {
        $message = '<div class="text-red-700">You cannot delete yourself.</div>';
    } else {
        try {
            // Optional: Delete profile image record first (if you want to clean up)
            $pdo->prepare("DELETE FROM profile_images WHERE user_id = ?")
                ->execute([$user_id]);

            // Delete the user
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$user_id]);

            $message = '<div class="text-green-700">User deleted successfully.</div>';
        } catch (PDOException $e) {
            $message = '<div class="text-red-700">Error deleting user: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    }

    // Optional: redirect to clean POST data (prevent resubmit on refresh)
    // header("Location: " . $_SERVER['PHP_SELF'] . "?" . $_SERVER['QUERY_STRING']);
    // exit;
}

// ────────────────────────────────────────────────
// UPDATE USER ROLE (POST handling)
// ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_role'])) {
    $errors = [];

    // CSRF validation
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $errors[] = "Security validation failed. Please try again.";
    } else {
        $user_id   = (int)($_POST['user_id']   ?? 0);
        $new_role  = trim($_POST['new_role']  ?? '');

        if ($user_id <= 0) {
            $errors[] = "Invalid user ID.";
        }
        if (!in_array($new_role, ['member', 'staff', 'admin'])) {
            $errors[] = "Invalid role selected.";
        }
        if ($user_id === (int)$_SESSION['user_id']) {
            $errors[] = "You cannot change your own role this way.";
        }

        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE id = ?");
                $stmt->execute([$new_role, $user_id]);

                $message = '<div class="text-green-700">Role updated successfully!</div>';

                // Regenerate CSRF token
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
// SEARCH & FILTER
// ────────────────────────────────────────────────
$search     = trim($_GET['search'] ?? '');
$roleFilter = $_GET['role'] ?? 'all';

$where  = [];
$params = [];

if ($search !== '') {
    $where[] = "(u.member_id LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like, $like]);
}

if ($roleFilter !== 'all') {
    $where[] = "u.role = ?";
    $params[] = $roleFilter;
}

$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// ────────────────────────────────────────────────
// PAGINATION – TOTAL COUNT
// ────────────────────────────────────────────────
$countSql = "SELECT COUNT(*) FROM users u $whereClause";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalRows   = (int) $countStmt->fetchColumn();
$totalPages  = max(1, (int) ceil($totalRows / $perPage));

// ────────────────────────────────────────────────
// FETCH USERS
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
            <h1 class="text-3xl font-bold text-gray-900">Manage Users</h1>
            <button 
                type="button" 
                class="px-6 py-2.5 bg-green-600 text-white font-medium rounded-lg hover:bg-green-700 transition shadow-sm"
                onclick="openCreateModal()"
            >
                + Create New User
            </button>
        </div>

        <?php if ($message): ?>
            <div class="mb-6 p-4 <?= strpos($message, 'successfully') !== false ? 'bg-green-50 border-green-200 text-green-800' : 'bg-red-50 border-red-200 text-red-800' ?> border rounded-lg">
                <?= $message ?>
            </div>
        <?php endif; ?>

        <!-- SEARCH & FILTER -->
        <form method="GET" class="mb-8 flex flex-wrap gap-4 items-end">
            <div class="flex-1 min-w-[280px]">
                <input type="search" name="search" value="<?= htmlspecialchars($search) ?>"
                       placeholder="Member ID, name, email..."
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            </div>
            <div>
                <select name="role" class="px-4 py-2.5 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="all">All Roles</option>
                    <option value="admin"  <?= $roleFilter === 'admin'  ? 'selected' : '' ?>>Admin</option>
                    <option value="staff"  <?= $roleFilter === 'staff'  ? 'selected' : '' ?>>Staff</option>
                    <option value="member" <?= $roleFilter === 'member' ? 'selected' : '' ?>>Member</option>
                </select>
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
                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Role</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Joined</th>
                            <th class="px-6 py-4 text-center text-xs font-semibold text-gray-600 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        <?php foreach ($users as $user): 
                            $initials = getInitials($user);
                            $avatar = $user['profile_image']
                                ? $uploadUrl . htmlspecialchars($user['profile_image'])
                                : "../assets/profile_image/default-avatar.png";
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
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="inline-flex px-2.5 py-1 text-xs font-medium rounded-full capitalize
                                    <?= $user['role'] === 'admin'  ? 'bg-red-100 text-red-800'   : '' ?>
                                    <?= $user['role'] === 'staff'  ? 'bg-blue-100 text-blue-800'  : '' ?>
                                    <?= $user['role'] === 'member' ? 'bg-green-100 text-green-800' : '' ?>">
                                    <?= htmlspecialchars($user['role']) ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-gray-600 text-sm">
                                <?= date('M j, Y', strtotime($user['created_at'])) ?>
                            </td>
                         <td class="px-6 py-4 whitespace-nowrap text-center text-sm">
    <?php if ($user['id'] !== $_SESSION['user_id']): ?>
        <button
            type="button"
            class="text-indigo-600 hover:text-indigo-800 font-medium mr-3 transition"
            onclick="openEditRoleModal(<?= $user['id'] ?>, '<?= htmlspecialchars(addslashes($fullName)) ?>', '<?= htmlspecialchars($user['role']) ?>')"
        >
            Edit Role
        </button>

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
                            <td colspan="7" class="px-6 py-16 text-center text-gray-500">
                                No users found matching your criteria.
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
                <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&role=<?= urlencode($roleFilter) ?>"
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
<!-- ─── EDIT ROLE MODAL ────────────────────────────────────────────────── -->
<div id="editRoleModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 hidden">
    <div class="bg-white rounded-xl shadow-2xl max-w-md w-full mx-4 overflow-hidden">
        <div class="p-6">
            <h3 class="text-xl font-semibold text-gray-900 mb-1">Change User Role</h3>
            <p class="text-gray-600 mb-6">
                Update role for <span id="editUserName" class="font-medium text-gray-900"></span>
            </p>

            <form id="editRoleForm" method="POST" class="space-y-6">
                <input type="hidden" name="edit_role" value="1">
                <input type="hidden" name="user_id" id="editUserId">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">New Role</label>
                    <select name="new_role" id="editNewRole" required
                            class="w-full px-4 py-2.5 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <option value="member">Member</option>
                        <option value="staff">Staff</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>

                <div class="flex justify-end gap-3 mt-8">
                    <button
                        type="button"
                        onclick="closeEditRoleModal()"
                        class="px-5 py-2.5 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300 transition font-medium"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="px-6 py-2.5 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition font-medium shadow-sm"
                    >
                        Update Role
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<!-- ─── CREATE USER MODAL ─────────────────────────────────────────────── -->
<div id="createModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 hidden">
    <div class="bg-white rounded-xl shadow-2xl max-w-lg w-full mx-4 overflow-hidden">
        <div class="p-6">
            <h3 class="text-xl font-semibold text-gray-900 mb-1">Create New User</h3>
            <p class="text-gray-500 mb-6">Fill in the details to add a new user account.</p>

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
                    <input type="text" name="first_name" id="first_name" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Last Name</label>
                    <input type="text" name="last_name" id="last_name" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                    <input type="email" name="email" id="email" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                    <input type="password" name="password" id="password" required minlength="8"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Confirm Password</label>
                    <input type="password" name="confirm_password" id="confirm_password" required minlength="8"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Role</label>
                    <select name="role" required class="w-full px-4 py-2.5 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <option value="member">Member</option>
                        <option value="staff">Staff</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>

                <div class="md:col-span-2 flex justify-end gap-3 mt-4">
                    <button 
                        type="button"
                        onclick="closeCreateModal()"
                        class="px-5 py-2.5 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300 transition font-medium"
                    >
                        Cancel
                    </button>
                    <button 
                        type="submit"
                        class="px-6 py-2.5 bg-green-600 text-white rounded-lg hover:bg-green-700 transition font-medium shadow-sm"
                    >
                        Create User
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
            <h3 class="text-xl font-semibold text-gray-900 mb-3">Delete User</h3>
            <p class="text-gray-600 mb-6">
                Are you sure you want to permanently delete 
                <span id="deleteUserName" class="font-medium text-gray-900"></span>?<br>
                This action cannot be undone.
            </p>

            <form id="deleteForm" method="POST">
                <input type="hidden" name="user_id" id="deleteUserId">
                <input type="hidden" name="delete_user" value="1">

                <div class="flex justify-end gap-3">
                    <button 
                        type="button"
                        onclick="closeDeleteModal()"
                        class="px-5 py-2.5 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300 transition font-medium"
                    >
                        Cancel
                    </button>
                    <button 
                        type="submit"
                        class="px-5 py-2.5 bg-red-600 text-white rounded-lg hover:bg-red-700 transition font-medium shadow-sm"
                    >
                        Delete User
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// ─── Modal Controls ───────────────────────────────────────────────────
function openCreateModal() {
    document.getElementById('createModal').classList.remove('hidden');
    // Reset form and message when opening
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

// Close modals when clicking outside
document.getElementById('createModal').addEventListener('click', function(e) {
    if (e.target === this) closeCreateModal();
});

document.getElementById('deleteModal').addEventListener('click', function(e) {
    if (e.target === this) closeDeleteModal();
});

// ─── Client-side validation ───────────────────────────────────────────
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
// ─── Edit Role Modal Controls ─────────────────────────────────────────
function openEditRoleModal(userId, fullName, currentRole) {
    document.getElementById('editUserId').value = userId;
    document.getElementById('editUserName').textContent = fullName;
    document.getElementById('editNewRole').value = currentRole;
    document.getElementById('editRoleModal').classList.remove('hidden');
}

function closeEditRoleModal() {
    document.getElementById('editRoleModal').classList.add('hidden');
}

// Close when clicking outside
document.getElementById('editRoleModal').addEventListener('click', function(e) {
    if (e.target === this) closeEditRoleModal();
});
</script>

<?php require '../includes/footer.php'; ?>