<?php
/**
 * Database Configuration
 * Alumni Tracking Management System (ATMS)
 * 
 * This file contains database connection settings and helper functions
 */

// Database configuration constants
define('DB_HOST', 'localhost');
define('DB_USER', 'u450759339_dbATMS02');
define('DB_PASS', 'ATMSdb.02');
define('DB_NAME', 'u450759339_dbATMS02');
define('DB_CHARSET', 'utf8mb4');

// Create database connection
function getDBConnection() {
    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        
        // Check connection
        if ($conn->connect_error) {
            throw new Exception("Connection failed: " . $conn->connect_error);
        }
        
        // Set charset
        $conn->set_charset(DB_CHARSET);
        
        // Set timezone to match PHP timezone (Asia/Manila = +08:00)
        $conn->query("SET time_zone = '+08:00'");
        
        return $conn;
    } catch (Exception $e) {
        // Log error and show user-friendly message
        error_log("Database Connection Error: " . $e->getMessage());
        die("Database connection error. Please contact administrator.");
    }
}

// Global database connection
$conn = getDBConnection();

// Mark database as connected
define('DB_CONNECTED', true);

// Helper function to escape strings
function clean($conn, $string) {
    return $conn->real_escape_string(trim($string));
}

// Helper function for prepared statements
function executeQuery($conn, $sql, $types = "", $params = []) {
    $stmt = $conn->prepare($sql);
    
    if ($stmt === false) {
        error_log("SQL Prepare Error: " . $conn->error);
        return false;
    }
    
    if (!empty($types) && !empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    $result = $stmt->execute();
    
    if (!$result) {
        error_log("SQL Execute Error: " . $stmt->error);
        return false;
    }
    
    return $stmt;
}

// Helper function to get single row
function fetchOne($conn, $sql, $types = "", $params = []) {
    $stmt = executeQuery($conn, $sql, $types, $params);
    
    if ($stmt === false) {
        return null;
    }
    
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    
    return $row;
}

// Helper function to get multiple rows
function fetchAll($conn, $sql, $types = "", $params = []) {
    $stmt = executeQuery($conn, $sql, $types, $params);
    
    if ($stmt === false) {
        return [];
    }
    
    $result = $stmt->get_result();
    $rows = [];
    
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    
    $stmt->close();
    
    return $rows;
}

// Close connection function
function closeConnection($conn) {
    if ($conn) {
        $conn->close();
    }
}
?>