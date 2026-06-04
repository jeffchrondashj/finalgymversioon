<?php
session_start();
// Clean base64 version (same expression Apache uses)
$nonce = base64_encode(random_bytes(32));

// === Keep your other strong headers ===
header("Cross-Origin-Embedder-Policy: require-corp");          // if you use COOP/COEP later
header("Cross-Origin-Opener-Policy: same-origin");             // helps against XS-Leaks
header("Cross-Origin-Resource-Policy: same-origin");
header("X-Permitted-Cross-Domain-Policies: none");
header("Strict-Transport-Security: max-age=63072000; includeSubDomains; preload");
header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: DENY");
header("X-XSS-Protection: 1; mode=block");
header("Referrer-Policy: strict-origin-when-cross-origin");
header("Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=(), usb=(), accelerometer=(), gyroscope=(), magnetometer=()");

// === Strict CSP – fixes the "implemented unsafely" warning ===
$csp = trim("
    default-src 'self';
    script-src 'self' 'nonce-{$nonce}' https://api.paymongo.com https://*.paymongo.com;
    style-src 'self' 'nonce-{$nonce}' https://fonts.googleapis.com;
    img-src 'self' data: https: blob:;
    font-src 'self' data: https://fonts.gstatic.com;
    connect-src 'self' https://api.paymongo.com https://*.paymongo.com;
    frame-src 'self' https://*.paymongo.com https://checkout.paymongo.com;
    form-action 'self' https://*.paymongo.com https://checkout.paymongo.com;
    object-src 'none';
    frame-ancestors 'none';
    base-uri 'self';
    upgrade-insecure-requests;
");

header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$nonce}'; object-src 'none';");
session_set_cookie_params([
    'lifetime'   => 0,                    // 0 = session cookie (expires on browser close); adjust if needed
    'path'       => '/',
    'domain'     => '',                   // empty = current domain; set to '.yourdomain.com' for subdomains
    'secure'     => true,                 // MUST be true if site is HTTPS (Observatory loves this)
    'httponly'   => true,                 // <-- Fixes the warning
    'samesite'   => 'Strict'              // or 'Lax' if you need cross-site navigation
]);
// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

// Define timeouts per role (in seconds)
$roleTimeouts = [
    'member' => 900, // 15 minutes
    'admin'  => 1800 // 30 minutes
];

// Get current role
$role = $_SESSION['role'] ?? 'member'; // default to member if not set

// Check last activity
if (isset($_SESSION['last_activity'])) {
    $timeout = $roleTimeouts[$role] ?? 900; // fallback to 15 mins
    if (time() - $_SESSION['last_activity'] > $timeout) {
        // Session expired → destroy and redirect
        session_unset();
        session_destroy();
        header('Location: ../login.php?timeout=1');
        exit;
    }
}

// Update last activity timestamp
$_SESSION['last_activity'] = time();

require '../config/database.php'; // Load $pdo

// Fetch user's first_name and last_name for proper display
$stmt = $pdo->prepare("SELECT first_name, last_name, role FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user_data = $stmt->fetch();

if (!$user_data) {
    // Fallback if something goes wrong
    $full_name = 'User';
    $role = $_SESSION['user_role'] ?? 'Member';
} else {
    $full_name = trim($user_data['first_name'] . ' ' . $user_data['last_name']);
    $full_name = $full_name ?: 'User'; // In case both are empty
    $role = $user_data['role'];
}

// Optional: Update session with full name for other uses
$_SESSION['full_name'] = $full_name;
$_SESSION['user_role'] = $role; // Ensure role is up-to-date
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gym System • <?= ucfirst($role) ?></title>
<link href="../src/output.css" rel="stylesheet">
        <link href="../dist/output.css" rel="stylesheet">
    <link rel="icon" href="../assets/logo/icon.png">
    <!-- In header.php or layout -->
    <!-- Add Alpine.js – very small & perfect for this kind of toggle -->
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
     <script src="https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script>
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            if (sidebar) {
                sidebar.classList.toggle('-translate-x-full');
            }
        }
    </script>
</head>
<body class="bg-gray-50 min-h-screen flex flex-col">

    <!-- Fixed Top Header -->
    <header class="fixed top-0 left-0 right-0 bg-white border-b border-gray-200 shadow-sm z-50">
    <div class="flex items-center justify-between px-4 py-3 h-16 max-w-7xl mx-auto">

        <!-- Left: Hamburger (mobile) + Logo -->
        <div class="flex items-center gap-3 sm:gap-4">
            <button
                onclick="toggleSidebar()"
                class="lg:hidden text-gray-700 hover:bg-gray-100 p-2 rounded-lg transition focus:outline-none focus:ring-2 focus:ring-blue-500"
                aria-label="Toggle menu">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
            </button>

            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-gradient-to-br from-blue-600 to-purple-600 rounded-xl flex items-center justify-center text-white font-bold text-xl shadow-md">
                    G
                </div>
                <div class="hidden sm:block">
                    <h1 class="text-lg font-bold text-gray-900 leading-tight">Gym Management</h1>
                </div>
            </div>
        </div>

        <!-- Center: User name/role – only on mobile -->
        <div class="flex-1 flex justify-center lg:hidden">
            <div class="text-center">
                <p class="text-sm font-semibold text-gray-900 truncate max-w-[140px]">
                    <?= htmlspecialchars($full_name) ?>
                </p>
                <p class="text-xs text-gray-500 capitalize"><?= $role ?></p>
            </div>
        </div>

        <!-- Right: Actions (notification + logout) -->
       <!-- Right side actions -->
<div class="flex items-center gap-2 sm:gap-4">

    <!-- User info – desktop only -->
    <div class="hidden lg:flex lg:items-center lg:gap-3 text-right">
        <div>
            <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars($full_name) ?></p>
            <p class="text-xs text-gray-500 capitalize"><?= $role ?> Account</p>
        </div>
    </div>

    <!-- Notification – ALWAYS visible -->
    <div class="relative inline-block">
        <?= require __DIR__ . '/notification-bell.php'; ?>
    </div>

    <!-- Logout -->
    <a href="../logout.php" class="text-gray-600 hover:text-red-600 hover:bg-red-50 p-2.5 rounded-lg transition focus:outline-none focus:ring-2 focus:ring-red-500" aria-label="Logout" title="Logout">
        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H5a3 3 0 01-3-3v-1m6-4V7a3 3 0 013-3h5a3 3 0 013 3v1"/>
        </svg>
    </a>
</div>
    </div>
</header>

    <!-- Main Layout -->
    <div class="flex flex-1 pt-16">
        <!-- Sidebar included in each role's page -->