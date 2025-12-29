<?php
/**
 * Dashboard Statistics API
 * Returns real statistics for dashboard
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
    
    // Total Exams
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM exams");
    $total_exams = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Graded (exams with at least one grade)
    $stmt = $pdo->query("SELECT COUNT(DISTINCT exam_id) as total FROM grades");
    $graded = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Pending (exams without grades)
    $pending = $total_exams - $graded;
    
    // Total Students
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM students");
    $total_students = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Recent Exams
    $stmt = $pdo->query("
        SELECT 
            e.id,
            e.exam_name,
            e.created_at as date,
            COUNT(DISTINCT ep.student_id) as students,
            CASE 
                WHEN COUNT(g.id) > 0 THEN 'Completed'
                ELSE 'In Progress'
            END as status
        FROM exams e
        LEFT JOIN exam_papers ep ON e.id = ep.exam_id
        LEFT JOIN grades g ON e.id = g.exam_id
        GROUP BY e.id
        ORDER BY e.created_at DESC
        LIMIT 5
    ");
    $recent_exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format recent exams
    $formatted_exams = [];
    foreach ($recent_exams as $exam) {
        $formatted_exams[] = [
            'id' => $exam['id'],
            'name' => $exam['exam_name'],
            'date' => date('Y-m-d', strtotime($exam['date'])),
            'students' => $exam['students'],
            'status' => $exam['status']
        ];
    }
    
    echo json_encode([
        'ok' => true,
        'stats' => [
            'total_exams' => (int)$total_exams,
            'graded' => (int)$graded,
            'pending' => (int)$pending,
            'total_students' => (int)$total_students
        ],
        'recent_exams' => $formatted_exams
    ]);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}
?>
