<?php
require_once __DIR__ . '/init.php';

// Clear PHP OpCache
if (function_exists('opcache_reset')) {
    opcache_reset();
    echo "OpCache cleared successfully!";
} else {
    echo "OpCache is not enabled.";
}

// Clear file stat cache
clearstatcache();

echo "<br>File stat cache cleared!<br>";
echo "<a href='" . baseUrl('profile.php') . "'>Go to Profile</a>";
?>
