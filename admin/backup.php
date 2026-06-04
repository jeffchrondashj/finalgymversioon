<?php
session_start();

// ────────────────────────────────────────────────
// ADMIN CHECK
// ────────────────────────────────────────────────
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    die("Access denied. Admin only.");
}

// ────────────────────────────────────────────────
// CONFIG
// ────────────────────────────────────────────────
date_default_timezone_set('Asia/Manila');

$host   = 'localhost';
$db     = 'u847017593_gym_db12312312';
$user   = 'u847017593_nglhub2025';
$pass   = '2r@L1;Z+^W';
$charset = 'utf8mb4';

$backupDir = __DIR__ . '/backups';
$stateFile = __DIR__ . '/last_backup.json';

if (!is_dir($backupDir)) {
    mkdir($backupDir, 0755, true);
}

$messages = [];

// ────────────────────────────────────────────────
// HELPERS
// ────────────────────────────────────────────────
function loadLastBackupTimes() {
    global $stateFile;
    if (file_exists($stateFile)) {
        $json = @file_get_contents($stateFile);
        $data = json_decode($json ?: '{}', true);
        return is_array($data) ? $data : [];
    }
    return [];
}

function saveLastBackupTimes(array $data) {
    global $stateFile;
    @file_put_contents($stateFile, json_encode($data, JSON_PRETTY_PRINT));
}

// Keep only the newest N backup files
function cleanupOldBackups(int $keep = 15): int {
    global $backupDir;
    $files = glob($backupDir . '/*.sql');
    if (count($files) <= $keep) return 0;

    // Sort by modification time DESC (newest first)
    usort($files, fn($a,$b) => filemtime($b) - filemtime($a));

    $toDelete = array_slice($files, $keep);
    $deleted = 0;

    foreach ($toDelete as $f) {
        if (@unlink($f)) $deleted++;
    }

    return $deleted;
}

// ────────────────────────────────────────────────
// BACKUP CREATION LOGIC (used by both auto & manual)
// ────────────────────────────────────────────────
function createBackup(string $prefix, string $daySuffix = ''): string {
    global $host, $db, $user, $pass, $charset, $backupDir;

    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=$charset", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

    $dump  = "-- Backup ($prefix) of database `$db`\n";
    $dump .= "-- Generated: " . date('Y-m-d H:i:s P') . "\n\n";
    $dump .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

    foreach ($tables as $table) {
        $dump .= "DROP TABLE IF EXISTS `$table`;\n";

        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_ASSOC);
        $dump .= $create['Create Table'] . ";\n\n";

        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
        if ($rows) {
            foreach ($rows as $row) {
                $cols = array_map(fn($c) => "`$c`", array_keys($row));
                $vals = array_map(
                    fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v),
                    array_values($row)
                );
                $dump .= "INSERT INTO `$table` (" . implode(", ", $cols) . ") VALUES (" . implode(", ", $vals) . ");\n";
            }
            $dump .= "\n";
        }
    }

    $dump .= "SET FOREIGN_KEY_CHECKS=1;\n";

    $filename = $backupDir . "/{$prefix}{$daySuffix}_" . date('Y-m-d_H-i-s') . ".sql";
    file_put_contents($filename, $dump);

    // Clean up old files after successful backup
    $deleted = cleanupOldBackups(15);

    return basename($filename) . ($deleted ? " (cleaned $deleted old backups)" : "");
}

// ────────────────────────────────────────────────
// AUTO + CATCH-UP BACKUPS
// ────────────────────────────────────────────────
$now       = new DateTime();
$today     = $now->format('Y-m-d');
$currentHM = $now->format('H:i');

$lastRuns  = loadLastBackupTimes();
$didBackup = false;

$slots = [
    '00' => ['label' => 'midnight', 'time' => '00:00'],
    '12' => ['label' => 'noon',    'time' => '12:00'],
];

foreach ($slots as $key => $slot) {
    $targetHM = $slot['time'];
    $label    = $slot['label'];

    for ($daysBack = 0; $daysBack <= 7; $daysBack++) {
        $checkDateObj = clone $now;
        $checkDateObj->modify("-$daysBack days");
        $checkDay = $checkDateObj->format('Y-m-d');

        // Already done?
        if (isset($lastRuns[$checkDay][$key])) continue;

        // Should have already happened?
        $shouldHaveRun = ($checkDay < $today) || ($checkDay === $today && $currentHM >= $targetHM);
        if (!$shouldHaveRun) continue;

        // Perform backup
        try {
            $suffix = ($checkDay < $today) ? '-catchup' : '';
            $filename = createBackup("auto_{$label}", $suffix);
            $lastRuns[$checkDay][$key] = date('Y-m-d H:i:s') . ($suffix ? ' (catch-up)' : '');
            $didBackup = true;
            $when = $suffix ? "for $checkDay (catch-up)" : "today";
            $messages[] = "Auto $label backup $when → $filename";
        } catch (Exception $e) {
            $messages[] = "Auto backup failed ($label, $checkDay): " . $e->getMessage();
        }
    }
}

