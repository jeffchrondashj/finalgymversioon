<?php
session_start();
require 'config/database.php';
require 'vendor/autoload.php'; // PHPMailer

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// CSRF protection - ONLY generate if it doesn't exist
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $errors[] = "Security validation failed. Please try again.";
    } else {
        $firstname  = trim($_POST['firstname'] ?? '');
        $middle_name = trim($_POST['middle_name'] ?? '');
        $lastname   = trim($_POST['lastname'] ?? '');
        $suffix     = trim($_POST['suffix'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $password   = $_POST['password'] ?? '';
        $confirm    = $_POST['confirm_password'] ?? '';

    if (empty($firstname) || empty($lastname)) {
    $errors[] = "First and last name are required.";
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = "Please enter a valid email address.";
}

// Strict letters only (A-Z, a-z) — no spaces, no numbers, no symbols
if (!empty($firstname) && !ctype_alpha($firstname)) {
    $errors[] = "First name must contain letters only (no numbers, spaces, or special characters).";
}

if (!empty($lastname) && !ctype_alpha($lastname)) {
    $errors[] = "Last name must contain letters only (no numbers, spaces, or special characters).";
}
        if (strlen($password) < 8) {
            $errors[] = "Password must be at least 8 characters long.";
        } elseif (!preg_match("/[A-Z]/", $password) ||
                  !preg_match("/[a-z]/", $password) ||
                  !preg_match("/[0-9]/", $password) ||
                  !preg_match("/[\W_]/", $password)) {
            $errors[] = "Password must contain at least 1 uppercase, 1 lowercase, 1 number, and 1 special character.";
        }
        if ($password !== $confirm) {
            $errors[] = "Passwords do not match.";
        }

        if (empty($errors)) {
            // Check email uniqueness
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $errors[] = "This email is already registered.";
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                // Insert user (unverified)
                $stmt = $pdo->prepare("
                    INSERT INTO users 
                    (first_name, middle_name, last_name, suffix, email, password, role, is_verified, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, 'member', 0, NOW())
                ");
                $stmt->execute([$firstname, $middle_name, $lastname, $suffix, $email, $hashed_password]);
                $user_id = $pdo->lastInsertId();

                // Generate 6-char alphanumeric code
                $characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
                $code = '';
                for ($i = 0; $i < 6; $i++) {
                    $code .= $characters[random_int(0, strlen($characters) - 1)];
                }

                $expires_at = date('Y-m-d H:i:s', strtotime('+24 hours'));

                // Store code
                $stmt = $pdo->prepare("
                    INSERT INTO email_verification_codes (user_id, email, code, expires_at)
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                        code = ?, expires_at = ?, created_at = NOW(), attempts = 0
                ");
                $stmt->execute([$user_id, $email, $code, $expires_at, $code, $expires_at]);

                // Send email
                $mailer_config = require 'config/mailer.php';
                $mail = new PHPMailer(true);

                try {
                    $mail->isSMTP();
                    $mail->Host       = $mailer_config['host'];
                    $mail->SMTPAuth   = true;
                    $mail->Username   = $mailer_config['username'];
                    $mail->Password   = $mailer_config['password'];
                    $mail->SMTPSecure = $mailer_config['smtp_secure'];
                    $mail->Port       = $mailer_config['port'];

                    $mail->setFrom($mailer_config['from_email'], $mailer_config['from_name']);
                    $mail->addAddress($email, "$firstname $lastname");
                    $mail->addReplyTo($mailer_config['reply_to']);

                                       $mail->isHTML(true);
                    $mail->Subject = 'Verify Your Super Red Metallic Gym Account';

                    // ────────────────────────────────────────────────
                    // Modern HTML email body (table-based + inline CSS)
                    $verifyLink = "https://srmfitnessgym.com/verify.php?email=" . urlencode($email) . "&code=" . urlencode($code);

                    $mail->Body = '
                    <!DOCTYPE html>
                    <html lang="en">
                    <head>
                        <meta charset="UTF-8">
                        <meta name="viewport" content="width=device-width, initial-scale=1.0">
                        <title>Verify Your Email</title>
                    </head>
                    <body style="margin:0; padding:0; background-color:#f4f4f4; font-family:Arial, Helvetica, sans-serif;">
                        <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color:#f4f4f4; padding:20px 0;">
                            <tr>
                                <td align="center">
                                    <table role="presentation" width="600" border="0" cellspacing="0" cellpadding="0" style="max-width:600px; background:#ffffff; border-radius:8px; overflow:hidden; box-shadow:0 4px 12px rgba(0,0,0,0.08);">
                                        
                                        <!-- Header -->
                                        <tr>
                                            <td style="background: linear-gradient(to right, #b91c1c, #dc2626); padding:40px 30px; text-align:center; color:#ffffff;">
                                                <h1 style="margin:0; font-size:32px; font-weight:bold; letter-spacing:1px;">SUPER RED METALLIC GYM</h1>
                                            </td>
                                        </tr>
                                        
                                        <!-- Content -->
                                        <tr>
                                            <td style="padding:40px 30px; color:#333333; font-size:16px; line-height:1.6;">
                                                <h2 style="margin-top:0; font-size:24px; color:#b91c1c;">Welcome, ' . htmlspecialchars($firstname) . '!</h2>
                                                <p>Thank you for registering with Super Red Metallic Gym. We\'re excited to have you join our community!</p>
                                                
                                                <p style="margin:30px 0 15px; font-weight:500;">Verify your email address with one of these options:</p>
                                                
                                                <!-- Verification Code -->
                                                <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
                                                    <tr>
                                                        <td align="center" style="padding:20px; background:#fef2f2; border:2px dashed #dc2626; border-radius:10px; font-size:36px; font-weight:bold; letter-spacing:8px; color:#991b1b;">
                                                            ' . htmlspecialchars($code) . '
                                                        </td>
                                                    </tr>
                                                </table>
                                                
                                                <!-- Button -->
                                                <p style="text-align:center; margin:35px 0 20px; font-size:16px; font-weight:500;">Or verify instantly:</p>
                                                <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
                                                    <tr>
                                                        <td align="center">
                                                            <a href="' . $verifyLink . '" target="_blank" 
                                                               style="display:inline-block; background:#dc2626; color:#ffffff; font-weight:bold; padding:16px 40px; border-radius:50px; text-decoration:none; font-size:18px; box-shadow:0 4px 10px rgba(220,38,38,0.25);">
                                                                Verify My Email Now →
                                                            </a>
                                                        </td>
                                                    </tr>
                                                </table>
                                                
                                                <p style="margin-top:40px; font-size:15px; color:#555555;">
                                                    This code and link are valid for <strong>24 hours</strong>.
                                                </p>
                                                
                                                <p style="margin-top:30px; font-size:14px; color:#777777;">
                                                    If you didn\'t create an account with us, please ignore this email — no further action is needed.
                                                </p>
                                            </td>
                                        </tr>
                                        
                                        <!-- Footer -->
                                        <tr>
                                            <td style="background:#f8f8f8; padding:25px 30px; text-align:center; font-size:14px; color:#666666; border-top:1px solid #eeeeee;">
                                                Super Red Metallic Gym Team<br>
                                                Gapan, Philippines • <a href="https://yourdomain.com" style="color:#dc2626; text-decoration:underline;">yourdomain.com</a>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </table>
                    </body>
                    </html>';

                    // Plain-text fallback (improved)
                    $mail->AltBody = "Welcome, {$firstname}!\n\n" .
                                     "Thank you for registering with Super Red Metallic Gym.\n\n" .
                                     "Your 6-character verification code: {$code}\n\n" .
                                     "Or verify instantly: {$verifyLink}\n\n" .
                                     "This code/link expires in 24 hours.\n\n" .
                                     "If you didn't sign up, ignore this message.\n\n" .
                                     "Super Red Metallic Gym Team\n" .
                                     "https://yourdomain.com";

                    $mail->send();
                    $success = "Registration successful! Please check your email for the 6-digit verification code.";
                    $_SESSION['pending_verification_email'] = $email; // for redirect to verify page
                    
                    // Regenerate CSRF token ONLY on success
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                } catch (Exception $e) {
                    $errors[] = "Failed to send verification email. Please try again later.";
                    $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$user_id]);
                }
            }
        }
    }
    
    // REMOVED: Don't regenerate token here - it causes the error
    // Only regenerate on successful registration (see above)
}
?>


