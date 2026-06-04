<?php
// ajax/recent_attendance.php
session_start();
require '../config/database.php';

if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'])) {
    http_response_code(403);
    exit('Unauthorized');
}

date_default_timezone_set('Asia/Manila');

$stmt = $pdo->prepare("
    SELECT a.check_in, a.check_out, u.first_name, u.last_name, m.member_id,
           IF(a.check_out IS NULL, 'checked in', 'checked out') AS action,
           IF(a.check_out IS NULL, a.check_in, a.check_out) AS action_time
    FROM attendance a
    JOIN memberships m ON a.member_id = m.id
    JOIN users u ON m.user_id = u.id
    WHERE DATE(a.check_in) = CURDATE()
    ORDER BY action_time DESC
    LIMIT 10
");
$stmt->execute();
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($records)) : ?>
    <p class="text-center text-gray-500 py-8">No attendance recorded today yet.</p>
<?php else : ?>
    <ul class="space-y-4">
        <?php foreach ($records as $r) :
            $time = date('g:i A', strtotime($r['action_time']));
            $bg = $r['action'] === 'checked in' ? 'bg-green-50 text-green-700' : 'bg-blue-50 text-blue-700';
        ?>
            <li class="flex justify-between items-center p-4 rounded-xl <?= $bg ?> shadow-sm">
                <div>
                    <span class="font-semibold"><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></span>
                    <span class="text-sm text-gray-600 block">(<?= htmlspecialchars($r['member_id']) ?>)</span>
                </div>
                <div class="text-right">
                    <span class="font-bold"><?= ucwords($r['action']) ?></span>
                    <span class="text-sm block text-gray-600"><?= $time ?></span>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>