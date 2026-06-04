<?php
// member/notification.php

ob_start();
//polish and updated 1/27
require '../config/database.php';
require '../includes/header.php';
include 'sidebar.php';

// Check login AFTER session is likely started
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Items per page
$per_page = 10;

// Get current page
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $per_page;

// Handle marking a single notification as read
if (isset($_GET['mark'])) {
    $notif_id = (int)$_GET['mark'];
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
    $stmt->execute([$notif_id, $user_id]);
    
    // Preserve page in redirect
    $redirect = 'notification.php?page=' . $page;
    header('Location: ' . $redirect);
    exit;
}

// Handle marking ALL notifications as read
if (isset($_GET['mark_all'])) {
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    $stmt->execute([$user_id]);
    
    header('Location: notification.php?page=' . $page);
    exit;
}

// Count total notifications for pagination
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ?");
$stmt->execute([$user_id]);
$total_notifications = $stmt->fetchColumn();

$total_pages = max(1, ceil($total_notifications / $per_page));

// Fetch notifications for current page
$stmt = $pdo->prepare("
    SELECT * FROM notifications 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT ? OFFSET ?
");
$stmt->bindValue(1, $user_id, PDO::PARAM_INT);
$stmt->bindValue(2, $per_page, PDO::PARAM_INT);
$stmt->bindValue(3, $offset, PDO::PARAM_INT);
$stmt->execute();
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate unread count (from all notifications, not just current page)
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$user_id]);
$unread_count = $stmt->fetchColumn();
?>

