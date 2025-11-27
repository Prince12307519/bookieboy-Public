<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database connection parameters
$host = 'localhost';
$username = 'root';
$password = '';
$dbname = 'bookieboy';

echo '<h1>BookieBoy Database Setup</h1>';

try {
    // Connect to MySQL without specifying a database
    echo '<p>Attempting to connect to MySQL server...</p>';
    $pdo = new PDO("mysql:host=$host", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo '<p>Successfully connected to MySQL server.</p>';
    
    // Create database if it doesn't exist
    echo '<p>Checking if database exists...</p>';
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    echo "<p>Database '$dbname' created or already exists.</p>";
    
    // Switch to the new database
    echo '<p>Connecting to database...</p>';
    $pdo->exec("USE `$dbname`");
    echo "<p>Connected to database '$dbname'.</p>";
    
    // Create favorites table
    echo '<p>Creating favorites table...</p>';
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `favorites` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `user_id` VARCHAR(100) NOT NULL,
            `book_id` VARCHAR(100) NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `author` VARCHAR(255) NOT NULL,
            `thumbnail` VARCHAR(255),
            `publish_year` VARCHAR(20),
            `added_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `user_book` (`user_id`, `book_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo '<p>Favorites table created successfully.</p>';
    
    // Test the connection and table creation with an insert
    echo '<p>Testing table with a sample record...</p>';
    $stmt = $pdo->prepare("
        INSERT INTO favorites (user_id, book_id, title, author, thumbnail, publish_year) 
        VALUES (:user_id, :book_id, :title, :author, :thumbnail, :publish_year)
        ON DUPLICATE KEY UPDATE added_at = CURRENT_TIMESTAMP
    ");
    
    $stmt->execute([
        ':user_id' => 'test_user',
        ':book_id' => 'test_book',
        ':title' => 'Test Book',
        ':author' => 'Test Author',
        ':thumbnail' => 'https://placehold.co/400x600/0066FF/FFFFFF?text=Test',
        ':publish_year' => '2023'
    ]);
    
    echo '<p>Sample record inserted successfully.</p>';
    
    // Verify the record was inserted
    $stmt = $pdo->query("SELECT * FROM favorites WHERE user_id = 'test_user'");
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (count($records) > 0) {
        echo '<p>Database setup verified successfully!</p>';
    } else {
        echo '<p>Record insertion verification failed.</p>';
    }
    
    echo '<h2>Setup Complete!</h2>';
    echo '<p>Your database and tables have been set up successfully. You can now use the BookieBoy favorites feature.</p>';
    echo '<p><a href="library_search.php">Go to Library Search</a></p>';
    
} catch (PDOException $e) {
    echo '<h2>Error</h2>';
    echo '<p>An error occurred during database setup:</p>';
    echo '<pre>' . $e->getMessage() . '</pre>';
    echo '<p>Please make sure:</p>';
    echo '<ul>';
    echo '<li>MySQL server is running</li>';
    echo '<li>Username and password are correct</li>';
    echo '<li>You have sufficient privileges to create databases and tables</li>';
    echo '</ul>';
}
?>
