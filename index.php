<?php
// Clean base64 version (same expression Apache uses)
$nonce = base64_encode(random_bytes(32));

// === Keep your other strong headers ===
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

// For safe testing (strongly recommended first!):
// header("Content-Security-Policy-Report-Only: " . $csp . " report-uri https://your-report-endpoint.com/csp-report;");

// ... rest of your header.php (HTML, etc.)

session_start();

// ────────────────────────────────────────────────
// 1. SECURITY: CSRF & Rate Limiting + Lockout
// ────────────────────────────────────────────────
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$rate_key = "contact_rate_{$ip}";

$max_attempts     = 5;
$time_window      = 3600;       // 1 hour
$lockout_duration = 900;        // 15 minutes

if (!isset($_SESSION[$rate_key])) {
    $_SESSION[$rate_key] = [
        'count'        => 0,
        'reset_time'   => time() + $time_window,
        'lockout_until' => 0
    ];
}

$rate = &$_SESSION[$rate_key];

// Reset if time window expired
if (time() >= $rate['reset_time']) {
    $rate['count'] = 0;
    $rate['reset_time'] = time() + $time_window;
    $rate['lockout_until'] = 0;
}

$is_locked = ($rate['lockout_until'] > time());

if (!$is_locked && $rate['count'] >= $max_attempts) {
    $rate['lockout_until'] = time() + $lockout_duration;
    $is_locked = true;
}

// ────────────────────────────────────────────────
// 2. DATABASE CONNECTION
// ────────────────────────────────────────────────
try {
    require_once 'config/database.php';
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) {
    error_log("DB connection failed: " . $e->getMessage());
    http_response_code(503);
    die("We're experiencing technical difficulties. Please try again later.");
}

// ────────────────────────────────────────────────
// reCAPTCHA v3 config
// ────────────────────────────────────────────────
$recaptcha_config = require 'config/recaptcha.php';
$recaptcha_site_key   = $recaptcha_config['site_key']   ?? '';
$recaptcha_secret_key = $recaptcha_config['secret_key'] ?? '';
$recaptcha_threshold  = $recaptcha_config['score_threshold'] ?? 0.45;

// ────────────────────────────────────────────────
// 3. HELPER FUNCTIONS
// ────────────────────────────────────────────────
function normalizeImagePath(string $path, string $fallback = '', string $defaultPrefix = 'uploads/'): string {
    $path = trim($path, './\\ ');
    if (empty($path)) return $fallback;
    return str_starts_with($path, 'uploads/') ? $path : $defaultPrefix . basename($path);
}

function fetchCached($pdo, string $query, array $params = [], ?string $cacheKey = null, int $ttl = 3600): array {
    if ($cacheKey && isset($_SESSION[$cacheKey], $_SESSION["{$cacheKey}_expires"]) 
        && time() < $_SESSION["{$cacheKey}_expires"]) {
        return $_SESSION[$cacheKey];
    }

    try {
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($cacheKey) {
            $_SESSION[$cacheKey] = $data;
            $_SESSION["{$cacheKey}_expires"] = time() + $ttl;
        }
        return $data;
    } catch (PDOException $e) {
        error_log("Query failed: $query - " . $e->getMessage());
        return [];
    }
}

// ────────────────────────────────────────────────
// 4. PROCESS CONTACT FORM
// ────────────────────────────────────────────────
$success = '';
$errors = [];
$field_errors = [];
$form_data = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($is_locked) {
        $errors[] = "You have sent too many messages recently. Please wait before trying again.";
    }
    elseif (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $errors[] = "Security check failed. Please refresh the page.";
    }
    elseif (!empty($_POST['website'])) {
        $errors[] = "Spam detected.";
    }
    elseif (empty($_POST['recaptcha_token'])) {
        $errors[] = "Verification token missing. Please try again.";
    }
    else {
        // Verify reCAPTCHA v3
        $recaptcha_url = 'https://www.google.com/recaptcha/api/siteverify';
        $recaptcha_data = [
            'secret'   => $recaptcha_secret_key,
            'response' => $_POST['recaptcha_token'],
            'remoteip' => $ip
        ];

        $options = [
            'http' => [
                'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
                'method'  => 'POST',
                'content' => http_build_query($recaptcha_data),
            ]
        ];
        $context  = stream_context_create($options);
        $result   = @file_get_contents($recaptcha_url, false, $context);

        if ($result === false) {
            $errors[] = "Unable to verify reCAPTCHA. Please try again later.";
        } else {
            $response = json_decode($result);

            if (!$response || !$response->success) {
                $errors[] = "reCAPTCHA verification failed.";
            } elseif ($response->score < $recaptcha_threshold) {
                $errors[] = "Our system detected suspicious activity. Please try again.";
                error_log("Low reCAPTCHA score: {$response->score} from IP: $ip");
            }
        }
    }

    if (empty($errors) && !$is_locked) {
        $name    = trim($_POST['name'] ?? '');
        $email   = trim($_POST['email'] ?? '');
        $subject = trim($_POST['subject'] ?? '');
        $message = trim($_POST['message'] ?? '');

        $field_errors = [];

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $field_errors['email'] = true;
        }
        if (empty($name))    $field_errors['name']    = true;
        if (empty($subject)) $field_errors['subject'] = true;
        if (empty($message)) $field_errors['message'] = true;

        if (empty($field_errors)) {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO contact_messages 
                    (name, email, subject, message, ip_address)
                    VALUES 
                    (:name, :email, :subject, :message, :ip)
                ");

                $stmt->execute([
                    ':name'    => $name,
                    ':email'   => $email,
                    ':subject' => $subject,
                    ':message' => $message,
                    ':ip'      => $ip
                ]);

                $success = "Thank you! Your message has been received. We'll get back to you soon.";
                $rate['count']++; // count only successful submissions
                $form_data = [];
                error_log("New contact message from $email (IP: $ip)");
            } catch (PDOException $e) {
                error_log("Contact insert failed: " . $e->getMessage());
                $errors[] = "Sorry, there was a technical issue. Please try again later.";
                http_response_code(500);
            }
        }
    }

    if (!empty($field_errors) || !empty($errors)) {
        $form_data = $_POST;
    }
}

