<?php
// login.php — Hardened Gym Management Login (2026 standards)
// ────────────────────────────────────────────────────────────────

declare(strict_types=1);

// ── Secure session configuration ────────────────────────────────────────
session_start([
    'cookie_lifetime'         => 0,                  // session cookie (browser close)
    'cookie_secure'           => true,               // HTTPS only
    'cookie_httponly'         => true,
    'cookie_samesite'         => 'Lax',              // compatible with Google OAuth
    'use_strict_mode'         => true,
    'use_only_cookies'        => true,
    'sid_length'              => 48,
    'sid_bits_per_character'  => 6,
    'gc_maxlifetime'          => 1800,               // 30 minutes
]);

require 'config/database.php';  // assumes $pdo is created here with secure settings

// ── Force HTTPS (early redirect) ────────────────────────────────────────
if (!isset($_SERVER['HTTPS']) || $_SERVER['HTTPS'] !== 'on') {
    if (!headers_sent()) {
        header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], true, 301);
    }
    exit;
}

// ── Modern security headers ─────────────────────────────────────────────
header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
header('Cross-Origin-Opener-Policy: same-origin');
header('Cross-Origin-Embedder-Policy: require-corp');
header('Cross-Origin-Resource-Policy: same-origin');

// CSP — tightened but allows Google Sign-In (minimal 'unsafe-inline' only where needed)
header("Content-Security-Policy: " .
    "default-src 'self'; " .
    "script-src 'self' https://accounts.google.com https://*.google.com https://*.gstatic.com 'unsafe-inline'; " .  // 'unsafe-inline' often required for GSI button
    "style-src 'self' 'unsafe-inline'; " .
    "img-src 'self' data: https://*.google.com https://*.googleusercontent.com https:; " .
    "connect-src 'self' https://accounts.google.com https://*.google.com https://*.googleapis.com; " .
    "frame-src 'self' https://accounts.google.com; " .
    "frame-ancestors 'none'; " .
    "form-action 'self'; " .
    "base-uri 'self'; " .
    "object-src 'none'; " .
    "upgrade-insecure-requests;"
);

// ── CSRF token ──────────────────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ── Rate limiting (session-based — Redis recommended in prod) ───────────
$ip_key = 'login_rate_' . ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

if (!isset($_SESSION[$ip_key])) {
    $_SESSION[$ip_key] = [
        'count'         => 0,
        'lockout_until' => 0,
        'last_attempt'  => 0,
    ];
}
$attempts = &$_SESSION[$ip_key];

// Lockout tiers (seconds)
$lockout_tiers = [
    5  => 300,     // 5 min
    10 => 1800,    // 30 min
    20 => 3600,    // 1 h
    50 => 86400,   // 24 h — emergency
];

