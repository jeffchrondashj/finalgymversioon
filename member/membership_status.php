<?php
// membership_status.php
// Returns current membership status + rules for buy_membership.php
// Used for dynamic UI updates (AJAX / fetch)

header('Content-Type: application/json; charset=utf-8');

require_once '../config/database.php';
session_start();

if (empty($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];

// ─── Current / scheduled membership ──────────────────────────────
$stmt = $pdo->prepare("
    SELECT m.*, p.name AS plan_name, p.display_name,
           DATEDIFF(m.expires_at, NOW()) AS days_remaining_approx
    FROM memberships m
    JOIN membership_plans p ON p.id = m.plan_id
    WHERE m.user_id = ?
      AND m.status IN ('active', 'scheduled')
      AND m.expires_at >= NOW()
    ORDER BY FIELD(m.status, 'active', 'scheduled') DESC, m.expires_at DESC
    LIMIT 1
");
$stmt->execute([$user_id]);
$current = $stmt->fetch(PDO::FETCH_ASSOC);

// ─── Has any pending request? ────────────────────────────────────
$stmt = $pdo->prepare("SELECT 1 FROM membership_requests WHERE user_id = ? AND status = 'pending' LIMIT 1");
$stmt->execute([$user_id]);
$hasPending = (bool) $stmt->fetchColumn();

// ─── Day Pass already used today? ────────────────────────────────
$dayPassToday = false;
if ($current && $current['plan_name'] === 'day-pass') {
    $dayPassToday = (new DateTime($current['created_at']))->format('Y-m-d') === date('Y-m-d');
}

// ─── Renewal / upgrade window ────────────────────────────────────
$inRenewalWindow = false;
$daysLeft        = 999;

if ($current && $current['status'] === 'active') {
    $expires  = new DateTime($current['expires_at']);
    $today    = new DateTime();
    $daysLeft = (int) $today->diff($expires)->format('%r%a');
    $inRenewalWindow = ($daysLeft <= 2 && $daysLeft >= 0);
}

// ─── Can buy anything right now? ─────────────────────────────────
$canPurchaseAnything = !$hasPending && (!$current || $inRenewalWindow);

// ─── Can buy Day Pass? ───────────────────────────────────────────
$canBuyDayPass = !$hasPending && !$current && !$dayPassToday;

// ─── Response structure ──────────────────────────────────────────
$response = [
    'success'            => true,
    'hasPending'         => $hasPending,
    'current'            => $current ? [
        'plan_name'      => $current['plan_name'],
        'display_name'   => $current['display_name'],
        'status'         => $current['status'],
        'starts_at'      => $current['start_date'] ? date('M d, Y', strtotime($current['start_date'])) : null,
        'expires_at'     => date('M d, Y', strtotime($current['expires_at'])),
        'expires_friendly' => friendlyDate($current['expires_at']),
        'days_left'      => $daysLeft,
    ] : null,
    'daysLeft'           => $daysLeft,
    'inRenewalWindow'    => $inRenewalWindow,
    'canPurchaseAnything'=> $canPurchaseAnything,
    'canBuyDayPass'      => $canBuyDayPass,
    'dayPassToday'       => $dayPassToday,
    'hasMembership'      => (bool)$current,
    'scheduleNote'       => $current && !$inRenewalWindow
        ? ($daysLeft > 2 ? "Renew/upgrade available in " . ($daysLeft - 2) . " day(s)" : "Cannot purchase at this time")
        : ($current && $current['status'] === 'scheduled' ? "Scheduled membership active" : ""),
];

echo json_encode($response);

// Helper (same as in buy_membership.php)
function friendlyDate($datetime): string {
    return (new DateTime($datetime))->format('M d, Y') . ' at 11:59 PM';
}