// ────────────────────────────────────────────────
// 5. FETCH PAGE DATA
// ────────────────────────────────────────────────
$slides = fetchCached($pdo, "
    SELECT id, title, subtitle, image, button_text, button_link 
    FROM hero_carousel 
    WHERE is_active = 1 
    ORDER BY sort_order ASC, created_at DESC", 
    [], 'cache_hero_slides', 1800);

$whyUsItems = fetchCached($pdo, "SELECT * FROM why_us ORDER BY id ASC", [], 'cache_why_us');

$testimonies = $pdo->query("
    SELECT 
        t.id, t.testimony AS message, t.rating,
        u.first_name, u.last_name, u.id AS user_id,
        pi.filename AS image,
        CONCAT(u.first_name, ' ', COALESCE(u.last_name, '')) AS customer_name
    FROM member_testimonies t
    JOIN users u ON t.user_id = u.id
    LEFT JOIN profile_images pi 
        ON pi.user_id = u.id AND pi.is_active = 1
    WHERE t.status = 'approved' AND t.is_hidden = 0
    ORDER BY t.updated_at DESC
    LIMIT 12
")->fetchAll(PDO::FETCH_ASSOC);

$services = fetchCached($pdo, "
    SELECT service_title, service_desc 
    FROM services 
    ORDER BY sort_order ASC, id ASC", 
    [], 'cache_services', 3600);

$plans = fetchCached($pdo, "
    SELECT * FROM landing_membership_plans 
    WHERE status = 'active' 
    ORDER BY id ASC", 
    [], 'cache_plans');

$faqs = fetchCached($pdo, "SELECT * FROM faqs ORDER BY sort_order ASC", [], 'cache_faqs');

$settingsRaw = fetchCached($pdo, "SELECT * FROM site_settings LIMIT 1", [], 'cache_settings', 3600);
$settings = $settingsRaw[0] ?? [];

// Normalize images
$aboutImage = normalizeImagePath($settings['about_image'] ?? '', 'assets/img/about-placeholder.jpg', 'uploads/about-us/');

foreach ($slides as &$slide) {
    $slide['image'] = normalizeImagePath($slide['image'] ?? '', '', 'uploads/hero/');
}
unset($slide);
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= htmlspecialchars($settings['site_description'] ?? 'Join SRM Fitness Gym – Your path to a healthier, stronger you!') ?>">
    <title>SRM Fitness Gym – Transform Your Body & Mind</title>

    <!-- PWA -->
    <link rel="manifest"  href="manifest.json">
    <meta name="theme-color" content="#eab308">
    <link rel="apple-touch-icon" href="assets/logo/icon-192.png">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-status-bar-style" content="black-translucent">

    <!-- Styles -->
     <link href="/dist/output.css" rel="stylesheet">
     
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@10/swiper-bundle.min.css" integrity="sha384-WDy11dc+3v52BOTt9WHuWenX6bjqGVBwYrU4XtgPIrneMtg1bXhpmWEZECSNrasO" crossorigin="anonymous">
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" integrity="sha384-/o6I2CkkWC//PSjvWC/eYN7l3xM3tJm8ZzVkCOfp//W05QcE3mlGskpoHB6XqI+B" crossorigin="anonymous">
    
    <link rel="icon" href="assets/logo/icon.png" type="image/png">
    


<!-- reCAPTCHA – NO integrity (skip to avoid breakage) -->
<script src="https://www.google.com/recaptcha/api.js?render=<?= htmlspecialchars($recaptcha_site_key) ?>"
        crossorigin="anonymous"
        async></script>
</head>
<body class="bg-gray-900 text-gray-200 antialiased">

<!-- NAVBAR -->
<!-- NAVBAR -->
<nav class="bg-gray-950/90 backdrop-blur-sm sticky top-0 z-50 border-b border-gray-800">
    <div class="container mx-auto px-4 flex justify-between items-center h-20">
        <!-- Logo -->
        <a href="index.php" class="flex items-center gap-3">
            <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-full overflow-hidden border-2 border-red-900 flex-shrink-0">
                <img src="assets/logo/icon.png" alt="SRM Fitness Gym Logo" class="w-full h-full object-cover">
            </div>
            <span class="text-xl font-bold text-yellow-400 hidden sm:block">SRM Fitness</span>
        </a>

        <!-- Desktop Menu -->
        <ul class="hidden md:flex items-center gap-6 lg:gap-8">
            <li><a href="#heroCarousel" class="hover:text-yellow-400 transition-colors">Home</a></li>
            <li><a href="#about" class="hover:text-yellow-400 transition-colors">About</a></li>
            <li><a href="#services" class="hover:text-yellow-400 transition-colors">Services</a></li>
            <li><a href="#contact" class="hover:text-yellow-400 transition-colors">Contact</a></li>
            <li><a href="login.php" class="hover:text-yellow-400 transition-colors">Login</a></li>
         <!-- Desktop Menu - Sign Up -->
<li>
    <a href="register.php"
       class="bg-yellow-500 text-gray-900 
              px-4 py-2 text-sm font-semibold   <!-- base = mobile/small -->
              md:px-5 md:py-2.5 md:text-base     <!-- md+ = tablet/desktop -->
              rounded-lg hover:bg-yellow-400 transition-colors">
        Register
    </a>
</li>

<!-- Install App button (only shown on md+) -->
<li>
    <button id="installBtn"
            class="hidden md:inline-flex items-center gap-2 
                   bg-red-700 hover:bg-red-600 text-white 
                   px-4 py-2 text-sm font-semibold   <!-- smaller on md -->
                   lg:px-5 lg:py-2.5 lg:text-base     <!-- bigger on lg+ -->
                   rounded-lg transition-colors">
        <i class="fas fa-download"></i> Install App
    </button>
</li>
        </ul>

        <!-- Mobile Toggle -->
        <button id="nav-toggle" class="md:hidden p-2 rounded hover:bg-gray-800 transition-colors" aria-label="Toggle menu">
            <i class="fas fa-bars text-2xl text-white"></i>
        </button>
    </div>
</nav>

<!-- MOBILE MENU (side drawer) -->
<div id="mobile-menu" 
     class="fixed inset-y-0 left-0 w-72 bg-gray-950 transform -translate-x-full transition-transform duration-300 ease-in-out z-50">
    <div class="flex items-center justify-between p-6 border-b border-gray-800">
        <span class="text-xl font-bold text-yellow-400">SRM Fitness Gym</span>
        <button id="close-menu" class="text-white hover:text-yellow-400 transition-colors" aria-label="Close menu">
            <i class="fas fa-times text-2xl"></i>
        </button>
    </div>
    <ul class="flex flex-col p-6 space-y-3 text-lg">
        <li><a href="#heroCarousel" class="block py-3 hover:text-yellow-400 transition-colors">Home</a></li>
        <li><a href="#about" class="block py-3 hover:text-yellow-400 transition-colors">About</a></li>
        <li><a href="#services" class="block py-3 hover:text-yellow-400 transition-colors">Services</a></li>
        <li><a href="#contact" class="block py-3 hover:text-yellow-400 transition-colors">Contact</a></li>
        <li><a href="login.php" class="block py-3 hover:text-yellow-400 transition-colors">Login</a></li>
 <li>
    <a href="register.php"
       class="block py-3 px-5 text-center text-base font-semibold
              bg-yellow-500 text-gray-900 rounded-lg
              hover:bg-yellow-400 transition-colors">
        Register
    </a>
</li>
<li>
    <button id="installBtnMobile"
            class="hidden items-center justify-center gap-3 
                   bg-red-700 hover:bg-red-600 text-white 
                   py-3 px-5 text-base font-semibold
                   rounded-lg transition w-full">
        <i class="fas fa-download text-xl"></i> Install App
    </button>
</li>
    </ul>
</div>

<!-- Overlay (closes menu when clicked) -->
<div id="menu-overlay" class="fixed inset-0 bg-black/60 opacity-0 pointer-events-none transition-opacity duration-300 z-40"></div>
<!-- iOS/macOS Safari banner -->
<div id="iosInstallBanner" class="hidden">
  <p>To install this app:</p>
  <ol>
    <li>Tap the <span style="font-size:20px;">⬆️</span> Share button in Safari.</li>
    <li>Select <strong>Add to Home Screen</strong>.</li>
  </ol>
</div>
<!-- HERO CAROUSEL -->
<?php if (!empty($slides)): ?>
<section id="heroCarousel" class="relative h-[500px] sm:h-[600px] lg:h-[700px] overflow-hidden">
    <?php foreach ($slides as $index => $slide): ?>
    <div class="absolute inset-0 transition-opacity duration-1000 ease-in-out <?= $index === 0 ? 'opacity-100 z-10' : 'opacity-0 z-0' ?>" data-carousel-item>
        <img src="<?= htmlspecialchars($slide['image']) ?>" 
             class="w-full h-full object-cover brightness-75" 
             alt="<?= htmlspecialchars($slide['title']) ?>" 
             loading="lazy" decoding="async">
        <div class="absolute inset-0 bg-gradient-to-t from-black/70 via-black/30 to-transparent flex items-center justify-center text-center px-6">
            <div class="max-w-4xl">
                <h1 class="text-4xl sm:text-5xl lg:text-6xl font-extrabold mb-4 drop-shadow-lg"><?= htmlspecialchars($slide['title']) ?></h1>
                <?php if (!empty($slide['subtitle'])): ?>
                <p class="text-lg sm:text-xl lg:text-2xl mb-8 drop-shadow-md"><?= htmlspecialchars($slide['subtitle']) ?></p>
                <?php endif; ?>
                <?php if (!empty($slide['button_link']) && !empty($slide['button_text'])): ?>
                <a href="<?= htmlspecialchars($slide['button_link']) ?>" 
                   class="inline-block bg-yellow-500 text-gray-900 px-8 py-4 rounded-lg font-bold text-lg hover:bg-yellow-400 transition">
                    <?= htmlspecialchars($slide['button_text']) ?>
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>

    <button id="prevSlide" class="absolute top-1/2 left-4 -translate-y-1/2 bg-black/40 hover:bg-black/70 text-white p-4 rounded-full z-20 transition" aria-label="Previous">
        <i class="fas fa-chevron-left"></i>
    </button>
    <button id="nextSlide" class="absolute top-1/2 right-4 -translate-y-1/2 bg-black/40 hover:bg-black/70 text-white p-4 rounded-full z-20 transition" aria-label="Next">
        <i class="fas fa-chevron-right"></i>
    </button>

    <div class="absolute bottom-6 left-1/2 -translate-x-1/2 flex gap-3 z-20">
        <?php foreach ($slides as $index => $slide): ?>
        <button class="w-3 h-3 rounded-full transition <?= $index === 0 ? 'bg-yellow-400 scale-125' : 'bg-white/50 hover:bg-white/80' ?>" 
                data-slide="<?= $index ?>" aria-label="Slide <?= $index + 1 ?>"></button>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- ABOUT -->
<section id="about" class="py-20 lg:py-28 bg-gray-900">
    <div class="container mx-auto px-4">
        <div class="grid lg:grid-cols-2 gap-12 lg:gap-16 items-center">
            <div class="relative rounded-2xl overflow-hidden shadow-2xl group">
                <img src="<?= htmlspecialchars($aboutImage) ?>" alt="SRM Fitness Gym" 
                     class="w-full h-[500px] object-cover transition-transform duration-700 group-hover:scale-105" decoding="async">
            </div>
            <div class="space-y-8">
                <h2 class="text-4xl lg:text-5xl font-bold text-yellow-400">About Our Gym</h2>
                <div class="prose prose-lg prose-invert max-w-none">
                    <?= nl2br(htmlspecialchars($settings['about_us'] ?? "We help people of all levels achieve their fitness goals in a supportive environment.")) ?>
                </div>
                <?php if (!empty($settings['about_mission']) || !empty($settings['about_vision'])): ?>
                <div class="grid sm:grid-cols-2 gap-6 pt-6">
                    <?php if (!empty($settings['about_mission'])): ?>
                    <div class="bg-gray-800 p-6 rounded-xl border border-gray-700">
                        <h3 class="text-xl font-bold text-yellow-400 mb-3">Our Mission</h3>
                        <p class="text-gray-300"><?= nl2br(htmlspecialchars($settings['about_mission'])) ?></p>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($settings['about_vision'])): ?>
                    <div class="bg-gray-800 p-6 rounded-xl border border-gray-700">
                        <h3 class="text-xl font-bold text-yellow-400 mb-3">Our Vision</h3>
                        <p class="text-gray-300"><?= nl2br(htmlspecialchars($settings['about_vision'])) ?></p>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- WHY CHOOSE US -->
