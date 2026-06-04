<?php
declare(strict_types=1);

require '../includes/header.php';
require '../config/database.php';
include 'sidebar.php';

/* ───────────────── ACCESS CONTROL ───────────────── */
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

/* ───────────────── ALERT HELPER ───────────────── */
function alert(string $type, string $text): string {
    $map = [
        'success' => 'bg-green-100 border-green-500 text-green-700',
        'error'   => 'bg-red-100 border-red-500 text-red-700',
        'info'    => 'bg-blue-100 border-blue-500 text-blue-700',
    ];
    return '<div class="border-l-4 '.$map[$type].' p-4 mb-6">'.$text.'</div>';
}

$message = '';

/* ───────────────── ADD / UPDATE FAQ ───────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id         = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $question   = trim($_POST['question'] ?? '');
    $answer     = trim($_POST['answer'] ?? '');
    $sort_order = (int)($_POST['sort_order'] ?? 10);

    if ($question === '' || $answer === '') {
        $message = alert('error', 'Question and Answer are required.');
    } else {

        if ($id > 0) {
            // UPDATE
            $stmt = $pdo->prepare("
                UPDATE faqs
                SET question = ?, answer = ?, sort_order = ?
                WHERE id = ?
            ");
            $stmt->execute([$question, $answer, $sort_order, $id]);
            $message = alert('success', 'FAQ updated successfully.');
        } else {
            // INSERT
            $stmt = $pdo->prepare("
                INSERT INTO faqs (question, answer, sort_order)
                VALUES (?, ?, ?)
            ");
            $stmt->execute([$question, $answer, $sort_order]);
            $message = alert('success', 'New FAQ added successfully.');
        }
    }
}

/* ───────────────── DELETE FAQ ───────────────── */
if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    $stmt = $pdo->prepare("DELETE FROM faqs WHERE id = ?");
    $stmt->execute([(int)$_GET['delete']]);
    $message = alert('success', 'FAQ deleted successfully.');
}

/* ───────────────── FETCH FAQS ───────────────── */
$stmt = $pdo->query("
    SELECT id, question, answer, sort_order
    FROM faqs
    ORDER BY sort_order ASC, id DESC
");
$faqs = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ───────────────── EDIT MODE ───────────────── */
$edit_faq = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM faqs WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $edit_faq = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<main class="pt-20 px-4 sm:px-6 lg:ml-72 w-full min-h-screen">
    <div class="max-w-7xl mx-auto py-6">

        <div class="flex flex-col sm:flex-row justify-between items-center gap-4 mb-8">
            <h1 class="text-3xl font-bold text-gray-800">Frequently Asked Questions</h1>
            <a href="?add=new"
               class="bg-indigo-600 hover:bg-indigo-700 text-white px-6 py-3 rounded-lg font-medium">
                + Add New FAQ
            </a>
        </div>

        <?= $message ?>

        <!-- ADD / EDIT FORM -->
        <?php if (isset($_GET['add']) || $edit_faq): 
            $is_edit = $edit_faq !== null;
            $faq = $edit_faq ?? [];
        ?>
        <div class="bg-white border rounded-xl shadow p-6 mb-10">
            <h2 class="text-2xl font-semibold mb-6">
                <?= $is_edit ? 'Edit FAQ #' . (int)$faq['id'] : 'Add New FAQ' ?>
            </h2>

            <form method="POST" class="grid gap-6">

                <?php if ($is_edit): ?>
                    <input type="hidden" name="id" value="<?= (int)$faq['id'] ?>">
                <?php endif; ?>

                <div>
                    <label class="block font-medium mb-2">Question *</label>
                    <input type="text"
                           name="question"
                           required
                           value="<?= htmlspecialchars($faq['question'] ?? '') ?>"
                           class="w-full px-4 py-3 border rounded-lg">
                </div>

                <div>
                    <label class="block font-medium mb-2">Answer *</label>
                    <textarea name="answer"
                              rows="6"
                              required
                              class="w-full px-4 py-3 border rounded-lg"><?= htmlspecialchars($faq['answer'] ?? '') ?></textarea>
                </div>

                <div>
                    <label class="block font-medium mb-2">Sort Order</label>
                    <input type="number"
                           name="sort_order"
                           min="0"
                           value="<?= (int)($faq['sort_order'] ?? 10) ?>"
                           class="w-full px-4 py-3 border rounded-lg">
                    <p class="text-sm text-gray-500 mt-1">Lower numbers appear first.</p>
                </div>

                <div class="flex gap-4">
                    <button class="bg-indigo-600 hover:bg-indigo-700 text-white px-8 py-3 rounded-lg">
                        <?= $is_edit ? 'Update FAQ' : 'Save FAQ' ?>
                    </button>
                    <a href="manage-faqs.php"
                       class="bg-gray-300 hover:bg-gray-400 px-8 py-3 rounded-lg">
                        Cancel
                    </a>
                </div>

            </form>
        </div>
        <?php endif; ?>

        <!-- FAQ LIST -->
        <div class="bg-white border rounded-xl shadow overflow-hidden">
            <table class="min-w-full divide-y">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-semibold">Order</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold">Question</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold">Answer Preview</th>
                        <th class="px-6 py-4 text-right text-xs font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y">

                <?php if (!$faqs): ?>
                    <tr>
                        <td colspan="4" class="px-6 py-10 text-center text-gray-500">
                            No FAQs added yet.
                        </td>
                    </tr>
                <?php else: foreach ($faqs as $faq): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4"><?= (int)$faq['sort_order'] ?></td>
                        <td class="px-6 py-4 font-medium">
                            <?= htmlspecialchars($faq['question']) ?>
                        </td>
                        <td class="px-6 py-4 text-gray-600">
                            <?= htmlspecialchars(mb_strimwidth($faq['answer'], 0, 150, '…')) ?>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <a href="?edit=<?= $faq['id'] ?>" class="text-indigo-600 mr-4">Edit</a>
                            <a href="?delete=<?= $faq['id'] ?>"
                               onclick="return confirm('Delete this FAQ?')"
                               class="text-red-600">
                               Delete
                            </a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>

                </tbody>
            </table>
        </div>

    </div>
</main>

<?php require '../includes/footer.php'; ?>
