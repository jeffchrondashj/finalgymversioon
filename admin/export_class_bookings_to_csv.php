<?php
/**
 * Export Class Bookings to CSV - With Totals, Monthly Summary & Approved By
 * Standalone export file
 * Updated: January 11, 2026
 */

session_start();

if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    header('HTTP/1.1 403 Forbidden');
    die("Access denied. Admin/Staff access required.");
}

require_once '../config/database.php';

// ── Get & normalize filters ────────────────────────────────────────────────
$filters = [
    'search'         => trim($_GET['search'] ?? ''),
    'status'         => $_GET['status']         ?? 'all',
    'payment_method' => $_GET['payment_method'] ?? 'all',
    'date_from'      => $_GET['date_from']      ?? date('Y-m-01'),
    'date_to'        => $_GET['date_to']        ?? date('Y-m-d'),
];

// ── Build WHERE clause ─────────────────────────────────────────────────────
$where = "1=1";
$params = [];

if ($filters['status'] !== 'all') {
    $where .= " AND cb.status = ?";
    $params[] = $filters['status'];
}

if ($filters['payment_method'] !== 'all') {
    $where .= " AND cb.payment_method = ?";
    $params[] = $filters['payment_method'];
}

if ($filters['search'] !== '') {
    $like = "%{$filters['search']}%";
    $where .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? 
                     OR u.member_id LIKE ? OR gc.name LIKE ?)";
    $params = array_merge($params, [$like, $like, $like, $like]);
}

if ($filters['date_from']) {
    $where .= " AND gc.schedule_date >= ?";
    $params[] = $filters['date_from'];
}
if ($filters['date_to']) {
    $where .= " AND gc.schedule_date <= ?";
    $params[] = $filters['date_to'];
}

// ── Fetch data ─────────────────────────────────────────────────────────────
try {
    $stmt = $pdo->prepare("
        SELECT 
            cb.booked_at,
            CONCAT(u.first_name, ' ', u.last_name) AS member_name,
            u.member_id,
            gc.name AS class_name,
            gc.schedule_date,
            gc.start_time,
            gc.end_time,
            gc.instructor,
            cb.amount,
            cb.payment_method,
            cb.status,
            cb.paymongo_payment_id,
            COALESCE(CONCAT(a.first_name, ' ', a.last_name), 'Auto / System') AS approved_by
        FROM class_bookings cb
        JOIN gym_classes gc ON cb.class_id = gc.id
        JOIN users u ON cb.user_id = u.id
        LEFT JOIN users a ON cb.approved_by = a.id
        WHERE $where
        ORDER BY cb.booked_at ASC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    header('Content-Type: text/plain; charset=utf-8');
    http_response_code(500);
    die("Database error: " . $e->getMessage());
}

if (empty($rows)) {
    header('Content-Type: text/plain; charset=utf-8');
    die("No class bookings found for the selected filters.");
}

// ── Calculate totals & monthly summary ─────────────────────────────────────
$total_bookings = count($rows);
$total_revenue  = array_sum(array_column($rows, 'amount'));

$monthly = [];
foreach ($rows as $row) {
    $month_key = date('Y-m', strtotime($row['schedule_date']));
    $month_name = date('F Y', strtotime($row['schedule_date']));

    if (!isset($monthly[$month_key])) {
        $monthly[$month_key] = [
            'month' => $month_name,
            'count' => 0,
            'revenue' => 0
        ];
    }

    $monthly[$month_key]['count']++;
    $monthly[$month_key]['revenue'] += (float)$row['amount'];
}

ksort($monthly);

// ── Prepare filename ───────────────────────────────────────────────────────
$filename = 'class_bookings_export';
if ($filters['date_from'] && $filters['date_to']) {
    $filename .= "_{$filters['date_from']}_to_{$filters['date_to']}";
}
$filename .= '_' . date('Y-m-d_His') . '.csv';

// ── CSV Headers ────────────────────────────────────────────────────────────
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-cache, no-store, must-revalidate');
echo "\xEF\xBB\xBF"; // UTF-8 BOM

$output = fopen('php://output', 'w');

// ── Report Header ──────────────────────────────────────────────────────────
fputcsv($output, ['CLASS BOOKINGS PAYMENT HISTORY EXPORT']);
fputcsv($output, ['Date Range', $filters['date_from'] . '  →  ' . $filters['date_to']]);
fputcsv($output, ['Search Term', $filters['search'] ?: '(none)']);
fputcsv($output, ['Status Filter', $filters['status']]);
fputcsv($output, ['Payment Method', $filters['payment_method']]);
fputcsv($output, ['Generated', date('Y-m-d H:i:s P')]);
fputcsv($output, []);

// ── Monthly Summary ────────────────────────────────────────────────────────
fputcsv($output, ['MONTHLY SUMMARY']);
fputcsv($output, ['Month', 'Bookings', 'Revenue (PHP)']);

foreach ($monthly as $m) {
    fputcsv($output, [
        $m['month'],
        $m['count'],
        number_format($m['revenue'], 2, '.', '')
    ]);
}

fputcsv($output, [
    'GRAND TOTAL',
    $total_bookings,
    number_format($total_revenue, 2, '.', '')
]);
fputcsv($output, []);

// ── Detailed Transactions Header ───────────────────────────────────────────
fputcsv($output, ['DETAILED BOOKINGS']);
fputcsv($output, [
    'Booked At',
    'Member Name',
    'Member ID',
    'Class Name',
    'Schedule Date',
    'Time',
    'Instructor',
    'Amount (PHP)',
    'Payment Method',
    'Status',
    'PayMongo ID',
    'Approved By'
]);

// ── Data Rows ──────────────────────────────────────────────────────────────
foreach ($rows as $row) {
    $time_range = date('g:i A', strtotime($row['start_time'])) . ' – ' .
                  date('g:i A', strtotime($row['end_time']));

    fputcsv($output, [
        date('Y-m-d H:i:s', strtotime($row['booked_at'])),
        $row['member_name'],
        $row['member_id'] ?? '-',
        $row['class_name'],
        date('Y-m-d', strtotime($row['schedule_date'])),
        $time_range,
        $row['instructor'] ?? '-',
        number_format($row['amount'], 2, '.', ''),
        $row['payment_method'] === 'online' ? 'Online (PayMongo)' : 'Cash',
        ucfirst($row['status']),
        $row['paymongo_payment_id'] ?? '-',
        $row['approved_by']
    ]);
}

fclose($output);
exit;