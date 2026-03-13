<?php
// Database configuration - CHANGE these values for your setup
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'buywise');

function getDbConnection()
{
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

    if ($conn->connect_error) {
        die('Database connection failed: ' . $conn->connect_error);
    }

    // Optional: set UTF-8
    $conn->set_charset('utf8mb4');

    return $conn;
}

/**
 * Log each search query into database.
 */
function logSearch($productName)
{
    $conn = getDbConnection();

    $stmt = $conn->prepare('INSERT INTO search_logs (product_name) VALUES (?)');
    if ($stmt) {
        $stmt->bind_param('s', $productName);
        $stmt->execute();
        $stmt->close();
    }

    $conn->close();
}
