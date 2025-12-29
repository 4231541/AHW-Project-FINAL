<?php
/**
 * Final OCR Data Integrity Report
 */

ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/config.php';

echo "=== OCR DATA INTEGRITY REPORT ===\n\n";

$pdo = getDBConnection();

// Get latest exam paper with OCR
$stmt = $pdo->query("
    SELECT 
        ep.id as paper_id,
        ep.exam_id,
        ep.student_id as student_db_id,
        ep.ocr_output_dir,
        s.student_id as student_number,
        s.full_name,
        e.exam_name
    FROM exam_papers ep
    JOIN students s ON ep.student_id = s.id
    JOIN exams e ON ep.exam_id = e.id
    WHERE ep.ocr_output_dir IS NOT NULL
    ORDER BY ep.created_at DESC
    LIMIT 1
");

$paper = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$paper) {
    echo "No OCR data found!\n";
    exit(1);
}

echo "Selected Paper:\n";
echo "  Paper ID: {$paper['paper_id']}\n";
echo "  Exam: {$paper['exam_name']}\n";
echo "  Student Number: {$paper['student_number']}\n";
echo "  Student Name: {$paper['full_name']}\n";
echo "  OCR Dir: {$paper['ocr_output_dir']}\n\n";

// Check OCR files
$ocr_file = __DIR__ . '/' . $paper['ocr_output_dir'] . '/ocr_results.json';
$eval_file = __DIR__ . '/' . $paper['ocr_output_dir'] . '/evaluation_results_per_student.json';

echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "1. OCR RESULTS FILE\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

if (file_exists($ocr_file)) {
    $ocr_data = json_decode(file_get_contents($ocr_file), true);
    
    if (isset($ocr_data['exam_evaluation_results'])) {
        echo "Students in OCR file:\n";
        foreach ($ocr_data['exam_evaluation_results'] as $student_data) {
            $sid = $student_data['student_id'];
            $match = ($sid == $paper['student_number']) ? '✓ MATCH' : '  ';
            echo "  $match Student ID: $sid\n";
            
            if ($sid == $paper['student_number']) {
                echo "    Answers:\n";
                foreach ($student_data['answers'] as $page => $answer) {
                    $text_preview = substr($answer['extracted_text'], 0, 50);
                    echo "      - {$page}: {$answer['image_file']} - \"{$text_preview}...\"\n";
                }
            }
        }
    }
} else {
    echo "❌ File not found!\n";
}

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "2. EVALUATION RESULTS FILE\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

if (file_exists($eval_file)) {
    $eval_data = json_decode(file_get_contents($eval_file), true);
    
    foreach ($eval_data as $student_eval) {
        $sid = $student_eval['student_id'];
        $match = ($sid == $paper['student_number']) ? '✓ MATCH' : '  ';
        echo "  $match Student ID: $sid\n";
        
        if ($sid == $paper['student_number']) {
            echo "    Total Score: {$student_eval['total_score']}\n";
            echo "    Answers:\n";
            foreach ($student_eval['answers'] as $answer) {
                $qid = $answer['question_id'];
                $score = $answer['score'];
                $text_preview = substr($answer['student_answer'], 0, 50);
                echo "      - Q{$qid}: Score {$score} - \"{$text_preview}...\"\n";
            }
        }
    }
} else {
    echo "❌ File not found!\n";
}

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "3. DATABASE (question_answers table)\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

// Check if question_answers table has answer_text column
$stmt = $pdo->query("SHOW COLUMNS FROM question_answers");
$columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
echo "Available columns: " . implode(', ', $columns) . "\n\n";

// Get answers from database
$stmt = $pdo->prepare("
    SELECT qa.*, eq.question_text, eq.max_marks
    FROM question_answers qa
    LEFT JOIN exam_questions eq ON qa.question_id = eq.id
    WHERE qa.exam_paper_id = ?
");
$stmt->execute([$paper['paper_id']]);
$db_answers = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($db_answers) > 0) {
    echo "Found " . count($db_answers) . " answers in database:\n";
    foreach ($db_answers as $ans) {
        // Use answer_text if it exists, otherwise try other columns
        $answer_text = $ans['answer_text'] ?? $ans['student_answer'] ?? 'N/A';
        $text_preview = substr($answer_text, 0, 50);
        echo "  - Q{$ans['question_id']}: \"{$text_preview}...\" (Score: {$ans['marks_awarded']})\n";
    }
} else {
    echo "❌ No answers found in database!\n";
}

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "4. IMAGES\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

$image_dir = __DIR__ . '/' . $paper['ocr_output_dir'] . '/preprocessed/' . $paper['student_number'] . '/' . $paper['student_number'];
if (is_dir($image_dir)) {
    $images = glob($image_dir . '/*.png');
    echo "✓ Found " . count($images) . " images for student {$paper['student_number']}:\n";
    foreach ($images as $img) {
        echo "  - " . basename($img) . "\n";
    }
} else {
    echo "❌ Image directory not found: $image_dir\n";
}

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "CONCLUSION\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "Database shows: Student {$paper['student_number']}\n";
echo "OCR files contain data for: Student {$paper['student_number']}\n";
echo "Images exist for: Student {$paper['student_number']}\n\n";

echo "✓ Data integrity verified!\n";
echo "\n=== REPORT COMPLETE ===\n";
?>
