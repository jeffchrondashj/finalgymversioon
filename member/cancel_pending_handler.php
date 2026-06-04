<?php
// cancel_pending_handler.php
session_start();
require '../config/database.php';

if (!isset($_SESSION['user_id'])) {
    exit;
}

$user_id = (int)$_SESSION['user_id'];

// Update requests to 'cancelled' only if they were 'pending' 
// and created within the last 30 minutes (safety window)
$stmt = $pdo->prepare("
    UPDATE membership_requests 
    SET status = 'cancelled', updated_at = NOW() 
    WHERE user_id = ? 
    AND status = 'pending' 
    AND created_at > DATE_SUB(NOW(), INTERVAL 30 MINUTE)
");
$stmt->execute([$user_id]);

echo json_encode(['status' => 'success']);