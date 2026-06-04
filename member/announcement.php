<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

$stmt = $pdo->prepare("
    SELECT a.*, u.first_name, u.last_name 
    FROM announcements a
    JOIN users u ON a.created_by = u.id
    WHERE a.is_active = 1
      AND (a.target_audience = 'everyone' OR a.target_audience = 'members_only')
    ORDER BY a.created_at DESC
");
$stmt->execute();
$all_announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-4xl mx-auto">
        <h1 class="text-3xl font-bold text-gray-800 mb-8">Announcements</h1>

        <?php if (empty($all_announcements)): ?>
            <p class="text-center text-gray-500 py-12 text-xl">No announcements at the moment.</p>
        <?php else: ?>
            <div class="space-y-8">
                <?php foreach ($all_announcements as $ann): ?>
                    <div class="bg-white rounded-2xl shadow-lg p-8 border-l-4 border-indigo-500">
                        <div class="flex justify-between items-start mb-4">
                            <h2 class="text-2xl font-bold text-gray-800"><?= htmlspecialchars($ann['title']) ?></h2>
                            <span class="text-sm text-gray-500 bg-gray-100 px-4 py-2 rounded-full">
                                <?= date('F j, Y \a\t g:i A', strtotime($ann['created_at'])) ?>
                            </span>
                        </div>
                        <p class="text-gray-700 text-lg leading-relaxed"><?= nl2br(htmlspecialchars($ann['message'])) ?></p>
                        <p class="text-sm text-gray-500 mt-6">
                            By <strong><?= htmlspecialchars($ann['first_name'] . ' ' . $ann['last_name']) ?></strong>
                        </p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php require '../includes/footer.php'; ?>