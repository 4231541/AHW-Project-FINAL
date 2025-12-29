<?php
/**
 * Export Results to Excel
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
    
    // Set headers for Excel download
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="exam_results_' . date('Y-m-d') . '.xls"');
    header('Cache-Control: max-age=0');
    
    // Output Excel content
    echo '<html xmlns:x="urn:schemas-microsoft-com:office:excel">';
    echo '<head>';
    echo '<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">';
    echo '<style>';
    echo 'table { border-collapse: collapse; width: 100%; }';
    echo 'th, td { border: 1px solid #000; padding: 8px; text-align: left; }';
    echo 'th { background-color: #4CAF50; color: white; font-weight: bold; }';
    echo '</style>';
    echo '</head>';
    echo '<body>';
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
    echo '</body>';
    echo '</html>';
    
} catch (PDOException $e) {
    die('Database error: ' . $e->getMessage());
}
?>