<section id="why-us" class="py-20 bg-gray-950">
    <div class="container mx-auto px-4">

        <h2 class="text-3xl lg:text-4xl font-bold text-center mb-12 text-yellow-400">
            Why Choose SRM Fitness?
        </h2>

        <div class="swiper swiperWhyUs">
            <div class="swiper-wrapper items-stretch">

                <?php foreach ($whyUsItems as $item): ?>
                <div class="swiper-slide flex px-3">

                    <div class="bg-gray-800 rounded-2xl p-8 text-center
                                border border-gray-700 hover:border-yellow-500/60
                                transition-all duration-300
                                flex flex-col justify-between
                                w-full h-[340px]">

                        <!-- Icon -->
                        <div>
                            

                            <!-- Title -->
                            <h3 class="text-xl font-bold mb-4 text-white">
                                <?= htmlspecialchars($item['title']) ?>
                            </h3>
                        </div>

                        <!-- Description -->
                        <p class="text-gray-300 leading-relaxed">
                            <?= nl2br(htmlspecialchars($item['description'])) ?>
                        </p>

                    </div>

                </div>
                <?php endforeach; ?>

            </div>

            <div class="swiper-pagination mt-8"></div>
        </div>

    </div>
</section>



<section id="testimonials" class="py-20 bg-gray-900">
    <div class="container mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Section Header -->
        <h2 class="text-3xl lg:text-4xl font-bold text-center mb-4 text-yellow-400">
            What Our Members Say
        </h2>
        <p class="text-center text-gray-400 mb-12 max-w-2xl mx-auto">
            Real stories from real transformations — hear directly from our community
        </p>

        <?php if (empty($testimonies)): ?>
            <div class="text-center text-gray-500 py-12">
                No approved testimonials yet. Be the first to share your story!
            </div>
        <?php else: ?>

        <!-- Swiper -->
        <div class="swiper swiperTestimonials">
            <div class="swiper-wrapper items-stretch">

                <?php foreach ($testimonies as $t): ?>
                <div class="swiper-slide flex px-3 sm:px-4">
                    
                    <div class="bg-gray-800 rounded-2xl p-6 sm:p-8 shadow-xl 
                                border border-gray-700 hover:border-yellow-500/50 
                                transition-all duration-300 flex flex-col 
                                w-full min-h-[420px]">

                        <!-- Profile Image -->
                        <?php 
                            $photo = !empty($t['image']) 
                                ? 'uploads/profile-photo/' . htmlspecialchars($t['image'])
                                : 'assets/profile_image/default-avatar.png';
                        ?>
                        <div class="mb-6 flex justify-center">
                            <img src="<?= $photo ?>" 
                                 alt="<?= htmlspecialchars($t['customer_name']) ?>" 
                                 class="w-20 h-20 rounded-full object-cover aspect-square
                                        ring-4 ring-yellow-500/20 border-2 border-gray-700">
                        </div>

                        <!-- Rating -->
                        <div class="flex justify-center text-yellow-400 mb-5 text-2xl">
                            <?= str_repeat('★', (int)$t['rating']) ?>
                            <?= str_repeat('☆', 5 - (int)$t['rating']) ?>
                        </div>

                        <!-- Message -->
                        <p class="text-gray-200 italic text-center leading-relaxed 
                                  mb-6 flex-grow line-clamp-4">
                            "<?= nl2br(htmlspecialchars(trim($t['message']))) ?>"
                        </p>

                        <!-- Name -->
                        <h5 class="text-center font-semibold text-yellow-400 text-lg">
                            <?= htmlspecialchars($t['customer_name']) ?>
                        </h5>

                    </div>
                </div>
                <?php endforeach; ?>

            </div>

            <!-- Navigation -->
            <div class="swiper-button-next text-yellow-400 after:!text-3xl"></div>
            <div class="swiper-button-prev text-yellow-400 after:!text-3xl"></div>
            <div class="swiper-pagination !mt-8 !bottom-auto"></div>
        </div>

        <?php endif; ?>
    </div>
