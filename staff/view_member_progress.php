<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

/* ── Access Control ───────────────────────────── */
if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

$message = '';
$selected_member = null;
$progress_entries = [];

/* ── Search Member (Active Membership Only) ───── */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['search'])) {
    $search = trim($_GET['search']);

    if ($search !== '') {
        $stmt = $pdo->prepare("
            SELECT 
                u.id,
                u.first_name,
                u.last_name,
                u.membership_category,
                u.member_id,
                p.display_name AS plan_name
            FROM users u
            INNER JOIN memberships m ON u.id = m.user_id
            INNER JOIN membership_plans p ON m.plan_id = p.id
            WHERE m.status = 'active'
              AND (
                    u.first_name LIKE ?
                 OR u.last_name LIKE ?
                 OR u.member_id LIKE ?
              )
            ORDER BY u.first_name ASC
            LIMIT 1
        ");

        $like = "%{$search}%";
        $stmt->execute([$like, $like, $like]);
        $selected_member = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($selected_member) {
            /* ── Fetch Progress Entries ─────────── */
            $stmt = $pdo->prepare("
                SELECT *
                FROM member_progress
                WHERE user_id = ?
                ORDER BY date DESC
            ");
            $stmt->execute([$selected_member['id']]);
            $progress_entries = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $message = '
                <div class="bg-red-100 text-red-800 p-4 rounded-lg mb-6">
                    No active member found with that name or Member ID.
                </div>';
        }
    }
}
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-6xl mx-auto">

        <h1 class="text-3xl font-bold text-gray-800 mb-2">View Member Progress</h1>
        <p class="text-gray-600 mb-8">Search for a member to track their fitness journey</p>

        <?= $message ?>

        <!-- ── Search Form ───────────────────────── -->
        <div class="bg-white rounded-2xl shadow-xl p-8 mb-10">
            <h2 class="text-2xl font-bold text-gray-800 mb-6">Search Member</h2>

            <form method="GET" class="max-w-2xl mx-auto">
                <div class="flex flex-col md:flex-row gap-4">
                    <input
                        type="text"
                        name="search"
                        value="<?= htmlspecialchars($_GET['search'] ?? '') ?>"
                        placeholder="Member Name or Member ID (e.g., John or MEM-2026-000001)"
                        class="flex-1 px-6 py-4 border-2 border-gray-300 rounded-xl focus:border-indigo-600 focus:outline-none text-lg"
                        required
                    >
                    <button
                        type="submit"
                        class="bg-indigo-600 text-white px-10 py-4 rounded-xl font-bold hover:bg-indigo-700 transition shadow-lg">
                        Search
                    </button>
                </div>
            </form>
        </div>

        <?php if ($selected_member): ?>

            <?php
            /* ── Profile Image Handling (NEW TABLE) ── */

            $profileImage = '../assets/profile_image/default-avatar.png'; // default

            // Fetch active profile image from profile_images table
            $img_stmt = $pdo->prepare("
                SELECT filename 
                FROM profile_images 
                WHERE user_id = ? AND is_active = 1 
                ORDER BY created_at DESC 
                LIMIT 1
            ");
            $img_stmt->execute([$selected_member['id']]);
            $activeImage = $img_stmt->fetchColumn();

            if ($activeImage) {
                $profileImage = '../uploads/profile-photo/' . htmlspecialchars($activeImage);
            }
            ?>

            <!-- ── Member Header ─────────────────── -->
            <div class="bg-gradient-to-r from-indigo-600 to-purple-700 text-white rounded-3xl shadow-2xl p-10 mb-10">
                <div class="flex flex-col md:flex-row items-center gap-8">
                    <img
                        src="<?= $profileImage ?>"
                        alt="Profile Image"
                        class="w-40 h-40 rounded-full object-cover border-8 border-white shadow-xl"
                    >
                    <div>
                        <h2 class="text-4xl font-bold mb-2">
                            <?= htmlspecialchars($selected_member['first_name'] . ' ' . $selected_member['last_name']) ?>
                        </h2>

                        <p class="text-xl opacity-90 mb-4">
                            <?= ucfirst(htmlspecialchars($selected_member['membership_category'])) ?> Member •
                            <?= htmlspecialchars($selected_member['plan_name']) ?>
                        </p>

                        <p class="text-lg font-mono bg-white bg-opacity-20 inline-block px-4 py-2 rounded">
                            Member ID: <?= htmlspecialchars($selected_member['member_id'] ?? 'Not Assigned') ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- ── Progress History ───────────────── -->
            <div class="bg-white rounded-2xl shadow-xl overflow-hidden">
                <div class="p-6 border-b bg-gray-50">
                    <h2 class="text-2xl font-bold text-gray-800">Progress History</h2>
                    <p class="text-gray-600 mt-1">Showing all logged measurements</p>
                </div>

                <?php if (empty($progress_entries)): ?>
                    <div class="p-12 text-center text-gray-500">
                        <p class="text-xl">No progress entries logged yet.</p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                    <th class="px-6 py-4 text-center text-xs font-medium text-gray-500 uppercase">Weight</th>
                                    <th class="px-6 py-4 text-center text-xs font-medium text-gray-500 uppercase">Body Fat</th>
                                    <th class="px-6 py-4 text-center text-xs font-medium text-gray-500 uppercase">Muscle</th>
                                    <th class="px-6 py-4 text-center text-xs font-medium text-gray-500 uppercase">Waist</th>
                                    <th class="px-6 py-4 text-center text-xs font-medium text-gray-500 uppercase">Chest</th>
                                    <th class="px-6 py-4 text-center text-xs font-medium text-gray-500 uppercase">Arms</th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase">Notes</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php foreach ($progress_entries as $entry): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-4 font-medium">
                                            <?= date('M j, Y', strtotime($entry['date'])) ?>
                                        </td>
                                        <td class="px-6 py-4 text-center"><?= $entry['weight'] ? number_format($entry['weight'], 1) : '-' ?></td>
                                        <td class="px-6 py-4 text-center"><?= $entry['body_fat'] ? number_format($entry['body_fat'], 1) . '%' : '-' ?></td>
                                        <td class="px-6 py-4 text-center"><?= $entry['muscle_mass'] ? number_format($entry['muscle_mass'], 1) : '-' ?></td>
                                        <td class="px-6 py-4 text-center"><?= $entry['waist'] ? number_format($entry['waist'], 1) : '-' ?></td>
                                        <td class="px-6 py-4 text-center"><?= $entry['chest'] ? number_format($entry['chest'], 1) : '-' ?></td>
                                        <td class="px-6 py-4 text-center"><?= $entry['arms'] ? number_format($entry['arms'], 1) : '-' ?></td>
                                        <td class="px-6 py-4 text-gray-600"><?= htmlspecialchars($entry['notes'] ?: '-') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

        <?php endif; ?>

    </div>
</main>

<?php require '../includes/footer.php'; ?>
