<?php

ob_start();
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

/* ── Access Control ───────────────────────────── */
if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

/* ── CSRF ────────────────────────────────────── */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ── Cancel Membership (POST FIRST) ──────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_id'])) {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die('Invalid CSRF token');
    }

    $cancel_id = (int)$_POST['cancel_id'];

    $stmt = $pdo->prepare("
        UPDATE memberships
        SET status = 'cancelled',
            cancelled_at = NOW()
        WHERE id = ?
        AND status = 'active'
    ");
    $stmt->execute([$cancel_id]);

    header('Location: membership-list.php');
    exit;
}

/* ── Filters ─────────────────────────────────── */
$member_id = trim($_GET['member_id'] ?? '');
$plan      = $_GET['plan'] ?? '';

$where  = [];
$params = [];

if ($member_id !== '') {
    $where[] = "u.member_id LIKE :member_id";
    $params['member_id'] = '%-' . $member_id;
}

if ($plan !== '') {
    $where[] = "mp.name = :plan";
    $params['plan'] = $plan;
}

/* ONLY ACTIVE + NOT EXPIRED */
$where[] = "
    m.status = 'active'
    AND (
        (mp.name = 'day-pass' AND m.start_date + INTERVAL 1 DAY - INTERVAL 1 SECOND >= NOW())
        OR (mp.name != 'day-pass' AND m.expires_at + INTERVAL 1 DAY - INTERVAL 1 SECOND >= NOW())
    )
";

$where_sql = 'WHERE ' . implode(' AND ', $where);

/* ── Pagination ──────────────────────────────── */
$limit  = 20;
$page   = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

$count_stmt = $pdo->prepare("
    SELECT COUNT(*) FROM memberships m
    JOIN users u ON m.user_id = u.id
    JOIN membership_plans mp ON m.plan_id = mp.id
    $where_sql
");
$count_stmt->execute($params);
$total_pages = ceil($count_stmt->fetchColumn() / $limit);

/* ── Membership Query ───────────────────────── */
$stmt = $pdo->prepare("
    SELECT 
        m.id,
        m.start_date,
        m.expires_at,
        u.member_id AS user_member_id,
        u.first_name,
        u.last_name,
        mp.display_name,
        mp.name AS plan_code
    FROM memberships m
    JOIN users u ON m.user_id = u.id
    JOIN membership_plans mp ON m.plan_id = mp.id
    $where_sql
    ORDER BY m.created_at DESC
    LIMIT :limit OFFSET :offset
");

foreach ($params as $k => $v) {
    $stmt->bindValue(":$k", $v);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$memberships = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ── Plans ──────────────────────────────────── */
$plans = $pdo->query("
    SELECT name, display_name 
    FROM membership_plans
    ORDER BY display_name
")->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-7xl mx-auto">

<h1 class="text-3xl font-bold mb-1">Membership List</h1>
<p class="text-gray-600 mb-6">Active gym memberships</p>

<!-- Filters -->
<form method="GET" class="bg-white rounded-xl shadow p-5 mb-6 grid grid-cols-1 md:grid-cols-3 gap-4">
    <input type="text" name="member_id" placeholder="Member ID"
           value="<?= htmlspecialchars($member_id) ?>"
           class="rounded-lg border-gray-300">

    <select name="plan" class="rounded-lg border-gray-300">
        <option value="">All Plans</option>
        <?php foreach ($plans as $p): ?>
            <option value="<?= $p['name'] ?>" <?= $plan === $p['name'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($p['display_name']) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <button class="bg-indigo-600 text-white rounded-lg px-4 py-2 font-semibold">
        Apply
    </button>
</form>

<!-- Table -->
<div class="bg-white rounded-xl shadow overflow-x-auto">
<table class="min-w-full text-sm">
<thead class="bg-gray-100 text-xs uppercase text-gray-700">
<tr>
    <th class="px-5 py-3 text-left">Member ID</th>
    <th class="px-5 py-3 text-left">Name</th>
    <th class="px-5 py-3 text-left">Plan</th>
    <th class="px-5 py-3 text-left">Start</th>
    <th class="px-5 py-3 text-left">Expires</th>
    <th class="px-5 py-3 text-left">Action</th>
</tr>
</thead>

<tbody class="divide-y">
<?php foreach ($memberships as $m): ?>
<tr class="hover:bg-gray-50">
    <td class="px-5 py-4 font-medium"><?= htmlspecialchars($m['user_member_id']) ?></td>
    <td class="px-5 py-4"><?= htmlspecialchars($m['first_name'].' '.$m['last_name']) ?></td>
    <td class="px-5 py-4"><?= htmlspecialchars($m['display_name']) ?></td>
    <td class="px-5 py-4"><?= date('M j, Y', strtotime($m['start_date'])) ?></td>
    <td class="px-5 py-4">
        <?= $m['plan_code'] === 'day-pass'
            ? date('M j, Y', strtotime($m['start_date']))
            : date('M j, Y', strtotime($m['expires_at'])) ?>
    </td>
    <td class="px-5 py-4">
        <button
            onclick="openModal(<?= $m['id'] ?>)"
            class="bg-red-600 hover:bg-red-700 text-white text-xs px-3 py-1 rounded-lg">
            Cancel
        </button>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
</main>

<!-- MODAL -->
<div id="modal" class="fixed inset-0 bg-black/40 hidden items-center justify-center z-50">
    <div class="bg-white rounded-xl p-6 w-full max-w-sm
                transform scale-95 opacity-0 transition-all duration-200"
         id="modalBox">
        <h2 class="text-lg font-bold mb-2">Cancel Membership</h2>
        <p class="text-gray-600 mb-4">Are you sure you want to cancel this membership?</p>

        <form method="POST" class="flex justify-end gap-2">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="cancel_id" id="cancel_id">
            <button type="button" onclick="closeModal()"
                    class="px-4 py-2 bg-gray-200 rounded-lg">No</button>
            <button class="px-4 py-2 bg-red-600 text-white rounded-lg">
                Yes, Cancel
            </button>
        </form>
    </div>
</div>

<script>
function openModal(id) {
    document.getElementById('cancel_id').value = id;
    const modal = document.getElementById('modal');
    const box = document.getElementById('modalBox');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    setTimeout(() => {
        box.classList.remove('scale-95','opacity-0');
        box.classList.add('scale-100','opacity-100');
    }, 10);
}

function closeModal() {
    const modal = document.getElementById('modal');
    const box = document.getElementById('modalBox');
    box.classList.add('scale-95','opacity-0');
    setTimeout(() => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }, 200);
}
</script>

<?php  ob_end_flush(); require '../includes/footer.php'; ?>
