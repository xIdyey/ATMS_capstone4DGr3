<?php
/**
 * Legacy redirect file
 * This file has been consolidated with import-students.php
 * All Student IDs management functionality is now in import-students.php
 */

require_once __DIR__ . '/../init.php';
header('Location: ' . baseUrl('admin/import-students.php'));
exit();
