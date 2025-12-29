<?php
/**
 * Database Migration: Fix Question Storage for OCR
 * 
 * This migration will:
 * 1. Drop foreign key constraints
 * 2. Drop unique_question index
 * 3. Modify question_number to support text like '1-A', '1-B'
 * 4. Recreate constraints properly
 * 5. Reprocess all OCR data
 */

ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/config.php';

echo "=== DATABASE MIGRATION: FIX QUESTION STORAGE ===\n\n";

$pdo = getDBConnection();

try {
    $pdo->beginTransaction();
    
    // Step 1: Find and drop foreign key constraints
    echo "Step 1: Dropping foreign key constraints...\n";
    
    $stmt = $pdo->query("
        SELECT CONSTRAINT_NAME 
        FROM information_schema.KEY_COLUMN_USAGE 
        WHERE TABLE_SCHEMA = DATABASE() 
        AND TABLE_NAME = 'question_answers' 
        AND REFERENCED_TABLE_NAME = 'exam_questions'
    ");
    
    $fk_constraints = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    foreach ($fk_constraints as $fk) {
        $pdo->exec("ALTER TABLE question_answers DROP FOREIGN KEY `$fk`");
        echo "  ✓ Dropped FK: $fk\n";
    }
    
    // Step 2: Drop unique index
    echo "\nStep 2: Dropping unique_question index...\n";
    
    try {
        $pdo->exec("ALTER TABLE exam_questions DROP INDEX unique_question");
        echo "  ✓ Dropped unique_question index\n";
    } catch (PDOException $e) {
        echo "  ⚠️  Index might not exist or already dropped\n";
    }
    
    // Step 3: Modify question_number column to VARCHAR if needed
    echo "\nStep 3: Ensuring question_number supports text...\n";
    
    $pdo->exec("
        ALTER TABLE exam_questions 
        MODIFY COLUMN question_number VARCHAR(50) NOT NULL
    ");
    echo "  ✓ Modified question_number column\n";
    
    // Step 4: Recreate unique index (without foreign key dependency)
    echo "\nStep 4: Recreating unique index...\n";
    
    $pdo->exec("
        ALTER TABLE exam_questions 
        ADD UNIQUE KEY unique_exam_question (exam_id, question_number)
    ");
    echo "  ✓ Created unique_exam_question index\n";
    
    // Step 5: Recreate foreign key
    echo "\nStep 5: Recreating foreign key...\n";
    
    $pdo->exec("
        ALTER TABLE question_answers 
        ADD CONSTRAINT fk_question_answers_question 
        FOREIGN KEY (question_id) 
        REFERENCES exam_questions(id) 
        ON DELETE CASCADE
    ");
    echo "  ✓ Created foreign key constraint\n";
    
    $pdo->commit();
    
    echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "✅ MIGRATION SUCCESSFUL!\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";
    
    echo "Next step: Run reprocess_ocr_data.php to restore all data\n";
    
} catch (PDOException $e) {
    $pdo->rollBack();
    echo "\n❌ MIGRATION FAILED!\n";
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
?>
