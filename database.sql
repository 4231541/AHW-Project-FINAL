-- AI Exam Grading System Database
-- Database: ai_exam_grading
-- Created: 2025

-- Create Database
CREATE DATABASE IF NOT EXISTS ai_exam_grading CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ai_exam_grading;

-- Users Table (Teachers/Instructors)
CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    department VARCHAR(100),
    employee_id VARCHAR(50) UNIQUE,
    role ENUM('instructor', 'admin') DEFAULT 'instructor',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Students Table
CREATE TABLE IF NOT EXISTS students (
    id INT PRIMARY KEY AUTO_INCREMENT,
    student_id VARCHAR(50) UNIQUE NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    department VARCHAR(100),
    level VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Exams Table
CREATE TABLE IF NOT EXISTS exams (
    id INT PRIMARY KEY AUTO_INCREMENT,
    exam_name VARCHAR(200) NOT NULL,
    exam_date DATE NOT NULL,
    exam_type ENUM('multiple-choice', 'essay', 'mixed') DEFAULT 'mixed',
    instructor_id INT NOT NULL,
    total_marks INT DEFAULT 100,
    status ENUM('draft', 'published', 'graded', 'completed') DEFAULT 'draft',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (instructor_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_instructor (instructor_id),
    INDEX idx_date (exam_date)
);

-- Uploaded Files Table (Store all uploaded files: images, PDFs, ZIPs)
CREATE TABLE IF NOT EXISTS uploaded_files (
    id INT PRIMARY KEY AUTO_INCREMENT,
    exam_id INT NOT NULL,
    student_id INT,
    file_name VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_type ENUM('image', 'pdf', 'zip', 'other') NOT NULL,
    file_size BIGINT NOT NULL COMMENT 'Size in bytes',
    mime_type VARCHAR(100),
    upload_status ENUM('uploaded', 'processing', 'processed', 'error') DEFAULT 'uploaded',
    extracted_files INT DEFAULT 0 COMMENT 'Number of files extracted from ZIP',
    ocr_applied BOOLEAN DEFAULT FALSE,
    processing_notes TEXT,
    uploaded_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE SET NULL,
    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_exam (exam_id),
    INDEX idx_student (student_id),
    INDEX idx_type (file_type),
    INDEX idx_status (upload_status)
);

-- Exam Papers Table (Uploaded student answer sheets)
CREATE TABLE IF NOT EXISTS exam_papers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    exam_id INT NOT NULL,
    student_id INT NOT NULL,
    paper_file_id INT,
    paper_file_path VARCHAR(500),
    status ENUM('pending', 'processing', 'graded', 'review') DEFAULT 'pending',
    ocr_text TEXT,
    ai_assessment TEXT,
    overall_score DECIMAL(5,2) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (paper_file_id) REFERENCES uploaded_files(id) ON DELETE SET NULL,
    INDEX idx_exam (exam_id),
    INDEX idx_student (student_id)
);

-- Exam Questions Table
CREATE TABLE IF NOT EXISTS exam_questions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    exam_id INT NOT NULL,
    question_number INT NOT NULL,
    question_text TEXT NOT NULL,
    question_type ENUM('mcq', 'essay', 'short-answer') NOT NULL,
    max_marks INT DEFAULT 10,
    correct_answer TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    UNIQUE KEY unique_question (exam_id, question_number)
);

-- Question Answers Table (Individual answers per student per question)
CREATE TABLE IF NOT EXISTS question_answers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    exam_paper_id INT NOT NULL,
    question_id INT NOT NULL,
    answer_text TEXT,
    detected_text TEXT,
    marks_awarded DECIMAL(5,2) DEFAULT 0,
    ai_feedback TEXT,
    status ENUM('pending', 'graded', 'review') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (exam_paper_id) REFERENCES exam_papers(id) ON DELETE CASCADE,
    FOREIGN KEY (question_id) REFERENCES exam_questions(id) ON DELETE CASCADE,
    UNIQUE KEY unique_answer (exam_paper_id, question_id)
);

-- Grades Table (Final grades per student per exam)
CREATE TABLE IF NOT EXISTS grades (
    id INT PRIMARY KEY AUTO_INCREMENT,
    exam_id INT NOT NULL,
    student_id INT NOT NULL,
    total_marks DECIMAL(5,2) NOT NULL,
    percentage DECIMAL(5,2) NOT NULL,
    letter_grade VARCHAR(5),
    status ENUM('approved', 'under-review', 'needs-review') DEFAULT 'under-review',
    instructor_notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    UNIQUE KEY unique_grade (exam_id, student_id),
    INDEX idx_exam (exam_id),
    INDEX idx_student (student_id)
);

-- Reports Table (System reports and analytics)
CREATE TABLE IF NOT EXISTS reports (
    id INT PRIMARY KEY AUTO_INCREMENT,
    report_name VARCHAR(200) NOT NULL,
    report_type ENUM('exam', 'student', 'department', 'custom') NOT NULL,
    report_data JSON,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);

