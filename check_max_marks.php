<?php
require 'config.php';
$pdo = getDBConnection();

$stmt = $pdo->query("SELECT question_number, max_marks FROM exam_questions WHERE exam_id = 54");

echo "Questions for Exam 54:\n";
while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "  {$r['question_number']}: max_marks = {$r['max_marks']}\n";
}
?>
