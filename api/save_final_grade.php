<?php
/**
 * Save Final Grade API
 * Saves the final grade after completing all questions
 */

header('Content-Type: application/json');
session_start();

// Check authentication
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Not authenticated']);
    exit;
}

require_once __DIR__ . '/../config.php';

try {
    $pdo = getDBConnection();
    
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    $exam_id = $input['exam_id'] ?? null;
    $student_id = $input['student_id'] ?? null;
    $total_marks = $input['total_marks'] ?? null;
    $max_total_marks = $input['max_total_marks'] ?? null;
    $percentage = $input['percentage'] ?? null;
    $letter_grade = $input['letter_grade'] ?? null;
    
    if (!$exam_id || !$student_id || $total_marks === null) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Missing required fields']);
        exit;
    }
    
    // Always try to find student by student_id string first
    // because student_id could be a numeric string like "4231185"
    $stmt = $pdo->prepare("SELECT id FROM students WHERE student_id = ?");
    $stmt->execute([$student_id]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($student) {
        $student_db_id = $student['id'];
    } else {
        // If not found, try using it as database ID directly
        if (is_numeric($student_id)) {
            $student_db_id = $student_id;
        } else {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Student not found']);
            exit;
        }
    }
    
    // Insert or update grade
    $stmt = $pdo->prepare("
        INSERT INTO grades (exam_id, student_id, total_marks, percentage, letter_grade, status, created_at)
        VALUES (?, ?, ?, ?, ?, 'approved', NOW())
        ON DUPLICATE KEY UPDATE
            total_marks = VALUES(total_marks),
            percentage = VALUES(percentage),
            letter_grade = VALUES(letter_grade),
            status = 'approved',
            updated_at = NOW()
    ");
    
    $stmt->execute([
        $exam_id,
        $student_db_id,
        $total_marks,
        $percentage,
        $letter_grade
    ]);
    
    echo json_encode([
        'ok' => true,
        'message' => 'Final grade saved successfully',
        'data' => [
            'total_marks' => $total_marks,
            'max_total_marks' => $max_total_marks,
            'percentage' => $percentage,
            'letter_grade' => $letter_grade
        ]
    ]);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}
?>