</section>


<!-- SERVICES -->
<section id="services" class="py-20 bg-gray-950">
    <div class="container mx-auto px-4">
        <h2 class="text-3xl lg:text-4xl font-bold text-center mb-12 text-yellow-400">Our Services</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-8">
            <?php foreach ($services as $service): ?>
            <div class="bg-gray-800 rounded-xl p-8 border border-gray-700 hover:border-yellow-500 transition-all">
                <h3 class="text-xl font-bold mb-4 text-yellow-400"><?= htmlspecialchars($service['service_title'] ?? 'Service') ?></h3>
                <p class="text-gray-300"><?= nl2br(htmlspecialchars($service['service_desc'] ?? '')) ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- FAQ -->
<section id="faqs" class="py-20 bg-gray-900">
    <div class="container mx-auto px-4 max-w-4xl">
        <h2 class="text-3xl lg:text-4xl font-bold text-center mb-12 text-yellow-400">Frequently Asked Questions</h2>
        <div class="space-y-4">
            <?php foreach ($faqs as $faq): ?>
            <details class="bg-gray-800 rounded-xl border border-gray-700 group">
                <summary class="p-6 font-semibold cursor-pointer hover:text-yellow-400 transition flex justify-between items-center">
                    <?= htmlspecialchars($faq['question']) ?>
                    <i class="fas fa-chevron-down transition-transform group-open:rotate-180"></i>
                </summary>
                <div class="px-6 pb-6 text-gray-300">
                    <?= nl2br(htmlspecialchars($faq['answer'])) ?>
                </div>
            </details>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- CONTACT -->