-- Audit Log Table (Track all system activities)
CREATE TABLE IF NOT EXISTS audit_log (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    action_type VARCHAR(100) NOT NULL,
    table_name VARCHAR(100),
    record_id INT,
    details TEXT,
    ip_address VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_user (user_id),
    INDEX idx_created (created_at)
);

-- Insert Sample Data for Testing
-- Insert Admin User
INSERT INTO users (full_name, email, password, department, employee_id, role) VALUES
('Admin User', 'admin@university.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administration', 'EMP-ADMIN-001', 'admin');

-- Insert Sample Instructors
INSERT INTO users (full_name, email, password, department, employee_id) VALUES
('Dr. John Smith', 'john.smith@university.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Computer Science', 'EMP-CS-001'),
('Dr. Sarah Johnson', 'sarah.johnson@university.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Computer Science', 'EMP-CS-002');

-- Insert Sample Students
INSERT INTO students (student_id, full_name, email, department, level) VALUES
('20210123', 'John Smith', 'john.student@university.edu', 'Computer Science', 'Junior'),
('20210124', 'Sarah Johnson', 'sarah.student@university.edu', 'Computer Science', 'Senior'),
('20210125', 'Michael Brown', 'michael.brown@university.edu', 'Computer Science', 'Sophomore'),
('20210126', 'Emily Davis', 'emily.davis@university.edu', 'Computer Science', 'Junior'),
('20210127', 'David Wilson', 'david.wilson@university.edu', 'Computer Science', 'Sophomore');

-- Insert Sample Exams
INSERT INTO exams (exam_name, exam_date, exam_type, instructor_id, total_marks, status) VALUES
('Data Structures Final', '2025-10-10', 'mixed', 2, 100, 'completed'),
('Algorithms Midterm', '2025-10-08', 'essay', 2, 100, 'graded'),
('Database Systems Quiz', '2025-10-05', 'multiple-choice', 2, 50, 'completed'),
('Software Engineering Exam', '2025-10-15', 'mixed', 3, 100, 'draft');

-- Insert Sample Exam Questions
INSERT INTO exam_questions (exam_id, question_number, question_text, question_type, max_marks, correct_answer) VALUES
-- Data Structures Final
(1, 1, 'Explain the structure of a binary search tree and its ordering property.', 'essay', 10, 'A binary search tree is a data structure where each node has at most two children. The left child contains values less than the parent, and the right child contains values greater than the parent.'),
(1, 2, 'What is the time complexity of searching in a balanced BST?', 'short-answer', 5, 'O(log n)'),
(1, 3, 'Which of the following is not a linear data structure?', 'mcq', 5, 'Binary Tree'),
(1, 4, 'Explain the difference between stacks and queues.', 'essay', 10, 'Stacks follow LIFO principle while queues follow FIFO principle.'),
(1, 5, 'What is the worst-case time complexity of quicksort?', 'short-answer', 5, 'O(n²)'),
(1, 6, 'Describe the heap data structure.', 'essay', 10, 'A heap is a complete binary tree that maintains the heap property.'),
(1, 7, 'Which sorting algorithm is stable?', 'mcq', 5, 'Merge Sort'),
(1, 8, 'Explain hashing and collision resolution.', 'essay', 10, 'Hashing maps keys to indices. Collision resolution methods include chaining and open addressing.'),
(1, 9, 'What is the space complexity of recursive functions?', 'short-answer', 10, 'O(n) for call stack'),
(1, 10, 'Compare and contrast arrays and linked lists.', 'essay', 15, 'Arrays have fixed size and allow random access. Linked lists are dynamic but require sequential access.');

-- Insert Sample Uploaded Files
INSERT INTO uploaded_files (exam_id, student_id, file_name, original_name, file_path, file_type, file_size, mime_type, upload_status, uploaded_by) VALUES
-- Sample image files
(1, 1, 'exam_1_student_1_sheet1.jpg', 'John_Smith_Exam_Sheet_1.jpg', 'uploads/exams/1/students/1/sheet1.jpg', 'image', 2456789, 'image/jpeg', 'processed', 2),
(1, 1, 'exam_1_student_1_sheet2.jpg', 'John_Smith_Exam_Sheet_2.jpg', 'uploads/exams/1/students/1/sheet2.jpg', 'image', 3124567, 'image/jpeg', 'processed', 2),
(1, 2, 'exam_1_student_2_sheet1.jpg', 'Sarah_Johnson_Exam_Sheet_1.jpg', 'uploads/exams/1/students/2/sheet1.jpg', 'image', 2234567, 'image/jpeg', 'processed', 2),
-- Sample PDF files
(1, 3, 'exam_1_student_3_complete.pdf', 'Michael_Brown_Complete_Exam.pdf', 'uploads/exams/1/students/3/complete.pdf', 'pdf', 1546789, 'application/pdf', 'processed', 2),
(1, 4, 'exam_1_student_4_complete.pdf', 'Emily_Davis_Complete_Exam.pdf', 'uploads/exams/1/students/4/complete.pdf', 'pdf', 1876543, 'application/pdf', 'processed', 2),
-- Sample ZIP files
(1, 5, 'exam_1_student_5_all_pages.zip', 'David_Wilson_All_Pages.zip', 'uploads/exams/1/students/5/pages.zip', 'zip', 5678901, 'application/zip', 'processed', 2),
(2, 1, 'midterm_pages.zip', 'John_Algorithms_Exam.zip', 'uploads/exams/2/students/1/pages.zip', 'zip', 4456789, 'application/zip', 'uploaded', 2),
(3, 2, 'quiz_answer_sheet.pdf', 'Sarah_DB_Quiz.pdf', 'uploads/exams/3/students/2/quiz.pdf', 'pdf', 1234567, 'application/pdf', 'uploaded', 2);

