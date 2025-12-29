<?php
/**
 * Fixed OCR Data Reprocessing
 */

ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/config.php';

echo "=== FIXED REPROCESSING ===\n\n";

$pdo = getDBConnection();

// Step 1: Clear all old data
echo "Step 1: Clearing old data...\n";
$pdo->exec("DELETE FROM question_answers");
$pdo->exec("DELETE FROM exam_questions");
echo "  ✓ Cleared\n\n";

// Step 2: Get all unique exams with OCR
echo "Step 2: Processing by exam...\n\n";

$stmt = $pdo->query("
    SELECT DISTINCT ep.exam_id, e.exam_name
    FROM exam_papers ep
    JOIN exams e ON ep.exam_id = e.id
    WHERE ep.ocr_output_dir IS NOT NULL
");
$exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_questions = 0;
$total_answers = 0;

foreach ($exams as $exam) {
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "Exam: {$exam['exam_name']} (ID: {$exam['exam_id']})\n\n";
    
    // Get all papers for this exam
    $stmt = $pdo->prepare("
        SELECT 
            ep.id as paper_id,
            ep.ocr_output_dir,
            s.student_id as student_number,
            ep.student_id as student_db_id
        FROM exam_papers ep
        JOIN students s ON ep.student_id = s.id
        WHERE ep.exam_id = ? AND ep.ocr_output_dir IS NOT NULL
    ");
    $stmt->execute([$exam['exam_id']]);
    $papers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Track created questions for this exam
    $created_questions = [];
    
    foreach ($papers as $paper) {
        $eval_file = __DIR__ . '/' . $paper['ocr_output_dir'] . '/evaluation_results_per_student.json';
        
        if (!file_exists($eval_file)) continue;
        
        $eval_data = json_decode(file_get_contents($eval_file), true);
        
        // Find this student's data
        $student_data = null;
        foreach ($eval_data as $student_eval) {
            if ($student_eval['student_id'] == $paper['student_number']) {
                $student_data = $student_eval;
                break;
            }
        }
        
        if (!$student_data) continue;
        
        echo "  Student: {$paper['student_number']}\n";
        
        foreach ($student_data['answers'] as $answer) {
            $question_number = $answer['question_id'];
            $student_answer = $answer['student_answer'];
            $score = $answer['score'];
            
            // Create question if not already created for this exam
            if (!isset($created_questions[$question_number])) {
                $stmt = $pdo->prepare("
                    INSERT INTO exam_questions (exam_id, question_number, question_text, max_marks)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([
                    $exam['exam_id'],
                    $question_number,
                    'Question ' . $question_number,
                    10
                ]);
                $created_questions[$question_number] = $pdo->lastInsertId();
                $total_questions++;
                echo "    ✓ Created question: $question_number (DB ID: {$created_questions[$question_number]})\n";
            }
            
            $question_db_id = $created_questions[$question_number];
            
            // Store answer
            $stmt = $pdo->prepare("
                INSERT INTO question_answers (exam_paper_id, question_id, answer_text, ai_feedback, marks_awarded)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $paper['paper_id'],
                $question_db_id,
                $student_answer,
                json_encode($answer),
                $score
            ]);
            $total_answers++;
            echo "    ✓ Stored answer for Q{$question_number}: {$score}\n";
        }
        
        // Update grade
        $stmt = $pdo->prepare("
            INSERT INTO grades (exam_id, student_id, total_marks, letter_grade, status)
            VALUES (?, ?, ?, ?, 'approved')
            ON DUPLICATE KEY UPDATE 
                total_marks = VALUES(total_marks),
                letter_grade = VALUES(letter_grade)
        ");
        $stmt->execute([
            $exam['exam_id'],
            $paper['student_db_id'],
            $student_data['total_score'],
            $student_data['total_grade'] ?? 'F'
        ]);
        echo "    ✓ Grade: {$student_data['total_score']}\n\n";
    }
}

echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "SUMMARY\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";
echo "Exams processed: " . count($exams) . "\n";
echo "Questions created: $total_questions\n";
echo "Answers stored: $total_answers\n";

echo "\n=== COMPLETE ===\n";
?>
