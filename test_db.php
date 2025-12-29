<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config.php';

echo "Testing DB Connection...\n";

try {
    $pdo = getDBConnection();
    echo "Connection Successful!\n";
    
    $stmt = $pdo->query("SELECT count(*) as count FROM users");
    $row = $stmt->fetch();
    echo "Users count: " . $row['count'] . "\n";
    
} catch (Exception $e) {
    echo "Connection Failed: " . $e->getMessage() . "\n";
}
?>
