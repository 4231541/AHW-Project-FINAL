<?php
/**
 * Check which student's images are actually being loaded
 */

require 'config.php';
$pdo = getDBConnection();

echo "=== CHECKING IMAGE PATH ISSUE ===\n\n";

// Get a specific student's correction data
$student_id = 9; // Student 4231185

$stmt = $pdo->prepare("
    SELECT 
        ep.id as paper_id,
        ep.ocr_output_dir,
        s.student_id as student_number,
        s.full_name
    FROM exam_papers ep
    JOIN students s ON ep.student_id = s.id
    WHERE s.id = ? AND ep.ocr_output_dir IS NOT NULL
    LIMIT 1
");
$stmt->execute([$student_id]);
$paper = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$paper) {
    echo "No paper found!\n";
    exit(1);
}

echo "Selected Student:\n";
echo "  Student Number: {$paper['student_number']}\n";
echo "  Name: {$paper['full_name']}\n";
echo "  OCR Dir: {$paper['ocr_output_dir']}\n\n";

// Check what images exist in the OCR directory
$base_dir = __DIR__ . '/' . $paper['ocr_output_dir'] . '/preprocessed/';

echo "Checking preprocessed directory: $base_dir\n\n";

if (is_dir($base_dir)) {
    $student_dirs = glob($base_dir . '*', GLOB_ONLYDIR);
    
    echo "Student directories found:\n";
    foreach ($student_dirs as $dir) {
        $student_id_from_dir = basename($dir);
        echo "\n  Student ID: $student_id_from_dir\n";
        
        $inner_dir = $dir . '/' . $student_id_from_dir;
        if (is_dir($inner_dir)) {
            $images = glob($inner_dir . '/*.png');
            echo "    Images: " . count($images) . "\n";
            foreach ($images as $img) {
                echo "      - " . basename($img) . "\n";
            }
        }
    }
    
    echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "PROBLEM IDENTIFIED:\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";
    
    echo "When you select Student {$paper['student_number']}, the frontend builds path:\n";
    echo "  {$paper['ocr_output_dir']}/preprocessed/{$paper['student_number']}/{$paper['student_number']}/a1_answer_1.png\n\n";
    
    echo "But the OCR directory contains images for MULTIPLE students:\n";
    foreach ($student_dirs as $dir) {
        echo "  - " . basename($dir) . "\n";
    }
    
    echo "\nThe issue: ALL students in the same exam point to the SAME ocr_output_dir!\n";
    echo "So when you select ANY student, it might load images from a DIFFERENT student.\n";
}

echo "\n=== END ===\n";
?>
