<?php
/**
 * Dizoora ERP - Dynamic Database Router
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/product_database.php';
require_once __DIR__ . '/service_database.php';

function getDBConnection($forcedType = null) {
    $type = $forcedType ?? ($_SESSION['business_type'] ?? null);

    if ($type === 'product') {
        $pdo = getProductDBConnection();
        ensureTenantSchema($pdo, 'product');
        return $pdo;
    } elseif ($type === 'service') {
        $pdo = getServiceDBConnection();
        ensureTenantSchema($pdo, 'service');
        return $pdo;
    } else {
        // Fallback default: try session business type or throw exception
        if (isset($_SESSION['business_type']) && $_SESSION['business_type'] === 'service') {
            $pdo = getServiceDBConnection();
            ensureTenantSchema($pdo, 'service');
            return $pdo;
        }
        $pdo = getProductDBConnection();
        ensureTenantSchema($pdo, 'product');
        return $pdo;
    }
}

/**
 * Ensure all tenant-owned tables have a business_id column and index.
 * Runs once per session per database type for zero overhead on subsequent requests.
 */
function ensureTenantSchema(PDO $pdo, string $type): void {
    $sessionKey = 'tenant_schema_migrated_' . $type;
    if (!empty($_SESSION[$sessionKey])) {
        return;
    }

    $tables = ($type === 'service')
        ? ['service_categories', 'customers', 'services', 'service_orders', 'invoices', 'appointments', 'expenses']
        : ['categories', 'suppliers', 'customers', 'units', 'products', 'purchases', 'sales', 'expenses', 'stock_logs'];

    try {
        $defaultBid = $pdo->query("SELECT MIN(id) FROM businesses")->fetchColumn();
        $defaultBid = $defaultBid ? (int)$defaultBid : null;

        foreach ($tables as $table) {
            $tableExists = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table))->fetchColumn();
            if (!$tableExists) {
                continue;
            }
            $colExists = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE 'business_id'")->fetchColumn();
            if (!$colExists) {
                $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `business_id` INT NULL AFTER `id`, ADD INDEX `idx_{$table}_business_id` (`business_id`)");
                if ($defaultBid !== null) {
                    $stmt = $pdo->prepare("UPDATE `{$table}` SET `business_id` = :bid WHERE `business_id` IS NULL");
                    $stmt->execute([':bid' => $defaultBid]);
                }
            }
        }
        // Older service-module code saved rows without a business_id. Those rows used to
        // show up for every tenant. If the workspace has exactly one business they can only
        // be that business's, so claim them; with several businesses the owner is unknown,
        // so they are left unassigned (and hidden) rather than guessed.
        if ($type === 'service') {
            $businessCount = (int)$pdo->query("SELECT COUNT(*) FROM businesses")->fetchColumn();
            if ($businessCount === 1 && $defaultBid !== null) {
                foreach ($tables as $table) {
                    $tableExists = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table))->fetchColumn();
                    if ($tableExists) {
                        $stmt = $pdo->prepare("UPDATE `{$table}` SET `business_id` = :bid WHERE `business_id` IS NULL");
                        $stmt->execute([':bid' => $defaultBid]);
                    }
                }
            }
        }
        $_SESSION[$sessionKey] = true;
    } catch (PDOException $e) {
        // Silently ignore if tables aren't created yet (e.g. during setup_db.php)
    }
}