<section id="contact" class="py-20 bg-gray-950">
    <div class="container mx-auto px-4">
        <h2 class="text-3xl lg:text-4xl font-bold text-center mb-12 text-yellow-400">Get In Touch</h2>

        <div class="grid md:grid-cols-2 gap-12">
            <!-- Map & Info -->
            <div>
                <h3 class="text-2xl font-bold mb-6">Our Location</h3>
                <iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3856.510619549803!2d120.24901307408541!3d14.85269917085692!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x3396710061fd2733%3A0x328f880ec92e5c3e!2sNGL%20HUB%20%7C%20SRM%20FITNESS%20GYM!5e0!3m2!1sen!2sph!4v1741828233069!5m2!1sen!2sph"
                        width="100%" height="350" class="rounded-xl" style="border:0;" allowfullscreen="" loading="lazy"></iframe>
                <div class="mt-6 space-y-3 text-gray-300">
                    <p><strong>Address:</strong> <?= htmlspecialchars($settings['address'] ?? 'N/A') ?></p>
                    <p><strong>Email:</strong> <a href="mailto:<?= htmlspecialchars($settings['contact_email'] ?? '') ?>" class="hover:text-yellow-400"><?= htmlspecialchars($settings['contact_email'] ?? 'N/A') ?></a></p>
                    <p><strong>Phone:</strong> <?= htmlspecialchars($settings['contact_phone'] ?? 'N/A') ?></p>
                </div>
            </div>

            <!-- Contact Form -->
            <div>
                <div class="mb-8 bg-amber-950/50 border border-amber-800/60 rounded-xl p-6 text-amber-100/90">
                    <p class="font-medium">
                        <strong class="text-amber-300 block mb-2">Important:</strong>
                        Please write your message in a clear, respectful, and meaningful way.<br>
                        <span class="text-amber-200/90">Messages containing inappropriate language, hate speech, spam, or random/nonsensical content will not receive a response.</span>
                    </p>
                </div>

                <form id="contactForm" method="POST" action="#contact" class="bg-gray-800 p-8 rounded-xl border border-gray-700 space-y-6">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="text" name="website" class="hidden" autocomplete="off">
                    <input type="hidden" name="recaptcha_token" id="recaptcha_token">

                    <?php if ($success): ?>
                    <div class="bg-green-900/60 border border-green-600 text-green-100 px-5 py-4 rounded-xl text-center font-medium">
                        <i class="fas fa-check-circle mr-2"></i> <?= htmlspecialchars($success) ?>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($errors)): ?>
                    <div class="bg-red-900/60 border border-red-600 text-red-100 px-5 py-4 rounded-xl">
                        <ul class="list-disc pl-5 space-y-1">
                            <?php foreach ($errors as $err): ?>
                            <li><?= htmlspecialchars($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>

                    <?php if ($is_locked): ?>
                    <div class="bg-yellow-900/60 border border-yellow-600 text-yellow-100 px-5 py-6 rounded-xl text-center font-medium">
                        <i class="fas fa-lock mr-2 text-xl"></i>
                        <p>You have sent too many messages recently.</p>
                        <p class="mt-2">Please wait <span id="lockout-timer">...</span></p>
                    </div>
                    <?php endif; ?>

                    <div>
                        <input type="text" id="name" name="name" placeholder="Full Name *" 
                               value="<?= htmlspecialchars($form_data['name'] ?? '') ?>"
                               class="w-full p-4 bg-gray-900 border <?= isset($field_errors['name']) ? 'border-red-500' : 'border-gray-700' ?> rounded-lg focus:outline-none focus:border-yellow-500 transition">
                        <p class="name-error text-red-400 text-sm mt-1.5 hidden">Please enter your name.</p>
                    </div>

                    <div>
                        <input type="email" id="email" name="email" placeholder="Email Address *" 
                               value="<?= htmlspecialchars($form_data['email'] ?? '') ?>"
                               class="w-full p-4 bg-gray-900 border <?= isset($field_errors['email']) ? 'border-red-500' : 'border-gray-700' ?> rounded-lg focus:outline-none focus:border-yellow-500 transition">
                        <p class="email-error text-red-400 text-sm mt-1.5 hidden">Please enter a valid email.</p>
                    </div>

                    <div>
                        <input type="text" id="subject" name="subject" placeholder="Subject *" 
                               value="<?= htmlspecialchars($form_data['subject'] ?? '') ?>"
                               class="w-full p-4 bg-gray-900 border <?= isset($field_errors['subject']) ? 'border-red-500' : 'border-gray-700' ?> rounded-lg focus:outline-none focus:border-yellow-500 transition">
                        <p class="subject-error text-red-400 text-sm mt-1.5 hidden">Please enter a subject.</p>
                    </div>

                    <div>
                        <textarea id="message" name="message" rows="6" placeholder="Your Message *" 
                                  class="w-full p-4 bg-gray-900 border <?= isset($field_errors['message']) ? 'border-red-500' : 'border-gray-700' ?> rounded-lg focus:outline-none focus:border-yellow-500 transition resize-y min-h-[140px]"><?= htmlspecialchars($form_data['message'] ?? '') ?></textarea>
                        <p class="message-error text-red-400 text-sm mt-1.5 hidden">Please write your message (minimum 10 characters).</p>
                    </div>

                    <button type="submit" id="submitBtn" <?= $is_locked ? 'disabled' : '' ?>
                            class="w-full bg-yellow-600 hover:bg-yellow-500 text-gray-900 py-4 px-6 rounded-lg font-bold transition disabled:opacity-50 disabled:cursor-not-allowed">
                        Send Message
                    </button>
                </form>
            </div>
        </div>
    </div>
</section>


<!-- FOOTER -->
<footer class="bg-black py-12 border-t border-gray-800">
    <div class="container mx-auto px-4 text-center">
        <p class="text-gray-400 mb-4">© <?= date('Y') ?> SRM Fitness Gym. All Rights Reserved.</p>
        <div class="flex justify-center gap-8 text-2xl mb-6">
            <?php foreach (['facebook', 'twitter', 'instagram'] as $platform): ?>
                <?php if (!empty($settings[$platform])): ?>
                <a href="<?= htmlspecialchars($settings[$platform]) ?>" target="_blank" rel="noopener noreferrer"
                   class="text-gray-400 hover:text-yellow-400 transition" aria-label="<?= ucfirst($platform) ?>">
                    <i class="fab fa-<?= $platform === 'twitter' ? 'x-twitter' : $platform ?>"></i>
                </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <p class="text-sm text-gray-500">
            <?php if (!empty($settings['contact_email'])): ?>
                <a href="mailto:<?= htmlspecialchars($settings['contact_email']) ?>" class="hover:text-yellow-400">
                    <?= htmlspecialchars($settings['contact_email']) ?>
                </a>
            <?php else: ?>
                contact@srmfitness.com
            <?php endif; ?> • <?= htmlspecialchars($settings['contact_phone'] ?? '+63 123 456 7890') ?>
        </p>
    </div>
</footer>


<script nonce="<?php echo $nonce; ?>">
    // Your full JS code here (lockout timer, menu toggle, form validation,
    // hero carousel auto-slide, Swiper init, PWA install prompt...)
</script>
<!-- SCRIPTS -->
<script src="https://cdn.jsdelivr.net/npm/swiper@10/swiper-bundle.min.js" integrity="sha384-UpSTlZpLDzenAXs6CRRa5gU7uk1xaEJy+7uIz+c0niFDR3yuAlqzV7w0SgZhmEX3" crossorigin="anonymous"></script>

<script>
// Lockout countdown
const lockoutTimerEl = document.getElementById('lockout-timer');
if (lockoutTimerEl) {
    const endTime = <?= json_encode($rate['lockout_until'] ?? 0) ?> * 1000;
    function update() {
        const left = endTime - Date.now();
        if (left <= 0) {
            lockoutTimerEl.textContent = "You may try again now.";
            setTimeout(() => location.reload(), 2000);
        } else {
            const m = Math.floor(left / 60000);
            const s = Math.floor((left % 60000) / 1000);
            lockoutTimerEl.textContent = `${m}m ${s.toString().padStart(2,'0')}s`;
            setTimeout(update, 1000);
        }
    }
    if (endTime > Date.now()) update();
}

// Mobile menu
const navToggle    = document.getElementById('nav-toggle');
const mobileMenu   = document.getElementById('mobile-menu');
const closeMenuBtn = document.getElementById('close-menu');
const overlay      = document.getElementById('menu-overlay');

function closeMenu() {
    mobileMenu?.classList.add('-translate-x-full');
    overlay?.classList.add('hidden');
}

navToggle?.addEventListener('click', () => {
    mobileMenu?.classList.remove('-translate-x-full');
    overlay?.classList.remove('hidden');
});
closeMenuBtn?.addEventListener('click', closeMenu);
overlay?.addEventListener('click', closeMenu);

document.querySelectorAll('#mobile-menu a').forEach(a => {
    a.addEventListener('click', () => setTimeout(closeMenu, 100));
});

document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && !mobileMenu?.classList.contains('-translate-x-full')) closeMenu();
});

