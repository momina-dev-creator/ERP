<?php
/**
 * Dizoora ERP - Product Database Connection
 */
define('DB_HOST_PRODUCT', 'localhost');
define('DB_USER_PRODUCT', 'root');
define('DB_PASS_PRODUCT', '');
define('DB_NAME_PRODUCT', 'dizoora_product_db');

function getProductDBConnection() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            // First connect without DB to allow database auto-creation if needed
            $dsnCheck = "mysql:host=" . DB_HOST_PRODUCT . ";charset=utf8mb4";
            $tempPdo = new PDO($dsnCheck, DB_USER_PRODUCT, DB_PASS_PRODUCT, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
            ]);
            $tempPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME_PRODUCT . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
            
            $dsn = "mysql:host=" . DB_HOST_PRODUCT . ";dbname=" . DB_NAME_PRODUCT . ";charset=utf8mb4";
            $pdo = new PDO($dsn, DB_USER_PRODUCT, DB_PASS_PRODUCT, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]);
        } catch (PDOException $e) {
            die("Product Database Connection Failed: " . $e->getMessage());
        }
    }
    return $pdo;
}
