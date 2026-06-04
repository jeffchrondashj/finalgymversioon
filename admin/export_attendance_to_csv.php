<?php
/**
 * Export Attendance Records to CSV
 * With monthly summary & totals
 */

session_start();

if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'])) {
    die("Access denied.");
}

require_once '../config/database.php';

date_default_timezone_set('Asia/Manila');

// ── Filters ────────────────────────────────────────────────────────────────
$start_date   = $_GET['start_date']   ?? date('Y-m-d', strtotime('-30 days'));
$end_date     = $_GET['end_date']     ?? date('Y-m-d');
$search       = trim($_GET['search'] ?? '');
$plan_filter  = $_GET['plan']         ?? 'all';

// Build WHERE
$where = "DATE(a.check_in) BETWEEN ? AND ?";
$params = [$start_date, $end_date];

if ($search !== '') {
    $like = "%$search%";
    $where .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.member_id LIKE ?)";
    $params = array_merge($params, [$like, $like, $like]);
}

if ($plan_filter !== 'all') {
    $where .= " AND m.plan_id = ?";
    $params[] = $plan_filter;
}

// ── Fetch records ──────────────────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT 
        a.check_in, a.check_out,
        u.member_id,
        CONCAT(u.first_name, ' ', u.last_name) AS member_name,
        u.membership_category,
        p.display_name AS plan_name
    FROM attendance a
    JOIN memberships m ON a.member_id = m.id
    JOIN users u ON m.user_id = u.id
    JOIN membership_plans p ON m.plan_id = p.id
    WHERE $where
    ORDER BY a.check_in ASC
");
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($rows)) {
    die("No attendance records found.");
}

// ── Calculate statistics ──────────────────────────────────────────────────
$total_checkins = count($rows);
$monthly = [];

foreach ($rows as $row) {
    $month_key = date('Y-m', strtotime($row['check_in']));
    $month_name = date('F Y', strtotime($row['check_in']));

    $monthly[$month_key] = $monthly[$month_key] ?? [
        'month' => $month_name,
        'count' => 0
    ];
    $monthly[$month_key]['count']++;
}

ksort($monthly);

// ── CSV Output ─────────────────────────────────────────────────────────────
$filename = "attendance_{$start_date}_to_{$end_date}_" . date('Ymd_His') . ".csv";

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
echo "\xEF\xBB\xBF"; // UTF-8 BOM

$output = fopen('php://output', 'w');

// Report info
fputcsv($output, ['GYM ATTENDANCE EXPORT']);
fputcsv($output, ['Period', "$start_date  →  $end_date"]);
fputcsv($output, ['Search', $search ?: '(none)']);
fputcsv($output, ['Plan Filter', $plan_filter === 'all' ? 'All Plans' : $plan_filter]);
fputcsv($output, ['Generated', date('Y-m-d H:i:s')]);
fputcsv($output, []);

// Monthly summary
fputcsv($output, ['MONTHLY SUMMARY']);
fputcsv($output, ['Month', 'Check-ins']);

foreach ($monthly as $m) {
    fputcsv($output, [$m['month'], $m['count']]);
}

fputcsv($output, ['TOTAL CHECK-INS', $total_checkins]);
fputcsv($output, []);

// Detailed header
fputcsv($output, ['DETAILED ATTENDANCE']);
fputcsv($output, [
    'Check-in Time',
    'Check-out Time',
    'Member Name',
    'Member ID',
    'Membership Category',
    'Plan',
    'Duration'
]);

// Data rows
foreach ($rows as $row) {
    $check_in = new DateTime($row['check_in']);
    $check_out = $row['check_out'] ? new DateTime($row['check_out']) : null;
    $duration = $check_out ? $check_in->diff($check_out)->format('%H:%I:%S') : 'Still in gym';

    fputcsv($output, [
        $check_in->format('Y-m-d H:i:s'),
        $check_out ? $check_out->format('Y-m-d H:i:s') : '—',
        $row['member_name'],
        $row['member_id'] ?? '—',
        ucfirst($row['membership_category'] ?? '—'),
        $row['plan_name'],
        $duration
    ]);
}

fclose($output);
exit;