<?php
// ../ajax/mark_notification.php
require '../config/database.php';
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$response = ['success' => false];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['mark'])) {
        $notif_id = (int)$_POST['mark'];
        $user_id = $_SESSION['user_id'];

        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
        $stmt->execute([$notif_id, $user_id]);

        $response['success'] = true;
    }

    // Always return updated unread count
    $stmt = $pdo->prepare("SELECT COUNT(*) AS unread_count FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$_SESSION['user_id']]);
    $response['unread_count'] = (int)$stmt->fetch()['unread_count'];
}

echo json_encode($response);
exit;