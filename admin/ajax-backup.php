<?php
session_start();
header('Content-Type: application/json');
date_default_timezone_set('Asia/Manila');

// =======================
// ADMIN CHECK
// =======================
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

// =======================
// CONFIG
$host    = 'localhost';
$db      = 'u847017593_gym_db12312312';
$user    = 'u847017593_nglhub2025';
$pass    = '2r@L1;Z+^W';
$charset = 'utf8mb4';

$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0755, true);
}

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=$charset", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    echo json_encode(['ok' => false, 'message' => 'DB connection failed']);
    exit;
}

// =======================
// BACKUP FUNCTION
// =======================
function createBackup($pdo, $db, $backupDir, $prefix = 'auto_')
{
    $timestamp = date('Y-m-d_H-i-s');
    $fileName  = $prefix . $timestamp . '.sql';
    $filePath  = $backupDir . '/' . $fileName;

    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

    $sql  = "-- Backup of `$db`\n";
    $sql .= "-- Created: " . date('Y-m-d H:i:s') . "\n\n";
    $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

    foreach ($tables as $table) {

        $sql .= "DROP TABLE IF EXISTS `$table`;\n";

        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_ASSOC);
        $sql .= $create['Create Table'] . ";\n\n";

        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $columns = array_map(fn($c) => "`$c`", array_keys($row));
            $values  = array_map(function ($v) use ($pdo) {
                return is_null($v) ? 'NULL' : $pdo->quote($v);
            }, array_values($row));

            $sql .= "INSERT INTO `$table` (" .
                implode(',', $columns) .
                ") VALUES (" .
                implode(',', $values) .
                ");\n";
        }

        $sql .= "\n";
    }

    $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

    file_put_contents($filePath, $sql);

    return $fileName;
}

// =======================
// AUTO LOGIC
// =======================

$existingBackups = glob($backupDir . '/*.sql');

// 1️⃣ FORCE IF NO BACKUP EXISTS
if (!$existingBackups) {
    $file = createBackup($pdo, $db, $backupDir, 'auto_initial_');
    echo json_encode(['ok' => true, 'type' => 'initial', 'file' => $file]);
    exit;
}

// 2️⃣ SCHEDULED 12AM & 12PM
$currentHour = date('H');
$currentDate = date('Y-m-d');

if (in_array($currentHour, ['00', '12'])) {

    $pattern = $backupDir . "/auto_{$currentDate}_{$currentHour}_*.sql";
    $hourBackup = glob($pattern);

    if (!$hourBackup) {
        $file = createBackup($pdo, $db, $backupDir, "auto_{$currentDate}_{$currentHour}_");
        echo json_encode(['ok' => true, 'type' => 'scheduled', 'file' => $file]);
        exit;
    }
}

echo json_encode(['ok' => false, 'message' => 'No backup needed']);
