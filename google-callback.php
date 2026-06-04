<?php
session_start();
require 'config/database.php';
$google = require 'config/google.php';

if (!isset($_GET['code']) || !isset($_GET['state']) || $_GET['state'] !== ($_SESSION['google_oauth_state'] ?? '')) {
    $_SESSION['google_error'] = "Invalid authentication attempt. Please try again.";
    header("Location: login.php");
    exit;
}

unset($_SESSION['google_oauth_state']);

// Exchange code → token
$token_url = 'https://oauth2.googleapis.com/token';
$fields = [
    'code'          => $_GET['code'],
    'client_id'     => $google['client_id'],
    'client_secret' => $google['client_secret'],
    'redirect_uri'  => $google['redirect_uri'],
    'grant_type'    => 'authorization_code'
];

$ch = curl_init($token_url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query($fields),
    CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
    CURLOPT_SSL_VERIFYPEER => true,
]);
$token_resp = curl_exec($ch);
curl_close($ch);

$token_data = json_decode($token_resp, true);
$access_token = $token_data['access_token'] ?? null;

if (!$access_token) {
    $_SESSION['google_error'] = "Failed to authenticate with Google.";
    header("Location: login.php");
    exit;
}

// Get user info
$user_url = 'https://www.googleapis.com/oauth2/v3/userinfo';
$ch = curl_init($user_url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ["Authorization: Bearer $access_token"],
    CURLOPT_SSL_VERIFYPEER => true,
]);
$user_resp = curl_exec($ch);
curl_close($ch);

$user = json_decode($user_resp, true);

$email      = strtolower(trim($user['email'] ?? ''));
$first_name = $user['given_name']  ?? explode('@', $email)[0];
$last_name  = $user['family_name'] ?? '';
$google_id  = $user['sub']         ?? '';

if (empty($email) || !str_ends_with($email, '@gmail.com')) {
    $_SESSION['google_error'] = "Only @gmail.com accounts are allowed.";
    header("Location: login.php");
    exit;
}

// Find or create user
$stmt = $pdo->prepare("SELECT id, role FROM users WHERE email = ?");
$stmt->execute([$email]);
$existing = $stmt->fetch();

if ($existing) {
    $user_id = $existing['id'];
    $role    = $existing['role'];
} else {
    // New Google user → default to 'member'
    $stmt = $pdo->prepare("
        INSERT INTO users 
        (first_name, last_name, email, role, is_verified, created_at)
        VALUES (?, ?, ?, 'member', 1, NOW())
    ");
    $stmt->execute([$first_name, $last_name, $email]);
    $user_id = $pdo->lastInsertId();
    $role    = 'member';
}

// Login
session_regenerate_id(true);
$_SESSION['user_id']       = $user_id;
$_SESSION['user_firstname'] = $first_name;
$_SESSION['user_lastname']  = $last_name;
$_SESSION['user_role']      = $role;

$_SESSION['google_success'] = "Welcome back! Signed in with Google.";

// Role-based redirect (same as password login)
$redirect = match (strtolower($role)) {
    'admin'  => 'admin/dashboard.php',
    'staff'  => 'staff/dashboard.php',
    'member' => 'member/dashboard.php',
    default  => 'index.php'
};

header("Location: $redirect");
exit;