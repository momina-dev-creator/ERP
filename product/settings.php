<?php
/**
 * Dizoora ERP - Product workspace settings
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
$userId = (int)($_SESSION['user_id'] ?? 0);

require __DIR__ . '/../includes/settings_page.php';
