<?php
/**
 * Update max_marks from latest OCR results
 */

require_once __DIR__ . '/config.php';

echo "=== UPDATING MAX_MARKS FROM OCR RESULTS ===\n\n";

$pdo = getDBConnection();

// Find latest OCR result
$ocr_dir = 'uploads/ocr_results/56_45_1766357827';
$eval_file = __DIR__ . '/' . $ocr_dir . '/evaluation_results_per_student.json';

if (!file_exists($eval_file)) {
    die("Evaluation file not found: $eval_file\n");
}

$eval_data = json_decode(file_get_contents($eval_file), true);
$first_student = $eval_data[0];

echo "Reading max_score from OCR results...\n\n";

// Get exam_id
$exam_id = 56;

// Update each question
foreach ($first_student['answers'] as $answer) {
    $question_id = $answer['question_id'];
    $max_score = $answer['max_score'];
    
    echo "Question $question_id: max_score = $max_score\n";
    
    // Update in database
    $stmt = $pdo->prepare("
        UPDATE exam_questions 
        SET max_marks = ? 
        WHERE exam_id = ? AND question_number = ?
    ");
    $stmt->execute([$max_score, $exam_id, $question_id]);
    
    if ($stmt->rowCount() > 0) {
        echo "  ✓ Updated in database\n";
    } else {
        echo "  ⚠️  No rows updated (question might not exist)\n";
    }
}

echo "\n=== VERIFICATION ===\n\n";

$stmt = $pdo->prepare("
    SELECT question_number, max_marks 
    FROM exam_questions 
    WHERE exam_id = ? 
    ORDER BY id
");
$stmt->execute([$exam_id]);

echo "Current max_marks in database:\n";
while ($r = $stmt->fetch()) {
    echo "  {$r['question_number']}: {$r['max_marks']}\n";
}

echo "\n✅ DONE! Refresh the correction page to see correct max scores.\n";
?>
