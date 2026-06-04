<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

/* ── Manila Time ───────────────────────── */
date_default_timezone_set('Asia/Manila');

$admin_id = $_SESSION['user_id'] ?? null;
$role     = $_SESSION['role'] ?? '';

if (!$admin_id || !in_array($role, ['admin','staff'])) {
    header('Location: ../login.php');
    exit;
}

/* ─────────────────────────────────────────
   Handle Approve / Reject
───────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = $_POST['booking_id'] ?? null;
    $action     = $_POST['action'] ?? null;

    if ($booking_id && in_array($action, ['approve','reject'])) {

        $new_status = ($action === 'approve') ? 'cancelled' : 'rejected';

        $stmt = $pdo->prepare("
            UPDATE class_bookings
            SET 
                status = ?,
                cancel_approved_at = ?,
                cancel_approved_by = ?
            WHERE id = ?
              AND status = 'cancel_requested'
        ");

        $stmt->execute([
            $new_status,
            date('Y-m-d H:i:s'),
            $admin_id,
            $booking_id
        ]);

        header('Location: cancellation_approval.php?success=1');
        exit;
    }
}

/* ─────────────────────────────────────────
   Fetch cancellation requests
───────────────────────────────────────── */
$stmt = $pdo->query("
    SELECT 
        cb.id AS booking_id,
        cb.cancel_reason,
        cb.cancel_requested_at,
        u.first_name,
        u.last_name,
        gc.name AS class_name,
        gc.schedule_date,
        gc.start_time
    FROM class_bookings cb
    JOIN users u ON cb.user_id = u.id
    JOIN gym_classes gc ON cb.class_id = gc.id
    WHERE cb.status = 'cancel_requested'
    ORDER BY cb.cancel_requested_at ASC
");

$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="pt-20 px-6 lg:ml-72 min-h-screen bg-gray-50">
<div class="max-w-6xl mx-auto">

<!-- Header -->
<div class="bg-gradient-to-r from-red-600 to-pink-600 text-white rounded-3xl shadow-xl p-10 mb-10">
    <h1 class="text-4xl font-black mb-2">Cancellation Requests</h1>
    <p class="opacity-90 text-lg">Manila Time (PHT)</p>
</div>

<?php if (isset($_GET['success'])): ?>
<div class="bg-green-100 text-green-800 p-6 rounded-2xl font-bold mb-6">
    Action completed successfully.
</div>
<?php endif; ?>

<?php if (empty($requests)): ?>
<div class="bg-white p-12 rounded-3xl shadow text-center text-xl text-gray-600">
    No cancellation requests pending 🎉
</div>
<?php else: ?>

<div class="space-y-6">
<?php foreach ($requests as $r): ?>
<div class="bg-white rounded-3xl shadow p-8">
    <div class="flex flex-col md:flex-row justify-between gap-6">

        <div>
            <h2 class="text-2xl font-black">
                <?= htmlspecialchars($r['class_name']) ?>
            </h2>

            <p class="text-gray-600">
                <?= date('F j, Y', strtotime($r['schedule_date'])) ?> •
                <?= date('g:i A', strtotime($r['start_time'])) ?>
            </p>

            <p class="mt-3">
                <strong>Member:</strong>
                <?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?>
            </p>

            <p class="mt-2">
                <strong>Requested at:</strong>
                <?= date('M j, Y g:i A', strtotime($r['cancel_requested_at'])) ?>
            </p>

            <div class="mt-4 bg-gray-100 p-4 rounded-2xl">
                <strong>Reason:</strong>
                <p class="mt-1">
                    <?= nl2br(htmlspecialchars($r['cancel_reason'])) ?>
                </p>
            </div>
        </div>

        <div class="flex flex-col gap-4 min-w-[200px]">
            <form method="POST">
                <input type="hidden" name="booking_id" value="<?= $r['booking_id'] ?>">
                <input type="hidden" name="action" value="approve">
                <button class="w-full bg-green-600 text-white py-3 rounded-2xl font-bold hover:bg-green-700">
                    Approve
                </button>
            </form>

            <form method="POST">
                <input type="hidden" name="booking_id" value="<?= $r['booking_id'] ?>">
                <input type="hidden" name="action" value="reject">
                <button class="w-full bg-red-600 text-white py-3 rounded-2xl font-bold hover:bg-red-700">
                    Reject
                </button>
            </form>
        </div>

    </div>
</div>
<?php endforeach; ?>
</div>

<?php endif; ?>
</div>
</main>

<?php require '../includes/footer.php'; ?>
