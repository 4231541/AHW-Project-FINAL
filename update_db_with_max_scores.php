<?php
/**
 * Update Database with New OCR Data (with max_score)
 */

require_once __DIR__ . '/config.php';

echo "=== UPDATING DATABASE WITH NEW OCR DATA ===\n\n";

$pdo = getDBConnection();

// Path to new OCR results
$ocr_dir = 'uploads/ocr_results/test_max_score_1766349544';
$eval_file = __DIR__ . '/' . $ocr_dir . '/evaluation_results_per_student.json';

if (!file_exists($eval_file)) {
    die("Evaluation file not found: $eval_file\n");
}

$eval_data = json_decode(file_get_contents($eval_file), true);

echo "Found " . count($eval_data) . " students\n\n";

// Get exam ID (use latest)
$stmt = $pdo->query("SELECT id FROM exams ORDER BY created_at DESC LIMIT 1");
$exam = $stmt->fetch(PDO::FETCH_ASSOC);
$exam_id = $exam['id'];

echo "Using Exam ID: $exam_id\n\n";

// Clear old questions for this exam
$pdo->exec("DELETE FROM question_answers WHERE exam_paper_id IN (SELECT id FROM exam_papers WHERE exam_id = $exam_id)");
$pdo->exec("DELETE FROM exam_questions WHERE exam_id = $exam_id");

echo "✓ Cleared old data\n\n";

// Process each student
$created_questions = [];

foreach ($eval_data as $student_data) {
    $student_number = $student_data['student_id'];
    
    echo "Processing Student: $student_number\n";
    
    // Find student in database
    $stmt = $pdo->prepare("SELECT id FROM students WHERE student_id = ?");
    $stmt->execute([$student_number]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$student) {
        echo "  ⚠️  Student not found in database, skipping\n\n";
        continue;
    }
    
    $student_db_id = $student['id'];
    
    // Find or create exam paper
    $stmt = $pdo->prepare("SELECT id FROM exam_papers WHERE exam_id = ? AND student_id = ?");
    $stmt->execute([$exam_id, $student_db_id]);
    $paper = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$paper) {
        $stmt = $pdo->prepare("INSERT INTO exam_papers (exam_id, student_id, ocr_output_dir) VALUES (?, ?, ?)");
        $stmt->execute([$exam_id, $student_db_id, $ocr_dir]);
        $paper_id = $pdo->lastInsertId();
    } else {
        $paper_id = $paper['id'];
    }
    
    // Process each answer
    foreach ($student_data['answers'] as $answer) {
        $question_id = $answer['question_id'];
        $student_answer = $answer['student_answer'];
        $score = $answer['score'];
        $max_score = $answer['max_score']; // ← الآن موجود!
        
        // Create question if not exists
        if (!isset($created_questions[$question_id])) {
            $stmt = $pdo->prepare("
                INSERT INTO exam_questions (exam_id, question_number, question_text, max_marks)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([
                $exam_id,
                $question_id,
                'Question ' . $question_id,
                $max_score  // ← استخدام max_score الصحيح!
            ]);
            $created_questions[$question_id] = $pdo->lastInsertId();
            echo "  ✓ Created question $question_id with max_marks = $max_score\n";
        }
        
        $question_db_id = $created_questions[$question_id];
        
        // Store answer
        $stmt = $pdo->prepare("
            INSERT INTO question_answers (exam_paper_id, question_id, answer_text, ai_feedback, marks_awarded)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $paper_id,
            $question_db_id,
            $student_answer,
            json_encode($answer),
            $score
        ]);
        
        echo "  ✓ Stored answer for Q$question_id: $score/$max_score\n";
    }
    
    // Update grade
    $total_score = $student_data['total_score'];
    $max_total = $student_data['max_total_score'];
    $percentage = ($total_score / $max_total) * 100;
    
    $letter_grade = 'F';
    if ($percentage >= 90) $letter_grade = 'A';
    else if ($percentage >= 80) $letter_grade = 'B';
    else if ($percentage >= 70) $letter_grade = 'C';
    else if ($percentage >= 60) $letter_grade = 'D';
    
    $stmt = $pdo->prepare("
        INSERT INTO grades (exam_id, student_id, total_marks, percentage, letter_grade, status)
        VALUES (?, ?, ?, ?, ?, 'approved')
        ON DUPLICATE KEY UPDATE
            total_marks = VALUES(total_marks),
            percentage = VALUES(percentage),
            letter_grade = VALUES(letter_grade)
    ");
    $stmt->execute([$exam_id, $student_db_id, $total_score, $percentage, $letter_grade]);
    
    echo "  ✓ Grade: $total_score/$max_total ($percentage%) - $letter_grade\n\n";
}

echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "✅ DATABASE UPDATED SUCCESSFULLY!\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "Now refresh the website to see correct scores!\n";
?>
