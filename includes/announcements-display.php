<?php
// includes/announcements-display.php
// Include this in any dashboard (admin, staff, member)

if (!isset($pdo) || !isset($_SESSION['user_role'])) {
    return; // Safety
}

$user_role = $_SESSION['user_role'];

$stmt = $pdo->prepare("
    SELECT a.*, u.first_name, u.last_name 
    FROM announcements a
    JOIN users u ON a.created_by = u.id
    WHERE a.is_active = 1
      AND (
        a.target_audience = 'everyone'
        OR (a.target_audience = 'members_only' AND ? = 'member')
        OR (a.target_audience = 'staff_only' AND ? IN ('admin', 'staff'))
      )
    ORDER BY a.created_at DESC
    LIMIT 5
");
$stmt->execute([$user_role, $user_role]);
$announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);


?>

<div class="mb-12">
    <h2 class="text-2xl font-bold text-gray-800 mb-6">📢 Latest Announcements</h2>
    <div class="space-y-6">
        <?php foreach ($announcements as $ann): ?>
            <div class="bg-gradient-to-r from-indigo-50 to-purple-50 border-l-4 border-indigo-500 rounded-r-2xl p-6 shadow-lg hover:shadow-xl transition">
                <div class="flex justify-between items-start mb-3">
                    <h3 class="text-xl font-bold text-gray-800"><?= htmlspecialchars($ann['title']) ?></h3>
                    <span class="text-xs text-gray-500 bg-white px-3 py-1 rounded-full">
                        <?= date('M j, Y', strtotime($ann['created_at'])) ?>
                    </span>
                </div>
                <p class="text-gray-700 leading-relaxed"><?= nl2br(htmlspecialchars($ann['message'])) ?></p>
                <p class="text-sm text-gray-500 mt-4">
                    Posted by <strong><?= htmlspecialchars($ann['first_name'] . ' ' . $ann['last_name']) ?></strong>
                </p>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (count($announcements) >= 5): ?>
        <div class="text-center mt-8">
            <a href="<?= $user_role === 'member' ? 'announcements.php' : '../member/announcements.php' ?>" 
               class="text-indigo-600 font-semibold hover:underline">
                View all announcements →
            </a>
        </div>
    <?php endif; ?>
</div>