<?php
session_start();
require 'config/database.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code     = trim($_POST['code'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (empty($code) || strlen($code) !== 6) {
        $error = "Please enter a valid 6-character code.";
    } elseif ($password !== $confirm) {
        $error = "Passwords do not match.";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters long.";
    } else {
        // Check password strength
        if (!preg_match("/[A-Z]/", $password) ||
            !preg_match("/[a-z]/", $password) ||
            !preg_match("/[0-9]/", $password) ||
            !preg_match("/[\W_]/", $password)) {
            $error = "Password must contain at least 1 uppercase, 1 lowercase, 1 number, and 1 special character.";
        } else {
            // Find valid reset record
            $stmt = $pdo->prepare("
                SELECT user_id 
                FROM password_resets 
                WHERE code = ? 
                AND expires_at > NOW()
                LIMIT 1
            ");
            $stmt->execute([strtoupper($code)]);
            $reset = $stmt->fetch();

            if (!$reset) {
                $error = "Invalid or expired code.";
            } else {
                // Update password
                $hashed = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->execute([$hashed, $reset['user_id']]);

                // Delete used reset code
                $pdo->prepare("DELETE FROM password_resets WHERE code = ?")->execute([strtoupper($code)]);

                $success = "Password has been reset successfully. You can now log in.";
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
  <title>Super Red Gym - Set New Password</title>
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
          Secure Your Account
        </p>
        <p class="mt-10 text-lg text-white/80 max-w-md mx-auto">
          Create a strong password to protect your gym profile
        </p>
      </div>
    </div>

    <!-- RIGHT: Form area -->
    <div class="flex-1 flex items-center justify-center p-6 sm:p-10 md:p-12 lg:p-16 bg-white/95 dark:bg-gray-900/95 backdrop-blur-md">

      <div class="w-full max-w-md space-y-8 animate-slide-up">

        <!-- Mobile header -->
        <div class="md:hidden text-center mb-8">
          <img
            src="assets/logo.png"
            alt="Super Red Gym Logo"
            class="w-24 h-24 mx-auto object-contain drop-shadow-lg mb-5"
          >
          <h1 class="text-3xl font-bold text-gray-900 dark:text-white">Set New Password</h1>
          <p class="mt-3 text-gray-600 dark:text-gray-400">
            Choose a strong password
          </p>
        </div>

        <?php if ($success): ?>
          <div class="bg-green-50 dark:bg-green-900/30 border-l-4 border-green-500 dark:border-green-600 text-green-700 dark:text-green-300 p-5 rounded-r mb-6 text-sm shadow-sm">
            <div class="font-medium"><?= htmlspecialchars($success) ?></div>
            <p class="mt-3">
              <a href="index.php" class="inline-flex items-center text-green-700 dark:text-green-300 font-medium hover:underline">
                → Go to Login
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
          <form method="POST" class="space-y-6" id="resetForm">

            <!-- Reset Code -->
            <div>
              <label for="code" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                Reset Code (6 characters)
              </label>
              <input
                id="code"
                type="text"
                name="code"
                maxlength="6"
                required
                style="text-transform: uppercase;"
                class="w-full px-5 py-3.5 text-center tracking-[0.5em] border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-800 text-gray-900 dark:text-white placeholder-gray-400 focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all text-lg font-mono shadow-sm"
                placeholder="ABC123"
              >
            </div>

            <!-- New Password -->
            <div>
              <label for="password" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                New Password
              </label>
              <div class="relative">
                <input
                  id="password"
                  type="password"
                  name="password"
                  required
                  minlength="8"
                  class="w-full px-5 py-3.5 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-800 text-gray-900 dark:text-white placeholder-gray-400 focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all pr-12 shadow-sm"
                  placeholder="••••••••"
                >
                <button
                  type="button"
                  onclick="togglePassword('password', 'eye-pw')"
                  class="absolute inset-y-0 right-0 pr-4 flex items-center text-gray-500 dark:text-gray-400 hover:text-primary transition-colors"
                  tabindex="-1"
                >
                  <svg id="eye-pw" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                  </svg>
                </button>
              </div>

              <!-- Strength indicators -->
              <div class="mt-2 text-xs space-y-1" id="passwordCriteria">
                <div id="length" class="text-gray-500 dark:text-gray-400">✓ At least 8 characters</div>
                <div id="upper" class="text-gray-500 dark:text-gray-400">✓ One uppercase letter</div>
                <div id="lower" class="text-gray-500 dark:text-gray-400">✓ One lowercase letter</div>
                <div id="number" class="text-gray-500 dark:text-gray-400">✓ One number</div>
                <div id="special" class="text-gray-500 dark:text-gray-400">✓ One special character (!@#$%^&* etc.)</div>
              </div>
            </div>

            <!-- Confirm Password -->
            <div>
              <label for="confirm_password" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                Confirm Password
              </label>
              <div class="relative">
                <input
                  id="confirm_password"
                  type="password"
                  name="confirm_password"
                  required
                  class="w-full px-5 py-3.5 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-800 text-gray-900 dark:text-white placeholder-gray-400 focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all pr-12 shadow-sm"
                  placeholder="••••••••"
                >
                <button
                  type="button"
                  onclick="togglePassword('confirm_password', 'eye-confirm')"
                  class="absolute inset-y-0 right-0 pr-4 flex items-center text-gray-500 dark:text-gray-400 hover:text-primary transition-colors"
                  tabindex="-1"
                >
                  <svg id="eye-confirm" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                  </svg>
                </button>
              </div>
              <div id="matchMessage" class="mt-1.5 text-sm hidden"></div>
            </div>

            <button
              type="submit"
              id="submitBtn"
              disabled
              class="w-full bg-primary/60 text-white py-4 rounded-xl font-semibold text-base cursor-not-allowed transition shadow-md"
            >
              Reset Password
            </button>
          </form>
        <?php endif; ?>

        <p class="text-center mt-6 text-sm text-gray-500 dark:text-gray-400">
          <a href="index.php" class="text-primary hover:text-primarydark hover:underline font-medium">
            ← Back to Login
          </a>
        </p>

      </div>
    </div>
  </div>

  <script>
    // Password visibility toggle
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

    // Password validation
    const pwInput = document.getElementById('password');
    const confirmInput = document.getElementById('confirm_password');
    const submitBtn = document.getElementById('submitBtn');
    const matchMsg = document.getElementById('matchMessage');

    function validatePassword() {
      const pw = pwInput.value;
      let isValid = true;

      // Length
      const hasLength = pw.length >= 8;
      document.getElementById('length').className = hasLength ? 'text-green-600 dark:text-green-400' : 'text-gray-500 dark:text-gray-400';
      isValid = isValid && hasLength;

      // Uppercase
      const hasUpper = /[A-Z]/.test(pw);
      document.getElementById('upper').className = hasUpper ? 'text-green-600 dark:text-green-400' : 'text-gray-500 dark:text-gray-400';
      isValid = isValid && hasUpper;

      // Lowercase
      const hasLower = /[a-z]/.test(pw);
      document.getElementById('lower').className = hasLower ? 'text-green-600 dark:text-green-400' : 'text-gray-500 dark:text-gray-400';
      isValid = isValid && hasLower;

      // Number
      const hasNumber = /[0-9]/.test(pw);
      document.getElementById('number').className = hasNumber ? 'text-green-600 dark:text-green-400' : 'text-gray-500 dark:text-gray-400';
      isValid = isValid && hasNumber;

      // Special char
      const hasSpecial = /[!@#$%^&*(),.?":{}|<>]/.test(pw);
      document.getElementById('special').className = hasSpecial ? 'text-green-600 dark:text-green-400' : 'text-gray-500 dark:text-gray-400';
      isValid = isValid && hasSpecial;

      // Match check
      const passwordsMatch = pw === confirmInput.value && pw.length > 0;
      if (confirmInput.value) {
        matchMsg.classList.remove('hidden');
        if (passwordsMatch) {
          matchMsg.className = 'mt-1.5 text-sm text-green-600 dark:text-green-400';
          matchMsg.textContent = 'Passwords match ✓';
        } else {
          matchMsg.className = 'mt-1.5 text-sm text-red-600 dark:text-red-400';
          matchMsg.textContent = 'Passwords do not match';
        }
      } else {
        matchMsg.classList.add('hidden');
      }

      // Enable/disable submit
      submitBtn.disabled = !(isValid && passwordsMatch);
      submitBtn.className = submitBtn.disabled
        ? 'w-full bg-primary/60 text-white py-4 rounded-xl font-semibold text-base cursor-not-allowed transition shadow-md'
        : 'w-full bg-primary text-white py-4 rounded-xl font-semibold text-base hover:bg-primarydark focus:ring-4 focus:ring-primary/40 transition-all active:scale-[0.98] shadow-md';
    }

    pwInput.addEventListener('input', validatePassword);
    confirmInput.addEventListener('input', validatePassword);
  </script>

</body>
</html>