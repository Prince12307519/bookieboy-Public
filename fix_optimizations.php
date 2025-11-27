<?php
// Enable error reporting for debugging
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "<h1>Fixing BookieBoy Optimizations</h1>";

// Files to check and fix
$files = [
    'library_search.php',
    'login.php'
];

foreach ($files as $file) {
    echo "<h2>Checking $file</h2>";
    
    if (!file_exists($file)) {
        echo "<p style='color:red;'>Error: $file does not exist!</p>";
        continue;
    }
    
    // Read the file
    $content = file_get_contents($file);
    $original = $content;
    $fixed = false;
    
    // Fix 1: Fix database connection
    if (strpos($content, 'require_once \'db_connect.php\'') !== false) {
        $content = str_replace(
            'require_once \'db_connect.php\'',
            '$db = require \'db_connect.php\'',
            $content
        );
        $fixed = true;
        echo "<p>Fixed database connection inclusion.</p>";
    }
    
    // Fix 2: Fix the redirects in both files
    if ($file === 'login.php' && strpos($content, '// For debugging - comment out the redirect') !== false) {
        $content = str_replace(
            "// For debugging - comment out the redirect\n// if (isset(\$_SESSION['logged_in']) && \$_SESSION['logged_in']) {\n//     header(\"Location: library_search.php\");\n//     exit();\n// }",
            "// Check login status\nif (isset(\$_SESSION['logged_in']) && \$_SESSION['logged_in']) {\n    header(\"Location: library_search.php\");\n    exit();\n}",
            $content
        );
        $fixed = true;
        echo "<p>Fixed login page redirect.</p>";
    }
    
    if ($file === 'library_search.php' && strpos($content, '// Comment out the redirect temporarily for debugging') !== false) {
        $content = str_replace(
            "// Comment out the redirect temporarily for debugging\n// if (!\$logged_in) {\n//     header(\"Location: login.php\");\n//     exit();\n// }",
            "// Check login status\nif (!isset(\$_SESSION['logged_in']) || !\$_SESSION['logged_in']) {\n    header(\"Location: login.php\");\n    exit();\n}",
            $content
        );
        $fixed = true;
        echo "<p>Fixed library page redirect.</p>";
    }
    
    // Fix 3: Remove lazy loading if it's causing issues
    if (strpos($content, 'lazy-load') !== false) {
        $content = str_replace('lazy-load', '', $content);
        $fixed = true;
        echo "<p>Removed lazy loading for images.</p>";
    }
    
    // Fix 4: Remove caching if it's causing issues
    if (strpos($content, 'Create cache directory') !== false) {
        $cachingCode = "// Create cache directory if it doesn't exist
    \$cacheDir = __DIR__ . '/cache';
    if (!file_exists(\$cacheDir)) {
        mkdir(\$cacheDir, 0755, true);
    }
    
    // Generate cache key based on search parameters
    \$cacheKey = md5(\$url);
    \$cacheFile = \$cacheDir . '/' . \$cacheKey . '.json';
    
    // Check if we have a cached result that's less than 24 hours old
    if (file_exists(\$cacheFile) && (time() - filemtime(\$cacheFile) < 86400)) {
        \$response = file_get_contents(\$cacheFile);
    } else {
        // Make the API request with a timeout to prevent long waits
        \$context = stream_context_create([
            'http' => [
                'timeout' => 5 // 5 second timeout
            ]
        ]);
        \$response = @file_get_contents(\$url, false, \$context);
        
        // Cache the result if successful
        if (\$response) {
            file_put_contents(\$cacheFile, \$response);
        }
    }";
        
        $content = str_replace($cachingCode, "// Make the API request
    \$response = @file_get_contents(\$url);", $content);
        $fixed = true;
        echo "<p>Removed caching system for API responses.</p>";
    }
    
    // Save the file if changes were made
    if ($fixed && $content !== $original) {
        if (file_put_contents($file, $content)) {
            echo "<p style='color:green;'>Successfully fixed $file</p>";
        } else {
            echo "<p style='color:red;'>Failed to write changes to $file. Check file permissions.</p>";
        }
    } else if (!$fixed) {
        echo "<p>No fixes needed for $file</p>";
    }
}

// Fix the db_connect.php file to ensure it returns the connection
if (file_exists('db_connect.php')) {
    echo "<h2>Checking db_connect.php</h2>";
    $dbContent = file_get_contents('db_connect.php');
    $originalDb = $dbContent;
    $fixedDb = false;
    
    // Ensure the file returns the database connection
    if (strpos($dbContent, 'return $db;') === false) {
        // Add the return statement before the closing PHP tag
        $dbContent = str_replace('?>', "// Return the database connection\nreturn \$db;\n?>", $dbContent);
        $fixedDb = true;
        echo "<p>Added return statement for database connection.</p>";
    }
    
    // Save the file if changes were made
    if ($fixedDb && $dbContent !== $originalDb) {
        if (file_put_contents('db_connect.php', $dbContent)) {
            echo "<p style='color:green;'>Successfully fixed db_connect.php</p>";
        } else {
            echo "<p style='color:red;'>Failed to write changes to db_connect.php. Check file permissions.</p>";
        }
    } else if (!$fixedDb) {
        echo "<p>No fixes needed for db_connect.php</p>";
    }
}

echo "<h2>Next Steps</h2>";
echo "<p>The optimizations have been reverted to fix loading issues. Please try accessing the following pages:</p>";
echo "<ul>";
echo "<li><a href='login.php'>Login Page</a></li>";
echo "<li><a href='library_search.php'>Library Search Page</a></li>";
echo "</ul>";

echo "<p>If you're still having issues, please run the <a href='test.php'>troubleshooting test</a> to diagnose problems.</p>";
echo "<p>You can also try running the <a href='create_database.php'>database setup</a> to ensure your database is properly configured.</p>";
?>
