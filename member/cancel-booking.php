<?php
// ============================================================================
//  cancel-booking.php - Handle Class Booking Cancellation (Member)
// ============================================================================
//polish and updated 1/27
require '../includes/header.php';  // if you need session/user check
require '../config/database.php';

// ── Only allow POST requests ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: my-classes.php?msg=error');
    exit;
}

// ── Security & Authentication ───────────────────────────────────────────────
session_start();
$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) {
    header('Location: ../login.php');
    exit;
}

// ── Validate input ──────────────────────────────────────────────────────────
$booking_id = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
if (!$booking_id) {
    header('Location: my-classes.php?msg=error');
    exit;
}

// ── Fetch booking details & verify ownership ────────────────────────────────
$stmt = $pdo->prepare("
    SELECT 
        cb.id,
        cb.user_id,
        cb.status,
        cb.payment_method,
        cb.amount,
        gc.name,
        gc.schedule_date,
        gc.start_time
    FROM class_bookings cb
    JOIN gym_classes gc ON cb.class_id = gc.id
    WHERE cb.id = ?
");
$stmt->execute([$booking_id]);
$booking = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$booking || $booking['user_id'] != $user_id) {
    header('Location: my-classes.php?msg=error');
    exit;
}

// ── Business rules: can we still cancel? ────────────────────────────────────
$now = new DateTime();
$classStart = DateTime::createFromFormat('Y-m-d H:i:s', $booking['schedule_date'] . ' ' . $booking['start_time']);

// Example policy: cannot cancel within 4 hours of class start
// You can adjust this cutoff time (e.g. 24 hours, 2 hours, etc.)
$cutoffHours = 4;
$cutoff = (clone $classStart)->modify("-$cutoffHours hours");

if ($now > $cutoff) {
    header('Location: my-classes.php?msg=error&reason=too_late');
    // You can customize the message on my-classes.php to show "Cancellation window closed"
    exit;
}

if (!in_array($booking['status'], ['pending', 'confirmed'])) {
    header('Location: my-classes.php?msg=error');
    exit;
}

// ── Perform cancellation ────────────────────────────────────────────────────
try {
    $pdo->beginTransaction();

    // Update booking status
    $stmt = $pdo->prepare("
        UPDATE class_bookings 
        SET status = 'cancelled', 
            cancelled_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute([$booking_id]);

    // Member notification
    $notif_msg = "Your booking for <strong>{$booking['name']}</strong> on " .
                 date('M j, Y • g:i A', strtotime($booking['schedule_date'] . ' ' . $booking['start_time'])) .
                 " has been cancelled.";

    $stmt = $pdo->prepare("
        INSERT INTO notifications (user_id, title, message, type, is_read)
        VALUES (?, 'Booking Cancelled', ?, 'info', 0)
    ");
    $stmt->execute([$user_id, $notif_msg]);

    // Optional: notify staff if this was a paid booking
    if ($booking['amount'] > 0) {
        $staff_msg = "Member cancelled paid booking: {$booking['name']} " .
                     "({$booking['payment_method']}, ₱" . number_format($booking['amount'], 2) . ") " .
                     "on " . date('M j, Y', strtotime($booking['schedule_date']));

        $stmt = $pdo->prepare("
            INSERT INTO notifications (user_id, title, message, type)
            SELECT id, 'Cancelled Paid Booking', ?, 'warning'
            FROM users 
            WHERE role IN ('admin', 'staff')
        ");
        $stmt->execute([$staff_msg]);
    }

    $pdo->commit();

    // Success redirect
    header('Location: my-classes.php?msg=cancelled');

} catch (Exception $e) {
    $pdo->rollBack();
    error_log("Booking cancellation failed: " . $e->getMessage());
    header('Location: my-class.php?msg=error');
}

exit;