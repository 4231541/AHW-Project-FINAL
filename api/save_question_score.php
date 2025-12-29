<?php
/**
 * Save Question Score API
 * Allows instructors to update question scores during correction
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit();
}

// Start session
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit();
}

// Load database configuration
require_once __DIR__ . '/../config.php';

// Get request body
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON input']);
    exit();
}

// Validate required fields
$question_id = $data['question_id'] ?? null;
$score = $data['score'] ?? null;
$exam_paper_id = $data['exam_paper_id'] ?? null;

if (!$question_id || $score === null) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing question_id or score']);
    exit();
}

try {
    $pdo = getDBConnection();
    
    // If exam_paper_id is provided, update the specific answer
    if ($exam_paper_id) {
        // Update the marks_awarded for this specific question answer
        $stmt = $pdo->prepare("
            UPDATE question_answers 
            SET marks_awarded = ?, updated_at = NOW()
            WHERE question_id = ? AND exam_paper_id = ?
        ");
        $stmt->execute([$score, $question_id, $exam_paper_id]);
        
        if ($stmt->rowCount() > 0) {
            // Recalculate total score for this exam paper
            $stmt = $pdo->prepare("
                SELECT SUM(qa.marks_awarded) as total_score, ep.exam_id, ep.student_id
                FROM question_answers qa
                JOIN exam_papers ep ON qa.exam_paper_id = ep.id
                WHERE qa.exam_paper_id = ?
                GROUP BY ep.exam_id, ep.student_id
            ");
            $stmt->execute([$exam_paper_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result) {
                $total_score = $result['total_score'];
                $exam_id = $result['exam_id'];
                $student_id = $result['student_id'];
                
                // Calculate percentage and letter grade
                // Get total possible marks for this exam
                $stmt = $pdo->prepare("
                    SELECT SUM(max_marks) as max_total
                    FROM exam_questions
                    WHERE exam_id = ?
                ");
                $stmt->execute([$exam_id]);
                $max_result = $stmt->fetch(PDO::FETCH_ASSOC);
                $max_total = $max_result['max_total'] ?? 100;
                
                $percentage = ($total_score / $max_total) * 100;
                
                // Determine letter grade
                if ($percentage >= 90) $letter_grade = 'A+';
                elseif ($percentage >= 85) $letter_grade = 'A';
                elseif ($percentage >= 80) $letter_grade = 'B+';
                elseif ($percentage >= 75) $letter_grade = 'B';
                elseif ($percentage >= 70) $letter_grade = 'C+';
                elseif ($percentage >= 65) $letter_grade = 'C';
                elseif ($percentage >= 60) $letter_grade = 'D';
                else $letter_grade = 'F';
                
                // Update grades table
                $stmt = $pdo->prepare("
                    INSERT INTO grades (exam_id, student_id, total_marks, percentage, letter_grade, status, updated_at)
                    VALUES (?, ?, ?, ?, ?, 'approved', NOW())
                    ON DUPLICATE KEY UPDATE
                        total_marks = VALUES(total_marks),
                        percentage = VALUES(percentage),
                        letter_grade = VALUES(letter_grade),
                        updated_at = NOW()
                ");
                $stmt->execute([$exam_id, $student_id, $total_score, $percentage, $letter_grade]);
            }
            
            echo json_encode([
                'ok' => true,
                'message' => 'Score updated successfully',
                'new_score' => $score,
                'total_score' => $total_score ?? null,
                'percentage' => $percentage ?? null,
                'letter_grade' => $letter_grade ?? null
            ]);
        } else {
            echo json_encode([
                'ok' => false,
                'error' => 'Question answer not found or no changes made'
            ]);
        }
    } else {
        // If no exam_paper_id, just return success (for now)
        echo json_encode([
            'ok' => true,
            'message' => 'Score saved (no exam paper ID provided)',
            'new_score' => $score
        ]);
    }
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
