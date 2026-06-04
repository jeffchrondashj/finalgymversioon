<?php
session_start();
require 'config/database.php';
require 'vendor/autoload.php'; // PHPMailer

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$error = '';
$success = '';

// Only allow resend if there's a pending email in session
$email = $_SESSION['pending_verification_email'] ?? '';

if (empty($email)) {
    $error = "No pending registration found. Please register first.";
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Optional: Add rate limiting (e.g., max 3 resends per hour)
    // You can implement this later using session or DB timestamps

    // Check if there's an existing code record
    $stmt = $pdo->prepare("SELECT user_id, attempts FROM email_verification_codes WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $record = $stmt->fetch();

    if (!$record) {
        $error = "No verification record found. Please register again.";
    } else {
        // Generate new 6-char alphanumeric code
        $characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $characters[random_int(0, strlen($characters) - 1)];
        }

        $expires_at = date('Y-m-d H:i:s', strtotime('+24 hours'));

        // Update existing record
        $stmt = $pdo->prepare("
            UPDATE email_verification_codes 
            SET code = ?, expires_at = ?, created_at = NOW(), attempts = 0
            WHERE email = ?
        ");
        $stmt->execute([$code, $expires_at, $email]);

        // Fetch user name for email personalization
        $stmt = $pdo->prepare("SELECT first_name, last_name FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        $name = $user ? $user['first_name'] : 'User';

        // Send new email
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
            $mail->addAddress($email, $name);
            $mail->addReplyTo($mailer_config['reply_to']);

            $mail->isHTML(true);
            $mail->Subject = 'New Verification Code - Super Red Metallic Gym';
            $mail->Body    = "
                <h2>Hello $name,</h2>
                <p>You requested a new verification code for your Super Red Metallic Gym account.</p>
                <p>Use this 6-character code to verify your email:</p>
                <div style='font-size:36px; letter-spacing:10px; font-weight:bold; background:#f0f0f0; padding:20px; text-align:center; margin:25px 0; border-radius:10px;'>
                    $code
                </div>
                <p>This code is valid for <strong>24 hours</strong>.</p>
                <p>If you didn't request this, please ignore this email or contact support.</p>
                <br>
                <p>Super Red Metallic Gym Team</p>
            ";
            $mail->AltBody = "Your new verification code is: $code\nValid for 24 hours.";

            $mail->send();
            $success = "A new verification code has been sent to $email.";
        } catch (Exception $e) {
            $error = "Failed to send the code. Please try again later.";
            // Optional logging: error_log("Resend failed: " . $mail->ErrorInfo);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Super Red Gym - Resend Verification Code</title>
  <script src="https://cdn.tailwindcss.com"></script>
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
          },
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
          Still Can't Find the Code?
        </p>
        <p class="mt-10 text-lg text-white/80 max-w-md mx-auto">
          We can send you a fresh verification code right away.
        </p>
      </div>
    </div>

    <!-- RIGHT: Form / Content area -->
    <div class="flex-1 flex items-center justify-center p-6 sm:p-10 md:p-12 lg:p-16 bg-white/95 dark:bg-gray-900/95 backdrop-blur-md">

      <div class="w-full max-w-md space-y-8 animate-slide-up">

        <!-- Mobile-only header -->
        <div class="md:hidden text-center mb-8">
          <img
            src="assets/logo.png"
            alt="Super Red Gym Logo"
            class="w-24 h-24 mx-auto object-contain drop-shadow-lg mb-5"
          >
          <h1 class="text-3xl font-bold text-gray-900 dark:text-white">Resend Code</h1>
          <p class="mt-3 text-gray-600 dark:text-gray-400">
            We'll send a new verification code to your email
          </p>
        </div>

        <?php if ($success): ?>
          <div class="bg-green-50 dark:bg-green-900/30 border-l-4 border-green-500 dark:border-green-600 text-green-700 dark:text-green-300 p-6 rounded-r mb-6 text-sm shadow-sm">
            <?= htmlspecialchars($success) ?>
            <p class="mt-5 font-medium">
              <a href="verify.php" class="inline-flex items-center text-green-700 dark:text-green-300 hover:text-green-800 dark:hover:text-green-200 underline">
                Enter the new code here →
              </a>
            </p>
          </div>
        <?php endif; ?>

        <?php if ($error): ?>
          <div class="bg-red-50 dark:bg-red-900/30 border-l-4 border-red-500 dark:border-red-600 text-red-700 dark:text-red-300 p-5 rounded-r mb-6 text-sm shadow-sm animate-pulse">
            <?= htmlspecialchars($error) ?>
          </div>
        <?php endif; ?>

        <?php if (empty($success) && !empty($email)): ?>
          <div class="text-center space-y-6">
            <div class="text-gray-700 dark:text-gray-300">
              <p class="text-lg font-medium">Sending new code to:</p>
              <p class="mt-2 text-xl font-semibold text-gray-900 dark:text-white break-all">
                <?= htmlspecialchars($email) ?>
              </p>
            </div>

            <form method="POST">
              <button
                type="submit"
                class="w-full bg-primary text-white py-4 rounded-xl font-semibold text-base hover:bg-primarydark focus:ring-4 focus:ring-primary/40 transition-all active:scale-[0.98] shadow-md"
              >
                Resend Verification Code
              </button>
            </form>

            <p class="text-sm text-gray-600 dark:text-gray-400">
              Make sure to check your <strong>spam</strong> or <strong>junk</strong> folder.
            </p>
          </div>
        <?php endif; ?>

        <div class="text-center text-sm text-gray-500 dark:text-gray-400 space-x-4">
          <a href="verify_code.php" class="text-primary hover:text-primarydark hover:underline font-medium">
            Back to Verification
          </a>
          <span>•</span>
          <a href="index.php" class="text-primary hover:text-primarydark hover:underline font-medium">
            Login
          </a>
        </div>

      </div>
    </div>

  </div>

</body>
</html>