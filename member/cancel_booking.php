<?php
session_start();
require '../config/database.php';

/* ── Manila Time ───────────────────────── */
date_default_timezone_set('Asia/Manila');

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit('Unauthorized');
}

$user_id    = $_SESSION['user_id'];
$booking_id = $_POST['booking_id'] ?? null;
$reason     = trim($_POST['reason'] ?? '');

if (!$booking_id || strlen($reason) < 5) {
    http_response_code(400);
    exit('Invalid request');
}

/* ── Request cancellation (requires approval) ───────────────────────── */
$stmt = $pdo->prepare("
    UPDATE class_bookings
    SET 
        status = 'cancel_requested',
        cancel_reason = ?,
        cancel_requested_at = ?,
        cancelled_by = 'member'
    WHERE id = ?
      AND user_id = ?
      AND status = 'confirmed'
");

$stmt->execute([
    $reason,
    date('Y-m-d H:i:s'),
    $booking_id,
    $user_id
]);

header('Location: my-classes.php?cancel_requested=1');
exit;
