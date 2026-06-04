<?php
/**
 * BUY MEMBERSHIP - Cleaned & Fixed Version (2025)
 * - Fixed pending online payment + receipt upload display
 * - Added basic receipt upload handling
 * - Consistent variable usage
 * - Improved logic flow & security
 */
ob_start();
date_default_timezone_set('Asia/Manila');

require '../includes/header.php';
require '../config/database.php';

$paymongo = require '../config/paymongo.php';
include 'sidebar.php';

/* ────────────────────────────────────────────────
   AUTH & CSRF
───────────────────────────────────────────────── */
if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$user_id    = (int)$_SESSION['user_id'];
$csrf_token = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

/* ────────────────────────────────────────────────
   HELPER FUNCTIONS
───────────────────────────────────────────────── */
function alert($type, $message) {
    $classes = [
        'success' => 'bg-green-100 text-green-800 border-green-400',
        'danger'  => 'bg-red-100 text-red-800 border-red-400',
        'warning' => 'bg-yellow-100 text-yellow-800 border-yellow-400',
        'info'    => 'bg-blue-100 text-blue-800 border-blue-400',
    ];
    $cls = $classes[$type] ?? $classes['info'];
    return "<div class='$cls p-4 rounded-xl border-l-4 mb-6'>$message</div>";
}

function finalPrice($plan, $category) {
    $price = (float)$plan['regular_price'];
    if (strtolower($category) === 'student' && !empty($plan['student_discount_percent'])) {
        $price *= (1 - $plan['student_discount_percent'] / 100);
    }
    return round($price, 2);
}

function friendlyDate($date) {
    return (new DateTime($date))->format('M d, Y') . ' at 11:59 PM';
}

/* ────────────────────────────────────────────────
   LOAD USER DATA
───────────────────────────────────────────────── */
$stmt = $pdo->prepare("
    SELECT id, first_name, last_name, email,
           membership_category, member_id
    FROM users
    WHERE id = ?
");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header('Location: ../login.php');
    exit;
}

$userFullName = trim($user['first_name'] . ' ' . $user['last_name']);
$category     = strtolower($user['membership_category'] ?? 'regular');

