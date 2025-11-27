<?php
// Enable error reporting for debugging
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Start the session
session_start();

// Verify user is logged in
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit();
}

// Also verify the user is not a guest
if (isset($_SESSION['login_type']) && $_SESSION['login_type'] === 'guest') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Favorites feature is only available for registered users']);
    exit();
}

// Get user ID from session
$userId = $_SESSION['user_id'] ?? '';

// Connect to the database
$db = require 'db_connect.php';

if (!$db) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit();
}

// Get request data
$requestData = json_decode(file_get_contents('php://input'), true);
$action = $_GET['action'] ?? '';

// Handle different actions
switch ($action) {
    case 'add':
        // Add a book to favorites
        if (!isset($requestData['book']) || empty($requestData['book'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Book data is required']);
            exit();
        }
        
        $book = $requestData['book'];
        
        // Check required fields
        if (!isset($book['id']) || !isset($book['title'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Book ID and title are required']);
            exit();
        }
        
        try {
            $stmt = $db->prepare("
                INSERT INTO favorites (user_id, book_id, title, author, thumbnail, publish_year) 
                VALUES (:user_id, :book_id, :title, :author, :thumbnail, :publish_year)
                ON DUPLICATE KEY UPDATE 
                title = :title, 
                author = :author, 
                thumbnail = :thumbnail, 
                publish_year = :publish_year,
                added_at = CURRENT_TIMESTAMP
            ");
            
            $author = '';
            if (isset($book['author_name'])) {
                $author = is_array($book['author_name']) ? implode(', ', $book['author_name']) : $book['author_name'];
            }
            
            $stmt->execute([
                ':user_id' => $userId,
                ':book_id' => $book['id'],
                ':title' => $book['title'],
                ':author' => $author,
                ':thumbnail' => $book['thumbnail'] ?? null,
                ':publish_year' => $book['first_publish_year'] ?? null
            ]);
            
            echo json_encode(['success' => true, 'message' => 'Book added to favorites']);
        } catch (PDOException $e) {
            error_log("Error adding favorite: " . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Database error', 'error' => $e->getMessage()]);
        }
        break;
        
    case 'remove':
        // Remove a book from favorites
        if (!isset($requestData['bookId']) || empty($requestData['bookId'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Book ID is required']);
            exit();
        }
        
        $bookId = $requestData['bookId'];
        
        try {
            $stmt = $db->prepare("DELETE FROM favorites WHERE user_id = :user_id AND book_id = :book_id");
            $stmt->execute([':user_id' => $userId, ':book_id' => $bookId]);
            
            echo json_encode([
                'success' => true, 
                'message' => 'Book removed from favorites',
                'removed' => $stmt->rowCount() > 0
            ]);
        } catch (PDOException $e) {
            error_log("Error removing favorite: " . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Database error', 'error' => $e->getMessage()]);
        }
        break;
        
    case 'check':
        // Check if a book is in favorites
        if (!isset($_GET['bookId']) || empty($_GET['bookId'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Book ID is required']);
            exit();
        }
        
        $bookId = $_GET['bookId'];
        
        try {
            $stmt = $db->prepare("SELECT id FROM favorites WHERE user_id = :user_id AND book_id = :book_id");
            $stmt->execute([':user_id' => $userId, ':book_id' => $bookId]);
            
            $isFavorite = $stmt->rowCount() > 0;
            echo json_encode(['success' => true, 'isFavorite' => $isFavorite]);
        } catch (PDOException $e) {
            error_log("Error checking favorite: " . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Database error', 'error' => $e->getMessage()]);
        }
        break;
        
    case 'list':
        // Get all favorites for user
        try {
            $stmt = $db->prepare("
                SELECT * FROM favorites 
                WHERE user_id = :user_id 
                ORDER BY added_at DESC
            ");
            $stmt->execute([':user_id' => $userId]);
            
            $favorites = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'favorites' => $favorites]);
        } catch (PDOException $e) {
            error_log("Error listing favorites: " . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Database error', 'error' => $e->getMessage()]);
        }
        break;
        
    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
?>
