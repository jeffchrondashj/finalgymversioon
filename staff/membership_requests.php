<?php
ob_start();
// ============================================================================
// admin/membership_requests.php
// Review & process pending membership requests
// Aligned with buy_membership.php logic + Asia/Manila timezone
// ============================================================================
//polish and updated 1/27
// Force Asia/Manila timezone for the entire script
date_default_timezone_set('Asia/Manila');

require_once '../includes/header.php';
include 'sidebar.php';
require_once '../config/database.php';
require_once '../vendor/autoload.php'; // PHPMailer

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Restrict to admin/staff only
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

$admin_id      = $_SESSION['user_id'];
$flash_message = '';

// Load mailer configuration
$mailerConfig = require '../config/mailer.php';

// ────────────────────────────────────────────────
// POST: Approve / Reject
// ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['request_id'])) {
    $request_id = (int)$_POST['request_id'];
    $action     = $_POST['action']; // 'approve' or 'reject'

    // Fetch full request details
    $stmt = $pdo->prepare("
        SELECT mr.*, 
               u.id AS user_id, u.first_name, u.last_name, u.email, 
               u.membership_category, u.member_id,
               mp.id AS plan_id, mp.name AS plan_name, mp.display_name, 
               mp.duration_days, mp.regular_price, mp.student_discount_percent
        FROM membership_requests mr
        JOIN users u ON mr.user_id = u.id
        JOIN membership_plans mp ON mr.plan_id = mp.id
        WHERE mr.id = ? AND mr.status = 'pending'
    ");
    $stmt->execute([$request_id]);
    $req = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$req) {
        $flash_message = alert("Request not found or already processed.", 'error');
    } else {
        $user_id      = $req['user_id'];
        $full_name    = trim("{$req['first_name']} {$req['last_name']}");
        $email        = $req['email'];
        $plan_display = $req['display_name'];
        $plan_name    = $req['plan_name'];

        // Calculate final amount (matches buy_membership.php)
        $amount = (float)$req['regular_price'];
        $is_student = strtolower(trim($req['membership_category'] ?? '')) === 'student';
        if ($is_student && !empty($req['student_discount_percent'])) {
            $amount *= (1 - $req['student_discount_percent'] / 100);
            $amount = round($amount, 2);
        }

        if ($action === 'approve') {
            $pdo->beginTransaction();
            try {
                // Assign member ID if missing
                if (empty($req['member_id'])) {
                    $prefix = 'MEM-' . date('Y') . '-';
                    $stmt_max = $pdo->prepare("
                        SELECT MAX(CAST(SUBSTRING(member_id, 10) AS UNSIGNED))
                        FROM users WHERE member_id LIKE ?
                    ");
                    $stmt_max->execute([$prefix . '%']);
                    $next = (int)$stmt_max->fetchColumn() + 1;
                    $member_id = $prefix . str_pad($next, 6, '0', STR_PAD_LEFT);

                    $pdo->prepare("UPDATE users SET member_id = ? WHERE id = ?")
                        ->execute([$member_id, $user_id]);
                } else {
                    $member_id = $req['member_id'];
                }

                // ─── Determine start & expiry dates (Asia/Manila) ────────────────
                $now = new DateTime('now', new DateTimeZone('Asia/Manila'));
                $start_dt = $req['start_date'] ? new DateTime($req['start_date'], new DateTimeZone('Asia/Manila')) : clone $now;
                $start_dt->setTime(0, 0, 0);

                $expires_dt = clone $start_dt;
                $expires_dt->modify("+{$req['duration_days']} days -1 second");
                $expires_dt->setTime(23, 59, 59);
                $expires = $expires_dt->format('Y-m-d H:i:s');

                // Check for active membership
                $stmt_curr = $pdo->prepare("
                    SELECT id, start_date, expires_at 
                    FROM memberships 
                    WHERE user_id = ? 
                      AND status = 'active' 
                      AND expires_at >= NOW()
                    ORDER BY expires_at DESC 
                    LIMIT 1
                ");
                $stmt_curr->execute([$user_id]);
                $current = $stmt_curr->fetch(PDO::FETCH_ASSOC);

                $is_scheduled = $req['start_date'] && $req['start_date'] > $now->format('Y-m-d H:i:s');

                if ($current && $plan_name !== 'day-pass') {
                    // Extend / upgrade existing
                    $current_exp = new DateTime($current['expires_at'], new DateTimeZone('Asia/Manila'));
                    $new_exp = clone $current_exp;
                    $new_exp->modify("+{$req['duration_days']} days -1 second")->setTime(23, 59, 59);

                    $pdo->prepare("
                        UPDATE memberships 
                        SET plan_id = ?, 
                            expires_at = ?, 
                            amount_paid = amount_paid + ?
                        WHERE id = ?
                    ")->execute([
                        $req['plan_id'],
                        $new_exp->format('Y-m-d H:i:s'),
                        $amount,
                        $current['id']
                    ]);

                    $effective_start   = $current['start_date'];
                    $effective_expires = $new_exp->format('Y-m-d');
                } else {
                    // New membership record
                    $pdo->prepare("
                        INSERT INTO memberships 
                        (user_id, plan_id, start_date, expires_at, 
                         payment_method, amount_paid, status)
                        VALUES (?, ?, ?, ?, ?, ?, 'active')
                    ")->execute([
                        $user_id,
                        $req['plan_id'],
                        $start_dt->format('Y-m-d H:i:s'),
                        $expires,
                        $req['payment_method'],
                        $amount
                    ]);

                    $effective_start   = $start_dt->format('Y-m-d');
                    $effective_expires = $expires_dt->format('Y-m-d');
                }

                // Mark request as approved
                $pdo->prepare("
                    UPDATE membership_requests 
                    SET status = 'approved', 
                        approved_at = NOW(), 
                        approved_by = ?
                    WHERE id = ?
                ")->execute([$admin_id, $request_id]);

                $pdo->commit();

                // ─── Send approval email ─────────────────────────────────────
                sendMembershipEmail(
                    $mailerConfig,
                    $email,
                    $full_name,
                    $plan_display,
                    $member_id,
                    $effective_expires,
                    $plan_name,
                    $effective_start,
                    true,
                    $is_scheduled
                );

                // ─── Create user notification ────────────────────────────────
                $expiry_text = ($plan_name === 'day-pass')
                    ? $now->format('F j, Y') . ' at 11:59 PM'
                    : date('F j, Y', strtotime($effective_expires));

               // Option A — recommended — wrap the whole ternary
$msg = $is_scheduled
    ? "Your <strong>{$plan_display}</strong> membership has been approved and is scheduled to begin on <strong>" . date('F j, Y', strtotime($req['start_date'])) . "</strong>.<br>Expires {$expiry_text}.<br><br><strong>Member ID:</strong> {$member_id}"
    : "Your <strong>{$plan_display}</strong> membership is now active until <strong>{$expiry_text}</strong>!<br><br><strong>Member ID:</strong> {$member_id}";

                $pdo->prepare("
                    INSERT INTO notifications 
                    (user_id, title, message, type, created_at)
                    VALUES (?, 'Membership Approved 🎉', ?, 'success', NOW())
                ")->execute([$user_id, $msg . "<br>Please present your Member ID at the front desk."]);

                $flash_message = alert("Membership approved for <strong>" . htmlspecialchars($full_name) . "</strong> (ID: {$member_id})", 'success');

            } catch (Exception $e) {
                $pdo->rollBack();
                error_log("Membership approval failed: " . $e->getMessage());
                $flash_message = alert("Error approving request: " . htmlspecialchars($e->getMessage()), 'error');
            }
        } 
        elseif ($action === 'reject') {
            $pdo->prepare("
                UPDATE membership_requests 
                SET status = 'rejected', 
                    approved_at = NOW(), 
                    approved_by = ?
                WHERE id = ?
            ")->execute([$admin_id, $request_id]);

            // User notification
            $pdo->prepare("
                INSERT INTO notifications 
                (user_id, title, message, type, created_at)
                VALUES (?, 'Membership Request Rejected', ?, 'error', NOW())
            ")->execute([
                $user_id,
                "Your request for <strong>{$plan_display}</strong> was not approved. Please contact the gym for more information."
            ]);

            // Rejection email
            sendMembershipEmail($mailerConfig, $email, $full_name, $plan_display, null, null, null, null, false);

            $flash_message = alert("Request rejected for <strong>" . htmlspecialchars($full_name) . "</strong>.", 'warning');
        }

        // Redirect with flag to trigger auto-refresh
        header("Location: membership_requests.php?just_processed=1");
        exit;
    }
}

// ────────────────────────────────────────────────
// Email helper function
// ────────────────────────────────────────────────
function sendMembershipEmail($config, $to_email, $to_name, $plan, $member_id, $expires, $plan_type, $start_date, $is_approve, $scheduled = false) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $config['host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $config['username'];
        $mail->Password   = $config['password'];
        $mail->SMTPSecure = $config['smtp_secure'];
        $mail->Port       = $config['port'];

        $mail->setFrom($config['from_email'], $config['from_name']);
        $mail->addAddress($to_email, $to_name);
        $mail->addReplyTo($config['reply_to'], $config['from_name']);
        $mail->isHTML(true);

        $manila = new DateTimeZone('Asia/Manila');

        if ($is_approve) {
            if ($scheduled) {
                $start_dt  = new DateTime($start_date, $manila);
                $expires_dt = new DateTime($expires, $manila);
                $start_text  = $start_dt->format('F j, Y');
                $expiry_text = $expires_dt->format('F j, Y');
                $mail->Subject = 'Your Membership is Approved & Scheduled!';
                $mail->Body    = "
                    <h2>Welcome to Super Red Metallic Gym!</h2>
                    <p>Hi <strong>{$to_name}</strong>,</p>
                    <p>Your <strong>{$plan}</strong> membership has been <strong>approved</strong> and scheduled.</p>
                    <p><strong>Starts on:</strong> {$start_text} at 12:00 AM Manila time</p>
                    <p><strong>Valid until:</strong> {$expiry_text} at 11:59 PM Manila time</p>
                    <p><strong>Member ID:</strong> <code>{$member_id}</code></p>
                    <p>Your membership will activate automatically on the start date.</p>
                    <p>Please present your Member ID at the front desk when it begins.</p>
                    <br><p>Thank you!<br>Super Red Metallic Gym Team</p>
                ";
            } else {
                $expires_dt = new DateTime($expires, $manila);
                $expiry_text = ($plan_type === 'day-pass')
                    ? 'today at 11:59 PM Manila time'
                    : $expires_dt->format('F j, Y') . ' at 11:59 PM Manila time';
                $mail->Subject = 'Your Membership is Now Active!';
                $mail->Body    = "
                    <h2>Welcome to Super Red Metallic Gym!</h2>
                    <p>Hi <strong>{$to_name}</strong>,</p>
                    <p>Your <strong>{$plan}</strong> membership is now <strong>active</strong>!</p>
                    <p><strong>Valid until:</strong> {$expiry_text}</p>
                    <p><strong>Member ID:</strong> <code>{$member_id}</code></p>
                    <p>Please present this ID at the front desk for entry.</p>
                    <br><p>Thank you!<br>Super Red Metallic Gym Team</p>
                ";
            }
        } else {
            $mail->Subject = 'Membership Request Update';
            $mail->Body    = "
                <h2>Membership Request Update</h2>
                <p>Hi <strong>{$to_name}</strong>,</p>
                <p>Your request for the <strong>{$plan}</strong> membership was <strong>not approved</strong> at this time.</p>
                <p>Please contact the gym if you have questions or would like to re-apply.</p>
                <br><p>Super Red Metallic Gym Team</p>
            ";
        }

        $mail->send();
    } catch (Exception $e) {
        error_log("Email send failed: " . $mail->ErrorInfo);
    }
}

