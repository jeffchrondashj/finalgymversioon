<?php
// book-class-success.php

date_default_timezone_set('Asia/Manila');

require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$user_id = (int)$_SESSION['user_id'];

// Get session id from query
$session_id = $_GET['session_id'] ?? null;

// Fetch booking by PayMongo session ID
if ($session_id) {
    $stmt = $pdo->prepare("
        SELECT cb.*, gc.name AS class_name, gc.schedule_date, gc.start_time
        FROM class_bookings cb
        JOIN gym_classes gc ON gc.id = cb.class_id
        WHERE cb.paymongo_session_id = ?
          AND cb.user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$session_id, $user_id]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);
} else {
    $booking = null;
}

function friendlyDateTime(string $dt): string {
    return (new DateTime($dt))->format('M d, Y') . ' at ' . (new DateTime($dt))->format('h:i A');
}
?>

<main class="pt-20 px-4 lg:pl-72 min-h-screen bg-gray-50">
<div class="max-w-4xl mx-auto pb-12">

    <h1 class="text-3xl font-bold mb-4">Booking Success</h1>

    <?php if (!$booking): ?>
        <div class="bg-red-50 border-l-4 border-red-500 p-6 rounded-xl">
            <strong class="text-red-900">Booking not found.</strong>
            <p class="text-red-800 mt-1">
                We couldn't find your booking. Please contact support.
            </p>
        </div>
    <?php else: ?>

        <?php if ($booking['status'] === 'pending'): ?>
            <div class="bg-amber-50 border-l-4 border-amber-500 p-6 rounded-xl mb-6">
                <strong class="text-amber-900">Payment Pending</strong>
                <p class="text-amber-800 mt-1">
                    Your booking is pending. We will confirm it once payment is completed.
                </p>
            </div>
        <?php endif; ?>

        <div class="bg-white rounded-2xl shadow-xl p-8">
            <div class="flex items-start gap-4">
                <div class="text-4xl">✅</div>
                <div>
                    <h2 class="text-2xl font-bold mb-2">Class Booking Confirmed</h2>
                    <p class="text-gray-600">
                        Thank you! Your class booking is <?= htmlspecialchars($booking['status']) ?>.
                    </p>
                </div>
            </div>

            <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="p-6 border rounded-xl">
                    <div class="text-sm text-gray-500">Class</div>
                    <div class="font-bold text-lg"><?= htmlspecialchars($booking['class_name']) ?></div>
                </div>

                <div class="p-6 border rounded-xl">
                    <div class="text-sm text-gray-500">Schedule</div>
                    <div class="font-bold text-lg">
                        <?= friendlyDateTime($booking['schedule_date'] . ' ' . $booking['start_time']) ?>
                    </div>
                </div>

                <div class="p-6 border rounded-xl">
                    <div class="text-sm text-gray-500">Payment Method</div>
                    <div class="font-bold text-lg"><?= htmlspecialchars($booking['payment_method']) ?></div>
                </div>

                <div class="p-6 border rounded-xl">
                    <div class="text-sm text-gray-500">Amount</div>
                    <div class="font-bold text-lg">₱<?= number_format((float)$booking['amount'], 2) ?></div>
                </div>
            </div>

            <div class="mt-8">
                <a href="book-class.php"
                   class="inline-block px-6 py-3 rounded-xl bg-gray-900 text-white font-bold hover:bg-gray-800">
                    Back to Classes
                </a>
            </div>
        </div>

    <?php endif; ?>

</div>
</main>

<?php require '../includes/footer.php'; ?>
