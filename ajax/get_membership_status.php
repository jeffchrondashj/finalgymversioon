<?php
/**
 * AJAX endpoint to get the current user's membership status
 */
require_once '../config/database.php';
session_start();

header('Content-Type: application/json');

$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) {
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

// Get active or scheduled membership
$stmt = $pdo->prepare("
    SELECT m.status, p.display_name, m.expires_at
    FROM memberships m
    JOIN membership_plans p ON p.id = m.plan_id
    WHERE m.user_id = ?
      AND m.status IN ('active','scheduled')
      AND m.expires_at >= NOW()
    ORDER BY FIELD(m.status, 'active', 'scheduled') DESC, m.expires_at DESC
    LIMIT 1
");
$stmt->execute([$user_id]);
$membership = $stmt->fetch(PDO::FETCH_ASSOC);

if ($membership) {
    echo json_encode([
        'status'      => $membership['status'],
        'plan'        => $membership['display_name'],
        'expires_at'  => $membership['expires_at']
    ]);
} else {
    echo json_encode(['status' => 'none']);
}
exit;