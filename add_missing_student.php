<?php
require 'config.php';
$pdo = getDBConnection();

// Check if student 4231541 exists
$stmt = $pdo->prepare("SELECT * FROM students WHERE student_id = '4231541'");
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if ($student) {
    echo "✓ Student 4231541 found:\n";
    print_r($student);
} else {
    echo "❌ Student 4231541 NOT found in database!\n";
    echo "\nAdding student 4231541...\n";
    
    $stmt = $pdo->prepare("
        INSERT INTO students (student_id, full_name, email, status, created_at)
        VALUES ('4231541', 'Student 4231541', '4231541@university.edu', 'active', NOW())
    ");
    $stmt->execute();
    echo "✓ Student added with ID: " . $pdo->lastInsertId() . "\n";
}
?>