/* ────────────────────────────────────────────────
   AUTO-GENERATE MEMBER ID if missing
───────────────────────────────────────────────── */
if (empty($user['member_id'])) {
    $prefix = 'MEM-' . date('Y') . '-';
    $stmt = $pdo->prepare("
        SELECT MAX(CAST(SUBSTRING(member_id, 10) AS UNSIGNED))
        FROM users
        WHERE member_id LIKE ?
    ");
    $stmt->execute([$prefix . '%']);
    $next   = (int)$stmt->fetchColumn() + 1;
    $newId  = $prefix . str_pad($next, 6, '0', STR_PAD_LEFT);

    $pdo->prepare("UPDATE users SET member_id = ? WHERE id = ?")
        ->execute([$newId, $user_id]);
}

/* ────────────────────────────────────────────────
   LOAD ALL PLANS
───────────────────────────────────────────────── */
$plans = $pdo->query("
    SELECT * FROM membership_plans
    ORDER BY sort_order, id
")->fetchAll(PDO::FETCH_ASSOC);

/* ────────────────────────────────────────────────
   CURRENT ACTIVE / SCHEDULED MEMBERSHIP
───────────────────────────────────────────────── */
$stmt = $pdo->prepare("
    SELECT m.*, p.name AS plan_name, p.display_name
    FROM memberships m
    JOIN membership_plans p ON p.id = m.plan_id
    WHERE m.user_id = ?
      AND m.status IN ('active','scheduled')
      AND m.expires_at >= NOW()
    ORDER BY FIELD(m.status,'active','scheduled'), m.expires_at DESC
    LIMIT 1
");
$stmt->execute([$user_id]);
$currentMembership = $stmt->fetch(PDO::FETCH_ASSOC);

$hasActiveMembership = false;
$daysRemaining       = 999;
$inRenewalWindow     = false;

if ($currentMembership && $currentMembership['status'] === 'active') {
    $hasActiveMembership = true;
    $expires    = new DateTime($currentMembership['expires_at']);
    $daysRemaining = (int)(new DateTime())->diff($expires)->format('%r%a');
    $inRenewalWindow = ($daysRemaining <= 2 && $daysRemaining >= 0);
}

/* ────────────────────────────────────────────────
   IS THIS USER'S FIRST MEMBERSHIP?
───────────────────────────────────────────────── */
$stmt = $pdo->prepare("SELECT COUNT(*) FROM memberships WHERE user_id = ?");
$stmt->execute([$user_id]);
$isFirstTimeMember = $stmt->fetchColumn() == 0;

/* ────────────────────────────────────────────────
   CHECK FOR PENDING REQUEST (any method)
───────────────────────────────────────────────── */
$stmt = $pdo->prepare("
    SELECT *
    FROM membership_requests
    WHERE user_id = ?
      AND status = 'pending'
    ORDER BY created_at DESC
    LIMIT 1
");
$stmt->execute([$user_id]);
$pendingRequest    = $stmt->fetch(PDO::FETCH_ASSOC);
$hasAnyPending     = (bool)$pendingRequest;
$pendingIsOnline   = $pendingRequest && $pendingRequest['payment_method'] === 'paymongo';

/* ────────────────────────────────────────────────
   UI MESSAGES & RULES
───────────────────────────────────────────────── */
$scheduleNote = '';
if ($hasAnyPending) {
    $scheduleNote = "You already have a pending membership request.";
} elseif ($hasActiveMembership && !$inRenewalWindow) {
    $scheduleNote = "Renewal allowed only within 2 days before expiry.";
}

$canPurchaseNow = !$hasAnyPending && (!$hasActiveMembership || $inRenewalWindow);

/* ────────────────────────────────────────────────
   FLASH MESSAGE
───────────────────────────────────────────────── */
$flashMessage = $_SESSION['membership_message'] ?? '';
unset($_SESSION['membership_message']);

/* ────────────────────────────────────────────────
   HANDLE FORM SUBMISSIONS
───────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($csrf_token, $_POST['csrf_token'] ?? '')) {
        $_SESSION['membership_message'] = alert('danger', 'Invalid CSRF token.');
        header("Location: buy_membership.php");
        exit;
    }

    $action = $_POST['action'] ?? 'purchase';

    // ── Receipt Upload Handling ───────────────────────────────────────
if ($action === 'upload_receipt' && $pendingIsOnline) {
    $error = null;

    // Check if file was actually sent
    if (!isset($_FILES['receipt_file']) || $_FILES['receipt_file']['error'] === UPLOAD_ERR_NO_FILE) {
        $error = 'No file was selected.';
    } else {
        $file = $_FILES['receipt_file'];

        // Handle common upload errors early
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errorMessages = [
                UPLOAD_ERR_INI_SIZE   => 'File exceeds upload_max_filesize in php.ini.',
                UPLOAD_ERR_FORM_SIZE  => 'File exceeds MAX_FILE_SIZE set in form.',
                UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder.',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
                UPLOAD_ERR_EXTENSION  => 'File upload stopped by PHP extension.',
            ];
            $error = $errorMessages[$file['error']] ?? 'File upload failed (error code: ' . $file['error'] . ').';
        }
        // Size check (server-side confirmation)
        elseif ($file['size'] < 1 || $file['size'] > 5 * 1024 * 1024) {
            $error = 'File must be between 1 byte and 5 MB.';
        }
        else {
            // Real MIME type detection (prevents spoofing)
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            $allowedMime = ['image/jpeg', 'image/png', 'application/pdf'];

            if (!in_array($mime, $allowedMime, true)) {
                $error = 'Only JPG, PNG and PDF files are allowed.';
            }
        }

        // Proceed only if no error so far
        if (!$error) {
            $uploadDir = '../uploads/receipts/';

            // Create directory if needed
            if (!is_dir($uploadDir)) {
                if (!mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                    $error = 'Failed to create receipts upload directory.';
                }
            }

            // Final writability check
            if (!$error && !is_writable($uploadDir)) {
                $error = 'Upload directory is not writable. Please contact administrator.';
            }

            if (!$error) {
                // Determine extension from real mime (more reliable)
                $extension = match($mime) {
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    default      => 'pdf',
                };

                // Very collision-resistant filename
                $filename = sprintf(
                    'receipt_%d_%s_%s.%s',
                    $user_id,
                    date('Ymd-His'),
                    bin2hex(random_bytes(5)),
                    $extension
                );

                $destination = $uploadDir . $filename;

                // Move file
                if (move_uploaded_file($file['tmp_name'], $destination)) {
                    // Everything ok → update database inside transaction
                    $notes = trim($_POST['receipt_notes'] ?? '');

                    try {
                        $pdo->beginTransaction();

                        $stmt = $pdo->prepare("
                            UPDATE membership_requests 
                            SET 
                                receipt_file        = :file,
                                receipt_notes       = :notes,
                                receipt_uploaded_at = NOW()
                            WHERE id = :id 
                              AND user_id = :uid
                              AND receipt_file IS NULL
                        ");

                        $stmt->execute([
                            ':file'  => $filename,
                            ':notes' => $notes,
                            ':id'    => $pendingRequest['id'],
                            ':uid'   => $user_id,
                        ]);

                        if ($stmt->rowCount() === 1) {
                            $pdo->commit();
                            $_SESSION['membership_message'] = alert('success', 'Receipt uploaded successfully.<br>Our team will review it shortly.');
                        } else {
                            $pdo->rollBack();
                            @unlink($destination);
                            $error = 'Could not update request record (possibly already has a receipt).';
                        }
                    } catch (Exception $e) {
                        $pdo->rollBack();
                        @unlink($destination);
                        error_log("Receipt upload failed: " . $e->getMessage());
                        $error = 'Server error during save. Please try again or contact support.';
                    }
                } else {
                    $error = 'Failed to move uploaded file to destination.';
                }
            }
        }
    }

    // Set flash message
    if ($error) {
        $_SESSION['membership_message'] = alert('danger', $error);
    }

    header("Location: buy_membership.php");
    exit;
}

    // ── Purchase new membership ────────────────────
    if (!$canPurchaseNow) {
        $_SESSION['membership_message'] = alert('danger', $scheduleNote);
        header("Location: buy_membership.php");
        exit;
    }

    $plan_id = filter_input(INPUT_POST, 'plan_id', FILTER_VALIDATE_INT);
    $method  = $_POST['payment_method'] ?? '';

    if (!$plan_id || !in_array($method, ['cash','paymongo'])) {
        $_SESSION['membership_message'] = alert('danger','Invalid selection.');
        header("Location: buy_membership.php");
        exit;
    }

    if ($isFirstTimeMember && $method !== 'cash') {
        $_SESSION['membership_message'] = alert('warning','First membership must be paid in CASH.');
        header("Location: buy_membership.php");
        exit;
    }

    $stmt = $pdo->prepare("SELECT * FROM membership_plans WHERE id = ?");
    $stmt->execute([$plan_id]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$plan) {
        $_SESSION['membership_message'] = alert('danger','Plan not found.');
        header("Location: buy_membership.php");
        exit;
    }

    $amount = finalPrice($plan, $category);

    // CASH ───────────────────────────────────────
    if ($method === 'cash') {
        $pdo->prepare("
            INSERT INTO membership_requests
            (user_id, plan_id, amount, payment_method, status, created_at)
            VALUES (?, ?, ?, 'cash', 'pending', NOW())
        ")->execute([$user_id, $plan_id, $amount]);

        $_SESSION['membership_message'] = alert('success', 'Cash payment request submitted. Please pay at the front desk.');
        header("Location: buy_membership.php");
        exit;
    }

    // PAYMONGO ────────────────────────────────────
    $payload = [
        'data' => [
            'attributes' => [
                'line_items' => [[
                    'currency'  => 'PHP',
                    'amount'    => (int)($amount * 100),
                    'name'      => $plan['display_name'],
                    'quantity'  => 1,
                ]],
                'payment_method_types' => ['qrph','card','gcash','grab_pay'],
                'success_url' => $paymongo['membership']['success_url'] . '?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url'  => $paymongo['membership']['cancel_url'],
            ]
        ]
    ];

    $ch = curl_init('https://api.paymongo.com/v1/checkout_sessions');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode($paymongo['secret_key'] . ':')
        ]
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = json_decode($response, true);

    if ($httpCode !== 200 || empty($data['data']['id'])) {
        $_SESSION['membership_message'] = alert('danger','Payment gateway error. Please try again.');
        header("Location: buy_membership.php");
        exit;
    }

    $sessionId = $data['data']['id'];

    $pdo->prepare("
        INSERT INTO membership_requests
        (user_id, plan_id, amount, payment_method, paymongo_session_id, status, created_at)
        VALUES (?, ?, ?, 'paymongo', ?, 'pending', NOW())
    ")->execute([$user_id, $plan_id, $amount, $sessionId]);

    header("Location: " . $data['data']['attributes']['checkout_url']);
    exit;
}
?>

<main class="pt-20 px-4 lg:pl-72 min-h-screen bg-gray-50">
<div class="max-w-7xl mx-auto pb-12">

    <h1 class="text-3xl font-bold mb-2">Membership Plans</h1>
    <p class="text-gray-600 mb-8">
        Online payments are processed instantly.<br>
        All plans expire at 11:59 PM Manila time.
    </p>

    <!-- Non-refundable warning -->
    <div class="bg-amber-50 border-l-4 border-amber-500 p-5 rounded-xl mb-8 text-amber-800">
        <strong>Important:</strong> Online payments (GCash, Card, GrabPay, QRPH) are <strong>non-refundable</strong>.
    </div>

    <?php if ($isFirstTimeMember): ?>
    <div class="bg-blue-50 border-l-4 border-blue-500 p-5 rounded-xl mb-8 text-blue-900">
        <strong>First-Time Members:</strong><br>
        Your initial membership must be paid in <strong>CASH</strong> at the front desk for identity verification.
    </div>
    <?php endif; ?>

    <?= $flashMessage ?>

    <?php if ($currentMembership): ?>
    <div class="bg-blue-50 border-l-4 border-blue-500 p-6 rounded-xl mb-10">
        <h3 class="font-bold text-blue-900 mb-2">
            Current Membership: <?= htmlspecialchars($currentMembership['display_name']) ?>
            <?php if ($currentMembership['status'] === 'scheduled'): ?>
                <span class="text-sm font-normal">(Scheduled)</span>
            <?php endif; ?>
        </h3>
        <div class="text-blue-800 text-sm space-y-1">
            <?php if ($currentMembership['status'] === 'scheduled' && $currentMembership['start_date']): ?>
                <div>Starts: <?= (new DateTime($currentMembership['start_date']))->format('M d, Y') ?> 12:00 AM</div>
            <?php endif; ?>
            <div>Expires: <?= friendlyDate($currentMembership['expires_at']) ?></div>

            <?php if ($currentMembership['status'] === 'active'): ?>
            <div class="mt-2">
                <strong>Days left:</strong> <?= $daysRemaining > 0 ? $daysRemaining : 'Expires today' ?><br>
                <?php if ($daysRemaining > 2): ?>
                    Renewal / upgrade available in <?= $daysRemaining - 2 ?> day(s)
                <?php elseif ($inRenewalWindow): ?>
                    <strong>Renewal / upgrade window is now open</strong>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- PENDING ONLINE PAYMENT + RECEIPT UPLOAD -->
    <?php if ($pendingIsOnline):
        $stmt = $pdo->prepare("SELECT display_name FROM membership_plans WHERE id = ?");
        $stmt->execute([$pendingRequest['plan_id']]);
        $pendingPlanName = $stmt->fetchColumn() ?: 'Membership';
    ?>
    <div class="bg-yellow-50 border-l-4 border-yellow-500 p-6 rounded-xl mb-10 shadow-sm">
        <h3 class="text-xl font-bold text-yellow-800 mb-3">Your Online Payment is Pending</h3>

        <div class="text-yellow-800 mb-5 space-y-1.5">
            <p><strong>Plan:</strong> <?= htmlspecialchars($pendingPlanName) ?></p>
            <p><strong>Amount:</strong> ₱<?= number_format($pendingRequest['amount'], 2) ?></p>
            <p><strong>Initiated:</strong> <?= (new DateTime($pendingRequest['created_at']))->format('M d, Y • g:i A') ?></p>

            <?php if ($pendingRequest['receipt_file']): ?>
            <p class="text-green-700 font-medium mt-3">
                ✓ Receipt uploaded on <?= (new DateTime($pendingRequest['receipt_uploaded_at']))->format('M d, Y g:i A') ?>
            </p>
            <?php endif; ?>
        </div>

        <?php if (!$pendingRequest['receipt_file']): ?>
        <p class="text-gray-700 mb-5">
            Payment not yet confirmed. Please upload your proof of payment.
        </p>

        <form method="POST" enctype="multipart/form-data" class="space-y-5">
            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
            <input type="hidden" name="action" value="upload_receipt">

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">
                    Proof of Payment <span class="text-red-600">*</span>
                </label>
                <input type="file" name="receipt_file" accept="image/jpeg,image/png,application/pdf"
                       class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                <p class="mt-1 text-xs text-gray-500">JPG / PNG / PDF • max 5 MB</p>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">
                    Notes / Reference Number (optional)
                </label>
                <textarea name="receipt_notes" rows="3"
                          class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"></textarea>
            </div>

            <button type="submit"
                    class="inline-flex px-6 py-3 bg-indigo-600 text-white font-medium rounded-lg shadow hover:bg-indigo-700 transition">
                Submit Receipt
            </button>
        </form>

        <?php else: ?>
        <p class="text-green-700 font-medium mt-4">
            Thank you! Your receipt is under review. Membership will be activated soon.
        </p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- PLAN CARDS -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 md:gap-8">
    <?php foreach ($plans as $plan):
        $price     = finalPrice($plan, $category);
        $isDayPass = $plan['name'] === 'day-pass';

        $disabled = $hasAnyPending || !$canPurchaseNow;
        if ($isDayPass && $hasActiveMembership) {
            $disabled = true;
        }
        if (!$isDayPass && $hasActiveMembership && !$inRenewalWindow) {
            $disabled = true;
        }

        $buttonText = $isDayPass ? 'Buy Day Pass' : 'Select Plan';

        if (!$disabled && $hasActiveMembership && !$isDayPass) {
            $isSamePlan = $plan['name'] === ($currentMembership['plan_name'] ?? '');
            $buttonText = $isSamePlan ? 'Renew' : 'Upgrade to';
            $buttonText .= ' ' . $plan['display_name'];
        }

        $bgClass = $plan['color_class'] ?: 'bg-gradient-to-br from-indigo-600 to-purple-700';
    ?>
        <div class="<?= htmlspecialchars($bgClass) ?> text-white rounded-2xl shadow-xl overflow-hidden relative"
             data-plan-name="<?= htmlspecialchars($plan['name']) ?>">

            <?php if ($disabled): ?>
            <div class="absolute inset-0 z-20 flex items-center justify-center bg-black/65 px-6 text-center">
                <div class="bg-white/95 backdrop-blur-sm p-6 rounded-xl text-sm font-semibold text-gray-900 shadow-lg">
                    <?= nl2br(htmlspecialchars($scheduleNote ?: 'Not available at this time')) ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="p-7 pb-9">
                <h3 class="text-2xl font-bold mb-5 drop-shadow-md">
                    <?= htmlspecialchars($plan['display_name']) ?>
                </h3>

                <div class="mb-3">
                    <div class="text-4xl font-extrabold drop-shadow">₱<?= number_format($price, 2) ?></div>
                    <?php if ($category === 'student' && !empty($plan['student_discount_percent'])): ?>
                    <div class="flex items-center gap-2.5 mt-2 text-sm">
                        <span class="line-through opacity-75">₱<?= number_format($plan['regular_price'], 2) ?></span>
                        <span class="bg-white/25 px-2.5 py-0.5 rounded-full text-xs backdrop-blur-sm">
                            −<?= $plan['student_discount_percent'] ?>%
                        </span>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($plan['description'])): ?>
                <p class="text-sm opacity-90 mb-7 leading-relaxed">
                    <?= nl2br(htmlspecialchars($plan['description'])) ?>
                </p>
                <?php endif; ?>

              <form method="POST" enctype="multipart/form-data" class="mt-6">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <input type="hidden" name="plan_id" value="<?= $plan['id'] ?>">

                    <div class="space-y-4 mb-8">
                        <label class="flex items-center gap-3 cursor-pointer">
                            <input type="radio" name="payment_method" value="paymongo"
                                   <?= $isFirstTimeMember ? 'disabled' : 'required' ?>
                                   class="w-5 h-5 accent-white">
                            <span class="<?= $isFirstTimeMember ? 'opacity-50' : '' ?>">
                                Online (GCash / Card / GrabPay / QRPH)
                                <?php if ($isFirstTimeMember): ?>
                                <span class="block text-xs italic text-yellow-200 mt-1">
                                    Available after first membership
                                </span>
                                <?php endif; ?>
                            </span>
                        </label>

                        <label class="flex items-center gap-3 cursor-pointer">
                            <input type="radio" name="payment_method" value="cash"
                                   <?= $isFirstTimeMember ? 'checked' : '' ?>
                                   class="w-5 h-5 accent-white">
                            <span class="font-medium">Cash at Front Desk</span>
                        </label>
                    </div>

                    <button type="submit" <?= $disabled ? 'disabled' : '' ?>
                            class="w-full py-4 rounded-xl font-bold bg-white/95 text-gray-900 shadow-lg transition-all <?= $disabled ? 'opacity-50 cursor-not-allowed' : 'hover:bg-white hover:shadow-2xl active:scale-[0.98]' ?>">
                        <?= htmlspecialchars($buttonText) ?>
                    </button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
    </div>

</div>
</main>

<!-- Confirmation Modal -->
<div id="confirmModal" class="fixed inset-0 bg-black/70 flex items-center justify-center z-50 hidden px-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden">
        <div class="p-6 border-b">
            <h3 class="text-xl font-bold text-gray-900">Confirm Membership Purchase</h3>
        </div>
        <div class="p-6 space-y-4">
            <p id="modalPlan" class="text-lg font-semibold"></p>
            <p id="modalPrice" class="text-2xl font-bold text-indigo-700"></p>
            <p id="modalMethod" class="text-gray-700"></p>
            <p id="modalNote" class="text-sm text-gray-600 italic hidden"></p>
        </div>
        <div class="flex border-t">
            <button id="modalCancel" class="flex-1 py-4 text-gray-700 hover:bg-gray-100 font-medium">Cancel</button>
            <button id="modalConfirm" class="flex-1 py-4 bg-indigo-600 text-white font-bold hover:bg-indigo-700">Confirm & Proceed</button>
        </div>
    </div>
</div>

<script>
// Confirmation Modal Logic
const modal      = document.getElementById('confirmModal');
const mPlan      = document.getElementById('modalPlan');
const mPrice     = document.getElementById('modalPrice');
const mMethod    = document.getElementById('modalMethod');
const mNote      = document.getElementById('modalNote');
const btnCancel  = document.getElementById('modalCancel');
const btnConfirm = document.getElementById('modalConfirm');
let activeForm   = null;

document.querySelectorAll('[data-plan-name] form').forEach(form => { {
    form.addEventListener('submit', e => {
        e.preventDefault();
        if (form.querySelector('button[type="submit"]').disabled) return;

        const card  = form.closest('[data-plan-name]');
        const title = card.querySelector('h3').textContent.trim();
        const price = card.querySelector('.text-4xl')?.textContent.trim() || '—';
        const methodEl = form.querySelector('input[name="payment_method"]:checked');
        const method = methodEl ? (methodEl.value === 'paymongo' ? 'Online Payment' : 'Cash at Front Desk') : '—';

        mPlan.textContent   = title;
        mPrice.textContent  = price;
        mMethod.textContent = `Payment: ${method}`;

        const note = <?= json_encode($scheduleNote ?? '') ?>;
        if (note && card.dataset.planName !== 'day-pass') {
            mNote.textContent = note;
            mNote.classList.remove('hidden');
        } else {
            mNote.classList.add('hidden');
        }

        activeForm = form;
        modal.classList.remove('hidden');
    });
});

btnCancel.onclick = () => modal.classList.add('hidden');
btnConfirm.onclick = () => {
    if (activeForm) activeForm.submit();
    modal.classList.add('hidden');
};
modal.onclick = e => { if (e.target === modal) modal.classList.add('hidden'); };
document.addEventListener('keydown', e => { if (e.key === 'Escape') modal.classList.add('hidden'); });
</script>

<?php require '../includes/footer.php'; ?>