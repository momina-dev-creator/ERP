<?php
/**
 * Dizoora ERP - Service Database Connection
 */
define('DB_HOST_SERVICE', 'localhost');
define('DB_USER_SERVICE', 'root');
define('DB_PASS_SERVICE', '');
define('DB_NAME_SERVICE', 'dizoora_service_db');

function getServiceDBConnection() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            // First connect without DB to allow database auto-creation if needed
            $dsnCheck = "mysql:host=" . DB_HOST_SERVICE . ";charset=utf8mb4";
            $tempPdo = new PDO($dsnCheck, DB_USER_SERVICE, DB_PASS_SERVICE, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
            ]);
            $tempPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME_SERVICE . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
            
            $dsn = "mysql:host=" . DB_HOST_SERVICE . ";dbname=" . DB_NAME_SERVICE . ";charset=utf8mb4";
            $pdo = new PDO($dsn, DB_USER_SERVICE, DB_PASS_SERVICE, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]);
        } catch (PDOException $e) {
            die("Service Database Connection Failed: " . $e->getMessage());
        }
    }
    return $pdo;
}
