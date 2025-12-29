<?php
/**
 * Export Results to PDF
 */

session_start();

// Check authentication
if (!isset($_SESSION['user_id'])) {
    header('Location: ../index.html');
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
            g.status
        FROM grades g
        JOIN students s ON g.student_id = s.id
        JOIN exams e ON g.exam_id = e.id
    ";
    
    $params = [];
    
    if ($exam_id) {
        $query .= " WHERE g.exam_id = ?";
        $params[] = $exam_id;
    }
    
    $query .= " ORDER BY s.student_id ASC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Set headers for HTML (browser will handle print to PDF)
    header('Content-Type: text/html; charset=UTF-8');
    
    // Output HTML content
    echo '<!DOCTYPE html>';
    echo '<html>';
    echo '<head>';
    echo '<meta charset="UTF-8">';
    echo '<title>Exam Results</title>';
    echo '<style>';
    echo 'body { font-family: Arial, sans-serif; margin: 20px; }';
    echo 'h1 { color: #2c3e50; text-align: center; }';
    echo 'table { border-collapse: collapse; width: 100%; margin-top: 20px; }';
    echo 'th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }';
    echo 'th { background-color: #3498db; color: white; }';
    echo 'tr:nth-child(even) { background-color: #f2f2f2; }';
    echo '@media print { body { margin: 0; } }';
    echo '</style>';
    echo '</head>';
    echo '<body>';
    echo '<h1>Exam Results Report</h1>';
    echo '<p style="text-align: center; color: #7f8c8d;">Generated on: ' . date('Y-m-d H:i:s') . '</p>';
    echo '<table>';
    
    // Header
    echo '<tr>';
    echo '<th>Student ID</th>';
    echo '<th>Student Name</th>';
    echo '<th>Exam Name</th>';
    echo '<th>Score</th>';
    echo '<th>Percentage</th>';
    echo '<th>Grade</th>';
    echo '<th>Status</th>';
    echo '</tr>';
    
    // Data rows
    foreach ($results as $row) {
        echo '<tr>';
        echo '<td>' . htmlspecialchars($row['student_id']) . '</td>';
        echo '<td>' . htmlspecialchars($row['student_name']) . '</td>';
        echo '<td>' . htmlspecialchars($row['exam_name']) . '</td>';
        echo '<td>' . htmlspecialchars($row['total_marks']) . '</td>';
        echo '<td>' . round($row['percentage'], 2) . '%</td>';
        echo '<td>' . htmlspecialchars($row['letter_grade']) . '</td>';
        echo '<td>' . htmlspecialchars($row['status'] ?? 'approved') . '</td>';
        echo '</tr>';
    }
    
    echo '</table>';
    echo '<script>window.print();</script>';
    echo '</body>';
    echo '</html>';
    
} catch (PDOException $e) {
    die('Database error: ' . $e->getMessage());
}
?>
