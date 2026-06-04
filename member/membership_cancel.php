<?php
require '../config/database.php';

$session_id = $_GET['session_id'] ?? null;

if ($session_id) {
    $pdo->prepare("
        UPDATE membership_requests
        SET status = 'cancelled'
        WHERE paymongo_session_id = ?
        AND status = 'awaiting_payment'
    ")->execute([$session_id]);
}

header("Location: buy_membership.php?payment=cancelled");
exit;
