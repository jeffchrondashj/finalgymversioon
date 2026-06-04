<?php
require '../config/database.php';
session_start();

$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) {
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

$stmt = $pdo->prepare("
    SELECT m.*, p.name AS plan_name, p.display_name
    FROM memberships m
    JOIN membership_plans p ON p.id=m.plan_id
    WHERE m.user_id=? AND m.status='active' AND m.expires_at>=NOW()
    ORDER BY m.expires_at DESC LIMIT 1
");
$stmt->execute([$user_id]);
$current = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM membership_requests
    WHERE user_id=? AND status='pending'
");
$stmt->execute([$user_id]);
$hasPending = $stmt->fetchColumn() > 0;

$canRenew = false;
$reason = '';
if ($current) {
    $expires = new DateTime($current['expires_at']);
    $today   = new DateTime('today 23:59:59');

    if (in_array($current['plan_name'], ['weekly','monthly'])) {
        $renewStart = (clone $expires)->modify('-2 days');
        $canRenew = $today >= $renewStart;
        if (!$canRenew) $reason = 'Renewal available 2 days before expiry';
    }

    if ($current['plan_name'] === 'day-pass') {
        $reason = 'Day Pass unavailable with active membership';
    }
}

if ($hasPending) $reason = 'Pending approval';

echo json_encode([
    'current' => $current,
    'hasPending' => $hasPending,
    'canRenew' => $canRenew,
    'reason' => $reason,
    'today' => date('Y-m-d H:i:s')
]);
