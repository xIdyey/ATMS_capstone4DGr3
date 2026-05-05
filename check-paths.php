<?php
require_once __DIR__ . '/init.php';

echo "<h1>Path Diagnostic Check</h1>";
echo "<pre>";
echo "ROOT_PATH: " . ROOT_PATH . "\n\n";
echo "BASE_URL: " . BASE_URL . "\n";
echo "BASE_PATH: " . BASE_PATH . "\n\n";
echo "Testing baseUrl() function:\n";
echo "baseUrl('dashboard.php'): " . baseUrl('dashboard.php') . "\n";
echo "baseUrl('admin/users.php'): " . baseUrl('admin/users.php') . "\n";
echo "baseUrl('register.php'): " . baseUrl('register.php') . "\n\n";
echo "Server Variables:\n";
echo "HTTP_HOST: " . ($_SERVER['HTTP_HOST'] ?? 'not set') . "\n";
echo "REQUEST_URI: " . ($_SERVER['REQUEST_URI'] ?? 'not set') . "\n";
echo "SCRIPT_NAME: " . ($_SERVER['SCRIPT_NAME'] ?? 'not set') . "\n";
echo "PHP_SELF: " . ($_SERVER['PHP_SELF'] ?? 'not set') . "\n";
echo "DOCUMENT_ROOT: " . ($_SERVER['DOCUMENT_ROOT'] ?? 'not set') . "\n";
echo "\n__FILE__: " . __FILE__ . "\n";
echo "__DIR__: " . __DIR__ . "\n";
echo "</pre>";
?>