$error = '';
$redirect_url = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ── Lockout check ───────────────────────────────────────────────────
    if ($attempts['lockout_until'] > time()) {
        $minutes = ceil(($attempts['lockout_until'] - time()) / 60);
        $error = "Too many failed attempts. Wait {$minutes} minute" . ($minutes > 1 ? 's' : '') . ".";
    }

    // ── CSRF validation (timing-safe) ───────────────────────────────────
    elseif (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
        $error = "Security check failed. Please try again.";
        $attempts['count']++;
        $attempts['last_attempt'] = time();
    }

    else {
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        // ── Input validation ────────────────────────────────────────────────
        if ($email === '' || $password === '') {
            $error = "Email and password are required.";
            $attempts['count']++;
            $attempts['last_attempt'] = time();
        }
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            $error = "Invalid email or password.";
            $attempts['count']++;
            $attempts['last_attempt'] = time();
        }
        elseif (time() - ($attempts['last_attempt'] ?? 0) < 1) { // ~1 attempt/sec
            $error = "Please slow down.";
            $attempts['count']++;
        }
        else {
            // ── Timing equalization (fake verify) ─────────────────────────────
            // Generate realistic-looking bcrypt prefix
            $fake = '$2y$12$' . substr(str_shuffle('./0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz'), 0, 22);
            password_verify($password, $fake);

            try {
                // Ensure native prepares + charset (should be set in config/database.php)
                $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

                $stmt = $pdo->prepare("
                    SELECT id, first_name, last_name, role, password
                    FROM users
                    WHERE email = ?
                    LIMIT 1
                ");
                $stmt->execute([$email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                $valid = $user && password_verify($password, $user['password'] ?? '');

                if ($valid) {
                    $attempts['count']         = 0;
                    $attempts['lockout_until'] = 0;
                    $attempts['last_attempt']  = 0;

                    session_regenerate_id(true);

                    $_SESSION['user_id']       = (int)$user['id'];
                    $_SESSION['user_firstname']= $user['first_name']   ?? '';
                    $_SESSION['user_lastname'] = $user['last_name']    ?? '';
                    $_SESSION['user_role']     = $user['role']         ?? 'member';

                    // Remember email (consider secure token instead in future)
                    if (isset($_POST['remember']) && $_POST['remember'] === 'on') {
                        setcookie('remember_email', $email, [
                            'expires'  => time() + 90 * 86400,  // 90 days — more conservative
                            'path'     => '/',
                            'secure'   => true,
                            'httponly' => true,
                            'samesite' => 'Lax'
                        ]);
                    }

                    $role = strtolower($user['role'] ?? 'member');
                    $redirect_url = match ($role) {
                        'admin'  => 'admin/dashboard.php',
                        'staff'  => 'staff/dashboard.php',
                        default  => 'member/dashboard.php',
                    };
                } else {
                    $error = "Invalid email or password.";
                    $attempts['count']++;
                    $attempts['last_attempt'] = time();

                    foreach ($lockout_tiers as $threshold => $seconds) {
                        if ($attempts['count'] >= $threshold) {
                            $attempts['lockout_until'] = time() + $seconds;
                            break;
                        }
                    }
                }
            } catch (PDOException $e) {
                error_log("Login query failed: " . $e->getMessage());
                $error = "Service temporarily unavailable. Please try again later.";
                $attempts['count']++;
            }
        }
    }

    // ── Rotate CSRF after every POST ──────────────────────────────────────
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Super Red Metallic Gym – Login</title>
    <link href="src/output.css" rel="stylesheet">
    <link href="/dist/output.css" rel="stylesheet">
</head>
<body class="min-h-screen bg-gradient-to-br from-yellow-600 via-yellow-700 to-blue-900 dark:from-gray-900 dark:to-gray-950">

<div class="min-h-screen flex flex-col md:flex-row">
    <!-- Hero / Branding (desktop) -->
    <div class="hidden md:flex md:w-1/2 lg:w-3/5 bg-gradient-to-br from-red-900/95 via-red-800/90 to-primarydark/90 items-center justify-center p-8 lg:p-16 relative overflow-hidden">
        <div class="absolute inset-0 opacity-10 pointer-events-none">
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_15%_25%,rgba(255,255,255,0.2)_0%,transparent_60%)]"></div>
        </div>
        <div class="relative z-10 text-center max-w-lg animate-fade-in">
            <img src="assets/logo.png" alt="Super Red Metallic Gym Logo" class="w-32 h-32 lg:w-48 lg:h-48 mx-auto object-contain drop-shadow-2xl mb-10">
            <h1 class="text-5xl lg:text-6xl font-black tracking-tight drop-shadow-xl text-white">
                SUPER RED METALLIC FITNESS GYM
            </h1>
            <p class="mt-5 text-2xl lg:text-3xl font-light text-white/90">Power. Discipline. Results.</p>
            <p class="mt-10 text-lg text-white/80 max-w-md mx-auto">Gym Management System</p>
        </div>
    </div>

    <!-- Login Form -->
    <div class="flex-1 flex items-center justify-center p-6 sm:p-10 md:p-12 lg:p-16 bg-white/95 dark:bg-gray-900/95 backdrop-blur-md">
        <div class="w-full max-w-md space-y-8 animate-slide-up">
            <!-- Mobile branding -->
            <div class="md:hidden text-center mb-8">
                <img src="assets/logo.png" alt="Super Red Metallic Gym Logo" class="w-24 h-24 mx-auto object-contain drop-shadow-lg mb-5">
                <h1 class="text-3xl font-bold text-gray-900 dark:text-white">Gym Management System</h1>
                <p class="mt-3 text-gray-600 dark:text-gray-400">Sign in to continue</p>
            </div>

            <?php if ($error): ?>
            <div id="error-message" class="bg-red-50 dark:bg-red-900/30 border-l-4 border-red-500 dark:border-red-600 text-red-700 dark:text-red-300 p-5 rounded-r mb-6 text-sm shadow-sm animate-pulse" role="alert" tabindex="-1">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
            <?php endif; ?>

            <form method="POST" class="space-y-6" autocomplete="on">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

                <div>
                    <label for="email" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Email Address</label>
                    <input id="email" type="email" name="email" inputmode="email" autocomplete="username" required autofocus
                           class="w-full px-5 py-3.5 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-800 text-gray-900 dark:text-white placeholder-gray-400 focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all shadow-sm"
                           placeholder="name@example.com" value="<?= htmlspecialchars($_COOKIE['remember_email'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="relative">
                    <label for="password" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Password</label>
                    <div class="relative">
                        <input id="password" type="password" name="password" autocomplete="current-password" required minlength="8"
                               class="w-full px-5 py-3.5 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-800 text-gray-900 dark:text-white placeholder-gray-400 focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all pr-12 shadow-sm"
                               placeholder="••••••••">
                        <button type="button" onclick="togglePassword()" class="absolute inset-y-0 right-0 pr-4 flex items-center text-gray-500 dark:text-gray-400 hover:text-primary transition-colors" aria-label="Toggle password visibility">
                            <svg id="eye-icon" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="flex items-center justify-between text-sm">
                    <label class="flex items-center text-gray-600 dark:text-gray-400">
                        <input type="checkbox" name="remember" class="h-4 w-4 rounded border-gray-300 dark:border-gray-600 text-primary focus:ring-primary mr-2">
                        Remember email
                    </label>
                    <a href="forgot_password.php" class="text-primary text-gray-400 hover:text-primarydark font-medium hover:underline">Forgot password?</a>
                </div>

                <button type="submit" class="w-full bg-blue-600 text-white py-4 rounded-xl font-semibold text-base shadow-md transition-all hover:bg-blue-700 focus:ring-4 focus:ring-blue-400/40 active:scale-95">
                    Sign In
                </button>
            </form>

            <div class="mt-8">
                <div class="relative">
                    <div class="absolute inset-0 flex items-center">
                        <div class="w-full border-t border-gray-300 dark:border-gray-600"></div>
                    </div>
                    <div class="relative flex justify-center text-sm">
                        <span class="px-4 bg-white dark:bg-gray-900 text-gray-500">Or continue with</span>
                    </div>
                </div>

                <a href="google-login.php"
                   class="mt-6 flex w-full items-center justify-center gap-3 bg-white px-6 py-4 font-medium text-gray-900 shadow-sm transition-all hover:bg-gray-50 active:scale-95 rounded-2xl border border-gray-300 dark:bg-gray-800 dark:text-white dark:border-gray-600 dark:hover:bg-gray-700">
                    <img src="https://www.google.com/images/branding/googlelogo/1x/googlelogo_color_272x92dp.png" alt="Google" class="h-5 object-contain">
                    Sign in with Google
                </a>
            </div>

            <p class="text-center mt-8 text-sm text-gray-600 dark:text-gray-400">
                Don't have an account? <a href="register.php" class="text-primary hover:text-primarydark font-medium hover:underline">Register here</a>
            </p>

        
        </div>
    </div>
