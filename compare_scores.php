<?php
/**
 * Compare scores: Terminal OCR output vs Database vs Website display
 */

ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/config.php';

echo "=== SCORE COMPARISON REPORT ===\n\n";

$pdo = getDBConnection();

// Get latest OCR processed paper
$stmt = $pdo->query("
    SELECT 
        ep.id as paper_id,
        ep.exam_id,
        ep.student_id as student_db_id,
        ep.ocr_output_dir,
        s.student_id as student_number,
        s.full_name
    FROM exam_papers ep
    JOIN students s ON ep.student_id = s.id
    WHERE ep.ocr_output_dir IS NOT NULL
    ORDER BY ep.created_at DESC
    LIMIT 1
");

$paper = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$paper) {
    echo "No OCR data found!\n";
    exit(1);
}

echo "Checking scores for:\n";
echo "  Student: {$paper['student_number']} - {$paper['full_name']}\n";
echo "  OCR Dir: {$paper['ocr_output_dir']}\n\n";

echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "1. SCORES FROM OCR FILES (Terminal Output)\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

// Read evaluation results
$eval_file = __DIR__ . '/' . $paper['ocr_output_dir'] . '/evaluation_results_per_student.json';

if (file_exists($eval_file)) {
    $eval_data = json_decode(file_get_contents($eval_file), true);
    
    foreach ($eval_data as $student_eval) {
        if ($student_eval['student_id'] == $paper['student_number']) {
            echo "Student: {$student_eval['student_id']}\n";
            echo "Total Score: {$student_eval['total_score']}\n\n";
            
            echo "Individual Question Scores:\n";
            foreach ($student_eval['answers'] as $answer) {
                echo "  Question {$answer['question_id']}: {$answer['score']}\n";
                $text_preview = substr($answer['student_answer'], 0, 40);
                echo "    Answer: \"{$text_preview}...\"\n";
            }
            
            // Store for comparison
            $ocr_scores = [];
            foreach ($student_eval['answers'] as $answer) {
                $ocr_scores[$answer['question_id']] = $answer['score'];
            }
            
            break;
        }
    }
} else {
    echo "❌ Evaluation file not found!\n";
}

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "2. SCORES IN DATABASE\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

// Get scores from database
$stmt = $pdo->prepare("
    SELECT 
        qa.question_id,
        qa.marks_awarded,
        qa.answer_text,
        eq.question_text,
        eq.max_marks
    FROM question_answers qa
    LEFT JOIN exam_questions eq ON qa.question_id = eq.id
    WHERE qa.exam_paper_id = ?
    ORDER BY qa.question_id
");
$stmt->execute([$paper['paper_id']]);
$db_answers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$db_scores = [];
$total_db_score = 0;

if (count($db_answers) > 0) {
    echo "Scores stored in database:\n";
    foreach ($db_answers as $ans) {
        echo "  Question {$ans['question_id']}: {$ans['marks_awarded']} / {$ans['max_marks']}\n";
        $text_preview = substr($ans['answer_text'], 0, 40);
        echo "    Answer: \"{$text_preview}...\"\n";
        
        $db_scores[$ans['question_id']] = $ans['marks_awarded'];
        $total_db_score += $ans['marks_awarded'];
    }
    echo "\nTotal Score in DB: $total_db_score\n";
} else {
    echo "❌ No answers found in database!\n";
}

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "3. COMPARISON\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

if (isset($ocr_scores) && count($db_scores) > 0) {
    echo "Question ID | OCR Score | DB Score | Match?\n";
    echo "------------|-----------|----------|-------\n";
    
    $all_question_ids = array_unique(array_merge(array_keys($ocr_scores), array_keys($db_scores)));
    
    foreach ($all_question_ids as $qid) {
        $ocr_score = $ocr_scores[$qid] ?? 'N/A';
        $db_score = $db_scores[$qid] ?? 'N/A';
        $match = ($ocr_score === $db_score) ? '✓' : '❌';
        
        printf("%-11s | %-9s | %-8s | %s\n", $qid, $ocr_score, $db_score, $match);
    }
}

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "4. WHAT THE WEBSITE WILL DISPLAY\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "The website gets data from get_student_correction.php API\n";
echo "This API returns scores from the DATABASE (question_answers table)\n\n";

if (count($db_answers) > 0) {
    echo "Expected display on website:\n";
    foreach ($db_answers as $ans) {
        echo "  Question {$ans['question_id']}: Score {$ans['marks_awarded']}\n";
    }
} else {
    echo "⚠️ No data to display - database is empty!\n";
}

echo "\n=== REPORT COMPLETE ===\n";
?>