-- Insert Sample Exam Papers (linked to uploaded files)
INSERT INTO exam_papers (exam_id, student_id, paper_file_id, status, ocr_text, overall_score) VALUES
(1, 1, 1, 'graded', 'A binary search tree is a data structure...', 85.00),
(1, 2, 3, 'graded', 'Binary search trees provide efficient search...', 92.00),
(1, 3, 4, 'review', 'BST structure with ordering properties...', 78.00),
(1, 4, 5, 'graded', 'Complete explanation of binary trees...', 88.00),
(1, 5, 6, 'pending', '', 0.00);

-- Insert Sample Grades
INSERT INTO grades (exam_id, student_id, total_marks, percentage, letter_grade, status) VALUES
-- Data Structures Final Grades
(1, 1, 85, 85.00, 'A', 'approved'),
(1, 2, 92, 92.00, 'A+', 'approved'),
(1, 3, 78, 78.00, 'B+', 'under-review'),
(1, 4, 88, 88.00, 'A', 'approved'),
(1, 5, 65, 65.00, 'C', 'needs-review');

-- Create Views for Easy Querying
CREATE OR REPLACE VIEW exam_grades_summary AS
SELECT 
    e.id as exam_id,
    e.exam_name,
    e.exam_date,
    COUNT(g.id) as total_students,
    AVG(g.percentage) as average_percentage,
    MAX(g.percentage) as highest_score,
    MIN(g.percentage) as lowest_score,
    SUM(CASE WHEN g.percentage >= 90 THEN 1 ELSE 0 END) as a_plus_count,
    SUM(CASE WHEN g.percentage >= 85 AND g.percentage < 90 THEN 1 ELSE 0 END) as a_count,
    SUM(CASE WHEN g.percentage >= 80 AND g.percentage < 85 THEN 1 ELSE 0 END) as b_plus_count,
    SUM(CASE WHEN g.percentage >= 75 AND g.percentage < 80 THEN 1 ELSE 0 END) as b_count,
    SUM(CASE WHEN g.percentage >= 70 AND g.percentage < 75 THEN 1 ELSE 0 END) as c_count,
    SUM(CASE WHEN g.percentage < 70 THEN 1 ELSE 0 END) as f_count
FROM exams e
LEFT JOIN grades g ON e.id = g.exam_id
WHERE g.status = 'approved'
GROUP BY e.id, e.exam_name, e.exam_date;

CREATE OR REPLACE VIEW student_performance AS
SELECT 
    s.id as student_id,
    s.student_id as student_number,
    s.full_name,
    s.department,
    COUNT(g.id) as total_exams,
    AVG(g.percentage) as average_percentage,
    SUM(CASE WHEN g.letter_grade = 'A+' THEN 1 ELSE 0 END) as a_plus_count,
    SUM(CASE WHEN g.letter_grade = 'A' THEN 1 ELSE 0 END) as a_count
FROM students s
LEFT JOIN grades g ON s.id = g.student_id
WHERE g.status = 'approved'
GROUP BY s.id, s.student_id, s.full_name, s.department;

CREATE OR REPLACE VIEW uploaded_files_summary AS
SELECT 
    uf.id,
    uf.exam_id,
    e.exam_name,
    uf.student_id,
    s.full_name as student_name,
    uf.file_name,
    uf.original_name,
    uf.file_path,
    uf.file_type,
    uf.file_size,
    ROUND(uf.file_size / 1024 / 1024, 2) as file_size_mb,
    uf.upload_status,
    uf.ocr_applied,
    uf.extracted_files,
    uf.created_at,
    u.full_name as uploaded_by_name
FROM uploaded_files uf
LEFT JOIN exams e ON uf.exam_id = e.id
LEFT JOIN students s ON uf.student_id = s.id
LEFT JOIN users u ON uf.uploaded_by = u.id
ORDER BY uf.created_at DESC;
