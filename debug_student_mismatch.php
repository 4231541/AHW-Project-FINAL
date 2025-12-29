<?php
/**
 * Debug: Check student ID mismatch issue
 */

ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/config.php';

echo "=== INVESTIGATING STUDENT ID MISMATCH ===\n\n";

$pdo = getDBConnection();

// Check all students
$stmt = $pdo->query("SELECT id, student_id, full_name FROM students ORDER BY id");
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "All students in database:\n";
foreach ($students as $s) {
    echo "  DB ID: {$s['id']}, Student ID: {$s['student_id']}, Name: {$s['full_name']}\n";
}

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

// Check exam papers and their student assignments
$stmt = $pdo->query("
    SELECT 
        ep.id as paper_id,
        ep.student_id as student_db_id,
        s.student_id as student_number,
        s.full_name,
        ep.ocr_output_dir,
        ep.paper_file_path
    FROM exam_papers ep
    JOIN students s ON ep.student_id = s.id
    WHERE ep.ocr_output_dir IS NOT NULL
    ORDER BY ep.id DESC
    LIMIT 10
");

$papers = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Exam papers and their student assignments:\n";
foreach ($papers as $p) {
    echo "\nPaper ID: {$p['paper_id']}\n";
    echo "  Assigned to Student DB ID: {$p['student_db_id']}\n";
    echo "  Student Number: {$p['student_number']}\n";
    echo "  Student Name: {$p['full_name']}\n";
    echo "  OCR Dir: {$p['ocr_output_dir']}\n";
    
    // Check OCR file to see which student IDs are in it
    if ($p['ocr_output_dir']) {
        $ocr_file = __DIR__ . '/' . $p['ocr_output_dir'] . '/ocr_results.json';
        if (file_exists($ocr_file)) {
            $ocr_data = json_decode(file_get_contents($ocr_file), true);
            if (isset($ocr_data['exam_evaluation_results'])) {
                $student_ids_in_ocr = array_map(function($s) {
                    return $s['student_id'];
                }, $ocr_data['exam_evaluation_results']);
                echo "  Students in OCR file: " . implode(', ', $student_ids_in_ocr) . "\n";
                
                // Check if assigned student is in OCR
                if (in_array($p['student_number'], $student_ids_in_ocr)) {
                    echo "  ✓ Assigned student IS in OCR file\n";
                } else {
                    echo "  ❌ Assigned student NOT in OCR file!\n";
                    echo "  ⚠️ MISMATCH DETECTED!\n";
                }
            }
        }
    }
}

echo "\n=== END ===\n";
?>
