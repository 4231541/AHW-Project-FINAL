<?php
/**
 * Test OCR upload to see exact error
 */

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "Testing process_ocr_fastapi.php...\n\n";

// Simulate POST request
$_POST['exam_id'] = 59;  // Use existing exam
$_POST['file_id'] = 999;  // Test file ID
$_POST['ocr_mode'] = 'balanced';

// Create a test file
$test_zip = __DIR__ . '/uploads/test.zip';
if (!file_exists($test_zip)) {
    echo "Creating test ZIP file...\n";
    $zip = new ZipArchive();
    if ($zip->open($test_zip, ZipArchive::CREATE) === TRUE) {
        $zip->addFromString('test.txt', 'test content');
        $zip->close();
        echo "Test ZIP created\n";
    }
}

$_FILES['file'] = [
    'name' => 'test.zip',
    'type' => 'application/zip',
    'tmp_name' => $test_zip,
    'error' => 0,
    'size' => filesize($test_zip)
];

// Start session
session_start();
$_SESSION['user_id'] = 1;  // Fake login

echo "\nIncluding process_ocr_fastapi.php...\n";
echo "==========================================\n\n";

// Capture output
ob_start();
try {
    include __DIR__ . '/api/process_ocr_fastapi.php';
    $output = ob_get_clean();
    echo "Output:\n$output\n";
} catch (Exception $e) {
    $output = ob_get_clean();
    echo "Error output:\n$output\n";
    echo "\nException: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
}
?>
