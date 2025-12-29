<?php
/**
 * Quick Solution: Process OCR Asynchronously
 * This endpoint starts OCR processing in the background and returns immediately
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../logs/php_errors.log');

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit();
}

$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON input']);
    exit();
}

$exam_id = $data['exam_id'] ?? null;
$file_id = $data['file_id'] ?? null;

if (!$exam_id || !$file_id) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing exam_id or file_id']);
    exit();
}

// Create a processing status file
$status_file = __DIR__ . '/../uploads/ocr_processing_' . $exam_id . '_' . $file_id . '.json';
file_put_contents($status_file, json_encode([
    'status' => 'processing',
    'exam_id' => $exam_id,
    'file_id' => $file_id,
    'started_at' => date('Y-m-d H:i:s'),
    'message' => 'OCR processing started. This may take 3-5 minutes.'
]));

// Start OCR processing in background using PowerShell
$script_path = __DIR__ . '/process_ocr_fastapi.php';
$command = 'powershell -Command "Start-Process php -ArgumentList \'' . $script_path . '\' -WindowStyle Hidden -RedirectStandardInput NUL"';

// Alternative: use PHP exec with nohup-like behavior
$php_exe = PHP_BINARY;
$log_file = __DIR__ . '/../logs/ocr_background_' . $exam_id . '_' . $file_id . '.log';

// Prepare data file for background process
$data_file = __DIR__ . '/../uploads/ocr_request_' . $exam_id . '_' . $file_id . '.json';
file_put_contents($data_file, json_encode($data));

// Windows background execution
if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
    $cmd = 'start /B "" "' . $php_exe . '" "' . __DIR__ . '/process_ocr_background.php" "' . $data_file . '" > "' . $log_file . '" 2>&1';
    pclose(popen($cmd, 'r'));
} else {
    // Linux/Mac background execution
    $cmd = $php_exe . ' ' . __DIR__ . '/process_ocr_background.php ' . escapeshellarg($data_file) . ' > ' . $log_file . ' 2>&1 &';
    exec($cmd);
}

// Return immediately
echo json_encode([
    'ok' => true,
    'message' => 'OCR processing started in background. Please wait 3-5 minutes and refresh the page.',
    'status_file' => basename($status_file),
    'exam_id' => $exam_id,
    'file_id' => $file_id,
    'estimated_time' => '3-5 minutes'
]);
?>