// ────────────────────────────────────────────────
// CONTACT FORM VALIDATION + reCAPTCHA
// ────────────────────────────────────────────────
const form = document.getElementById('contactForm');
if (form) {
    const inputs = {
        name:    form.querySelector('#name'),
        email:   form.querySelector('#email'),
        subject: form.querySelector('#subject'),
        message: form.querySelector('#message')
    };

    const errorEls = {
        name:    form.querySelector('.name-error'),
        email:   form.querySelector('.email-error'),
        subject: form.querySelector('.subject-error'),
        message: form.querySelector('.message-error')
    };

    const validators = {
        name:    v => v.trim().length >= 2,
        email:   v => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v),
        subject: v => v.trim().length >= 3,
        message: v => v.trim().length >= 10
    };

    function validate(field, errorEl, validator) {
        const val = field.value.trim();
        const valid = validator(val);
        if (!valid) {
            errorEl.classList.remove('hidden');
            field.classList.add('border-red-500');
            field.classList.remove('border-gray-700');
        } else {
            errorEl.classList.add('hidden');
            field.classList.remove('border-red-500');
            field.classList.add('border-gray-700');
        }
        return valid;
    }

    // Real-time validation
    Object.keys(inputs).forEach(key => {
        const field = inputs[key];
        const err   = errorEls[key];
        const val   = validators[key];

        field.addEventListener('input', () => validate(field, err, val));
        field.addEventListener('blur',   () => validate(field, err, val));
    });

    // reCAPTCHA token
    let tokenRequested = false;
    function getToken(callback) {
        grecaptcha.ready(() => {
            grecaptcha.execute('<?= htmlspecialchars($recaptcha_site_key) ?>', {action: 'contact_form'})
                .then(token => {
                    document.getElementById('recaptcha_token').value = token;
                    callback();
                })
                .catch(() => alert('Verification failed. Please try again.'));
        });
    }

    form.addEventListener('focusin', () => {
        if (!tokenRequested) {
            tokenRequested = true;
            getToken(() => {});
        }
    }, { once: true });

    form.addEventListener('submit', e => {
        let valid = true;
        Object.keys(validators).forEach(k => {
            if (!validate(inputs[k], errorEls[k], validators[k])) valid = false;
        });

        if (!valid) {
            e.preventDefault();
            return;
        }

        const tokenField = document.getElementById('recaptcha_token');
        if (!tokenField.value) {
            e.preventDefault();
            const btn = document.getElementById('submitBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Verifying...';
            getToken(() => form.submit());
        }
    });
}

