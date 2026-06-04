<?php
// notification-bell.php

if (!isset($pdo) || !isset($_SESSION['user_id'])) {
    return '<!-- Notification bell: DB or session unavailable -->';
}

ob_start();

$role = $_SESSION['user_role'] ?? 'user';
$notification_page_path = "../{$role}/notification.php";

// Unread count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$_SESSION['user_id']]);
$unread = (int) $stmt->fetchColumn();

// Recent notifications
$stmt = $pdo->prepare("
    SELECT id, type, title, message, is_read, created_at
    FROM notifications
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 10
");
$stmt->execute([$_SESSION['user_id']]);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="relative inline-block text-left" x-data="{ open: false }" @click.outside="open = false">
    <button 
        @click="open = !open"
        type="button"
        class="relative p-2.5 text-gray-700 hover:text-gray-900 hover:bg-gray-100 rounded-xl transition
               focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
        aria-label="Notifications (<?= $unread ?> unread)"
        aria-expanded="open"
        aria-haspopup="true"
    >
        <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round"
                  d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
        </svg>
        <?php if ($unread > 0): ?>
            <span class="absolute top-1 right-1 bg-red-500 text-white text-xs font-bold rounded-full
                         min-w-[1.25rem] h-5 flex items-center justify-center px-1 shadow-md animate-pulse">
                <?= $unread > 99 ? '99+' : $unread ?>
            </span>
        <?php endif; ?>
    </button>

    <!-- Dropdown -->
    <div 
        x-show="open"
        x-transition:enter="transition ease-out duration-100"
        x-transition:enter-start="transform opacity-0 scale-95"
        x-transition:enter-end="transform opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-75"
        x-transition:leave-start="transform opacity-100 scale-100"
        x-transition:leave-end="transform opacity-0 scale-95"
        class="absolute right-0 z-[1000] mt-2 w-80 sm:w-96 origin-top-right rounded-2xl bg-white shadow-2xl border border-gray-200 
               max-h-[75vh] md:max-h-[500px] flex flex-col overflow-hidden"
        role="menu"
        aria-orientation="vertical"
        tabindex="-1"
    >
        <!-- Header -->
        <div class="px-5 py-4 border-b bg-gradient-to-r from-blue-50 to-indigo-50 flex items-center justify-between">
            <h3 class="font-bold text-lg text-gray-900">Notifications</h3>
            <a href="<?= htmlspecialchars($notification_page_path) ?>"
               class="text-blue-700 text-sm font-medium hover:underline">
                View all
            </a>
        </div>

        <!-- Notifications list -->
        <div class="flex-1 overflow-y-auto divide-y divide-gray-100">
            <?php if (empty($notifications)): ?>
                <div class="py-16 px-6 text-center text-gray-500">
                    <svg class="w-16 h-16 mx-auto mb-4 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <p class="font-medium">No notifications yet</p>
                    <p class="text-sm mt-1">We'll let you know when something new happens</p>
                </div>
            <?php else: ?>
                <?php foreach ($notifications as $n): ?>
                    <?php
                    $typeConfig = match(strtolower($n['type'] ?? 'info')) {
                        'success' => ['bg-emerald-50', 'text-emerald-700', 'circle-check'],
                        'warning' => ['bg-amber-50', 'text-amber-700', 'triangle-exclamation'],
                        'error', 'danger' => ['bg-rose-50', 'text-rose-700', 'circle-xmark'],
                        'payment' => ['bg-blue-50', 'text-blue-700', 'credit-card'],
                        'membership', 'pass' => ['bg-purple-50', 'text-purple-700', 'id-card-clip'],
                        default => ['bg-gray-100', 'text-gray-600', 'circle-info'],
                    };
                    [$bg, $color, $iconName] = $typeConfig;
                    ?>
                    <a href="<?= htmlspecialchars($notification_page_path) ?>?mark=<?= urlencode($n['id']) ?>"
                       class="block px-5 py-4 hover:bg-gray-50 transition <?= !$n['is_read'] ? 'bg-blue-50/40' : '' ?>">
                        <div class="flex gap-4">
                            <div class="flex-shrink-0 pt-0.5">
                                <div class="w-10 h-10 <?= $bg ?> rounded-full flex items-center justify-center">
                                    <svg class="w-5 h-5 <?= $color ?>" fill="currentColor" viewBox="0 0 20 20">
                                        <?php match ($iconName) {
                                            'circle-check' => print('<path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>'),
                                            'triangle-exclamation' => print('<path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>'),
                                            'circle-xmark' => print('<path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>'),
                                            'credit-card' => print('<path d="M4 4a2 2 0 00-2 2v1h16V6a2 2 0 00-2-2H4zm0 5v7a2 2 0 002 2h12a2 2 0 002-2V9H4zm2 2h2v2H6v-2z"/>'),
                                            'id-card-clip' => print('<path d="M4 4a2 2 0 012-2h8a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm4 3a2 2 0 100 4 2 2 0 000-4zm6 7H6v-1a3 3 0 016 0v1z"/>'),
                                            default => print('<path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/>'),
                                        }; ?>
                                    </svg>
                                </div>
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="font-semibold text-gray-900 truncate">
                                    <?= htmlspecialchars($n['title'] ?: 'Notification') ?>
                                </p>
                                <div class="mt-1 text-gray-700 text-sm whitespace-pre-line break-words leading-relaxed">
                                    <?= htmlspecialchars($n['message'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                </div>
                                <time class="block mt-2 text-xs text-gray-500">
                                    <?= date('M j \a\t g:i A', strtotime($n['created_at'])) ?>
                                </time>
                            </div>
                            <?php if (!$n['is_read']): ?>
                                <div class="w-2.5 h-2.5 bg-blue-600 rounded-full mt-2 flex-shrink-0"></div>
                            <?php endif; ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php if (!empty($notifications)): ?>
            <div class="px-5 py-3 border-t bg-gray-50 text-center">
                <a href="<?= htmlspecialchars($notification_page_path) ?>"
                   class="text-blue-700 font-medium hover:underline text-sm">
                    View all notifications →
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
return ob_get_clean();