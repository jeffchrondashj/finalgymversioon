<?php
ob_start();
session_start();
require '../config/database.php';
$paymongo = require '../config/paymongo.php';

$session_id = $_GET['session_id'] ?? '';

if (empty($session_id)) {
    header('Location: buy_membership.php?payment=failed');
    exit;
}

// 1. Fetch data from PayMongo
$ch = curl_init('https://api.paymongo.com/v1/checkout_sessions/' . $session_id);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'accept: application/json',
        'authorization: Basic ' . base64_encode($paymongo['secret_key'] . ':'),
    ],
]);

$response = curl_exec($ch);
$data = json_decode($response, true);
curl_close($ch);

// 2. Extract Data
$payments = $data['data']['attributes']['payments'] ?? [];
$payment_id = !empty($payments) ? $payments[0]['id'] : null;
$status = $data['data']['attributes']['payment_intent']['attributes']['status'] ?? '';

// 3. Logic Check: Only approve if status is 'succeeded'
if ($payment_id && $status === 'succeeded') {
    
    $stmt = $pdo->prepare("
        UPDATE membership_requests 
        SET paymongo_payment_id = ?, 
            status = 'approved', 
            updated_at = NOW() 
        WHERE paymongo_session_id = ? 
        AND status = 'pending'
    ");
    $stmt->execute([$payment_id, $session_id]);

    $_SESSION['membership_message'] = "<div class='bg-green-100 text-green-800 p-5 rounded-xl border-l-4 mb-6'>Payment Successful! Reference: $payment_id</div>";
    header('Location: buy_membership.php?payment=success');
} else {
    // If we reach here, the payment failed or was cancelled
    // We update the request to 'failed' so it doesn't block the user anymore
    $stmt = $pdo->prepare("
        UPDATE membership_requests 
        SET status = 'failed', updated_at = NOW() 
        WHERE paymongo_session_id = ? AND status = 'pending'
    ");
    $stmt->execute([$session_id]);

    $_SESSION['membership_message'] = "<div class='bg-red-100 text-red-800 p-5 rounded-xl border-l-4 mb-6'>Payment failed or was cancelled. Please try again.</div>";
    header('Location: buy_membership.php?payment=failed');
}
exit;