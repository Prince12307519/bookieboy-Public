<?php
// Enable error reporting for debugging
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Log errors to a file for tracking
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error.log');

// Start the session only once
session_start();

// Check login status but don't redirect yet - for debugging
$logged_in = isset($_SESSION['logged_in']) && $_SESSION['logged_in'];

// Check if user is a guest (has logged_in but is using guest mode)
$is_guest = $logged_in && isset($_SESSION['login_type']) && $_SESSION['login_type'] === 'guest';

// Get user ID
$userId = $_SESSION['user_id'] ?? '';

// Include database connection - make sure it returns a valid connection
try {
    // Use require instead of require_once to ensure it's included
    $db = require 'db_connect.php';
    
    if (!$db) {
        throw new Exception("Database connection failed");
    }
} catch (Exception $e) {
    echo "<div style='color: red; padding: 20px; background-color: #fee; border: 1px solid #f00; margin: 20px;'>";
    echo "<h2>Database Connection Error</h2>";
    echo "<p>" . $e->getMessage() . "</p>";
    echo "<p>Please make sure your database is properly configured.</p>";
    echo "<p><a href='test.php'>Run Diagnostics</a></p>";
    echo "</div>";
}

// Comment out the redirect temporarily for debugging
// if (!$logged_in) {
//     header("Location: login.php");
//     exit();
// }

// Fetch user's favorites
$userFavorites = [];
if ($userId && $db) {
    try {
        $stmt = $db->prepare("SELECT book_id FROM favorites WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $userId]);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $userFavorites[] = $row['book_id'];
        }
    } catch (PDOException $e) {
        error_log("Error fetching favorites: " . $e->getMessage());
    }
}

$keyword = $_GET['keyword'] ?? '';
$author = $_GET['author'] ?? '';
$year = $_GET['year'] ?? '';
$language = $_GET['language'] ?? '';
$genre = $_GET['genre'] ?? '';
$publisher = $_GET['publisher'] ?? '';
$view = $_GET['view'] ?? 'search'; // Add view parameter
$books = [];

if ($keyword) {
    // Show a loading indicator while API call is in progress
    echo '<div class="loading-indicator-container" style="display:none;">
            <div class="text-center py-12">
                <div class="loading-spinner mx-auto"></div>
                <p class="mt-4 text-gray-600 dark:text-gray-400">Loading books...</p>
            </div>
          </div>';
    
    // Base Google Books API URL with optimized parameters
    $url = "https://www.googleapis.com/books/v1/volumes?q=" . urlencode($keyword);
    
    // Add API key to avoid rate limiting (429 errors)
    $apiKey = "AIzaSyCmOJDIhWz1fPVloWNHPSITcM6SGcVxWgc"; // Replace with your actual API key from Google Cloud Console
    if (!empty($apiKey)) {
        $url .= "&key=" . urlencode($apiKey);
    }
    
    // Add filters
    if ($author) $url .= "+inauthor:" . urlencode($author);
    if ($publisher) $url .= "+inpublisher:" . urlencode($publisher);
    if ($genre) $url .= "+subject:" . urlencode($genre);
    
    // Add language filter
    if ($language) {
        $languageCodes = [
            'english' => 'en',
            'spanish' => 'es',
            'french' => 'fr',
            'german' => 'de',
            'italian' => 'it',
            'russian' => 'ru',
            'chinese' => 'zh',
            'japanese' => 'ja',
            'arabic' => 'ar',
            'hindi' => 'hi'
        ];
        if (isset($languageCodes[$language])) {
            $url .= "&langRestrict=" . $languageCodes[$language];
        }
    }
    
    // Add year filter
    if ($year) {
        $url .= "+publishedDate:" . urlencode($year);
    }

    // Optimize by limiting fields to only what we need and limiting results
    $url .= "&maxResults=24&fields=items(id,volumeInfo(title,authors,publishedDate,publisher,language,pageCount,averageRating,description,previewLink,imageLinks))";
    $url .= "&orderBy=relevance";
    
    // Create cache directory if it doesn't exist
    $cacheDir = __DIR__ . '/cache';
    if (!file_exists($cacheDir)) {
        mkdir($cacheDir, 0755, true);
    }
    
    // Generate cache key based on search parameters
    $cacheKey = md5($url);
    $cacheFile = $cacheDir . '/' . $cacheKey . '.json';
    
    // Check if we have a cached result that's less than 24 hours old
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < 86400)) {
        $response = file_get_contents($cacheFile);
    } else {
        // Make the API request with increased timeout
        $context = stream_context_create([
            'http' => [
                'timeout' => 10, // Increased timeout to 10 seconds
                'header' => [
                    'Accept: application/json',
                    'Content-Type: application/json'
                ]
            ]
        ]);
        $response = @file_get_contents($url, false, $context);
        
        // Log API call failure and check for specific errors
        if (!$response) {
            $error = error_get_last();
            error_log("Google Books API request failed. URL: " . $url);
            if ($error) {
                error_log("Error details: " . $error['message']);
                
                // Check for common API errors
                if (strpos($error['message'], '403') !== false) {
                    error_log("API Key error: Please check if your Google Books API key is valid and has proper permissions");
                } else if (strpos($error['message'], '429') !== false) {
                    error_log("Rate limit exceeded: The API quota has been exceeded");
                }
            }
            
            // Try to use cache if it exists
            if (file_exists($cacheFile)) {
                error_log("Using cached results for: " . $keyword);
                $response = file_get_contents($cacheFile);
            } else {
                // Fall back to Open Library API
                error_log("No cache available, falling back to Open Library API");
                $openLibraryUrl = "https://openlibrary.org/search.json?q=" . urlencode($keyword) . "&limit=10";
                
                try {
                    $olResponse = @file_get_contents($openLibraryUrl);
                    
                    if ($olResponse) {
                        $olData = json_decode($olResponse, true);
                        
                        if (isset($olData['docs']) && !empty($olData['docs'])) {
                            foreach ($olData['docs'] as $doc) {
                                // Generate a consistent ID for Open Library books
                                $openLibraryId = $doc['key'] ?? ('OL_' . md5($doc['title'] . ($doc['author_name'][0] ?? '')));
                                
                                $book = [
                                    'title' => $doc['title'] ?? 'Unknown Title',
                                    'author_name' => $doc['author_name'] ?? ['Unknown Author'],
                                    'first_publish_year' => $doc['first_publish_year'] ?? null,
                                    'thumbnail' => isset($doc['cover_i']) ? 
                                        "https://covers.openlibrary.org/b/id/{$doc['cover_i']}-M.jpg" : null,
                                    'id' => $openLibraryId,
                                    'is_favorite' => in_array($openLibraryId, $userFavorites),
                                    'description' => $doc['description'] ?? 'No detailed description available for this book.'
                                ];
                                
                                $books[] = $book;
                            }
                        }
                    }
                } catch (Exception $e) {
                    error_log("Open Library API fallback failed: " . $e->getMessage());
                }
            }
        } else {
            // Cache the result if successful
            file_put_contents($cacheFile, $response);
        }
    }
    
    if ($response) {
        $data = json_decode($response, true);
        
        if (isset($data['items'])) {
            foreach ($data['items'] as $item) {
                $volumeInfo = $item['volumeInfo'];
                
                $book = [
                    'title' => $volumeInfo['title'] ?? 'Unknown Title',
                    'author_name' => isset($volumeInfo['authors']) ? $volumeInfo['authors'] : ['Unknown Author'],
                    'first_publish_year' => isset($volumeInfo['publishedDate']) ? substr($volumeInfo['publishedDate'], 0, 4) : null,
                    'thumbnail' => isset($volumeInfo['imageLinks']['thumbnail']) ? 
                        str_replace('http://', 'https://', $volumeInfo['imageLinks']['thumbnail']) : 
                        null,
                    'id' => $item['id'],
                    'is_favorite' => in_array($item['id'], $userFavorites),
                    'description' => $volumeInfo['description'] ?? 'No description available.'
                ];
                
                $books[] = $book;
            }
        }
    } else {
        // If we've completely failed to get results and there's no cache, try the Open Library API
        // as a backup service - no API key needed
        error_log("Trying Open Library API as fallback for: " . $keyword);
        $openLibraryUrl = "https://openlibrary.org/search.json?q=" . urlencode($keyword) . "&limit=10";
        
        try {
            $olResponse = @file_get_contents($openLibraryUrl);
            
            if ($olResponse) {
                $olData = json_decode($olResponse, true);
                
                if (isset($olData['docs']) && !empty($olData['docs'])) {
                    foreach ($olData['docs'] as $doc) {
                        // Generate a consistent ID for Open Library books
                        $openLibraryId = $doc['key'] ?? ('OL_' . md5($doc['title'] . ($doc['author_name'][0] ?? '')));
                        
                        $book = [
                            'title' => $doc['title'] ?? 'Unknown Title',
                            'author_name' => $doc['author_name'] ?? ['Unknown Author'],
                            'first_publish_year' => $doc['first_publish_year'] ?? null,
                            'thumbnail' => isset($doc['cover_i']) ? 
                                "https://covers.openlibrary.org/b/id/{$doc['cover_i']}-M.jpg" : null,
                            'id' => $openLibraryId,
                            'is_favorite' => in_array($openLibraryId, $userFavorites),
                            'description' => $doc['description'] ?? 'No detailed description available for this book.'
                        ];
                        
                        $books[] = $book;
                    }
                }
            }
        } catch (Exception $e) {
            error_log("Open Library API fallback failed: " . $e->getMessage());
        }
    }
}

