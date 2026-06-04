<?php
if (!isset($_SESSION['user_role'])) {
    header('Location: ../login.php');
    exit;
}
$role = $_SESSION['user_role'];
?>

<nav class="bg-gray-800 text-white w-64 min-h-screen p-4 fixed left-0 top-0 overflow-y-auto">
    <div class="text-2xl font-bold mb-10">Gym Management</div>
    <ul class="space-y-4">
        <li><a href="/<?= $role ?>/dashboard.php" class="block py-2 px-4 rounded hover:bg-gray-700">Dashboard</a></li>
        <?php if ($role === 'admin'): ?>
            <li><a href="#" class="block py-2 px-4 rounded hover:bg-gray-700">Manage Members</a></li>
            <li><a href="#" class="block py-2 px-4 rounded hover:bg-gray-700">Manage Staff</a></li>
            <li><a href="#" class="block py-2 px-4 rounded hover:bg-gray-700">Reports</a></li>
        <?php elseif ($role === 'staff'): ?>
            <li><a href="#" class="block py-2 px-4 rounded hover:bg-gray-700">Check-in Members</a></li>
            <li><a href="#" class="block py-2 px-4 rounded hover:bg-gray-700">View Schedule</a></li>
        <?php elseif ($role === 'member'): ?>
            <li><a href="#" class="block py-2 px-4 rounded hover:bg-gray-700">My Profile</a></li>
            <li><a href="#" class="block py-2 px-4 rounded hover:bg-gray-700">Book Class</a></li>
            <li><a href="#" class="block py-2 px-4 rounded hover:bg-gray-700">Attendance</a></li>
        <?php endif; ?>
        <li><a href="../logout.php" class="block py-2 px-4 rounded hover:bg-red-700">Logout</a></li>
    </ul>
</nav>

<!-- Mobile menu button (optional enhancement with JS) -->
<div class="lg:hidden fixed top-4 left-4 z-50">
    <button class="text-gray-800" onclick="document.querySelector('nav').classList.toggle('-translate-x-full')">
        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>
</div>