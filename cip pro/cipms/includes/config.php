<?php
// Database configuration
define('DB_SERVER', 'localhost');
define('DB_USERNAME', 'root');
define('DB_PASSWORD', '');
define('DB_NAME', 'cipmsdb');

// Attempt to connect to MySQL database
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);

// Check connection
if($conn === false){
    die("ERROR: Could not connect to database. " . $conn->connect_error);
}

// Set charset to utf8
$conn->set_charset("utf8");

// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Define base URL
// Detect if running on PHP built-in server (port 8000) or Apache
$port = isset($_SERVER['SERVER_PORT']) ? $_SERVER['SERVER_PORT'] : '';
$server_software = $_SERVER['SERVER_SOFTWARE'] ?? '';
$is_builtin_server = ($port == '8000' || strpos($server_software, 'PHP') !== false || strpos($server_software, 'Development Server') !== false);

if ($is_builtin_server) {
    // PHP built-in server - no /cipms prefix needed since we're running from cipms directory
    $base_url = 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost:8000');
} else {
    // Apache/Nginx - check if /cipms is already in the path
    $request_uri = $_SERVER['REQUEST_URI'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (strpos($request_uri, '/cipms') === 0) {
        // Already has /cipms in path
        $base_url = 'http://' . $host;
    } else {
        // Need to add /cipms prefix
        $base_url = 'http://' . $host . '/cipms';
    }
}

// Include functions
require_once 'functions.php';
?>
