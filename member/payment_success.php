<?php
require '../config/database.php';
$paymongo = require '../config/paymongo.php';

$session_id = $_GET['session_id'] ?? '';

if (!$session_id) {
    die("Invalid Session");
}

// 1. Ask PayMongo for the full details of this completed session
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

// 2. Extract the Payment ID (the pay_... reference)
// It is stored in the 'payments' array of the session attributes
$payment_id = $data['data']['attributes']['payments'][0]['id'] ?? null;

if ($payment_id) {
    // 3. Update your membership_requests table with the specific Payment ID
    $stmt = $pdo->prepare("
        UPDATE membership_requests 
        SET paymongo_payment_id = ?, 
            status = 'approved', 
            updated_at = NOW() 
        WHERE paymongo_session_id = ?
    ");
    $stmt->execute([$payment_id, $session_id]);
    
    // Logic to activate membership goes here...
    header("Location: buy_membership.php?payment=success");
} else {
    header("Location: buy_membership.php?payment=failed");
}