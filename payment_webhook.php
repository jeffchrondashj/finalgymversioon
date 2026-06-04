<?php
// payment_webhook.php
// PayMongo webhook handler for membership auto-activation
// 2026 version — auto-activates on successful payment

ob_start();
http_response_code(200); // PayMongo expects 200 quickly

date_default_timezone_set('Asia/Manila');
require '../config/database.php';
$paymongo = require '../config/paymongo.php';

// ─── Security: verify signature ─────────────────────────────────────
$payload = file_get_contents('php://input');
$signatureHeader = $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '';

if (!$signatureHeader) {
    error_log("PayMongo webhook: missing signature");
    exit;
}

// PayMongo sends signature in format: t=unix,timestamp,v1=hexhash
$parts = explode(',', $signatureHeader);
$timestamp = null;
$signature = null;

foreach ($parts as $part) {
    if (strpos($part, 't=') === 0) {
        $timestamp = substr($part, 2);
    } elseif (strpos($part, 'v1=') === 0) {
        $signature = substr($part, 3);
    }
}

$computed = hash_hmac('sha256', $timestamp . '.' . $payload, $paymongo['webhook_secret']);

if (!hash_equals($computed, $signature ?? '')) {
    error_log("PayMongo webhook: invalid signature");
    http_response_code(401);
    exit;
}

// ─── Parse event ─────────────────────────────────────────────────────
$data = json_decode($payload, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    error_log("PayMongo webhook: invalid JSON");
    exit;
}

$event = $data['data'] ?? null;
if (!$event || $event['type'] !== 'checkout.session.completed') {
    // We only care about completed checkout for now
    exit;
}

$session = $event['attributes'] ?? [];
$metadata = $session['metadata'] ?? [];

$user_id     = (int)($metadata['user_id']     ?? 0);
$plan_id     = (int)($metadata['plan_id']     ?? 0);
$is_scheduled = ($metadata['is_scheduled']   ?? '0') === '1';
$start_date  = $metadata['start_date']        ?? null;
$paid_amount = ($session['line_items']['data'][0]['attributes']['amount'] ?? 0) / 100;

// Validate required fields
if (!$user_id || !$plan_id) {
    error_log("PayMongo webhook: missing user_id or plan_id in metadata");
    exit;
}

// ─── Fetch plan ──────────────────────────────────────────────────────
$stmt = $pdo->prepare("SELECT name, duration_days, regular_price FROM membership_plans WHERE id = ?");
$stmt->execute([$plan_id]);
$plan = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$plan) {
    error_log("PayMongo webhook: plan not found id=$plan_id");
    exit;
}

$plan_name = $plan['name'];
$duration_days = (int)$plan['duration_days'];

// ─── Determine start & expire dates ─────────────────────────────────
$now = new DateTime();
if ($is_scheduled && $start_date) {
    $start = new DateTime($start_date);
} else {
    $start = clone $now;
}

$expires = clone $start;
$expires->modify("+{$duration_days} days -1 second");

// ─── Prevent duplicate activation ───────────────────────────────────
$stmt = $pdo->prepare("
    SELECT id FROM memberships 
    WHERE user_id = ? 
      AND plan_id = ? 
      AND payment_reference = ?
    LIMIT 1
");
$payment_reference = $event['id']; // checkout session id
$stmt->execute([$user_id, $plan_id, $payment_reference]);

if ($stmt->fetch()) {
    error_log("PayMongo webhook: duplicate activation attempt - session {$event['id']}");
    exit;
}

// ─── Create membership record ───────────────────────────────────────
$pdo->beginTransaction();

try {
    $stmt = $pdo->prepare("
        INSERT INTO memberships (
            user_id, plan_id, status, start_date, expires_at,
            amount_paid, payment_method, payment_reference,
            created_at, updated_at
        ) VALUES (
            ?, ?, 'active', ?, ?, ?, 'paymongo', ?, NOW(), NOW()
        )
    ");
    $stmt->execute([
        $user_id,
        $plan_id,
        $start->format('Y-m-d H:i:s'),
        $expires->format('Y-m-d H:i:s'),
        $paid_amount,
        $payment_reference
    ]);

    // If this was a scheduled → upgrade, optionally deactivate old one
    if ($is_scheduled) {
        $pdo->prepare("
            UPDATE memberships 
            SET status = 'expired', updated_at = NOW()
            WHERE user_id = ? 
              AND status = 'active'
              AND expires_at < ?
        ")->execute([$user_id, $start->format('Y-m-d H:i:s')]);
    }

    $pdo->commit();

    // Optional: send email / notification to user
    // You can add here (or use a queue)

    error_log("PayMongo membership activated: user=$user_id plan=$plan_name session={$event['id']}");

} catch (Exception $e) {
    $pdo->rollBack();
    error_log("PayMongo webhook error: " . $e->getMessage());
}

exit;