<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Super Red Metallic Gym - Register</title>
   <link href="src/output.css" rel="stylesheet">
  <script>
    tailwind.config = {
      darkMode: 'class',
      theme: {
        extend: {
          colors: {
            primary: '#dc2626',      // red-600
            primarydark: '#b91c1c',  // red-700
          },
          animation: {
            'fade-in': 'fadeIn 0.6s ease-out',
            'slide-up': 'slideUp 0.7s ease-out',
          },
          keyframes: {
            fadeIn: { '0%': { opacity: '0' }, '100%': { opacity: '1' } },
            slideUp: { '0%': { transform: 'translateY(20px)', opacity: '0' }, '100%': { transform: 'translateY(0)', opacity: '1' } },
          }
        }
      }
    }
  </script>
</head>

<body class="min-h-screen bg-gradient-to-br from-yellow-600 via-yellow-700 to-blue-900 dark:from-gray-900 dark:to-gray-950">

  <div class="min-h-screen flex flex-col md:flex-row">

    <!-- LEFT: Hero / Branding (hidden on mobile) -->
    <div class="hidden md:flex md:w-1/2 lg:w-3/5 bg-gradient-to-br from-red-900/95 via-red-800/90 to-primarydark/90 items-center justify-center p-8 lg:p-16 relative overflow-hidden">

      <div class="absolute inset-0 opacity-10 pointer-events-none">
        <div class="absolute inset-0 bg-[radial-gradient(circle_at_15%_25%,rgba(255,255,255,0.2)_0%,transparent_60%)]"></div>
      </div>

      <div class="relative z-10 text-center max-w-lg animate-fade-in">
        <img
          src="assets/logo.png"
          alt="Super Red Gym Logo"
          class="w-36 h-36 lg:w-48 lg:h-48 mx-auto object-contain drop-shadow-2xl mb-10"
        >
        <h1 class="text-5xl lg:text-6xl font-black tracking-tight drop-shadow-xl text-white">
          SUPER RED GYM
        </h1>
        <p class="mt-5 text-2xl lg:text-3xl font-light text-white/90">
          Start Your Fitness Journey
        </p>
        <p class="mt-10 text-lg text-white/80 max-w-md mx-auto">
          Join our community and unlock personalized training, progress tracking, and exclusive offers.
        </p>
      </div>
    </div>

    <!-- RIGHT: Form area (full width on mobile) -->
    <div class="flex-1 flex items-center justify-center p-6 sm:p-10 md:p-12 lg:p-16 bg-white/95 dark:bg-gray-900/95 backdrop-blur-md">

      <div class="w-full max-w-lg space-y-8 animate-slide-up">

        <!-- Mobile header -->
        <div class="md:hidden text-center mb-8">
          <img
            src="assets/logo.png"
            alt="Super Red Gym Logo"
            class="w-24 h-24 mx-auto object-contain drop-shadow-lg mb-5"
          >
          <h1 class="text-3xl font-bold text-gray-900 dark:text-white">Create Account</h1>
          <p class="mt-3 text-gray-600 dark:text-gray-400">
            Join Super Red Metallic Gym today
          </p>
        </div>

        <?php if ($success): ?>
          <div class="bg-green-50 dark:bg-green-900/30 border-l-4 border-green-500 dark:border-green-600 text-green-700 dark:text-green-300 p-5 rounded-r mb-6 text-sm shadow-sm">
            <?= htmlspecialchars($success) ?>
            <p class="mt-3 font-medium">
              <a href="verify.php" class="text-green-800 dark:text-green-300 underline hover:text-green-900 dark:hover:text-green-200">
                Enter verification code here →
              </a>
            </p>
          </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
          <div class="bg-red-50 dark:bg-red-900/30 border-l-4 border-red-500 dark:border-red-600 text-red-700 dark:text-red-300 p-5 rounded-r mb-6 text-sm shadow-sm">
            <ul class="list-disc pl-5 space-y-1">
              <?php foreach ($errors as $err): ?>
                <li><?= htmlspecialchars($err) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <?php if (!$success): ?>
          <form method="POST" class="space-y-6" id="registerForm">

            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">First Name *</label>
                <input type="text" name="firstname" required class="w-full px-5 py-3.5 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-800 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition shadow-sm" placeholder="Juan">
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Middle Name</label>
                <input type="text" name="middle_name" class="w-full px-5 py-3.5 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-800 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition shadow-sm" placeholder="Dela">
              </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Last Name *</label>
                <input type="text" name="lastname" required class="w-full px-5 py-3.5 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-800 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition shadow-sm" placeholder="Cruz">
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Suffix</label>
                <select name="suffix" class="w-full px-5 py-3.5 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-800 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition shadow-sm">
                  <option value="">None</option>
                  <option value="Jr.">Jr.</option>
                  <option value="Sr.">Sr.</option>
                  <option value="II">II</option>
                  <option value="III">III</option>
                  <option value="IV">IV</option>
                </select>
              </div>
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Email Address *</label>
              <input type="email" name="email" required class="w-full px-5 py-3.5 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-800 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition shadow-sm" placeholder="juan@example.com">
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Password *</label>
              <div class="relative">
                <input id="password" type="password" name="password" required minlength="8"
                  class="w-full px-5 py-3.5 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-800 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition pr-12 shadow-sm"
                  placeholder="••••••••">
                <button type="button" onclick="togglePassword('password', 'eye-pw')"
                  class="absolute inset-y-0 right-0 pr-4 flex items-center text-gray-500 dark:text-gray-400 hover:text-primary transition-colors" tabindex="-1">
                  <svg id="eye-pw" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                  </svg>
                </button>
              </div>

              <div class="mt-2 text-xs space-y-1" id="passwordCriteria">
                <div id="length" class="text-gray-500 dark:text-gray-400">✓ At least 8 characters</div>
                <div id="upper" class="text-gray-500 dark:text-gray-400">✓ One uppercase letter</div>
                <div id="lower" class="text-gray-500 dark:text-gray-400">✓ One lowercase letter</div>
                <div id="number" class="text-gray-500 dark:text-gray-400">✓ One number</div>
                <div id="special" class="text-gray-500 dark:text-gray-400">✓ One special character (!@#$ etc.)</div>
              </div>
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Confirm Password *</label>
              <input id="confirm_password" type="password" name="confirm_password" required
                class="w-full px-5 py-3.5 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-800 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition shadow-sm"
                placeholder="••••••••">
              <div id="matchMessage" class="mt-1.5 text-sm hidden"></div>
            </div>

            <div class="flex items-start">
              <input type="checkbox" id="terms" name="terms" required class="mt-1 h-5 w-5 rounded border-gray-300 text-primary focus:ring-primary">
              <label for="terms" class="ml-2 text-sm text-gray-600 dark:text-gray-400">
                I agree to the <a href="terms.php" target="_blank" class="text-primary hover:underline">Terms and Conditions</a> and <a href="privacy.php" target="_blank" class="text-primary hover:underline">Privacy Policy</a>
              </label>
            </div>

            <button type="submit" id="submitBtn" disabled
              class="w-full bg-primary/60 text-white py-4 rounded-xl font-semibold text-base cursor-not-allowed transition shadow-md">
              Register
            </button>
          </form>

          <p class="text-center mt-6 text-sm text-gray-600 dark:text-gray-400">
            Already have an account? 
            <a href="login.php" class="text-primary hover:text-primarydark hover:underline font-medium">Sign in</a>
          </p>
        <?php endif; ?>

      </div>
    </div>
  </div>

  <script>
    function togglePassword(inputId, iconId) {
      const input = document.getElementById(inputId);
      const icon = document.getElementById(iconId);
      if (input.type === 'password') {
        input.type = 'text';
        icon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />`;
      } else {
        input.type = 'password';
        icon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.543 7-1.274 4.057-5.064 7-9.543 7-4.477 0-8.268-2.943-9.543-7z" />`;
      }
    }

    const form = document.getElementById('registerForm');
    const pw = document.getElementById('password');
    const confirmPw = document.getElementById('confirm_password');
    const terms = document.getElementById('terms');
    const submitBtn = document.getElementById('submitBtn');

    function validateForm() {
  const value = pw.value;
  let valid = true;

  // Length
  const lenOk = value.length >= 8;
  document.getElementById('length').className = lenOk ? 'text-green-600 dark:text-green-400' : 'text-gray-500 dark:text-gray-400';
  valid = valid && lenOk;

  // Upper
  const upOk = /[A-Z]/.test(value);
  document.getElementById('upper').className = upOk ? 'text-green-600 dark:text-green-400' : 'text-gray-500 dark:text-gray-400';
  valid = valid && upOk;

  // Lower
  const lowOk = /[a-z]/.test(value);
  document.getElementById('lower').className = lowOk ? 'text-green-600 dark:text-green-400' : 'text-gray-500 dark:text-gray-400';
  valid = valid && lowOk;

  // Number
  const numOk = /[0-9]/.test(value);
  document.getElementById('number').className = numOk ? 'text-green-600 dark:text-green-400' : 'text-gray-500 dark:text-gray-400';
  valid = valid && numOk;

  // Special
  const specOk = /[!@#$%^&*(),.?":{}|<>]/.test(value);
  document.getElementById('special').className = specOk ? 'text-green-600 dark:text-green-400' : 'text-gray-500 dark:text-gray-400';
  valid = valid && specOk;

  // Match
  const match = value === confirmPw.value && value.length > 0;
  const matchEl = document.getElementById('matchMessage');
  if (confirmPw.value) {
    matchEl.classList.remove('hidden');
    matchEl.className = match 
      ? 'mt-1.5 text-sm text-green-600 dark:text-green-400' 
      : 'mt-1.5 text-sm text-red-600 dark:text-red-400';
    matchEl.textContent = match ? 'Passwords match ✓' : 'Passwords do not match';
  } else {
    matchEl.classList.add('hidden');
  }

  // Final check
  const allValid = valid && match && terms.checked;
  submitBtn.disabled = !allValid;
  
  // Use only core Tailwind classes (no custom primary colors)
  if (allValid) {
    submitBtn.className = 'w-full bg-red-600 text-white py-4 rounded-xl font-semibold text-base hover:bg-red-700 focus:ring-4 focus:ring-red-600/40 transition-all active:scale-[0.98] shadow-md cursor-pointer';
  } else {
    submitBtn.className = 'w-full bg-red-600/60 text-white py-4 rounded-xl font-semibold text-base cursor-not-allowed transition shadow-md';
  }
}
    pw.addEventListener('input', validateForm);
    confirmPw.addEventListener('input', validateForm);
    terms.addEventListener('change', validateForm);

    // Initial validation
    validateForm();
  </script>
  
  <script>
document.addEventListener('DOMContentLoaded', function() {
    // Select only the fields you want to restrict
    const letterOnlyFields = [
        document.querySelector('input[name="firstname"]'),
        document.querySelector('input[name="lastname"]'),
         document.querySelector('input[name="middle_name"]')
    ];

    letterOnlyFields.forEach(field => {
        if (!field) return;

        field.addEventListener('beforeinput', function(e) {
            // Allow control keys: backspace, delete, arrows, tab, etc.
            if (e.inputType === 'deleteContentBackward' || 
                e.inputType === 'deleteContentForward' ||
                e.inputType.startsWith('insertFrom')) {
                return; // allow paste / undo / etc.
            }

            // Only allow if it's a single character insertion
            if (e.data && !/^[A-Za-z]$/.test(e.data)) {
                e.preventDefault(); // block the character
            }
        });

        // Optional: also clean any pasted content (extra safety)
        field.addEventListener('input', function(e) {
            const original = e.target.value;
            const cleaned = original.replace(/[^A-Za-z]/g, '');
            if (cleaned !== original) {
                e.target.value = cleaned;
                // Optional: place cursor at end
                e.target.selectionStart = e.target.selectionEnd = cleaned.length;
            }
        });
    });
});
</script>

</body>
</html>