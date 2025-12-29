<?php
ini_set('display_errors', 1);
require_once __DIR__ . '/config.php';
$pdo = getDBConnection();

function showCols($table) {
    global $pdo;
    echo "[$table]: ";
    $s = $pdo->query("SHOW COLUMNS FROM $table");
    echo implode(", ", $s->fetchAll(PDO::FETCH_COLUMN)) . "\n";
}

showCols('exam_questions');
showCols('question_answers');
?>
