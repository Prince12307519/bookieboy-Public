<?php
// Database connection parameters
$host = 'localhost';
$dbname = 'bookieboy';
$username = 'root';
$password = '';

// Initialize the $db variable
$db = null;

// Enable detailed error reporting for debugging database issues
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Create a connection
try {
    // Check if database exists first
    $temp_db = new PDO("mysql:host=$host", $username, $password);
    $temp_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Check if database exists
    $stmt = $temp_db->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = '$dbname'");
    $db_exists = (bool)$stmt->fetchColumn();
    
    if (!$db_exists) {
        // Create database
        $temp_db->exec("CREATE DATABASE `$dbname`;") or die(print_r($temp_db->errorInfo(), true));
        $temp_db = null;
        
        // Connect to the newly created database
        $db = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Create favorites table
        $db->exec("
            CREATE TABLE `favorites` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` VARCHAR(100) NOT NULL,
                `book_id` VARCHAR(100) NOT NULL,
                `title` VARCHAR(255) NOT NULL,
                `author` VARCHAR(255) NOT NULL,
                `thumbnail` VARCHAR(255),
                `publish_year` VARCHAR(20),
                `added_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `user_book` (`user_id`, `book_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        
        // Log successful database creation
        error_log("BookieBoy database created successfully");
    } else {
        // Database exists, just connect to it
        $temp_db = null;
        $db = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Check if favorites table exists
        $stmt = $db->query("SHOW TABLES LIKE 'favorites'");
        if ($stmt->rowCount() == 0) {
            // Create favorites table if it doesn't exist
            $db->exec("
                CREATE TABLE `favorites` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `user_id` VARCHAR(100) NOT NULL,
                    `book_id` VARCHAR(100) NOT NULL,
                    `title` VARCHAR(255) NOT NULL,
                    `author` VARCHAR(255) NOT NULL,
                    `thumbnail` VARCHAR(255),
                    `publish_year` VARCHAR(20),
                    `added_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY `user_book` (`user_id`, `book_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");
            
            // Log successful table creation
            error_log("BookieBoy favorites table created successfully");
        }
    }
    
    // Verify the connection works by performing a simple query
    $db->query("SELECT 1");
    
} catch (PDOException $e) {
    // Log the detailed error
    error_log("Database connection error: " . $e->getMessage());
    
    // Clear the $db variable to ensure we don't return a failed connection
    $db = null;
    
    // Throw exception to be caught by the calling code
    throw new Exception("Database connection failed: " . $e->getMessage());
}

// Ensure we're not returning a boolean false but either a PDO object or null
if ($db === false) {
    $db = null;
    throw new Exception("Database connection failed with unknown error");
}

// Return the database connection
return $db;
?>