if ($didBackup) {
    saveLastBackupTimes($lastRuns);
}

// ────────────────────────────────────────────────
// MANUAL BACKUP
// ────────────────────────────────────────────────
if (isset($_POST['create_backup'])) {
    try {
        $filename = createBackup('manual');
        $messages[] = "Manual backup created → $filename";
    } catch (Exception $e) {
        $messages[] = "Manual backup failed: " . $e->getMessage();
    }
}

// ────────────────────────────────────────────────
// DELETE SINGLE BACKUP
// ────────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $file = basename($_GET['delete']);
    $path = $backupDir . '/' . $file;

    if (file_exists($path) && is_file($path) && preg_match('/\.sql$/i', $file)) {
        if (@unlink($path)) {
            $messages[] = "Deleted: $file";
        } else {
            $messages[] = "Failed to delete: $file";
        }
    } else {
        $messages[] = "Invalid or missing file";
    }
}

// ────────────────────────────────────────────────
// LIST BACKUPS
// ────────────────────────────────────────────────
$backups = glob($backupDir . '/*.sql') ?: [];
usort($backups, fn($a,$b) => filemtime($b) - filemtime($a)); // newest first
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Backup Manager</title>
  <style>
    :root {
      --primary: #0066cc;
      --success: #28a745;
      --danger:  #dc3545;
      --light:   #f8f9fa;
      --gray:    #6c757d;
    }
    body {
      font-family: system-ui, -apple-system, sans-serif;
      background: #f5f7fa;
      color: #333;
      margin: 0;
      padding: 2rem 1rem;
      line-height: 1.6;
    }
    .container {
      max-width: 1100px;
      margin: 0 auto;
    }
    h1, h2, h3 { color: #222; }
    .card {
      background: white;
      border-radius: 10px;
      box-shadow: 0 2px 10px rgba(0,0,0,0.08);
      padding: 1.8rem;
      margin-bottom: 2rem;
    }
    .msg {
      padding: 1rem 1.4rem;
      margin: 0.8rem 0;
      border-radius: 8px;
      font-weight: 500;
    }
    .success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
    .error   { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    .note {
      background: #fff3cd;
      color: #856404;
      padding: 1rem;
      border-radius: 8px;
      margin: 1.5rem 0;
      font-size: 0.95rem;
    }
    button {
      background: var(--primary);
      color: white;
      border: none;
      padding: 0.9rem 1.8rem;
      font-size: 1.05rem;
      border-radius: 6px;
      cursor: pointer;
      transition: background 0.2s;
    }
    button:hover { background: #0056b3; }
    table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 1.5rem;
    }
    th, td {
      padding: 12px 14px;
      text-align: left;
      border-bottom: 1px solid #e9ecef;
    }
    th {
      background: #e9ecef;
      font-weight: 600;
      color: #495057;
    }
    tr:hover { background: #f8f9fa; }
    .actions a {
      color: var(--primary);
      text-decoration: none;
      margin-right: 0.8rem;
    }
    .actions a.delete {
      color: var(--danger);
    }
    .actions a:hover { text-decoration: underline; }
    .small { color: #6c757d; font-size: 0.9rem; }
  </style>
</head>
<body>

<div class="container">

  <h1>Backup Manager</h1>

  <div class="note">
    Automatic backups at <strong>00:00</strong> & <strong>12:00</strong> Manila time<br>
    Missed backups are caught up (up to 7 days back)<br>
    <strong>Keeps only the newest 15 backups</strong> — older ones are deleted automatically
  </div>

  <?php if ($messages): ?>
    <?php foreach ($messages as $msg): ?>
      <div class="msg <?= strpos($msg, 'failed') !== false || strpos($msg, 'Cannot') !== false || strpos($msg, 'Invalid') !== false ? 'error' : 'success' ?>">
        <?= htmlspecialchars($msg) ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <div class="card">
    <form method="post">
      <button type="submit" name="create_backup">Create Manual Backup Now</button>
    </form>
  </div>

  <div class="card">
    <h3>Backup Files (newest first – max 15 kept)</h3>

    <?php if ($backups): ?>
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Filename</th>
          <th>Size</th>
          <th>Created / Modified</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($backups as $i => $filePath): ?>
        <?php
          $name = basename($filePath);
          $size = round(filesize($filePath) / 1024, 1) . ' KB';
          $date = date('Y-m-d H:i:s', filemtime($filePath));
        ?>
        <tr>
          <td><?= $i + 1 ?></td>
          <td><?= htmlspecialchars($name) ?></td>
          <td><?= $size ?></td>
          <td><?= $date ?></td>
          <td class="actions">
            <a href="backups/<?= urlencode($name) ?>" download>Download</a>
            <a href="?delete=<?= urlencode($name) ?>" class="delete"
               onclick="return confirm('Really delete this backup?')">Delete</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php else: ?>
      <p class="small"><em>No backup files found yet.</em></p>
    <?php endif; ?>
  </div>

</div>

</body>
</html>