</div>

<!-- Loading overlay -->
<div id="loading-overlay" class="fixed inset-0 bg-black/70 backdrop-blur-md flex items-center justify-center z-50 opacity-0 pointer-events-none transition-opacity duration-500">
    <div class="text-center">
        <div class="w-20 h-20 border-4 border-t-4 border-white border-t-blue-500 rounded-full animate-spin mx-auto mb-6"></div>
        <h2 class="text-white text-2xl font-bold tracking-wide drop-shadow-lg">Logging you in securely…</h2>
        <p class="text-white/80 mt-3 text-lg">Please wait a moment</p>
    </div>
</div>

<script>
function togglePassword() {
    const input = document.getElementById('password');
    const icon = document.getElementById('eye-icon');
    const isHidden = input.type === 'password';

    input.type = isHidden ? 'text' : 'password';

    icon.innerHTML = isHidden
        ? '<path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M9.878 9.878a3 3 0 114.242 4.243M9.88 9.88l4.242 4.242M9.88 9.88l-4.242-4.242m4.242 4.242l4.242-4.242" />' +
          '<path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />'
        : '<path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />' +
          '<path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />';
}

<?php if ($redirect_url): ?>
document.addEventListener('DOMContentLoaded', () => {
    const overlay = document.getElementById('loading-overlay');
    overlay.classList.remove('opacity-0', 'pointer-events-none');
    overlay.classList.add('opacity-100', 'pointer-events-auto');
    setTimeout(() => {
        window.location.href = "<?= htmlspecialchars($redirect_url, ENT_QUOTES, 'UTF-8') ?>";
    }, 1800);
});
<?php endif; ?>

<?php if ($error): ?>
document.getElementById('error-message')?.focus();
<?php endif; ?>
</script>
</body>
</html>