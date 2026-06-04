<?php

// final for production
ob_start();

require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

// ── Helper Functions ─────────────────────────────────────────────
function redirect($url) {
    header("Location: $url");
    exit;
}

function flash($type, $message) {
    $_SESSION['flash'] = compact('type', 'message');
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function csrf_token() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validate_csrf($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function sanitizeFloat($value, $min = null, $max = null) {
    if (!is_numeric($value)) return null;
    $val = (float)$value;
    if ($min !== null && $val < $min) return null;
    if ($max !== null && $val > $max) return null;
    return $val;
}

// ── Authentication & Member Info ─────────────────────────────────
$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) redirect('../login.php');

$stmt = $pdo->prepare("SELECT first_name, last_name, member_id FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$member = $stmt->fetch(PDO::FETCH_ASSOC) ?: redirect('../login.php');

// ── Check Active Membership ──────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT m.id, m.expires_at, p.name AS plan_name
    FROM memberships m
    JOIN membership_plans p ON m.plan_id = p.id
    WHERE m.user_id = ?
      AND m.status = 'active'
      AND (
        (p.name != 'day-pass' AND m.expires_at >= CURDATE())
        OR (p.name = 'day-pass' AND DATE(m.start_date) = CURDATE())
      )
    LIMIT 1
");
$stmt->execute([$user_id]);
$active_membership = $stmt->fetch(PDO::FETCH_ASSOC);
$has_active_membership = (bool) $active_membership;

$flash = getFlash();

// ── Only show content if membership is active ───────────────────
if ($has_active_membership):

    // ── Pagination & Month Filter ────────────────────────────────
    $per_page = 10;
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $offset = ($page - 1) * $per_page;
    $filter_month = trim($_GET['month'] ?? '');

    $where = "user_id = ?";
    $params = [$user_id];

    if ($filter_month && preg_match('/^\d{4}-\d{2}$/', $filter_month)) {
        $where .= " AND DATE_FORMAT(date, '%Y-%m') = ?";
        $params[] = $filter_month;
    }

    // Total count
    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM member_progress WHERE $where");
    $count_stmt->execute($params);
    $total_records = $count_stmt->fetchColumn();
    $total_pages = ceil($total_records / $per_page);

    // Fetch entries (newest first for table, we'll reverse for chart if needed)
    $stmt = $pdo->prepare("SELECT * FROM member_progress WHERE $where ORDER BY date DESC LIMIT ? OFFSET ?");
    $stmt_params = $params;
    $stmt_params[] = $per_page;
    $stmt_params[] = $offset;
    $stmt->execute($stmt_params);
    $entries = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Prepare chart data (weight only) - reverse to chronological
    $chart_labels = [];
    $chart_weights = [];
    $chart_entries = array_reverse($entries); // oldest to newest for chart
    foreach ($chart_entries as $entry) {
        if ($entry['weight'] !== null) {
            $chart_labels[] = date('M j', strtotime($entry['date']));
            $chart_weights[] = (float) $entry['weight'];
        }
    }
    $show_chart = count($chart_weights) >= 2;

    $latest = !empty($entries) ? $entries[0] : null; // newest is first now
    $last_date = $latest ? $latest['date'] : date('Y-m-d');

    // ── Handle POST requests ─────────────────────────────────────
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!validate_csrf($_POST['csrf_token'] ?? '')) {
            flash('error', 'Invalid CSRF token.');
            redirect('progress.php');
        }

        $action = $_POST['action'] ?? 'save';

        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $del = $pdo->prepare("DELETE FROM member_progress WHERE id = ? AND user_id = ?");
                $del->execute([$id, $user_id]);
                flash('success', 'Entry deleted successfully.');
            }
            redirect('progress.php');
        }

        // ── Server-side validation ───────────────────────────────
        $errors = [];
        $id = (int) ($_POST['id'] ?? 0);
        $date = trim($_POST['date'] ?? '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $errors[] = 'Invalid date format.';
        } elseif (strtotime($date) > time()) {
            $errors[] = 'Date cannot be in the future.';
        }

        $weight = sanitizeFloat($_POST['weight'] ?? null, 20, 300);
        $waist  = sanitizeFloat($_POST['waist']  ?? null, 40, 200);
        $chest  = sanitizeFloat($_POST['chest']  ?? null, 60, 180);
        $arms   = sanitizeFloat($_POST['arms']   ?? null, 20, 80);
        $notes  = trim($_POST['notes'] ?? '');

        // Optional: require at least one measurement
        if ($weight === null && $waist === null && $chest === null && $arms === null) {
            $errors[] = 'At least one measurement (weight, waist, chest, or arms) is required.';
        }

        if ($errors) {
            flash('error', implode(' ', $errors));
            redirect('progress.php');
        }

        $data = compact('weight', 'waist', 'chest', 'arms', 'notes');

        try {
            if ($id > 0) {
                // Update
                $upd = $pdo->prepare("
                    UPDATE member_progress
                    SET date = ?, weight = ?, waist = ?, chest = ?, arms = ?, notes = ?
                    WHERE id = ? AND user_id = ?
                ");
                $upd->execute([$date, ...array_values($data), $id, $user_id]);

                if ($upd->rowCount() === 0) {
                    flash('error', 'Failed to update entry (may not exist or access denied).');
                } else {
                    flash('success', 'Progress updated successfully.');
                }
            } else {
                // Insert - prevent duplicates on same date (optional - add UNIQUE(user_id, date) in DB)
                $check = $pdo->prepare("SELECT id FROM member_progress WHERE user_id = ? AND date = ?");
                $check->execute([$user_id, $date]);
                if ($check->fetch()) {
                    flash('error', 'You already have an entry for this date.');
                    redirect('progress.php');
                }

                $ins = $pdo->prepare("
                    INSERT INTO member_progress (user_id, date, weight, waist, chest, arms, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $ins->execute([$user_id, $date, ...array_values($data)]);

                flash('success', 'Progress logged successfully.');
            }
        } catch (PDOException $e) {
            error_log("Progress save error: " . $e->getMessage());
            flash('error', 'Database error occurred. Please try again.');
        }

        // Redirect to clean URL (page 1, no month filter) so new entry is visible
        redirect('progress.php');
    }
endif;
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-6xl mx-auto">
        <h1 class="text-3xl font-extrabold text-gray-900 mb-2">Gym Progress</h1>
        <p class="text-gray-600 mb-8">Track your weight, measurements and progress over time</p>

        <?php if (!$has_active_membership): ?>
            <div class="bg-gradient-to-r from-red-50 to-rose-50 border-l-8 border-red-500 rounded-2xl p-10 mb-12 text-center shadow-lg">
                <h2 class="text-3xl font-bold text-red-800 mb-6">Active Membership Required</h2>
                <p class="text-xl text-gray-800 mb-6">
                    Your membership is inactive or expired.<br>
                    Renew to start tracking your gym progress.
                </p>
                <p class="text-lg text-gray-600 mb-8">
                    Member ID: <strong><?= htmlspecialchars($member['member_id'] ?? 'N/A') ?></strong>
                </p>
                <a href="buy_membership.php" class="inline-block bg-red-600 hover:bg-red-700 text-white px-12 py-5 rounded-2xl font-bold text-xl transition shadow-xl">
                    Renew Membership →
                </a>
            </div>
        <?php else: ?>

            <?php if ($flash): ?>
                <div class="mb-8 p-5 rounded-xl <?= $flash['type'] === 'success' ? 'bg-green-50 border border-green-200 text-green-800' : 'bg-red-50 border border-red-200 text-red-800' ?>">
                    <?= htmlspecialchars($flash['message']) ?>
                </div>
            <?php endif; ?>

            <!-- Weight Trend Chart -->
            <?php if ($show_chart): ?>
                <div class="bg-white rounded-2xl shadow-xl p-6 mb-10 border border-gray-200">
                    <h2 class="text-xl font-bold text-gray-900 mb-5">Weight Trend</h2>
                    <div class="h-80">
                        <canvas id="weightChart"></canvas>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Latest Snapshot -->
            <?php if ($latest): ?>
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-6 mb-10">
                    <div class="bg-gradient-to-br from-blue-50 to-blue-100 p-6 rounded-2xl shadow">
                        <p class="text-sm text-blue-700 font-semibold">Latest Weight</p>
                        <p class="text-3xl font-bold mt-1"><?= $latest['weight'] ? number_format($latest['weight'], 1) . ' kg' : '—' ?></p>
                    </div>
                    <div class="bg-gradient-to-br from-purple-50 to-purple-100 p-6 rounded-2xl shadow">
                        <p class="text-sm text-purple-700 font-semibold">Waist</p>
                        <p class="text-3xl font-bold mt-1"><?= $latest['waist'] ? number_format($latest['waist'], 1) . ' cm' : '—' ?></p>
                    </div>
                    <div class="bg-gradient-to-br from-amber-50 to-amber-100 p-6 rounded-2xl shadow">
                        <p class="text-sm text-amber-700 font-semibold">Chest</p>
                        <p class="text-3xl font-bold mt-1"><?= $latest['chest'] ? number_format($latest['chest'], 1) . ' cm' : '—' ?></p>
                    </div>
                    <div class="bg-gradient-to-br from-emerald-50 to-emerald-100 p-6 rounded-2xl shadow">
                        <p class="text-sm text-emerald-700 font-semibold">Arms</p>
                        <p class="text-3xl font-bold mt-1"><?= $latest['arms'] ? number_format($latest['arms'], 1) . ' cm' : '—' ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Log Button -->
            <div class="flex justify-end mb-8">
                <button onclick="openLogModal()" class="bg-blue-600 hover:bg-blue-700 text-white px-7 py-3 rounded-xl font-semibold shadow-md transition">
                    + Log Today's Progress
                </button>
            </div>

            <!-- Progress History -->
            <div class="bg-white rounded-2xl shadow-xl overflow-hidden border border-gray-200">
                <div class="p-6 border-b bg-gray-50 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-5">
                    <h2 class="text-2xl font-bold text-gray-900">Progress History</h2>
                    <form method="GET" class="flex flex-col sm:flex-row items-center gap-3">
                        <select name="month" class="px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                            <option value="">All Time</option>
                            <?php
                            $now = new DateTime();
                            for ($i = 0; $i < 36; $i++) {
                                $m = clone $now;
                                $m->modify("-$i months");
                                $val = $m->format('Y-m');
                                $lbl = $m->format('F Y');
                                $sel = $filter_month === $val ? ' selected' : '';
                                echo "<option value=\"$val\"$sel>$lbl</option>";
                            }
                            ?>
                        </select>
                        <button type="submit" class="px-5 py-2.5 bg-gray-200 hover:bg-gray-300 rounded-lg transition font-medium">
                            Filter
                        </button>
                    </form>
                </div>

                <?php if (empty($entries)): ?>
                    <div class="p-16 text-center text-gray-500">
                        <p class="text-xl font-medium">No progress entries yet</p>
                        <p class="mt-3">Start logging your measurements today!</p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[800px]">
                            <thead class="bg-gray-100">
                                <tr>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700">Date</th>
                                    <th class="px-6 py-4 text-center text-sm font-semibold text-gray-700">Weight</th>
                                    <th class="px-6 py-4 text-center text-sm font-semibold text-gray-700">Waist</th>
                                    <th class="px-6 py-4 text-center text-sm font-semibold text-gray-700">Chest</th>
                                    <th class="px-6 py-4 text-center text-sm font-semibold text-gray-700">Arms</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700">Notes</th>
                                    <th class="px-6 py-4 text-center text-sm font-semibold text-gray-700">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php foreach ($entries as $entry): ?>
                                    <tr class="hover:bg-gray-50 transition">
                                        <td class="px-6 py-4 text-sm font-medium">
                                            <a href="javascript:void(0)" onclick="openDetailModal(<?= $entry['id'] ?>)"
                                               class="text-blue-600 hover:underline">
                                                <?= date('M j, Y', strtotime($entry['date'])) ?>
                                            </a>
                                        </td>
                                        <td class="px-6 py-4 text-center text-sm">
                                            <?= $entry['weight'] !== null ? number_format($entry['weight'], 1) : '—' ?>
                                        </td>
                                        <td class="px-6 py-4 text-center text-sm">
                                            <?= $entry['waist'] !== null ? number_format($entry['waist'], 1) : '—' ?>
                                        </td>
                                        <td class="px-6 py-4 text-center text-sm">
                                            <?= $entry['chest'] !== null ? number_format($entry['chest'], 1) : '—' ?>
                                        </td>
                                        <td class="px-6 py-4 text-center text-sm">
                                            <?= $entry['arms'] !== null ? number_format($entry['arms'], 1) : '—' ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-600">
                                            <span class="cursor-pointer hover:underline" onclick="openDetailModal(<?= $entry['id'] ?>)">
                                                <?= htmlspecialchars(substr($entry['notes'] ?: '—', 0, 45)) . (strlen($entry['notes'] ?? '') > 45 ? '...' : '') ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            <button onclick="openLogModal(<?= $entry['id'] ?>, '<?= htmlspecialchars($entry['date']) ?>', <?= $entry['weight'] ?? 'null' ?>, <?= $entry['waist'] ?? 'null' ?>, <?= $entry['chest'] ?? 'null' ?>, <?= $entry['arms'] ?? 'null' ?>, `<?= addslashes($entry['notes'] ?? '') ?>`)"
                                                    class="text-indigo-600 hover:text-indigo-800 mr-3 text-lg" title="Edit">✎</button>
                                            <button onclick="confirmDelete(<?= $entry['id'] ?>)"
                                                    class="text-red-600 hover:text-red-800 text-lg" title="Delete">🗑</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($total_pages > 1): ?>
                        <div class="p-6 flex justify-center items-center gap-4 flex-wrap">
                            <?php if ($page > 1): ?>
                                <a href="?page=<?= $page-1 ?>&month=<?= urlencode($filter_month) ?>"
                                   class="px-6 py-2 bg-gray-200 hover:bg-gray-300 rounded-lg transition">← Prev</a>
                            <?php endif; ?>
                            <span class="px-6 py-2 bg-indigo-100 text-indigo-800 rounded-lg font-medium">
                                Page <?= $page ?> / <?= $total_pages ?>
                            </span>
                            <?php if ($page < $total_pages): ?>
                                <a href="?page=<?= $page+1 ?>&month=<?= urlencode($filter_month) ?>"
                                   class="px-6 py-2 bg-gray-200 hover:bg-gray-300 rounded-lg transition">Next →</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<!-- Log / Edit Modal -->
<div id="logModal" class="fixed inset-0 hidden bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg p-8">
        <div class="flex justify-between items-center mb-6">
            <h2 id="modalTitle" class="text-2xl font-bold text-gray-900">Log Progress</h2>
            <button onclick="closeModal('logModal')" class="text-gray-600 hover:text-gray-900 text-3xl font-bold">×</button>
        </div>
        <form method="POST" id="progressForm" onsubmit="return validateProgressForm()">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="id" id="entryId" value="0">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 mb-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Date *</label>
                    <input type="date" name="date" id="dateField" required class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Weight (kg)</label>
                    <input type="number" step="0.1" name="weight" id="weightField" min="20" max="300" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Waist (cm)</label>
                    <input type="number" step="0.1" name="waist" id="waistField" min="40" max="200" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Chest (cm)</label>
                    <input type="number" step="0.1" name="chest" id="chestField" min="60" max="180" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Arms (cm)</label>
                    <input type="number" step="0.1" name="arms" id="armsField" min="20" max="80" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
            </div>

            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-1.5">Notes</label>
                <textarea name="notes" id="notesField" rows="3" placeholder="How you felt today, energy level, observations..." class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"></textarea>
            </div>

            <div class="flex flex-col sm:flex-row justify-end gap-4">
                <button type="button" onclick="closeModal('logModal')" class="px-7 py-3 bg-gray-200 hover:bg-gray-300 rounded-xl font-medium transition w-full sm:w-auto">
                    Cancel
                </button>
                <button type="submit" class="px-7 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold shadow transition w-full sm:w-auto">
                    Save Progress
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Detail Modal -->
<div id="detailModal" class="fixed inset-0 hidden bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg p-8">
        <div class="flex justify-between items-center mb-6">
            <h2 class="text-2xl font-bold text-gray-900">Progress Details</h2>
            <button onclick="closeModal('detailModal')" class="text-gray-600 hover:text-gray-900 text-3xl font-bold">×</button>
        </div>
        <div id="detailContent" class="space-y-4 text-gray-800"></div>
        <div class="mt-8 flex justify-end">
            <button onclick="closeModal('detailModal')" class="px-7 py-3 bg-gray-200 hover:bg-gray-300 rounded-xl font-medium transition">
                Close
            </button>
        </div>
    </div>
</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// ── Modal Controls ───────────────────────────────────────────────
function openModal(id) {
    document.getElementById(id).classList.remove('hidden');
}
function closeModal(id) {
    document.getElementById(id).classList.add('hidden');
}

// ── Open Log/Edit Modal ──────────────────────────────────────────
function openLogModal(id = 0, date = '', weight = '', waist = '', chest = '', arms = '', notes = '') {
    const form = document.getElementById('progressForm');
    const title = document.getElementById('modalTitle');

    form.reset();
    document.getElementById('entryId').value = id;

    if (id > 0) {
        title.textContent = 'Edit Progress Entry';
        document.getElementById('dateField').value = date;
        document.getElementById('weightField').value = weight !== 'null' ? weight : '';
        document.getElementById('waistField').value  = waist  !== 'null' ? waist  : '';
        document.getElementById('chestField').value  = chest  !== 'null' ? chest  : '';
        document.getElementById('armsField').value   = arms   !== 'null' ? arms   : '';
        document.getElementById('notesField').value  = notes  || '';
    } else {
        title.textContent = 'Log Today’s Progress';
        document.getElementById('dateField').value = '<?= $last_date ?>';
    }

    openModal('logModal');
}

// ── Client-side Validation ───────────────────────────────────────
function validateProgressForm() {
    const dateInput = document.getElementById('dateField');
    const today = new Date().toISOString().split('T')[0];

    if (!dateInput.value) {
        alert('Please select a date.');
        return false;
    }
    if (dateInput.value > today) {
        alert('Date cannot be in the future.');
        return false;
    }

    // Optional: require at least one measurement
    const weight = document.getElementById('weightField').value;
    const waist  = document.getElementById('waistField').value;
    const chest  = document.getElementById('chestField').value;
    const arms   = document.getElementById('armsField').value;

    if (!weight && !waist && !chest && !arms) {
        alert('Please enter at least one measurement (weight, waist, chest, or arms).');
        return false;
    }

    return true;
}

// ── Delete Confirmation ──────────────────────────────────────────
function confirmDelete(id) {
    if (confirm('Delete this progress entry? This cannot be undone.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="${id}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// ── Detail Modal Content ─────────────────────────────────────────
function openDetailModal(id) {
    const entries = <?= json_encode($entries, JSON_NUMERIC_CHECK) ?>;
    const entry = entries.find(e => e.id == id);
    if (!entry) return;

    const dateFormatted = new Date(entry.date).toLocaleDateString('en-US', {
        weekday: 'long', year: 'numeric', month: 'long', day: 'numeric'
    });

    document.getElementById('detailContent').innerHTML = `
        <div class="grid grid-cols-2 gap-x-8 gap-y-3 text-sm">
            <div class="font-semibold">Date</div>
            <div>${dateFormatted}</div>
            <div class="font-semibold">Weight</div>
            <div>${entry.weight !== null ? entry.weight + ' kg' : '—'}</div>
            <div class="font-semibold">Waist</div>
            <div>${entry.waist !== null ? entry.waist + ' cm' : '—'}</div>
            <div class="font-semibold">Chest</div>
            <div>${entry.chest !== null ? entry.chest + ' cm' : '—'}</div>
            <div class="font-semibold">Arms</div>
            <div>${entry.arms !== null ? entry.arms + ' cm' : '—'}</div>
        </div>
        <div class="mt-6">
            <div class="font-semibold mb-1.5">Notes</div>
            <p class="text-gray-700 whitespace-pre-wrap">${entry.notes || 'No notes provided.'}</p>
        </div>
    `;
    openModal('detailModal');
}

// ── Weight Trend Chart ───────────────────────────────────────────
<?php if ($show_chart): ?>
const ctx = document.getElementById('weightChart').getContext('2d');
new Chart(ctx, {
    type: 'line',
    data: {
        labels: <?= json_encode($chart_labels) ?>,
        datasets: [{
            label: 'Weight (kg)',
            data: <?= json_encode($chart_weights) ?>,
            borderColor: '#3b82f6',
            backgroundColor: 'rgba(59, 130, 246, 0.15)',
            tension: 0.3,
            fill: true,
            pointBackgroundColor: '#3b82f6',
            pointBorderColor: '#ffffff',
            pointBorderWidth: 2,
            pointHoverRadius: 6,
            pointRadius: 4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            y: {
                beginAtZero: false,
                title: { display: true, text: 'Weight (kg)' }
            },
            x: {
                title: { display: true, text: 'Date' }
            }
        },
        plugins: {
            legend: { display: true, position: 'top' },
            tooltip: { mode: 'index', intersect: false }
        }
    }
});
<?php endif; ?>
</script>

<?php
ob_end_flush();
require '../includes/footer.php';
?>