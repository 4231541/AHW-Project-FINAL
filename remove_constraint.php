<?php
require 'config.php';
$pdo = getDBConnection();

try {
    $pdo->exec("ALTER TABLE exam_questions DROP INDEX unique_question");
    echo "✓ Constraint removed successfully!\n";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
