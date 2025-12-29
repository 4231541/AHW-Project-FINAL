<?php
/**
 * Test Script: Verify OCR Data and Paths
 * This script checks if the OCR output directory paths are correctly stored
 */

ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/config.php';

$pdo = getDBConnection();

echo "=== TESTING OCR OUTPUT DIRECTORY PATHS ===\n\n";

// Check exam_papers with OCR output directories
echo "1. EXAM PAPERS WITH OCR OUTPUT DIRECTORIES:\n";
$stmt = $pdo->query("
    SELECT ep.id, ep.exam_id, ep.student_id, ep.ocr_output_dir, s.student_id as student_number
    FROM exam_papers ep
    JOIN students s ON ep.student_id = s.id
    WHERE ep.ocr_output_dir IS NOT NULL
    ORDER BY ep.created_at DESC
    LIMIT 5
");
$papers = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($papers) > 0) {
    foreach ($papers as $paper) {
        echo "  Paper ID: {$paper['id']}\n";
        echo "    Student Number: {$paper['student_number']}\n";
        echo "    OCR Output Dir: {$paper['ocr_output_dir']}\n";
        
        // Check if directory exists
        $full_path = __DIR__ . '/' . $paper['ocr_output_dir'];
        if (is_dir($full_path)) {
            echo "    ✓ Directory exists\n";
            
            // Check for student images
            $student_image_dir = $full_path . '/preprocessed/' . $paper['student_number'] . '/' . $paper['student_number'];
            if (is_dir($student_image_dir)) {
                echo "    ✓ Student image directory exists\n";
                $images = glob($student_image_dir . '/*.png');
                echo "    Found " . count($images) . " images\n";
            } else {
                echo "    ❌ Student image directory NOT found: $student_image_dir\n";
            }
        } else {
            echo "    ❌ Directory does NOT exist: $full_path\n";
        }
        echo "\n";
    }
} else {
    echo "  No exam papers with OCR output directory found!\n";
}

echo "\n2. SAMPLE API RESPONSE:\n";
if (count($papers) > 0) {
    $sample_paper = $papers[0];
    $student_id = $sample_paper['student_id'];
    
    // Simulate API call
    $stmt = $pdo->prepare("
        SELECT 
            ep.id as paper_id,
            ep.exam_id,
            ep.paper_file_id as file_id,
            ep.ocr_output_dir,
            ep.status,
            e.exam_name,
            s.student_id
        FROM exam_papers ep
        JOIN exams e ON ep.exam_id = e.id
        JOIN students s ON ep.student_id = s.id
        WHERE ep.id = ?
    ");
    $stmt->execute([$sample_paper['id']]);
    $api_data = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode($api_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
}

echo "\n=== TEST COMPLETE ===\n";
?>
