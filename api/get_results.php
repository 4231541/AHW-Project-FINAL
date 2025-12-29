<?php
/**
 * Get Results API
 * Returns all grades for display in Results page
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
    
    // Get exam_id from query if provided
    $exam_id = $_GET['exam_id'] ?? null;
    
    $query = "
        SELECT 
            s.student_id,
            s.full_name as student_name,
            e.exam_name,
            g.total_marks,
            g.percentage,
            g.letter_grade,
            g.status,
            g.id as grade_id
        FROM grades g
        JOIN students s ON g.student_id = s.id
        JOIN exams e ON g.exam_id = e.id
    ";
    
    $params = [];
    
    if ($exam_id) {
        $query .= " WHERE g.exam_id = ?";
        $params[] = $exam_id;
    }
    
    $query .= " ORDER BY g.created_at DESC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format results
    $formatted_results = [];
    foreach ($results as $result) {
        $formatted_results[] = [
            'student_id' => $result['student_id'],
            'student_name' => $result['student_name'],
            'exam_name' => $result['exam_name'],
            'score' => $result['total_marks'],
            'percentage' => round($result['percentage'], 2),
            'grade' => $result['letter_grade'],
            'status' => $result['status'] ?? 'approved',
            'grade_id' => $result['grade_id']
        ];
    }
    
    echo json_encode([
        'ok' => true,
        'results' => $formatted_results,
        'total' => count($formatted_results)
    ]);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}
?>