<main class="pt-20 px-4 sm:px-6 lg:px-8 transition-all duration-300 lg:ml-72 min-h-screen bg-gray-50">
    <div class="max-w-5xl mx-auto">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center mb-10 gap-6">
            <div>
                <h1 class="text-3xl font-extrabold text-gray-900">Notifications</h1>
                <p class="text-gray-600 mt-2 text-lg">
                    <span class="font-semibold text-gray-800"><?= $unread_count ?></span> unread 
                    <span class="mx-2 text-gray-400">•</span> 
                    <span class="font-medium"><?= $total_notifications ?></span> total
                </p>
            </div>

            <?php if ($unread_count > 0): ?>
                <a href="?mark_all=1&page=<?= $page ?>"
                   class="inline-flex items-center gap-2.5 bg-blue-600 text-white px-6 py-3.5 rounded-2xl hover:bg-blue-700 shadow-md hover:shadow-lg transition font-semibold text-sm uppercase tracking-wide">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                              d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    Mark All as Read
                </a>
            <?php endif; ?>
        </div>

        <!-- Notifications Container -->
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden ring-1 ring-gray-100">
            <?php if (empty($notifications)): ?>
                <!-- Empty State -->
                <div class="text-center py-24 px-8">
                    <div class="mx-auto w-28 h-28 bg-gray-100 rounded-full flex items-center justify-center mb-8">
                        <svg class="w-14 h-14 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" 
                                  d="M20.25 7.5l-12 12-4.5-4.5m16.5-9l-12 12-4.5-4.5"/>
                        </svg>
                    </div>
                    <h3 class="text-2xl font-bold text-gray-800">You're all caught up!</h3>
                    <p class="text-gray-500 mt-3 max-w-md mx-auto">
                        No notifications right now. We'll ping you when something needs your attention.
                    </p>
                </div>
            <?php else: ?>
                <ul class="divide-y divide-gray-100">
                    <?php foreach ($notifications as $notif): ?>
                        <?php
                        $icons = [
                            'warning' => ['icon' => 'exclamation-triangle', 'bg' => 'bg-yellow-100', 'text' => 'text-yellow-700'],
                            'success' => ['icon' => 'check-circle', 'bg' => 'bg-emerald-100', 'text' => 'text-emerald-700'],
                            'payment' => ['icon' => 'credit-card', 'bg' => 'bg-indigo-100', 'text' => 'text-indigo-700'],
                            'default' => ['icon' => 'bell', 'bg' => 'bg-gray-100', 'text' => 'text-gray-600']
                        ];
                        $type = $icons[$notif['type']] ?? $icons['default'];
                        $isUnread = !$notif['is_read'];
                        ?>
                        <li class="relative p-6 hover:bg-gray-50/70 transition <?= $isUnread ? 'bg-blue-50/50 border-l-4 border-blue-500' : '' ?>">
                            <?php if ($isUnread): ?>
                                <div class="absolute left-0 top-6 bottom-6 w-1 bg-blue-600"></div>
                            <?php endif; ?>

                            <div class="flex gap-5">
                                <!-- Icon -->
                                <div class="flex-shrink-0">
                                    <div class="w-12 h-12 <?= $type['bg'] ?> <?= $type['text'] ?> rounded-full flex items-center justify-center shadow-sm">
                                        <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 20 20">
                                            <?php if ($type['icon'] === 'exclamation-triangle'): ?>
                                                <path d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z"/>
                                            <?php elseif ($type['icon'] === 'check-circle'): ?>
                                                <path d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"/>
                                            <?php elseif ($type['icon'] === 'credit-card'): ?>
                                                <path d="M4 4a2 2 0 00-2 2v8a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2H4zm0 3h12v1H4V7zm0 3h8v2H4v-2z"/>
                                            <?php else: ?>
                                                <path d="M12 22c1.1 0 2-.9 2-2h-4a2 2 0 012 2zm6-6v-5c0-3.07-1.64-5.64-4.5-6.32V4c0-.83-.67-1.5-1.5-1.5s-1.5.67-1.5 1.5v.68C7.63 5.36 6 7.92 6 11v5l-2 2v1h16v-1l-2-2z"/>
                                            <?php endif; ?>
                                        </svg>
                                    </div>
                                </div>

                                <!-- Content -->
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-start justify-between gap-4 mb-2">
                                        <h3 class="text-lg font-semibold text-gray-900 truncate">
                                            <?= htmlspecialchars($notif['title']) ?>
                                        </h3>
                                        <?php if ($isUnread): ?>
                                            <span class="flex-shrink-0 bg-blue-600 text-white text-xs font-bold px-3 py-1 rounded-full">
                                                New
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <p class="text-gray-700 leading-relaxed mb-3">
                                        <?= nl2br(htmlspecialchars($notif['message'], ENT_QUOTES, 'UTF-8')) ?>
                                    </p>

                                    <div class="flex items-center justify-between text-sm">
                                        <time class="text-gray-500" datetime="<?= $notif['created_at'] ?>">
                                            <?= date('M j, Y \a\t g:i A', strtotime($notif['created_at'])) ?>
                                        </time>

                                        <?php if ($isUnread): ?>
                                            <a href="?mark=<?= $notif['id'] ?>&page=<?= $page ?>" 
                                               class="text-blue-600 font-medium hover:text-blue-800 hover:underline transition">
                                                Mark as read
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="px-6 py-5 bg-gray-50 border-t border-gray-200">
                        <nav class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4 text-sm">
                            <p class="text-gray-700">
                                Showing <span class="font-medium"><?= $offset + 1 ?></span>–<span class="font-medium"><?= min($offset + $per_page, $total_notifications) ?></span>
                                of <span class="font-medium"><?= $total_notifications ?></span> notifications
                            </p>

                            <div class="flex items-center gap-2">
                                <?php if ($page > 1): ?>
                                    <a href="?page=<?= $page - 1 ?>" class="px-4 py-2.5 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 font-medium transition">
                                        ← Previous
                                    </a>
                                <?php endif; ?>

                                <?php
                                $range = 2;
                                for ($i = max(1, $page - $range); $i <= min($page + $range, $total_pages); $i++): ?>
                                    <a href="?page=<?= $i ?>"
                                       class="px-4 py-2.5 rounded-xl font-medium transition <?= $i === $page ? 'bg-blue-600 text-white' : 'bg-white border border-gray-300 hover:bg-gray-50' ?>">
                                        <?= $i ?>
                                    </a>
                                <?php endfor; ?>

                                <?php if ($page < $total_pages): ?>
                                    <a href="?page=<?= $page + 1 ?>" class="px-4 py-2.5 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 font-medium transition">
                                        Next →
                                    </a>
                                <?php endif; ?>
                            </div>
                        </nav>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php 
require '../includes/footer.php'; 
ob_end_flush(); 
?>