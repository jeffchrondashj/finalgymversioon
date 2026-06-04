<?php
function send_notification($pdo, $user_id, $title, $message, $type = 'info') {
    $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)");
    $stmt->execute([$user_id, $title, $message, $type]);
}
?>
<?php
// includes/functions.php

function generateMemberId($pdo) {
    $year = date('Y');
    $prefix = "MEM-{$year}-";

    // Find the highest number for this year
    $stmt = $pdo->prepare("SELECT member_id FROM users WHERE member_id LIKE ? ORDER BY member_id DESC LIMIT 1");
    $stmt->execute(["{$prefix}%"]);
    $last = $stmt->fetchColumn();

    if ($last) {
        $last_num = (int)substr($last, -4);
        $new_num = $last_num + 1;
    } else {
        $new_num = 1;
    }

    return $prefix . str_pad($new_num, 4, '0', STR_PAD_LEFT);
}