// Hero carousel auto-slide
const heroSlides = document.querySelectorAll('[data-carousel-item]');
const heroDots   = document.querySelectorAll('[data-slide]');
let current = 0;
const total = heroSlides.length;

function showSlide(idx) {
    heroSlides.forEach((s, i) => {
        s.classList.toggle('opacity-100', i === idx);
        s.classList.toggle('opacity-0',   i !== idx);
        s.classList.toggle('z-10',        i === idx);
        s.classList.toggle('z-0',         i !== idx);
    });
    heroDots.forEach((d, i) => {
        d.classList.toggle('bg-yellow-400', i === idx);
        d.classList.toggle('bg-white/50',   i !== idx);
        d.classList.toggle('scale-125',     i === idx);
    });
    current = idx;
}

document.getElementById('prevSlide')?.addEventListener('click', () => showSlide((current - 1 + total) % total));
document.getElementById('nextSlide')?.addEventListener('click', () => showSlide((current + 1) % total));
heroDots.forEach((d, i) => d.addEventListener('click', () => showSlide(i)));

let auto = setInterval(() => showSlide((current + 1) % total), 6000);
document.getElementById('heroCarousel')?.addEventListener('mouseenter', () => clearInterval(auto));
document.getElementById('heroCarousel')?.addEventListener('mouseleave', () => {
    auto = setInterval(() => showSlide((current + 1) % total), 6000);
});

