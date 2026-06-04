<?php
session_start();
require 'config/database.php';
require 'vendor/autoload.php'; // assuming PHPMailer is installed via composer

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {
        // Check if user exists
        $stmt = $pdo->prepare("SELECT id, first_name, email FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user) {
            $error = "No account found with that email.";
        } else {
            // Generate 6-char code (alphanumeric)
            $code = strtoupper(substr(str_shuffle('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 6));

            // Set expiry 15 minutes from now
            $expires_at = date('Y-m-d H:i:s', strtotime('+15 minutes'));

            // Store in DB (you need to create this table first - see below)
            $stmt = $pdo->prepare("
                INSERT INTO password_resets (user_id, email, code, expires_at, created_at)
                VALUES (?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE 
                    code = ?, expires_at = ?, created_at = NOW()
            ");
            $stmt->execute([$user['id'], $email, $code, $expires_at, $code, $expires_at]);

            // Send email
            $mailer_config = require 'config/mailer.php';

            $mail = new PHPMailer(true);

            try {
                // Server settings
                $mail->isSMTP();
                $mail->Host       = $mailer_config['host'];
                $mail->SMTPAuth   = true;
                $mail->Username   = $mailer_config['username'];
                $mail->Password   = $mailer_config['password'];
                $mail->SMTPSecure = $mailer_config['smtp_secure'];
                $mail->Port       = $mailer_config['port'];

                // Recipients
                $mail->setFrom($mailer_config['from_email'], $mailer_config['from_name']);
                $mail->addAddress($email, $user['first_name'] ?? 'User');
                $mail->addReplyTo($mailer_config['reply_to']);

                // Content
                $mail->isHTML(true);
                $mail->Subject = 'Password Reset Code - Super Red Metallic Gym';
                $mail->Body    = "
                    <h2>Password Reset Request</h2>
                    <p>Hello {$user['first_name']},</p>
                    <p>Use the following code to reset your password:</p>
                    <h1 style='font-size:32px; letter-spacing:8px; background:#f0f0f0; padding:16px; text-align:center;'>
                        {$code}
                    </h1>
                    <p>This code is valid for <strong>15 minutes</strong>.</p>
                    <p>If you did not request this, please ignore this email.</p>
                    <br>
                    <p>Super Red Metallic Gym Team</p>
                ";
                $mail->AltBody = "Your password reset code is: {$code}\nValid for 15 minutes.";

                $mail->send();
                $success = "Reset code has been sent to your email.";
            } catch (Exception $e) {
                $error = "Failed to send email. Error: " . $mail->ErrorInfo;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Super Red Gym - Reset Password</title>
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
          Recover Your Account
        </p>
        <p class="mt-10 text-lg text-white/80 max-w-md mx-auto">
          We'll send a 6-digit reset code to your registered email
        </p>
      </div>
    </div>

    <!-- RIGHT: Form area (full width on mobile) -->
    <div class="flex-1 flex items-center justify-center p-6 sm:p-10 md:p-12 lg:p-16 bg-white/95 dark:bg-gray-900/95 backdrop-blur-md">

      <div class="w-full max-w-md space-y-8 animate-slide-up">

        <!-- Mobile-only header -->
        <div class="md:hidden text-center mb-8">
          <img
            src="assets/logo.png"
            alt="Super Red Gym Logo"
            class="w-24 h-24 mx-auto object-contain drop-shadow-lg mb-5"
          >
          <h1 class="text-3xl font-bold text-gray-900 dark:text-white">Reset Password</h1>
          <p class="mt-3 text-gray-600 dark:text-gray-400">
            Enter your email to receive a reset code
          </p>
        </div>

        <?php if ($success): ?>
          <div class="bg-green-50 dark:bg-green-900/30 border-l-4 border-green-500 dark:border-green-600 text-green-700 dark:text-green-300 p-5 rounded-r mb-6 text-sm shadow-sm">
            <div class="font-medium"><?= htmlspecialchars($success) ?></div>
            <p class="mt-3">
              Please check your email and 
              <a href="new_password.php" class="font-medium underline hover:text-green-800 dark:hover:text-green-200">
                enter the code here →
              </a>
            </p>
          </div>
        <?php endif; ?>

        <?php if ($error): ?>
          <div class="bg-red-50 dark:bg-red-900/30 border-l-4 border-red-500 dark:border-red-600 text-red-700 dark:text-red-300 p-5 rounded-r mb-6 text-sm shadow-sm animate-pulse">
            <?= htmlspecialchars($error) ?>
          </div>
        <?php endif; ?>

        <?php if (!$success): ?>
          <form method="POST" class="space-y-6">

            <div>
              <label for="email" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                Registered Email
              </label>
              <input
                id="email"
                type="email"
                name="email"
                required
                autofocus
                class="w-full px-5 py-3.5 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-800 text-gray-900 dark:text-white placeholder-gray-400 dark:placeholder-gray-500 focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all duration-200 text-base shadow-sm"
                placeholder="name@example.com"
              >
            </div>

            <button
              type="submit"
              class="w-full bg-primary text-white py-4 rounded-xl font-semibold text-base hover:bg-primarydark focus:ring-4 focus:ring-primary/40 transition-all duration-200 active:scale-[0.98] shadow-md"
            >
              Send Reset Code
            </button>
          </form>
        <?php endif; ?>

        <p class="text-center mt-8 text-sm text-gray-500 dark:text-gray-400">
          <a href="index.php" class="text-primary hover:text-primarydark hover:underline font-medium transition-colors">
            ← Back to Login
          </a>
        </p>

      </div>
    </div>

  </div>

</body>
</html>