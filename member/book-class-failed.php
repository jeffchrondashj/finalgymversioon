<?php
// member/book-class-failed.php
// Handles cancelled or failed class booking payment + sends notification email

require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';
require '../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) {
    header('Location: ../login.php');
    exit;
}

// Fetch user for email
$stmt = $pdo->prepare("SELECT email, first_name, last_name FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

// Optional: send "booking attempt failed/cancelled" email
$mailer_config = require '../config/mailer.php';

$mail = new PHPMailer(true);
$email_sent = false;

try {
    $mail->isSMTP();
    $mail->Host       = $mailer_config['host'];
    $mail->SMTPAuth   = true;
    $mail->Username   = $mailer_config['username'];
    $mail->Password   = $mailer_config['password'];
    $mail->SMTPSecure = $mailer_config['smtp_secure'];
    $mail->Port       = $mailer_config['port'];

    $mail->setFrom($mailer_config['from_email'], $mailer_config['from_name']);
    $mail->addAddress($user['email'] ?? '');
    $mail->addReplyTo($mailer_config['reply_to']);

    $mail->isHTML(true);
    $mail->Subject = 'Gym Class Booking - Payment Not Completed';

    $body = "
    <div style='font-family: Arial, sans-serif; max-width: 600px;'>
        <h2 style='color: #dc2626;'>Booking Payment Not Completed</h2>
        <p>Hi " . htmlspecialchars($user['first_name'] ?? 'Member') . ",</p>
        <p>Your attempt to book a class was cancelled or did not complete successfully.</p>
        <p>No payment was taken and no spot was reserved.</p>
        <p>You can try again from the <a href='https://yourdomain.com/member/book-class.php' style='color:#6d28d9;'>class booking page</a>.</p>
        <p style='margin-top:24px;'>If something went wrong, feel free to reply or ask at the front desk.</p>
        <p style='color:#666; font-size:13px; margin-top:32px;'>
            Super Red Metallic Gym Team
        </p>
    </div>";

    $mail->Body    = $body;
    $mail->AltBody = strip_tags($body);

    $email_sent = $mail->send();
} catch (Exception $e) {
    error_log("Class failed email error: " . $mail->ErrorInfo);
}
?>

<main class="pt-20 px-4 sm:px-6 lg:ml-72 w-full">
    <div class="max-w-5xl mx-auto">
        <h1 class="text-3xl font-bold text-gray-900 mb-8">Booking Not Completed</h1>

        <div class="bg-white rounded-2xl shadow-lg p-8 lg:p-10 text-center">
            <div class="text-6xl mb-6">😕</div>
            <h2 class="text-2xl font-bold text-red-700 mb-4">Payment Cancelled / Failed</h2>
            <p class="text-lg text-gray-700 mb-8">
                No payment was processed.<br>
                Your class spot is not reserved.
            </p>

            <?php if ($email_sent): ?>
                <p class="text-green-700 mb-6">
                    We sent a notification to your email.
                </p>
            <?php else: ?>
                <p class="text-amber-700 mb-6">
                    We tried to send a notification email, but it could not be delivered.
                </p>
            <?php endif; ?>

            <div class="flex flex-col sm:flex-row gap-4 justify-center">
                <a href="book-class.php" 
                   class="bg-indigo-600 text-white font-semibold px-8 py-4 rounded-xl hover:bg-indigo-700 transition">
                    Try Again
                </a>
                <a href="dashboard.php" 
                   class="bg-gray-200 text-gray-800 font-semibold px-8 py-4 rounded-xl hover:bg-gray-300 transition">
                    Back to Dashboard
                </a>
            </div>

            <p class="mt-10 text-gray-600">
                Issues? Visit the front desk or reply to the email we tried to send.
            </p>
        </div>
    </div>
</main>

<?php require '../includes/footer.php'; ?>