// Alert helper
function alert($msg, $type = 'info') {
    $classes = [
        'success' => 'bg-green-100 border-green-400 text-green-800',
        'error'   => 'bg-red-100 border-red-400 text-red-800',
        'warning' => 'bg-amber-100 border-amber-400 text-amber-800',
        'info'    => 'bg-blue-100 border-blue-400 text-blue-800',
    ];
    $cls = $classes[$type] ?? 'bg-gray-100 text-gray-800';
    return "<div class='{$cls} p-5 rounded-xl mb-6 border-l-4'>{$msg}</div>";
}

// ────────────────────────────────────────────────
// Load pending requests
// ────────────────────────────────────────────────
$stmt = $pdo->query("
    SELECT mr.*, u.first_name, u.last_name, u.membership_category, u.member_id,
           mp.display_name, mp.regular_price, mp.student_discount_percent,
           mp.duration_days, mp.name AS plan_name
    FROM membership_requests mr
    JOIN users u ON mr.user_id = u.id
    JOIN membership_plans mp ON mr.plan_id = mp.id
    WHERE mr.status = 'pending'
    ORDER BY mr.requested_at DESC
");
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="pt-20 px-4 lg:pl-72 min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto pb-12">

        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-8 gap-4">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">Membership Requests</h1>
                <p class="text-gray-600 mt-1">Review and process pending applications (Manila time)</p>
            </div>
            <div class="bg-white px-6 py-3 rounded-xl shadow-sm text-2xl font-bold text-indigo-600">
                <?= count($requests) ?> Pending
            </div>
        </div>

        <?= $flash_message ?>

        <?php if (empty($requests)): ?>
            <div class="bg-white rounded-2xl shadow-xl p-12 text-center">
                <p class="text-gray-600 text-xl">No pending requests at the moment.</p>
                <p class="text-gray-400 mt-3">All caught up! 🎉</p>
            </div>
        <?php else: ?>
            <div class="bg-white rounded-2xl shadow-xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Member</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Member ID</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Plan</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Amount</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Payment</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Requested</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Start Date</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Expires</th>
                                <th class="px-6 py-4 text-center text-xs font-semibold text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($requests as $req):
                                $is_student = strtolower(trim($req['membership_category'] ?? '')) === 'student';
                                $amount     = (float)$req['regular_price'];
                                if ($is_student && $req['student_discount_percent'] > 0) {
                                    $amount *= (1 - $req['student_discount_percent'] / 100);
                                    $amount = round($amount, 2);
                                }

                                $now_manila = new DateTime('now', new DateTimeZone('Asia/Manila'));

                                $start_display = 'Today';
                                $expires_display = ($req['plan_name'] === 'day-pass')
                                    ? $now_manila->format('M j, Y') . ' 11:59 PM'
                                    : (new DateTime('now', new DateTimeZone('Asia/Manila')))->modify("+{$req['duration_days']} days")->format('M j, Y');

                                $start_note = '';

                                if (!empty($req['start_date']) && $req['start_date'] > $now_manila->format('Y-m-d H:i:s')) {
                                    $start_dt = new DateTime($req['start_date'], new DateTimeZone('Asia/Manila'));
                                    $start_display = $start_dt->format('M j, Y');
                                    $expires_dt = clone $start_dt;
                                    $expires_dt->modify("+{$req['duration_days']} days -1 second");
                                    $expires_display = $expires_dt->format('M j, Y');
                                    $start_note = '<div class="text-xs text-blue-600 mt-1">Scheduled</div>';
                                }

                                $full_name = htmlspecialchars("{$req['first_name']} {$req['last_name']}");
                            ?>
                            <tr class="hover:bg-gray-50 transition-colors">
                                <td class="px-6 py-5 whitespace-nowrap">
                                    <div class="font-medium text-gray-900 cursor-pointer hover:text-indigo-700"
                                         onclick="openMemberProfile(<?= (int)$req['user_id'] ?>)">
                                        <?= $full_name ?>
                                        <?php if ($is_student): ?>
                                            <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800">Student</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="px-6 py-5 whitespace-nowrap text-sm font-mono">
                                    <?= $req['member_id'] ? htmlspecialchars($req['member_id']) : '<span class="text-gray-400 italic">To be assigned</span>' ?>
                                </td>
                                <td class="px-6 py-5 font-medium"><?= htmlspecialchars($req['display_name']) ?></td>
                                <td class="px-6 py-5">
                                    <div class="font-bold">₱<?= number_format($amount, 2) ?></div>
                                    <?php if ($is_student && $req['student_discount_percent'] > 0): ?>
                                        <div class="text-xs text-green-600 mt-1">Saved ₱<?= number_format($req['regular_price'] - $amount, 2) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-5">
                                    <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full uppercase
                                        <?= $req['payment_method'] === 'cash' ? 'bg-amber-100 text-amber-800' : 'bg-blue-100 text-blue-800' ?>">
                                        <?= ucfirst($req['payment_method']) ?>
                                    </span>
                                </td>
                                <td class="px-6 py-5 text-sm text-gray-500">
                                    <?= (new DateTime($req['requested_at'], new DateTimeZone('Asia/Manila')))->format('M j, Y g:i A') ?>
                                </td>
                                <td class="px-6 py-5 text-sm font-medium">
                                    <?= htmlspecialchars($start_display) ?><?= $start_note ?>
                                </td>
                                <td class="px-6 py-5 text-sm font-medium">
                                    <?= htmlspecialchars($expires_display) ?>
                                </td>
                                <td class="px-6 py-5 text-center whitespace-nowrap">
                                    <button onclick="showConfirmModal('approve', <?= $req['id'] ?>, '<?= addslashes($full_name) ?>')"
                                            class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg font-medium shadow-sm transition mr-2">
                                        Approve
                                    </button>
                                    <button onclick="showConfirmModal('reject', <?= $req['id'] ?>, '<?= addslashes($full_name) ?>')"
                                            class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg font-medium shadow-sm transition">
                                        Reject
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

    </div>
</main>

<!-- Confirm Modal -->
<div id="confirmModal" class="fixed inset-0 bg-black/60 flex items-center justify-center z-50 hidden">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full mx-4 p-6">
        <h3 id="modalTitle" class="text-xl font-bold mb-4"></h3>
        <p id="modalMessage" class="text-gray-600 mb-6"></p>
        <form id="confirmForm" method="POST">
            <input type="hidden" name="request_id" id="modalRequestId">
            <input type="hidden" name="action" id="modalAction">
            <div class="flex justify-end gap-4">
                <button type="button" onclick="document.getElementById('confirmModal').classList.add('hidden')"
                        class="px-5 py-2.5 bg-gray-200 hover:bg-gray-300 rounded-lg transition">
                    Cancel
                </button>
                <button type="submit" id="modalConfirmBtn" class="px-6 py-2.5 text-white rounded-lg font-medium transition">
                    Confirm
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Member Profile Modal stub -->
<div id="memberProfileModal" class="fixed inset-0 bg-black/60 flex items-center justify-center z-50 hidden">
    <div class="bg-white rounded-2xl shadow-2xl max-w-5xl w-full mx-4 max-h-[92vh] overflow-y-auto">
        <div id="memberProfileContent" class="p-0">
            <div class="p-12 text-center text-gray-600">
                <svg class="animate-spin h-10 w-10 mx-auto text-indigo-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <p class="mt-4 font-medium">Loading member profile...</p>
            </div>
        </div>
    </div>
</div>

<!-- Loading overlay for processing -->
<div id="loadingOverlay" class="fixed inset-0 bg-black/40 flex items-center justify-center z-50 hidden">
    <div class="bg-white px-8 py-6 rounded-2xl shadow-2xl text-center">
        <svg class="animate-spin h-10 w-10 mx-auto text-indigo-600 mb-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <p class="text-lg font-medium text-gray-800">Processing... Please wait</p>
        <p class="text-sm text-gray-500 mt-1">Sending email & updating records</p>
    </div>
</div>

<script>
// Confirm modal logic
function showConfirmModal(action, id, name) {
    const modal   = document.getElementById('confirmModal');
    const title   = document.getElementById('modalTitle');
    const msg     = document.getElementById('modalMessage');
    const btn     = document.getElementById('modalConfirmBtn');
    const formAct = document.getElementById('modalAction');
    const formId  = document.getElementById('modalRequestId');

    formAct.value = action;
    formId.value  = id;

    if (action === 'approve') {
        title.textContent = 'Approve Membership Request';
        msg.innerHTML     = `Approve request for <strong>${name}</strong>?<br><br>User will receive email & in-app notification.`;
        btn.textContent   = 'Approve';
        btn.className     = 'bg-green-600 hover:bg-green-700 text-white';
    } else {
        title.textContent = 'Reject Membership Request';
        msg.innerHTML     = `Reject request for <strong>${name}</strong>?<br><br>User will be notified via email and in-app.`;
        btn.textContent   = 'Reject';
        btn.className     = 'bg-red-600 hover:bg-red-700 text-white';
    }

    modal.classList.remove('hidden');
}

// Show loading overlay on form submit
document.getElementById('confirmForm').addEventListener('submit', function() {
    document.getElementById('loadingOverlay').classList.remove('hidden');
});

// Auto-reload after successful action (triggered by ?just_processed=1)
<?php if (isset($_GET['just_processed']) && $_GET['just_processed'] === '1'): ?>
    setTimeout(() => {
        window.location.href = 'membership_requests.php';
    }, 2200); // 2.2 seconds – enough time to read success message + email send
<?php endif; ?>

// Member profile modal logic
async function openMemberProfile(userId) {
    const modal   = document.getElementById('memberProfileModal');
    const content = document.getElementById('memberProfileContent');

    modal.classList.remove('hidden');

    try {
        const res = await fetch(`view_member_profile_modal.php?id=${userId}`);
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        content.innerHTML = await res.text();
    } catch (err) {
        content.innerHTML = `
            <div class="p-10 text-center text-red-600">
                <p class="text-xl font-semibold">Failed to load profile</p>
                <p class="mt-2">${err.message}</p>
                <button onclick="closeMemberModal()" class="mt-6 px-6 py-2.5 bg-gray-800 text-white rounded-lg hover:bg-gray-900">
                    Close
                </button>
            </div>`;
    }
}

function closeMemberModal() {
    const modal = document.getElementById('memberProfileModal');
    if (modal) {
        modal.classList.add('hidden');
        setTimeout(() => {
            document.getElementById('memberProfileContent').innerHTML = '';
        }, 300);
    }
}

document.addEventListener('click', e => {
    if (e.target.id === 'confirmModal') document.getElementById('confirmModal').classList.add('hidden');
    if (e.target.id === 'memberProfileModal') document.getElementById('memberProfileModal').classList.add('hidden');
});

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.getElementById('confirmModal').classList.add('hidden');
        document.getElementById('memberProfileModal').classList.add('hidden');
    }
});
</script>

<?php
ob_end_flush();
require_once '../includes/footer.php';
?>