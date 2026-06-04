<?php
// view_receipt.php
// Secure receipt file viewer (images & PDFs)

date_default_timezone_set('Asia/Manila');

// Get filename (only basename to prevent path traversal)
$file = isset($_GET['file']) ? basename($_GET['file']) : '';

if (!$file) {
    http_response_code(400);
    exit('Invalid file.');
}

$path = __DIR__ . '/../uploads/receipts/' . $file;

// Ensure file exists
if (!file_exists($path)) {
    http_response_code(404);
    exit('File not found.');
}

// Determine MIME type
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = finfo_file($finfo, $path);
finfo_close($finfo);

// Allowed types (images + PDF)
$allowed = [
    'image/jpeg',
    'image/png',
    'application/pdf'
];

if (!in_array($mime, $allowed, true)) {
    http_response_code(403);
    exit('Unsupported file type.');
}

// Serve file
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . $file . '"');
header('Cache-Control: public, max-age=86400');

readfile($path);
exit; 