// Handle AJAX requests
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') {
    $html = '';
    
    if (!empty($books)) {
        $html .= '<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-8">';
        foreach ($books as $book) {
            $isFavorite = $book['is_favorite'] ?? false;
            $favoriteClass = $isFavorite ? 'text-red-500' : 'text-gray-400';
            
            $html .= '<div class="book-card bg-white dark:bg-gray-800 rounded-2xl overflow-hidden shadow-lg p-6 cursor-pointer transform hover:scale-105 transition-transform duration-300 relative" 
                         data-book=\'' . htmlspecialchars(json_encode($book), ENT_QUOTES, 'UTF-8') . '\'>
                <div class="favorite-btn absolute top-4 right-4 z-10" data-book-id="' . htmlspecialchars($book['id']) . '" onclick="toggleFavorite(\'' . htmlspecialchars($book['id']) . '\', ' . ($isFavorite ? 'false' : 'true') . ', \'' . htmlspecialchars(json_encode($book), ENT_QUOTES, 'UTF-8') . '\')">
                    <i class="ri-heart-3-fill text-2xl ' . $favoriteClass . ' hover:text-red-500 transition-colors"></i>
                </div>
                <div class="book-details" onclick="showBookDetails(this.parentNode)">
                    <img src="' . htmlspecialchars($book['thumbnail'] ?? 'https://placehold.co/400x600/0066FF/FFFFFF?text=BookieBoy') . '" 
                         alt="' . htmlspecialchars($book['title']) . '" 
                         class="w-full h-64 object-cover rounded-xl mb-6 lazy-load" data-src="' . htmlspecialchars($book['thumbnail'] ?? 'https://placehold.co/400x600/0066FF/FFFFFF?text=BookieBoy') . '"
                         onerror="this.src=\'https://placehold.co/400x600/0066FF/FFFFFF?text=BookieBoy\'">
                    <h3 class="text-xl font-bold mb-2 text-gray-900 dark:text-white">' . htmlspecialchars($book['title']) . '</h3>
                    <p class="text-gray-700 dark:text-gray-300 mb-2">' . htmlspecialchars(implode(', ', $book['author_name'])) . '</p>
                    <p class="text-gray-600 dark:text-gray-400 text-sm flex items-center gap-2">
                        <i class="ri-calendar-line"></i>
                        ' . ($book['first_publish_year'] ?? 'Year unknown') . '
                    </p>
                </div>
            </div>';
        }
        $html .= '</div>';
    } else {
        $html .= '<div class="text-center py-12"><p class="text-gray-700 dark:text-gray-300">No books found matching your search criteria.</p></div>';
    }
    
    header('Content-Type: application/json');
    echo json_encode(['html' => $html]);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Library Search</title>
    <!-- Immediately apply theme before any content loads to prevent flash -->
    <script>
        // Consistent theme handling across all pages
        (function() {
            const savedTheme = localStorage.getItem('theme') || localStorage.getItem('darkMode');
            const isDark = savedTheme === 'dark' || savedTheme === 'true';
            document.documentElement.classList.toggle('dark', isDark);
            document.querySelector('html').classList.toggle('dark', isDark);
            if (isDark) {
                document.body ? document.body.classList.add('dark') : 
                    window.addEventListener('DOMContentLoaded', () => document.body.classList.add('dark'));
            }
        })();
    </script>
    <!-- Load critical CSS first -->
    <style>
        :root {
            --primary-blue: #0066FF;
            --primary-yellow: #E6FF00;
            --dark-bg: #1a1a1a;
            --light-bg: #ffffff;
        }

        /* Base styles */
        body {
            font-family: 'Space Grotesk', sans-serif;
            margin: 0;
            padding: 0;
            background-color: var(--light-bg);
            color: #1a1a1a;
            transition: background-color 0.3s ease, color 0.3s ease;
        }

        /* Light theme styles */
        body:not(.dark) {
            background-color: var(--light-bg);
            color: #1a1a1a;
        }

        body:not(.dark) .book-card,
        body:not(.dark) .search-card {
            background-color: white;
            color: #1a1a1a;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }

        body:not(.dark) .search-input {
            background-color: white;
            color: #1a1a1a;
            border: 1px solid #e5e7eb;
        }

        body:not(.dark) .search-input::placeholder {
            color: #9ca3af;
        }

        /* Dark theme styles */
        body.dark {
            background-color: var(--dark-bg);
            color: white;
        }

        body.dark .book-card,
        body.dark .search-card {
            background-color: #2a2a2a;
            color: white;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        }

        body.dark .search-input {
            background-color: #2a2a2a;
            color: white;
            border: 1px solid #3a3a3a;
        }

        body.dark .search-input::placeholder {
            color: #6b7280;
        }

        /* Button styles */
        .btn {
            padding: 0.75rem 1.5rem;
            border-radius: 0.5rem;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-primary {
            background-color: var(--primary-blue);
            color: white;
        }

        .btn-primary:hover {
            background-color: #0052cc;
        }

        body.dark .btn-primary {
            background-color: var(--primary-yellow);
            color: #1a1a1a;
        }

        body.dark .btn-primary:hover {
            background-color: #ccff00;
        }

        /* Input styles */
        .search-input {
            padding: 0.75rem 1rem 0.75rem 3rem;
            border-radius: 0.75rem;
            width: 100%;
            transition: all 0.3s ease;
        }

        .search-input:focus {
            outline: none;
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(0, 102, 255, 0.1);
        }

        body.dark .search-input:focus {
            border-color: var(--primary-yellow);
            box-shadow: 0 0 0 3px rgba(230, 255, 0, 0.1);
        }
    </style>
    <!-- Defer non-critical CSS -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://cdn.jsdelivr.net/npm/remixicon@3.5.0/fonts/remixicon.css" rel="stylesheet" media="print" onload="this.media='all'">
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <script src="https://cdn.tailwindcss.com" defer></script>
    <!-- Shared CSS -->
    <link rel="stylesheet" href="css/styles.css" media="print" onload="this.media='all'">
    <noscript>
        <link href="https://cdn.jsdelivr.net/npm/remixicon@3.5.0/fonts/remixicon.css" rel="stylesheet">
        <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="css/styles.css">
    </noscript>
    <style>
        :root {
            --primary-blue: #0066FF;
            --primary-yellow: #E6FF00;
            --dark-bg: #1a1a1a;
            --light-bg: #f8fafc;
        }

        body {
            font-family: 'Space Grotesk', sans-serif;
            transition: background-color 0.3s ease;
        }

        /* Bold Typography Animation */
        .hero-text {
            font-size: 4rem;
            font-weight: 700;
            line-height: 1;
            letter-spacing: -0.02em;
            opacity: 1;
            transform: none;
            animation: none;
        }

        @keyframes heroFade {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Modern Card Effects */
        .book-card {
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            background: rgba(0, 0, 0, 0.4);
        }

        .dark .book-card {
            background: rgba(0, 0, 0, 0.4);
        }
        
        body:not(.dark) .book-card {
            background: white;
            color: var(--light-text);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }

        .book-card::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(45deg, var(--primary-blue), var(--primary-yellow));
            opacity: 0;
            transition: opacity 0.3s ease;
            z-index: -1;
        }

        .book-card:hover {
            transform: translateY(-10px) scale(1.02);
        }

        .book-card:hover::after {
            opacity: 0.1;
        }

        /* Search Suggestions */
        .suggestions-container {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border-radius: 1rem;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            margin-top: 0.5rem;
            z-index: 100;
            opacity: 0;
            transform: translateY(-10px);
            transition: all 0.3s ease;
            pointer-events: none; /* Disable interactions when hidden */
            visibility: hidden; /* Hide completely when not shown */
        }

        .suggestions-container.show {
            opacity: 1;
            transform: translateY(0);
            pointer-events: auto; /* Enable interactions when shown */
            visibility: visible; /* Show completely */
        }

        .suggestion-item {
            padding: 1rem 1.5rem;
            cursor: pointer;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .suggestion-item:hover {
            background: var(--light-bg);
            color: var(--primary-blue);
        }

        .dark .suggestion-item:hover {
            background: #2A2A2A;
            color: var(--primary-yellow);
        }
        
        /* Fix suggestion text colors */
        .suggestion-item .font-medium {
            color: #333333;
        }
        
        .dark .suggestion-item .font-medium {
            color: #f5f5f5;
        }
        
        .suggestion-item .text-sm {
            color: #666666;
        }
        
        .dark .suggestion-item .text-sm {
            color: #aaaaaa;
        }

        /* Input Field Styling */
        .search-input {
            background: transparent;
            border: 2px solid rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }

        .search-input:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 4px rgba(0, 102, 255, 0.1);
        }

        .dark .search-input {
            border-color: rgba(255, 255, 255, 0.1);
            color: white;
        }

        .dark .search-input:focus {
            border-color: var(--primary-yellow);
            box-shadow: 0 0 0 4px rgba(230, 255, 0, 0.1);
        }

        /* Improved dropdown styling */
        select.search-input {
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%236B7280'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
            background-position: right 1rem center;
            background-repeat: no-repeat;
            background-size: 1.5em 1.5em;
            padding-right: 2.5rem;
        }

        .dark select.search-input {
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%23ffffff'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
        }

        /* Ensure dropdown options are visible */
        select.search-input option {
            background-color: white;
            color: #1a1a1a;
            padding: 0.5rem 1rem;
        }

        .dark select.search-input option {
            background-color: #1A1A1A;
            color: white;
        }

        /* Search Form Styling */
        .search-card {
            background: white;
            border-radius: 1rem;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }

        .search-input {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 0.75rem;
            padding: 0.75rem 1rem 0.75rem 3rem;
            width: 100%;
            transition: all 0.3s ease;
        }

        .search-input:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(0, 102, 255, 0.1);
            outline: none;
        }

        .search-input-icon {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
        }

        /* Dark Mode Styles */
        .dark {
            background-color: var(--dark-bg);
            color: white;
        }

        .dark .bg-white {
            background-color: #1A1A1A;
        }

        .dark .text-gray-600 {
            color: #A0A0A0;
        }

        .dark .search-card {
            background-color: #1A1A1A;
        }
        
        body:not(.dark) .search-card {
            background-color: white;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }
        
        body:not(.dark) .modal-content {
            background-color: white;
            color: var(--light-text);
        }

        .dark .suggestions-container {
            background: #1A1A1A;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        /* Modal Animation */
        .modal-content {
            animation: modalSlide 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }

        @keyframes modalSlide {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        /* Prevent animation restart on search */
        body.initial-load .hero-text {
            opacity: 0;
            transform: translateY(20px);
            animation: heroFade 0.8s ease forwards;
        }

        /* Loading Animation Styles */
        .loading-dots span {
            width: 8px;
            height: 8px;
            background-color: var(--primary-blue);
            border-radius: 50%;
            display: inline-block;
            margin: 0 2px;
            opacity: 0;
            animation: loadingDots 1.4s infinite;
        }

        .loading-dots span:nth-child(2) {
            animation-delay: 0.2s;
        }

        .loading-dots span:nth-child(3) {
            animation-delay: 0.4s;
        }

        @keyframes loadingDots {
            0% {
                opacity: 0;
                transform: scale(0.5);
            }
            50% {
                opacity: 1;
                transform: scale(1);
            }
            100% {
                opacity: 0;
                transform: scale(0.5);
            }
        }

        /* Live Preview Overlay Styles */
        #live-preview-overlay {
            animation: fadeIn 0.3s ease forwards;
        }

        #live-preview-overlay .relative {
            animation: slideUp 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }
            to {
                opacity: 1;
            }
        }

        @keyframes slideUp {
            from {
                transform: translateY(50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        /* Close button pulse effect */
        #close-preview-btn i {
            transition: all 0.3s ease;
        }

        #close-preview-btn:hover i {
            transform: rotate(90deg);
        }
        
        /* Adjust iframe behavior */
        #preview-iframe {
            border-radius: 0.5rem;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }

        .search-card {
            transition: all 0.3s ease;
            transform-origin: top;
        }
    </style>
