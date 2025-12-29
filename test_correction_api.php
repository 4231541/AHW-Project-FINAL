<?php
/**
 * Debug Script: Test get_student_correction API
 */

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Start session to simulate logged-in user
session_start();
$_SESSION['user_id'] = 1; // Simulate logged in user

require_once __DIR__ . '/config.php';

echo "=== TESTING get_student_correction.php API ===\n\n";

$pdo = getDBConnection();

// Get a student with OCR data
$stmt = $pdo->query("
    SELECT s.id, s.student_id, s.full_name, ep.id as paper_id, ep.ocr_output_dir
    FROM students s
    JOIN exam_papers ep ON s.id = ep.student_id
    WHERE ep.ocr_output_dir IS NOT NULL
    LIMIT 1
");
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    echo "❌ No students with OCR data found!\n";
    exit(1);
}

echo "Found student:\n";
echo "  DB ID: {$student['id']}\n";
echo "  Student ID: {$student['student_id']}\n";
echo "  Name: {$student['full_name']}\n";
echo "  Paper ID: {$student['paper_id']}\n";
echo "  OCR Dir: {$student['ocr_output_dir']}\n\n";

// Simulate API call
echo "Simulating API call: api/get_student_correction.php?student_id={$student['id']}\n\n";

$_GET['student_id'] = $student['id'];

// Include the API file
ob_start();
include __DIR__ . '/api/get_student_correction.php';
$response = ob_get_clean();

echo "API Response:\n";
echo $response . "\n\n";

// Parse and display
$data = json_decode($response, true);
if ($data && isset($data['ok']) && $data['ok']) {
    echo "✅ API returned success!\n";
    echo "Papers count: " . count($data['papers']) . "\n";
    if (count($data['papers']) > 0) {
        $paper = $data['papers'][0];
        echo "\nFirst paper details:\n";
        echo "  Exam: {$paper['exam_name']}\n";
        echo "  OCR Output Dir: " . ($paper['ocr_output_dir'] ?? 'NOT SET') . "\n";
        echo "  Questions count: " . count($paper['questions']) . "\n";
        
        if (count($paper['questions']) > 0) {
            echo "\nFirst question:\n";
            $q = $paper['questions'][0];
            echo "  Question #: {$q['question_number']}\n";
            echo "  Student Answer: " . substr($q['student_answer'], 0, 50) . "...\n";
            echo "  Score: {$q['score']}\n";
        }
    }
} else {
    echo "❌ API returned error!\n";
    if ($data && isset($data['error'])) {
        echo "Error: {$data['error']}\n";
    }
}

echo "\n=== TEST COMPLETE ===\n";
?>
