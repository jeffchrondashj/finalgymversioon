<?php
// final for production - with latest check-in/out for toasts
//polish and updated 1/27
require '../config/database.php';

date_default_timezone_set('Asia/Manila');
$today = date('Y-m-d');

const DEFAULT_AVATAR = '../assets/default-avatar.png';
const PROFILE_PATH  = '../uploads/profile-photo/';

function renderAvatar(?string $filename): string {
    $src = $filename
        ? PROFILE_PATH . htmlspecialchars($filename)
        : DEFAULT_AVATAR;

    return "<img src=\"$src\" class=\"w-10 h-10 rounded-full object-cover border-2\" loading=\"lazy\">";
}

function formatDuration(int $minutes): string {
    if ($minutes < 1) return '<1m';
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return ($h ? $h . 'h ' : '') . $m . 'm';
}

/* ─────────────────────────────────────────────
   CURRENTLY INSIDE
───────────────────────────────────────────── */
$stmt = $pdo->prepare("
    SELECT 
        a.id,
        a.check_in,
        u.member_id,
        u.first_name,
        u.last_name,
        pi.filename AS profile_image,
        u.membership_category,
        p.display_name AS plan_name,
        TIMESTAMPDIFF(MINUTE, a.check_in, NOW()) AS duration_minutes
    FROM attendance a
    JOIN memberships m ON a.member_id = m.id
    JOIN users u ON m.user_id = u.id
    LEFT JOIN profile_images pi 
        ON pi.user_id = u.id AND pi.is_active = 1
    JOIN membership_plans p ON m.plan_id = p.id
    WHERE DATE(a.check_in) = ?
      AND a.check_out IS NULL
    ORDER BY a.check_in DESC
");
$stmt->execute([$today]);
$current_members = $stmt->fetchAll(PDO::FETCH_ASSOC);

$current_html = '';
foreach ($current_members as $m) {
    $current_html .= '
    <div class="member-card flex items-center gap-3 p-2 bg-green-50 rounded-lg hover:bg-green-100 transition"
         data-name="' . htmlspecialchars(strtolower($m['first_name'] . ' ' . $m['last_name'])) . '"
         data-id="' . htmlspecialchars(strtolower($m['member_id'])) . '">

        ' . renderAvatar($m['profile_image']) . '

        <div class="flex-1 min-w-0">
            <p class="font-semibold text-gray-900 truncate text-sm">'
                . htmlspecialchars($m['first_name'] . ' ' . $m['last_name']) .
            '</p>
            <p class="text-xs text-gray-600">'
                . htmlspecialchars($m['member_id']) .
            '</p>
        </div>

        <div class="text-right text-xs">
            <p class="font-medium text-green-600">'
                . date('g:i A', strtotime($m['check_in'])) .
            '</p>
            <p class="text-gray-500">'
                . formatDuration((int)$m['duration_minutes']) .
            '</p>
        </div>
    </div>';
}

/* ─────────────────────────────────────────────
   RECENT CHECK-INS (last 10)
───────────────────────────────────────────── */
$stmt = $pdo->prepare("
    SELECT 
        a.check_in,
        u.first_name,
        u.last_name,
        u.member_id,
        pi.filename AS profile_image
    FROM attendance a
    JOIN memberships m ON a.member_id = m.id
    JOIN users u ON m.user_id = u.id
    LEFT JOIN profile_images pi ON pi.user_id = u.id AND pi.is_active = 1
    WHERE DATE(a.check_in) = ?
    ORDER BY a.check_in DESC
    LIMIT 10
");
$stmt->execute([$today]);
$recent_checkins = $stmt->fetchAll(PDO::FETCH_ASSOC);

$checkins_html = '';
foreach ($recent_checkins as $m) {
    $checkins_html .= '
    <div class="flex items-center gap-3 p-2 bg-blue-50 rounded-lg hover:bg-blue-100 transition">
        ' . renderAvatar($m['profile_image']) . '
        <div class="flex-1 min-w-0">
            <p class="font-semibold text-gray-900 truncate text-sm">'
                . htmlspecialchars($m['first_name'] . ' ' . $m['last_name']) .
            '</p>
            <p class="text-xs text-gray-600">'
                . htmlspecialchars($m['member_id']) .
            '</p>
        </div>
        <div class="text-right text-xs">
            <p class="font-medium text-blue-600">'
                . date('g:i A', strtotime($m['check_in'])) .
            '</p>
        </div>
    </div>';
}

/* ─────────────────────────────────────────────
   RECENT CHECK-OUTS (last 10)
───────────────────────────────────────────── */
$stmt = $pdo->prepare("
    SELECT 
        a.check_out,
        a.check_in,
        u.first_name,
        u.last_name,
        u.member_id,
        pi.filename AS profile_image,
        TIMESTAMPDIFF(MINUTE, a.check_in, a.check_out) AS duration_minutes
    FROM attendance a
    JOIN memberships m ON a.member_id = m.id
    JOIN users u ON m.user_id = u.id
    LEFT JOIN profile_images pi ON pi.user_id = u.id AND pi.is_active = 1
    WHERE DATE(a.check_in) = ?
      AND a.check_out IS NOT NULL
    ORDER BY a.check_out DESC
    LIMIT 10
");
$stmt->execute([$today]);
$recent_checkouts = $stmt->fetchAll(PDO::FETCH_ASSOC);

$checkouts_html = '';
foreach ($recent_checkouts as $m) {
    $checkouts_html .= '
    <div class="flex items-center gap-3 p-2 bg-purple-50 rounded-lg hover:bg-purple-100 transition">
        ' . renderAvatar($m['profile_image']) . '
        <div class="flex-1 min-w-0">
            <p class="font-semibold text-gray-900 truncate text-sm">'
                . htmlspecialchars($m['first_name'] . ' ' . $m['last_name']) .
            '</p>
            <p class="text-xs text-gray-600">'
                . htmlspecialchars($m['member_id']) .
            '</p>
        </div>
        <div class="text-right text-xs">
            <p class="font-medium text-purple-600">'
                . date('g:i A', strtotime($m['check_out'])) .
            '</p>
            <p class="text-gray-500">'
                . formatDuration((int)$m['duration_minutes']) .
            '</p>
        </div>
    </div>';
}

/* ─────────────────────────────────────────────
   LATEST CHECK-IN & CHECK-OUT (for toasts)
───────────────────────────────────────────── */

// Latest check-in today
$stmt = $pdo->prepare("
    SELECT 
        u.first_name,
        u.last_name,
        a.check_in
    FROM attendance a
    JOIN memberships m ON a.member_id = m.id
    JOIN users u ON m.user_id = u.id
    WHERE DATE(a.check_in) = ?
    ORDER BY a.check_in DESC
    LIMIT 1
");
$stmt->execute([$today]);
$latest_in = $stmt->fetch(PDO::FETCH_ASSOC);

$latest_checkin = null;
if ($latest_in) {
    $latest_checkin = [
        'name' => trim($latest_in['first_name'] . ' ' . $latest_in['last_name']),
        'time' => date('g:i A', strtotime($latest_in['check_in']))
    ];
}

// Latest check-out today
$stmt = $pdo->prepare("
    SELECT 
        u.first_name,
        u.last_name,
        a.check_out
    FROM attendance a
    JOIN memberships m ON a.member_id = m.id
    JOIN users u ON m.user_id = u.id
    WHERE DATE(a.check_in) = ?
      AND a.check_out IS NOT NULL
    ORDER BY a.check_out DESC
    LIMIT 1
");
$stmt->execute([$today]);
$latest_out = $stmt->fetch(PDO::FETCH_ASSOC);

$latest_checkout = null;
if ($latest_out) {
    $latest_checkout = [
        'name' => trim($latest_out['first_name'] . ' ' . $latest_out['last_name']),
        'time' => date('g:i A', strtotime($latest_out['check_out']))
    ];
}

/* ─────────────────────────────────────────────
   STATS
───────────────────────────────────────────── */
$current_count = count($current_members);

$total_checkins = (int)$pdo
    ->query("SELECT COUNT(*) FROM attendance WHERE DATE(check_in) = '$today'")
    ->fetchColumn();

$total_checkouts = (int)$pdo
    ->query("SELECT COUNT(*) FROM attendance WHERE DATE(check_in) = '$today' AND check_out IS NOT NULL")
    ->fetchColumn();

/* ───────────────────────────────────────────── */

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'current_count'          => $current_count,
    'total_checkins'         => $total_checkins,
    'total_checkouts'        => $total_checkouts,
    'current_members_html'   => $current_html ?: '',
    'recent_checkins_html'   => $checkins_html ?: '',
    'recent_checkouts_html'  => $checkouts_html ?: '',
    'latest_checkin'         => $latest_checkin,
    'latest_checkout'        => $latest_checkout
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);