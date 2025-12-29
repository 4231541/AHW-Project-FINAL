<?php
/**
 * Check what API returns for correction
 */

require_once __DIR__ . '/config.php';

// Simulate API call
$exam_id = 56;
$student_id = 13; // DB ID for student 4231185

$pdo = getDBConnection();

echo "=== SIMULATING get_student_correction.php ===\n\n";

// Get paper
$stmt = $pdo->prepare("
    SELECT id, exam_id, student_id, ocr_output_dir
    FROM exam_papers
    WHERE exam_id = ? AND student_id = ?
");
$stmt->execute([$exam_id, $student_id]);
$paper = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$paper) {
    die("No paper found\n");
}

echo "Paper ID: {$paper['id']}\n";
echo "OCR Dir: {$paper['ocr_output_dir']}\n\n";

// Get questions
$stmt = $pdo->prepare("
    SELECT 
        eq.id,
        eq.question_number as question_id,
        eq.question_text,
        eq.max_marks,
        qa.answer_text as student_answer,
        qa.marks_awarded as score,
        qa.ai_feedback
    FROM exam_questions eq
    LEFT JOIN question_answers qa ON eq.id = qa.question_id AND qa.exam_paper_id = ?
    WHERE eq.exam_id = ?
    ORDER BY eq.id
");
$stmt->execute([$paper['id'], $exam_id]);

$questions = [];
while ($q = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $questions[] = [
        'question_id' => $q['question_id'],
        'question_text' => $q['question_text'],
        'max_marks' => $q['max_marks'],
        'max_score' => $q['max_marks'], // This is what frontend uses
        'student_answer' => $q['student_answer'],
        'score' => $q['score'],
        'marks_awarded' => $q['score']
    ];
}

echo "Questions returned by API:\n";
foreach ($questions as $q) {
    echo "\nQuestion {$q['question_id']}:\n";
    echo "  max_marks: {$q['max_marks']}\n";
    echo "  max_score: {$q['max_score']}\n";
    echo "  score: {$q['score']}\n";
}

echo "\n=== TOTAL CALCULATION ===\n";
$total = 0;
$max_total = 0;
foreach ($questions as $q) {
    $total += floatval($q['score'] ?? 0);
    $max_total += floatval($q['max_score'] ?? 10);
}

echo "Total Score: $total\n";
echo "Max Total: $max_total\n";
echo "Should be: $total/7 (not $total/30)\n";
?>
