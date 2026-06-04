<?php
/**
 * Export Membership Payments to CSV - With Totals & Monthly Summary
 * Standalone export script
 * Updated: January 11, 2026
 */

session_start();

// Security check
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    header('HTTP/1.1 403 Forbidden');
    die("Access denied. You must be logged in as admin or staff.");
}

require_once '../config/database.php';

// ── Get filters ────────────────────────────────────────────────────────────
$filters = [
    'search'         => trim($_GET['search'] ?? ''),
    'status'         => $_GET['status']         ?? 'all',
    'payment_method' => $_GET['payment_method'] ?? 'all',
    'category'       => $_GET['category']       ?? 'all',
    'date_from'      => $_GET['date_from']      ?? '',
    'date_to'        => $_GET['date_to']        ?? '',
];

// Default to current month if no dates
if (empty($filters['date_from']) && empty($filters['date_to'])) {
    $filters['date_from'] = date('Y-m-01');
    $filters['date_to']   = date('Y-m-d');
}

// ── Build WHERE clause ─────────────────────────────────────────────────────
$where  = "1=1";
$params = [];

if ($filters['status'] !== 'all') {
    $where .= " AND mr.status = ?";
    $params[] = $filters['status'];
}

if ($filters['payment_method'] !== 'all') {
    $where .= " AND mr.payment_method = ?";
    $params[] = $filters['payment_method'];
}

if ($filters['category'] !== 'all') {
    $where .= " AND u.membership_category = ?";
    $params[] = $filters['category'];
}

if ($filters['search'] !== '') {
    $like = "%{$filters['search']}%";
    $where .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? 
                     OR u.email LIKE ? OR u.member_id LIKE ? OR p.name LIKE ?)";
    $params = array_merge($params, [$like, $like, $like, $like, $like]);
}

if ($filters['date_from']) {
    $where .= " AND DATE(mr.requested_at) >= ?";
    $params[] = $filters['date_from'];
}
if ($filters['date_to']) {
    $where .= " AND DATE(mr.requested_at) <= ?";
    $params[] = $filters['date_to'];
}

// ── Fetch all matching records ─────────────────────────────────────────────
try {
    $stmt = $pdo->prepare("
        SELECT 
            mr.requested_at,
            CONCAT(u.first_name, ' ', u.last_name) AS member_name,
            u.member_id,
            u.email,
            p.name AS plan_name,
            u.membership_category,
            mr.amount,
            mr.payment_method,
            mr.status,
            COALESCE(CONCAT(a.first_name, ' ', a.last_name), 'Auto (PayMongo)') AS approved_by
        FROM membership_requests mr
        JOIN users u ON mr.user_id = u.id
        JOIN membership_plans p ON mr.plan_id = p.id
        LEFT JOIN users a ON mr.approved_by = a.id
        WHERE $where
        ORDER BY mr.requested_at ASC
    ");

    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    header('Content-Type: text/plain; charset=utf-8');
    http_response_code(500);
    die("Database error: " . $e->getMessage());
}

if (empty($rows)) {
    header('Content-Type: text/plain; charset=utf-8');
    die("No transactions found matching the selected filters.");
}

// ── Calculate totals & monthly summary ─────────────────────────────────────
$total_amount = 0;
$monthly_summary = [];

foreach ($rows as $row) {
    $total_amount += (float)$row['amount'];
    
    $month_key = date('Y-m', strtotime($row['requested_at']));
    $month_name = date('F Y', strtotime($row['requested_at']));
    
    if (!isset($monthly_summary[$month_key])) {
        $monthly_summary[$month_key] = [
            'month' => $month_name,
            'total' => 0,
            'count' => 0
        ];
    }
    
    $monthly_summary[$month_key]['total'] += (float)$row['amount'];
    $monthly_summary[$month_key]['count']++;
}

// Sort months chronologically
ksort($monthly_summary);

// ── Prepare filename ───────────────────────────────────────────────────────
$filename = 'membership_payments_with_summary';
if ($filters['date_from'] && $filters['date_to']) {
    $filename .= "_{$filters['date_from']}_to_{$filters['date_to']}";
}
$filename .= '_' . date('Y-m-d_His') . '.csv';

// ── Send CSV headers ───────────────────────────────────────────────────────
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-cache, no-store, must-revalidate');
echo "\xEF\xBB\xBF"; // UTF-8 BOM

$output = fopen('php://output', 'w');

// ── 1. Title / Report Info ─────────────────────────────────────────────────
fputcsv($output, ['MEMBERSHIP PAYMENT REPORT']);
fputcsv($output, ['Date Range:', $filters['date_from'] . ' to ' . $filters['date_to']]);
fputcsv($output, ['Generated:', date('Y-m-d H:i:s')]);
fputcsv($output, []); // empty line

// ── 2. Monthly Summary ─────────────────────────────────────────────────────
fputcsv($output, ['MONTHLY SUMMARY']);
fputcsv($output, ['Month', 'Transaction Count', 'Total Amount (PHP)']);

foreach ($monthly_summary as $month) {
    fputcsv($output, [
        $month['month'],
        $month['count'],
        number_format($month['total'], 2, '.', '')
    ]);
}

fputcsv($output, ['GRAND TOTAL', count($rows), number_format($total_amount, 2, '.', '')]);
fputcsv($output, []); // separator

// ── 3. Detailed Transactions Header ────────────────────────────────────────
fputcsv($output, ['DETAILED TRANSACTIONS']);
fputcsv($output, [
    'Date & Time',
    'Member Name',
    'Member ID',
    'Email',
    'Membership Plan',
    'Category',
    'Amount (PHP)',
    'Payment Method',
    'Status',
    'Approved By'
]);

// ── 4. Detailed rows ───────────────────────────────────────────────────────
foreach ($rows as $row) {
    fputcsv($output, [
        date('Y-m-d H:i:s', strtotime($row['requested_at'])),
        $row['member_name'],
        $row['member_id'] ?? '-',
        $row['email'] ?? '-',
        $row['plan_name'] ?? '-',
        $row['membership_category'] ?? '-',
        number_format($row['amount'], 2, '.', ''),
        $row['payment_method'] === 'paymongo' ? 'Online (PayMongo)' : 'Cash',
        ucfirst($row['status']),
        $row['approved_by']
    ]);
}

fclose($output);
exit;