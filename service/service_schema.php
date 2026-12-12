<?php
/**
 * Dizoora ERP - Service workspace schema
 *
 * Adds the tables and columns the professional service pages need.
 * Safe to call on every request: it stops after the first call and
 * checks each column before it runs an ALTER.
 */

if (!function_exists('svc_ensure_schema')) {

function svc_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $engine = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

    $pdo->exec("CREATE TABLE IF NOT EXISTS service_staff (
        id INT AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        name VARCHAR(120) NOT NULL,
        role VARCHAR(80) DEFAULT NULL,
        email VARCHAR(150) DEFAULT NULL,
        phone VARCHAR(40) DEFAULT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        KEY idx_svc_staff_business (business_id)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS service_order_events (
        id INT AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        order_id INT NOT NULL,
        event VARCHAR(40) NOT NULL,
        detail VARCHAR(255) DEFAULT NULL,
        created_by INT DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        KEY idx_svc_event_order (order_id)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS service_quotes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        quote_no VARCHAR(32) NOT NULL,
        customer_id INT NOT NULL,
        quote_date DATE NOT NULL,
        valid_until DATE DEFAULT NULL,
        status ENUM('Draft','Sent','Accepted','Declined','Converted') NOT NULL DEFAULT 'Draft',
        subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0.000,
        tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        notes TEXT DEFAULT NULL,
        created_by INT DEFAULT NULL,
        accepted_at DATETIME DEFAULT NULL,
        converted_order_id INT DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_svc_quote_no (business_id, quote_no),
        KEY idx_svc_quote_customer (business_id, customer_id)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS service_quote_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        quote_id INT NOT NULL,
        service_id INT NOT NULL,
        description VARCHAR(255) DEFAULT NULL,
        quantity INT NOT NULL DEFAULT 1,
        unit_price DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        KEY idx_svc_quote_item (quote_id)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS service_contracts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        contract_no VARCHAR(32) NOT NULL,
        customer_id INT NOT NULL,
        title VARCHAR(150) NOT NULL,
        service_id INT NOT NULL,
        quantity INT NOT NULL DEFAULT 1,
        unit_price DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0.000,
        billing_cycle ENUM('Monthly','Quarterly','Yearly') NOT NULL DEFAULT 'Monthly',
        start_date DATE NOT NULL,
        next_invoice_date DATE NOT NULL,
        end_date DATE DEFAULT NULL,
        status ENUM('Active','Paused','Ended') NOT NULL DEFAULT 'Active',
        notes TEXT DEFAULT NULL,
        last_invoice_at DATETIME DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_svc_contract_no (business_id, contract_no),
        KEY idx_svc_contract_due (business_id, status, next_invoice_date)
    ) $engine");

    $columns = [
        ['service_orders', 'staff_id', "ALTER TABLE service_orders ADD COLUMN staff_id INT DEFAULT NULL"],
        ['service_orders', 'scheduled_date', "ALTER TABLE service_orders ADD COLUMN scheduled_date DATETIME DEFAULT NULL"],
        ['service_orders', 'cancelled_at', "ALTER TABLE service_orders ADD COLUMN cancelled_at DATETIME DEFAULT NULL"],
        ['service_orders', 'cancel_reason', "ALTER TABLE service_orders ADD COLUMN cancel_reason VARCHAR(255) DEFAULT NULL"],
        ['appointments', 'staff_id', "ALTER TABLE appointments ADD COLUMN staff_id INT DEFAULT NULL"],
        ['appointments', 'duration_minutes', "ALTER TABLE appointments ADD COLUMN duration_minutes INT NOT NULL DEFAULT 60"],
        ['appointments', 'order_id', "ALTER TABLE appointments ADD COLUMN order_id INT DEFAULT NULL"],
        ['appointments', 'location', "ALTER TABLE appointments ADD COLUMN location VARCHAR(120) DEFAULT NULL"],
        ['invoices', 'voided_at', "ALTER TABLE invoices ADD COLUMN voided_at DATETIME DEFAULT NULL"],
        ['invoices', 'void_reason', "ALTER TABLE invoices ADD COLUMN void_reason VARCHAR(255) DEFAULT NULL"],
    ];
    foreach ($columns as $column) {
        try {
            $exists = $pdo->query('SHOW COLUMNS FROM `' . $column[0] . '` LIKE ' . $pdo->quote($column[1]))->fetchColumn();
            if (!$exists) {
                $pdo->exec($column[2]);
            }
        } catch (PDOException $e) {
            // Table is not ready yet, or the column exists.
        }
    }
}

/** Next document number for a business, for example QTN-2026-004. */
function svc_next_number(PDO $pdo, int $businessId, string $table, string $column, string $prefix): string
{
    $allowed = [
        'service_quotes' => ['quote_no', 'QTN'],
        'service_contracts' => ['contract_no', 'CTR'],
    ];
    if (!isset($allowed[$table]) || $allowed[$table][0] !== $column) {
        throw new InvalidArgumentException('Unknown document type.');
    }

    $year = date('Y');
    $stmt = $pdo->prepare("SELECT $column FROM $table WHERE business_id = ? AND $column LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$businessId, $prefix . '-' . $year . '-%']);
    $last = (string)($stmt->fetchColumn() ?: '');
    $seq = 1;
    if ($last !== '' && preg_match('/-(\d+)$/', $last, $m)) {
        $seq = (int)$m[1] + 1;
    }
    return $prefix . '-' . $year . '-' . str_pad((string)$seq, 3, '0', STR_PAD_LEFT);
}

/** A document number that is free in its table. */
function svc_unique_doc_no(PDO $pdo, string $table, string $column, string $prefix): string
{
    $allowed = [
        'service_orders' => ['order_no', 'SORD'],
        'invoices' => ['invoice_no', 'SINV'],
        'appointments' => ['appointment_no', 'APT'],
    ];
    if (!isset($allowed[$table]) || $allowed[$table][0] !== $column) {
        throw new InvalidArgumentException('Unknown document type.');
    }
    for ($i = 0; $i < 12; $i++) {
        $no = $prefix . '-' . date('Ymd') . '-' . rand(1000, 9999);
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE $column = ?");
        $stmt->execute([$no]);
        if ((int)$stmt->fetchColumn() === 0) {
            return $no;
        }
    }
    return $prefix . '-' . date('YmdHis') . '-' . rand(100, 999);
}

/** Move a billing date forward by one cycle. */
function svc_advance_cycle(string $date, string $cycle): string
{
    $map = ['Monthly' => '+1 month', 'Quarterly' => '+3 months', 'Yearly' => '+1 year'];
    $step = $map[$cycle] ?? '+1 month';
    return (new DateTimeImmutable($date))->modify($step)->format('Y-m-d');
}

/** Add one line to the job history. */
function svc_log_event(PDO $pdo, int $businessId, int $orderId, string $event, string $detail = '', ?int $userId = null): void
{
    try {
        $pdo->prepare('INSERT INTO service_order_events (business_id, order_id, event, detail, created_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$businessId, $orderId, $event, $detail !== '' ? $detail : null, $userId]);
    } catch (PDOException $e) {
        // History is useful but never blocks the main action.
    }
}

}