// Swiper
if (document.querySelector('.swiperWhyUs')) {
    new Swiper('.swiperWhyUs', {
        slidesPerView: 1,
        spaceBetween: 24,
        loop: true,
        pagination: { el: '.swiper-pagination', clickable: true },
        breakpoints: { 640: { slidesPerView: 2 }, 1024: { slidesPerView: 3 } }
    });
}

if (document.querySelector('.swiperTestimonials')) {
    new Swiper('.swiperTestimonials', {
        slidesPerView: 1,
        spaceBetween: 24,
        loop: true,
        autoplay: { delay: 5000, disableOnInteraction: false },
        pagination: { el: '.swiper-pagination', clickable: true },
        navigation: { nextEl: '.swiper-button-next', prevEl: '.swiper-button-prev' },
        breakpoints: { 768: { slidesPerView: 2 }, 1024: { slidesPerView: 3 } }
    });
}

// PWA Install Support
let deferredPrompt = null;
const installBtn = document.getElementById('installBtn');
const installBtnMobile = document.getElementById('installBtnMobile');
const iosInstallBanner = document.getElementById('iosInstallBanner'); // custom banner for iOS/macOS

// Detect iOS/macOS Safari
function isIosOrMacSafari() {
  const ua = window.navigator.userAgent.toLowerCase();
  const isIos = /iphone|ipad|ipod/.test(ua);
  const isMac = /macintosh/.test(ua);
  const isSafari = /^((?!chrome|android).)*safari/i.test(window.navigator.userAgent);
  return (isIos || isMac) && isSafari;
}

function isInStandaloneMode() {
  return ('standalone' in window.navigator) && window.navigator.standalone;
}

// Handle Android/Chrome install prompt
window.addEventListener('beforeinstallprompt', e => {
  e.preventDefault();
  deferredPrompt = e;
  installBtn?.classList.remove('hidden');
  installBtnMobile?.classList.remove('hidden');
});

function installApp() {
  if (!deferredPrompt) return;
  deferredPrompt.prompt();
  deferredPrompt.userChoice.then(() => {
    deferredPrompt = null;
    installBtn?.classList.add('hidden');
    installBtnMobile?.classList.add('hidden');
  });
}

installBtn?.addEventListener('click', installApp);
installBtnMobile?.addEventListener('click', installApp);

window.addEventListener('appinstalled', () => {
  installBtn?.classList.add('hidden');
  installBtnMobile?.classList.add('hidden');
  deferredPrompt = null;
});

// Handle iOS/macOS Safari (no beforeinstallprompt support)
if (isIosOrMacSafari() && !isInStandaloneMode()) {
  iosInstallBanner?.classList.remove('hidden');
}
</script>

</body>
</html>