</head>
<body class="min-h-screen bg-light-bg dark:bg-dark-bg transition-colors duration-500 <?= empty($_GET) ? 'initial-load' : '' ?>">
    <!-- Theme Switch and Top Right Buttons -->
    <div class="fixed top-6 right-6 flex items-center gap-6 z-50">
        <div class="theme-switch" role="button" tabindex="0" aria-label="Toggle theme">
            <div class="theme-switch-circle"></div>
        </div>
        <a href="logout.php" class="btn flex items-center gap-2 px-6 py-3 bg-black text-white rounded-full hover:bg-gray-800 transition-colors">
            <i class="ri-logout-box-line text-lg"></i>
            <span>Logout</span>
        </a>
    </div>

    <!-- Logo -->
    <div class="fixed top-6 left-6 z-50">
        <a href="library_search.php" class="flex items-center gap-2">
            <i class="ri-book-open-line text-3xl text-primary-blue"></i>
            <span class="text-xl font-bold">BookieBoy</span>
        </a>
    </div>

    <!-- Main Header with backdrop blur -->
    <header class="fixed top-0 left-0 right-0 h-20 bg-white dark:bg-dark-bg bg-opacity-10 dark:bg-opacity-10 backdrop-blur-md z-30 shadow-sm"></header>

    <div class="container mx-auto px-4 py-8">
        <!-- User Welcome Section -->
        <div class="flex items-center justify-between mb-8 mt-20">
            <div>
                <h2 class="text-2xl font-bold">Welcome, <span id="username-display">Guest</span>!</h2>
                <p class="text-gray-600 dark:text-gray-400">What would you like to read today?</p>
            </div>
            
            <!-- Toggle View Buttons -->
            <div class="flex gap-4">
                <a href="?view=search" class="px-4 py-2 rounded-lg <?= $view === 'search' ? 'bg-primary-blue text-white' : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 border border-gray-300 dark:border-gray-700' ?> transition-colors">
                    <i class="ri-search-line mr-1"></i> Search Books
                </a>
                <?php if ($logged_in && !$is_guest): ?>
                <a href="?view=favorites" class="px-4 py-2 rounded-lg <?= $view === 'favorites' ? 'bg-primary-blue text-white' : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 border border-gray-300 dark:border-gray-700' ?> transition-colors">
                    <i class="ri-heart-3-fill mr-1"></i> My Favorites
                </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Hero Text -->
        <h1 class="hero-text text-6xl font-bold text-center mb-12">
            Find Your Next <span class="text-primary-blue">Book</span> Adventure
        </h1>

        <!-- Chatbot Redirect Button -->
        <div class="flex justify-center mb-6">
            <a href="chatbot.html" class="flex items-center gap-2 px-6 py-3 bg-white text-primary-blue border border-primary-blue rounded-full hover:bg-primary-blue hover:text-white transition-colors shadow-sm dark:bg-gray-800 dark:text-white dark:border-primary-blue dark:hover:text-white" style="font-weight:600;">
                <i class="ri-chat-3-line text-xl"></i>
                Book Recommendation Chatbot
            </a>
        </div>

        <?php if ($view === 'search'): ?>
        <!-- Search Form -->
        <form class="max-w-4xl mx-auto mb-12 search-card bg-white dark:bg-gray-800 rounded-xl p-6 shadow-sm" method="GET">
            <input type="hidden" name="view" value="search">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-4">
                <!-- Main Search -->
                <div class="lg:col-span-3">
                    <div class="relative">
                        <input type="text" 
                               name="keyword" 
                               id="keyword"
                               placeholder="Search by book title..."
                               value="<?= htmlspecialchars($keyword) ?>"
                               class="w-full px-6 py-4 bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 focus:outline-none focus:ring-2 focus:ring-primary-blue dark:text-white"
                               autocomplete="off"
                               required>
                        <i class="ri-search-line absolute right-6 top-1/2 -translate-y-1/2 text-gray-400"></i>
                        <!-- Search Suggestions -->
                        <div id="suggestions" class="absolute left-0 right-0 top-full mt-2 bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-200 dark:border-gray-700 overflow-hidden z-50 hidden">
                            <!-- Suggestions will be populated here -->
                        </div>
                    </div>
                </div>

                <div class="relative">
                    <input type="text" 
                           name="author" 
                           placeholder="Author" 
                           value="<?= htmlspecialchars($author) ?>"
                           class="search-input w-full px-6 py-4 rounded-xl text-lg pl-12">
                    <i class="ri-user-line absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-xl"></i>
                </div>

                <div class="relative">
                    <input type="text" 
                           name="year" 
                           placeholder="Year" 
                           value="<?= htmlspecialchars($year) ?>"
                           class="search-input w-full px-6 py-4 rounded-xl text-lg pl-12">
                    <i class="ri-calendar-line absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-xl"></i>
                </div>

                <div class="relative">
                    <select name="language" class="search-input w-full px-6 py-4 rounded-xl text-lg pl-12 appearance-none">
                        <option value="">All Languages</option>
                        <option value="en" <?= $language === 'en' ? 'selected' : '' ?>>English</option>
                        <option value="fr" <?= $language === 'fr' ? 'selected' : '' ?>>French</option>
                     
                        <option value="hi" <?= $language === 'hi' ? 'selected' : '' ?>>Hindi</option>
                        
                    </select>
                    <i class="ri-global-line absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-xl"></i>
                </div>

                <div class="relative">
                    <input type="text" 
                           name="genre" 
                           placeholder="Genre" 
                           value="<?= htmlspecialchars($genre) ?>"
                           class="search-input w-full px-6 py-4 rounded-xl text-lg pl-12">
                    <i class="ri-price-tag-3-line absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-xl"></i>
                </div>

                <div class="relative">
                    <input type="text" 
                           name="publisher" 
                           placeholder="Publisher" 
                           value="<?= htmlspecialchars($publisher) ?>"
                           class="search-input w-full px-6 py-4 rounded-xl text-lg pl-12">
                    <i class="ri-building-line absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-xl"></i>
                </div>
            </div>

            <button type="submit" id="searchButton" class="w-full mt-8 px-8 py-4 bg-primary-blue text-black-500 text-lg font-bold rounded-xl hover:bg-blue-600 hover:text-white transition-colors flex items-center justify-center gap-2">
                <i class="ri-search-line text-xl"></i>
                <span class="button-text">SEARCH BOOKS</span>
                <div class="loading-dots hidden">
                    <span></span>
                    <span></span>
                    <span></span>
                </div>
            </button>
        </form>
        <?php elseif ($view === 'favorites'): ?>
        <!-- Favorites Header -->
        <div class="max-w-4xl mx-auto mb-12 text-center">
            <h2 class="text-3xl font-bold mb-4">My Favorite Books</h2>
            <p class="text-gray-600 dark:text-gray-400">Books you've saved to your favorites collection.</p>
        </div>
        <?php endif; ?>

        <!-- Active Filters -->
        <div id="activeFilters" class="container mx-auto px-4 mt-4"></div>
        
        <!-- Results Container -->
        <div id="resultsContainer" class="container mx-auto px-4 py-8">
            <?php if ($view === 'search' && !empty($books)): ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-8">
                    <?php foreach ($books as $book): ?>
                        <?php $isFavorite = $book['is_favorite'] ?? false; ?>
                        <?php $favoriteClass = $isFavorite ? 'text-red-500' : 'text-gray-400'; ?>
                        <div class="book-card bg-white dark:bg-gray-800 rounded-2xl overflow-hidden shadow-lg p-6 cursor-pointer transform hover:scale-105 transition-transform duration-300 relative" 
                             data-book='<?= htmlspecialchars(json_encode($book), ENT_QUOTES, 'UTF-8') ?>'>
                            <div class="favorite-btn absolute top-4 right-4 z-10" data-book-id="<?= htmlspecialchars($book['id']) ?>" onclick="toggleFavorite('<?= htmlspecialchars($book['id']) ?>', <?= $isFavorite ? 'false' : 'true' ?>, <?= htmlspecialchars(json_encode($book), ENT_QUOTES, 'UTF-8') ?>)">
                                <i class="ri-heart-3-fill text-2xl <?= $favoriteClass ?> hover:text-red-500 transition-colors"></i>
                            </div>
                            <div class="book-details" onclick="showBookDetails(this.parentNode)">
                                <img src="<?= htmlspecialchars($book['thumbnail'] ?? 'https://placehold.co/400x600/0066FF/FFFFFF?text=BookieBoy') ?>" 
                                     alt="<?= htmlspecialchars($book['title']) ?>"
                                     class="w-full h-64 object-cover rounded-xl mb-6 lazy-load" data-src="<?= htmlspecialchars($book['thumbnail'] ?? 'https://placehold.co/400x600/0066FF/FFFFFF?text=BookieBoy') ?>"
                                     onerror="this.src='https://placehold.co/400x600/0066FF/FFFFFF?text=BookieBoy'">
                                <h3 class="text-xl font-bold mb-2 text-gray-900 dark:text-white"><?= htmlspecialchars($book['title']) ?></h3>
                                <p class="text-gray-700 dark:text-gray-300 mb-2"><?= htmlspecialchars(implode(', ', $book['author_name'])) ?></p>
                                <p class="text-gray-600 dark:text-gray-400 text-sm flex items-center gap-2">
                                    <i class="ri-calendar-line"></i>
                                    <?= $book['first_publish_year'] ?? 'Year unknown' ?>
                                </p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php elseif ($view === 'favorites'): ?>
                <!-- Favorites View -->
                <div id="favorites-container" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-8">
                    <!-- Will be populated with favorites via JavaScript -->
                    <div class="loading-favorites flex justify-center items-center col-span-full py-12">
                        <div class="loading-dots">
                            <span></span>
                            <span></span>
                            <span></span>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="text-center py-12">
                    <p class="text-gray-600 dark:text-gray-400">No books found matching your search criteria.</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- FAQ Section -->
        <div class="max-w-4xl mx-auto px-4 mb-24">
            <h2 class="text-4xl font-bold text-center mb-12 text-gray-900 dark:text-white">Frequently Asked Questions</h2>
            <div class="space-y-6">
                <div class="bg-white dark:bg-gray-800 rounded-xl p-6 shadow-lg">
                    <h3 class="text-xl font-bold mb-3 text-gray-900 dark:text-white">How do I search for books?</h3>
                    <p class="text-gray-700 dark:text-gray-300">Enter your search terms in the search box. You can filter by author, year, language, genre, and publisher to find exactly what you're looking for.</p>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl p-6 shadow-lg">
                    <h3 class="text-xl font-bold mb-3 text-gray-900 dark:text-white">Can I download books?</h3>
                    <p class="text-gray-700 dark:text-gray-300">Yes, you can download available books in PDF format or read them online through the Google Books platform.</p>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl p-6 shadow-lg">
                    <h3 class="text-xl font-bold mb-3 text-gray-900 dark:text-white">Are all books free?</h3>
                    <p class="text-gray-700 dark:text-gray-300">Most books in our collection are free to access. Some books might be available through the Google Books preview program.</p>
                </div>
            </div>
        </div>

        <!-- Footer -->
        <footer class="bg-white dark:bg-gray-800 py-12 mt-auto">
            <div class="max-w-7xl mx-auto px-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-12">
                    <div>
                        <h4 class="text-xl font-bold mb-4 text-gray-900 dark:text-white">About Us</h4>
                        <p class="text-gray-700 dark:text-gray-300">We provide easy access to millions of books through the Google Books API. Our mission is to make literature accessible to everyone.</p>
                    </div>
                    <div>
                        <h4 class="text-xl font-bold mb-4 text-gray-900 dark:text-white">Quick Links</h4>
                        <ul class="space-y-2">
                            <li><a href="#" class="text-gray-700 dark:text-gray-300 hover:text-primary-blue">Home</a></li>
                            <li><a href="#faq" class="text-gray-700 dark:text-gray-300 hover:text-primary-blue">FAQ</a></li>
                            <li><a href="https://books.google.com" target="_blank" class="text-gray-700 dark:text-gray-300 hover:text-primary-blue">Google Books</a></li>
                        </ul>
                    </div>
                    <div>
                        <h4 class="text-xl font-bold mb-4 text-gray-900 dark:text-white">Contact</h4>
                        <p class="text-gray-700 dark:text-gray-300">Have questions? Email us at:</p>
                        <a href="mailto:karthikyernana@gmail.com" class="text-primary-blue hover:underline">karthikyernana@gmail.com</a>
                    </div>
                </div>
                <div class="border-t border-gray-200 dark:border-gray-700 mt-12 pt-6 text-center text-gray-700 dark:text-gray-300">
                    <p>&copy; <?= date('Y') ?> Digital Library. All rights reserved.</p>
                </div>
            </div>
        </footer>

        <!-- Book Details Modal -->
        <div id="book-details-modal" class="fixed inset-0 flex items-center justify-center z-50 bg-black bg-opacity-50 hidden">
            <div class="modal-content bg-white dark:bg-gray-800 rounded-xl p-8 max-w-3xl mx-auto max-h-[90vh] overflow-hidden relative">
                <button id="modal-close-btn" class="absolute top-4 right-4 text-gray-500 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white">
                    <i class="ri-close-line text-2xl"></i>
                </button>
                
                <div class="modal-body">
                    <h2 id="modal-book-title" class="text-2xl font-bold mb-4 text-gray-900 dark:text-white"></h2>
                    
                    <div class="flex flex-col md:flex-row gap-6">
                        <div class="flex-shrink-0 w-full md:w-48">
                            <img id="modal-book-cover" class="w-full h-auto object-cover rounded-lg lazy-load" data-src="" alt="Book cover">
                            <div class="mt-4 flex flex-col gap-2">
                                <button id="modal-favorite-btn" class="px-4 py-2 rounded-full flex items-center justify-center gap-2 transition-colors border" data-book-id="">
                                    <i class="ri-heart-3-fill"></i>
                                    <span>Add to Favorites</span>
                                </button>
                                <button id="modal-live-preview-btn" class="px-4 py-2 bg-green-600 text-white rounded-full hover:bg-green-700 transition-colors inline-flex items-center justify-center gap-2">
                                    <i class="ri-book-open-line"></i>
                                    <span>Google Books</span>
                                </button>
                            </div>
                        </div>
                        
                        <div class="flex-grow">
                            <div class="flex flex-wrap gap-4 mb-4">
                                <div class="flex items-center gap-2 text-black-700 dark:text-black-700">
                                    <i class="ri-user-line"></i>
                                    <span id="modal-book-author"></span>
                                </div>
                                <div class="flex items-center gap-2 text-black-700 dark:text-black-700">
                                    <i class="ri-calendar-line"></i>
                                    <span id="modal-book-year"></span>
                                </div>
                                <div class="flex items-center gap-2 text-black-700 dark:text-black-700">
                                    <i class="ri-book-open-line"></i>
                                    <span id="modal-book-pages"></span>
                                </div>
                                <div class="flex items-center gap-2 text-black-700 dark:text-black-700">
                                    <i class="ri-translate-2"></i>
                                    <span id="modal-book-language"></span>
                                </div>
                            </div>
                            
                            <div class="mb-4">
                                <h3 class="text-lg font-semibold mb-2 text-gray-900 dark:text-white">Description</h3>
                                <div class="max-h-[200px] overflow-y-auto pr-2 custom-scrollbar">
                                    <p id="modal-book-description" class="text-black-700 dark:text-black-700"></p>
                                </div>
                            </div>
                            
                            <!-- Preview section removed and button added to sidebar -->
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Notification Popup -->
        <div id="notification" class="notification hidden"></div>

        <!-- Scripts -->
        <script>
            // Set PHP variables for JS
            const phpUsername = '<?php echo isset($_SESSION["username"]) ? htmlspecialchars($_SESSION["username"]) : "Guest"; ?>';
            const view = '<?php echo $view; ?>';
        </script>

        <!-- Firebase Scripts -->
        <script src="https://www.gstatic.com/firebasejs/8.10.1/firebase-app.js"></script>
        <script src="https://www.gstatic.com/firebasejs/8.10.1/firebase-auth.js"></script>
        <script src="https://www.gstatic.com/firebasejs/8.10.1/firebase-firestore.js"></script>
        <script src="firebase-config.js"></script>
        
        <!-- App Scripts -->
        <!-- <script src="js/shared_theme.js"></script> -->
        <script src="js/book-functions.js"></script>
        <script src="js/scripts.js"></script>

        <!-- Search Suggestions Implementation -->
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const searchInput = document.getElementById('keyword');
                const suggestionsContainer = document.getElementById('suggestions');
                let debounceTimer;

                // Show/hide suggestions
                function toggleSuggestions(show) {
                    suggestionsContainer.classList.toggle('hidden', !show);
                }

                // Fetch suggestions from API
                async function fetchSuggestions(query) {
                    if (!query || query.length < 2) {
                        toggleSuggestions(false);
                        return;
                    }

                    try {
                        const response = await fetch(`https://openlibrary.org/search.json?q=${encodeURIComponent(query)}&limit=5`);
                        const data = await response.json();
                        
                        if (data.docs && data.docs.length > 0) {
                            const suggestionsHTML = data.docs.map(book => {
                                const title = book.title || 'Untitled';
                                const author = book.author_name ? book.author_name.join(', ') : 'Unknown Author';
                                return `
                                    <div class="suggestion-item p-3 hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer border-b border-gray-200 dark:border-gray-700 last:border-0" 
                                         data-title="${title}">
                                        <div class="font-medium text-gray-800 dark:text-gray-200">${title}</div>
                                        <div class="text-sm text-gray-500 dark:text-gray-400">${author}</div>
                                    </div>
                                `;
                            }).join('');
                            
                            suggestionsContainer.innerHTML = suggestionsHTML;
                            toggleSuggestions(true);
                            
                            // Add click handlers to suggestion items
                            document.querySelectorAll('.suggestion-item').forEach(item => {
                                item.addEventListener('click', function() {
                                    searchInput.value = this.dataset.title;
                                    toggleSuggestions(false);
                                    searchInput.focus();
                                });
                            });
                        } else {
                            toggleSuggestions(false);
                        }
                    } catch (error) {
                        console.error('Error fetching suggestions:', error);
                        toggleSuggestions(false);
                    }
                }

                // Debounce input events
                searchInput.addEventListener('input', function() {
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(() => {
                        fetchSuggestions(this.value.trim());
                    }, 300);
                });

                // Hide suggestions when clicking outside
                document.addEventListener('click', function(e) {
                    if (!searchInput.contains(e.target) && !suggestionsContainer.contains(e.target)) {
                        toggleSuggestions(false);
                    }
                });

                // Keyboard navigation for suggestions
                searchInput.addEventListener('keydown', function(e) {
                    if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter') {
                        const suggestions = document.querySelectorAll('.suggestion-item');
                        if (!suggestions.length) return;
                        
                        let currentIndex = -1;
                        suggestions.forEach((item, index) => {
                            if (item.classList.contains('bg-gray-100') || item.classList.contains('dark:bg-gray-700')) {
                                currentIndex = index;
                            }
                        });
                        
                        if (e.key === 'ArrowDown') {
                            e.preventDefault();
                            currentIndex = (currentIndex + 1) % suggestions.length;
                        } else if (e.key === 'ArrowUp') {
                            e.preventDefault();
                            currentIndex = (currentIndex - 1 + suggestions.length) % suggestions.length;
                        } else if (e.key === 'Enter' && currentIndex >= 0) {
                            e.preventDefault();
                            searchInput.value = suggestions[currentIndex].dataset.title;
                            toggleSuggestions(false);
                            return;
                        }
                        
                        suggestions.forEach(item => {
                            item.classList.remove('bg-gray-100', 'dark:bg-gray-700');
                        });
                        
                        if (currentIndex >= 0) {
                            suggestions[currentIndex].classList.add('bg-gray-100', 'dark:bg-gray-700');
                        }
                    }
                });
            });
        </script>

        <!-- Add Firebase Scripts -->
        <script>
            // Get username from sessionStorage
            document.addEventListener('DOMContentLoaded', function() {
                const username = sessionStorage.getItem('username') || '<?php echo isset($_SESSION["username"]) ? htmlspecialchars($_SESSION["username"]) : "Guest"; ?>';
                
                if (username) {
                    document.getElementById('username-display').textContent = username;
                }
            });
        </script>

        <!-- Book Details Modal Handling -->
        <script>
            // Fix book card click handling
            document.addEventListener('DOMContentLoaded', function() {
                const bookCards = document.querySelectorAll('.book-card');
                
                // Add click event to each card
                bookCards.forEach(card => {
                    card.addEventListener('click', function(e) {
                        // Ensure we correctly handle the click by parsing data
                        if (this.dataset.book) {
                            try {
                                const bookData = JSON.parse(this.dataset.book);
                                showBookDetails(bookData);
                            } catch (error) {
                                console.error("Error parsing book data:", error);
                                // Fallback to passing the element directly
                                showBookDetails(this);
                            }
                        }
                    });
                });

                // Ensure preview button works
                const previewBtn = document.getElementById('modal-live-preview-btn');
                if (previewBtn) {
                    // Extra safety measure to ensure the button always works
                    previewBtn.addEventListener('click', function() {
                        if (window.currentBook) {
                            showLivePreview(window.currentBook);
                        }
                    });
                }
            });
        </script>

        <!-- Enhanced Search Functionality -->
        <script>
            // Improve the form submission for search with year
            document.addEventListener('DOMContentLoaded', function() {
                const searchForm = document.querySelector('form');
                
                searchForm.addEventListener('submit', function(e) {
                    // Get values for debugging
                    const keyword = document.querySelector('[name="keyword"]').value;
                    const year = document.querySelector('[name="year"]').value;
                    
                    // Log the values being searched
                    console.log('Searching with keyword:', keyword, 'year:', year);
                    
                    // Continue with form submission (no need to prevent default)
                });
            });
        </script>
        
        <!-- Lazy Load Images -->
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const lazyImages = document.querySelectorAll('img.lazy-load');
                
                lazyImages.forEach(image => {
                    const src = image.dataset.src;
                    if (src) {
                        image.src = src;
                    }
                });
            });
        </script>
        
        <!-- Optimize JavaScript Execution -->
        <script>
            // Optimize JavaScript execution by deferring non-critical scripts
            document.addEventListener('DOMContentLoaded', function() {
                const nonCriticalScripts = document.querySelectorAll('script[defer]');
                
                nonCriticalScripts.forEach(script => {
                    script.removeAttribute('defer');
                });
            });
        </script>
        
        <!-- Script for Book Cards Template -->
        <script>
            // Template for book card with the heart icon always shown
            function createBookCard(bookData, isFavorite) {
                return `
                    <div class="book-card relative" data-book-id="${bookData.id}" data-book-info='${JSON.stringify(bookData)}'>
                        <div class="favorite-btn absolute top-4 right-4 z-10" onclick="event.stopPropagation();">
                            <i class="ri-heart-3-fill text-2xl ${isFavorite ? 'text-red-500' : 'text-gray-400'} hover:text-red-500 transition-colors"></i>
                        </div>
                        <div class="book-details" onclick="showBookDetails(this.parentNode)">
                            <img src="${bookData.thumbnail || 'https://placehold.co/400x600/0066FF/FFFFFF?text=BookieBoy'}" 
                                 alt="${bookData.title}"
                                 class="w-full h-64 object-cover rounded-xl mb-6 lazy-load" data-src="${bookData.thumbnail || 'https://placehold.co/400x600/0066FF/FFFFFF?text=BookieBoy'}"
                                 onerror="this.src='https://placehold.co/400x600/0066FF/FFFFFF?text=BookieBoy'">
                            <h3 class="text-xl font-bold mb-2 text-gray-900 dark:text-white">${bookData.title}</h3>
                            <p class="text-gray-700 dark:text-gray-300 mb-2">${bookData.author_name.join(', ')}</p>
                            <p class="text-gray-600 dark:text-gray-400 text-sm flex items-center gap-2">
                                <i class="ri-calendar-line"></i>
                                ${bookData.publish_year || 'Unknown'}
                            </p>
                        </div>
                    </div>
                `;
            }
        </script>
        
        <!-- Script for Search Results -->
        <script>
            // Update search result rendering to use proper heart icons
            function processSearchResults(data) {
                if (!data.items || data.items.length === 0) {
                    document.getElementById('books-grid').innerHTML = `
                        <div class="col-span-full text-center py-10">
                            <i class="ri-book-line text-5xl mb-4 text-gray-400"></i>
                            <p class="text-gray-500 dark:text-gray-400">No books found matching your search criteria</p>
                        </div>
                    `;
                    return;
                }

                const books = [];
                
                data.items.forEach(item => {
                    if (item.volumeInfo) {
                        const volumeInfo = item.volumeInfo;
                        const authors = volumeInfo.authors || ['Unknown Author'];
                        
                        const book = {
                            id: item.id,
                            title: volumeInfo.title || 'Untitled',
                            author_name: authors,
                            publish_year: volumeInfo.publishedDate ? volumeInfo.publishedDate.substring(0, 4) : 'Unknown',
                            publisher: volumeInfo.publisher || 'Unknown Publisher',
                            language: volumeInfo.language || 'Unknown',
                            page_count: volumeInfo.pageCount || null,
                            description: volumeInfo.description || null,
                            preview_link: volumeInfo.previewLink || null,
                            thumbnail: volumeInfo.imageLinks?.thumbnail || null
                        };
                        
                        books.push(book);
                    }
                });
                
                renderSearchResults(books);
            }
        </script>

        <!-- Theme Toggle Script -->
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const themeSwitch = document.querySelector('.theme-switch');
                const body = document.body;
                const html = document.documentElement;

                // Function to set theme
                function setTheme(isDark) {
                    if (isDark) {
                        body.classList.add('dark');
                        html.classList.add('dark');
                        document.documentElement.classList.add('dark');
                    } else {
                        body.classList.remove('dark');
                        html.classList.remove('dark');
                        document.documentElement.classList.remove('dark');
                    }
                    localStorage.setItem('darkMode', isDark);
                }

                // Function to toggle theme
                function toggleTheme() {
                    const isDark = body.classList.contains('dark');
                    setTheme(!isDark);
                }

                // Set initial theme
                const savedTheme = localStorage.getItem('darkMode');
                setTheme(savedTheme === 'true');

                // Add click event listener
                if (themeSwitch) {
                    themeSwitch.addEventListener('click', toggleTheme);
                }

                // Log theme state for debugging
                console.log('Initial theme state:', {
                    isDark: body.classList.contains('dark'),
                    savedTheme: localStorage.getItem('darkMode'),
                    hasThemeSwitch: !!themeSwitch
                });
            });
        </script>
    </body>
</html>