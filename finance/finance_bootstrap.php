<?php
/**
 * Dizoora ERP - Finance & Accounting core
 *
 * One small double-entry ledger per workspace database. Every finance_* table
 * carries a business_id, so two tenants never share a ledger.
 *
 * Money rules:
 *  - Debit / credit lines must balance before they are stored.
 *  - Sales, purchases, expenses, service orders and receipts post automatically.
 *  - Manual journals are checked the same way.
 */

if (!function_exists('finance_ensure_schema')) {

/**
 * Default chart of accounts: code => [name, type, subtype, system].
 */
function finance_default_accounts(): array
{
    return [
        '1000' => ['Cash & Bank', 'Asset', 'cash', 1],
        '1100' => ['Accounts Receivable', 'Asset', 'receivable', 1],
        '1200' => ['Tax Recoverable', 'Asset', 'tax_input', 1],
        '1300' => ['Inventory', 'Asset', 'inventory', 1],
        '1500' => ['Fixed Assets', 'Asset', 'fixed_asset', 1],
        '1590' => ['Accumulated Depreciation', 'Asset', 'accumulated_depreciation', 1],
        '2000' => ['Accounts Payable', 'Liability', 'payable', 1],
        '2100' => ['Tax Payable', 'Liability', 'tax_output', 1],
        '3000' => ["Owner's Equity", 'Equity', 'equity', 1],
        '3900' => ['Retained Earnings', 'Equity', 'retained', 1],
        '4000' => ['Sales Revenue', 'Income', 'sales', 1],
        '4100' => ['Service Revenue', 'Income', 'service', 1],
        '4200' => ['Sales Returns', 'Income', 'sales_returns', 1],
        '5000' => ['Cost of Goods Sold', 'Expense', 'cogs', 1],
        '6000' => ['Operating Expenses', 'Expense', 'operating', 1],
        '6100' => ['Depreciation Expense', 'Expense', 'depreciation', 1],
    ];
}

/**
 * Create finance tables and the extra columns the postings need.
 * Safe to run on every request: it stops after the first call.
 */
function finance_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $engine = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

    $pdo->exec("CREATE TABLE IF NOT EXISTS finance_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        tax_label VARCHAR(24) NOT NULL DEFAULT 'Sales Tax',
        tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0.000,
        tax_number VARCHAR(60) DEFAULT NULL,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_fin_settings_business (business_id)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS finance_accounts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        code VARCHAR(12) NOT NULL,
        name VARCHAR(120) NOT NULL,
        type ENUM('Asset','Liability','Equity','Income','Expense') NOT NULL,
        subtype VARCHAR(40) DEFAULT NULL,
        is_system TINYINT(1) NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_fin_account_code (business_id, code),
        KEY idx_fin_accounts_business (business_id)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS finance_journals (
        id INT AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        entry_no VARCHAR(24) DEFAULT NULL,
        entry_date DATE NOT NULL,
        memo VARCHAR(255) DEFAULT NULL,
        source VARCHAR(24) NOT NULL DEFAULT 'manual',
        source_id INT DEFAULT NULL,
        created_by INT DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_fin_journal_no (business_id, entry_no),
        KEY idx_fin_journal_date (business_id, entry_date),
        KEY idx_fin_journal_source (business_id, source, source_id)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS finance_journal_lines (
        id INT AUTO_INCREMENT PRIMARY KEY,
        journal_id INT NOT NULL,
        account_id INT NOT NULL,
        description VARCHAR(255) DEFAULT NULL,
        debit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        credit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        is_cleared TINYINT(1) NOT NULL DEFAULT 0,
        cleared_at DATETIME DEFAULT NULL,
        KEY idx_fin_line_journal (journal_id),
        KEY idx_fin_line_account (account_id)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS finance_payments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        payment_no VARCHAR(24) DEFAULT NULL,
        payment_date DATE NOT NULL,
        direction ENUM('in','out') NOT NULL,
        party_type ENUM('customer','supplier') NOT NULL,
        party_id INT DEFAULT NULL,
        amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        method VARCHAR(24) NOT NULL DEFAULT 'Cash',
        reference VARCHAR(80) DEFAULT NULL,
        notes VARCHAR(255) DEFAULT NULL,
        journal_id INT DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_fin_payment_no (business_id, payment_no),
        KEY idx_fin_payment_party (business_id, party_type, party_id)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS finance_credit_notes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        note_no VARCHAR(24) DEFAULT NULL,
        note_date DATE NOT NULL,
        customer_id INT NOT NULL,
        sales_id INT DEFAULT NULL,
        reason VARCHAR(255) DEFAULT NULL,
        subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        cost_reversed DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        restock TINYINT(1) NOT NULL DEFAULT 0,
        journal_id INT DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_fin_credit_no (business_id, note_no),
        KEY idx_fin_credit_business (business_id)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS finance_budgets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        account_id INT NOT NULL,
        period CHAR(7) NOT NULL,
        amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        UNIQUE KEY uq_fin_budget (business_id, account_id, period)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS finance_assets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        name VARCHAR(150) NOT NULL,
        category VARCHAR(60) DEFAULT NULL,
        purchase_date DATE NOT NULL,
        cost DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        salvage_value DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        useful_life_months INT NOT NULL DEFAULT 60,
        accumulated_depreciation DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        last_depreciated CHAR(7) DEFAULT NULL,
        status ENUM('Active','Disposed') NOT NULL DEFAULT 'Active',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        KEY idx_fin_assets_business (business_id)
    ) $engine");

    // Extra columns on source documents (tax) and service scoping.
    $columns = [
        ['sales', "ALTER TABLE sales ADD COLUMN tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0 AFTER total_amount"],
        ['sales', "ALTER TABLE sales ADD COLUMN tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER tax_rate"],
        ['purchases', "ALTER TABLE purchases ADD COLUMN tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0 AFTER total_amount"],
        ['purchases', "ALTER TABLE purchases ADD COLUMN tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER tax_rate"],
        ['service_orders', "ALTER TABLE service_orders ADD COLUMN tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0 AFTER total_amount"],
        ['service_orders', "ALTER TABLE service_orders ADD COLUMN tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER tax_rate"],
        ['service_orders', "ALTER TABLE service_orders ADD COLUMN business_id INT NULL"],
        ['invoices', "ALTER TABLE invoices ADD COLUMN tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0 AFTER amount"],
        ['invoices', "ALTER TABLE invoices ADD COLUMN tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER tax_rate"],
        ['invoices', "ALTER TABLE invoices ADD COLUMN business_id INT NULL"],
        ['invoices', "ALTER TABLE invoices ADD COLUMN voided_at DATETIME DEFAULT NULL"],
        ['invoices', "ALTER TABLE invoices ADD COLUMN void_reason VARCHAR(255) DEFAULT NULL"],
    ];
    foreach ($columns as $column) {
        try {
            $exists = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($column[0]))->fetchColumn();
            if ($exists) {
                $pdo->exec($column[1]);
            }
        } catch (PDOException $e) {
            // Column already present, or table without that shape.
        }
    }

    $done = true;
}

/**
 * Seed the chart of accounts for a business the first time finance is opened.
 */
function finance_ensure_accounts(PDO $pdo, int $businessId): void
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM finance_accounts WHERE business_id = ?");
    $stmt->execute([$businessId]);
    if ((int)$stmt->fetchColumn() > 0) {
        return;
    }

    $insert = $pdo->prepare("INSERT IGNORE INTO finance_accounts
        (business_id, code, name, type, subtype, is_system) VALUES (?, ?, ?, ?, ?, ?)");
    foreach (finance_default_accounts() as $code => $def) {
        $insert->execute([$businessId, $code, $def[0], $def[1], $def[2], $def[3]]);
    }
}

/**
 * Load the finance settings of a business and make sure the ledger exists.
 */
function finance_settings(PDO $pdo, int $businessId): array
{
    finance_ensure_schema($pdo);
    finance_ensure_accounts($pdo, $businessId);

    $pdo->prepare("INSERT IGNORE INTO finance_settings (business_id) VALUES (?)")->execute([$businessId]);

    $stmt = $pdo->prepare("SELECT * FROM finance_settings WHERE business_id = ? LIMIT 1");
    $stmt->execute([$businessId]);
    $row = $stmt->fetch();
    if (!$row) {
        $row = ['tax_label' => 'Sales Tax', 'tax_rate' => 0, 'tax_number' => null];
    }
    return $row;
}

function finance_accounts(PDO $pdo, int $businessId, bool $activeOnly = false): array
{
    $sql = "SELECT * FROM finance_accounts WHERE business_id = ?";
    if ($activeOnly) {
        $sql .= " AND is_active = 1";
    }
    $sql .= " ORDER BY code ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$businessId]);
    return $stmt->fetchAll();
}

function finance_account_id(PDO $pdo, int $businessId, string $code): int
{
    $stmt = $pdo->prepare("SELECT id FROM finance_accounts WHERE business_id = ? AND code = ? LIMIT 1");
    $stmt->execute([$businessId, $code]);
    return (int)($stmt->fetchColumn() ?: 0);
}

function finance_valid_date(string $value, ?string $fallback = null): string
{
    $fallback = $fallback ?? date('Y-m-d');
    $time = strtotime($value);
    return $time ? date('Y-m-d', $time) : $fallback;
}

/** Selected financial period from the query string (defaults to this month). */
function finance_period(): array
{
    $from = finance_valid_date($_GET['from'] ?? date('Y-m-01'), date('Y-m-01'));
    $to = finance_valid_date($_GET['to'] ?? date('Y-m-t'), date('Y-m-t'));
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
    return [$from, $to];
}

function finance_as_of(): string
{
    return finance_valid_date($_GET['as_of'] ?? date('Y-m-d'), date('Y-m-d'));
}

function finance_source_exists(PDO $pdo, int $businessId, string $source, int $sourceId): bool
{
    $stmt = $pdo->prepare("SELECT id FROM finance_journals WHERE business_id = ? AND source = ? AND source_id = ? LIMIT 1");
    $stmt->execute([$businessId, $source, $sourceId]);
    return (bool)$stmt->fetchColumn();
}

/**
 * Store one balanced journal entry.
 *
 * $lines items: ['code' => '1100', 'description' => '', 'debit' => 10, 'credit' => 0]
 *              or ['account_id' => 5, ...] for a manually picked account.
 *
 * @throws RuntimeException when the entry is not balanced.
 */
function finance_post_journal(PDO $pdo, int $businessId, string $date, string $memo, string $source, ?int $sourceId, array $lines, ?int $userId = null): int
{
    $clean = [];
    $debit = 0.0;
    $credit = 0.0;

    foreach ($lines as $line) {
        $accountId = isset($line['account_id'])
            ? (int)$line['account_id']
            : finance_account_id($pdo, $businessId, (string)($line['code'] ?? ''));
        $dr = round((float)($line['debit'] ?? 0), 2);
        $cr = round((float)($line['credit'] ?? 0), 2);

        if ($dr <= 0 && $cr <= 0) {
            continue;
        }
        if (!$accountId) {
            throw new RuntimeException('A journal line points to an account that does not exist.');
        }
        if ($dr > 0 && $cr > 0) {
            throw new RuntimeException('One line cannot hold a debit and a credit at the same time.');
        }
        $clean[] = [
            'account_id' => $accountId,
            'description' => (string)($line['description'] ?? ''),
            'debit' => $dr,
            'credit' => $cr,
        ];
        $debit += $dr;
        $credit += $cr;
    }

    if (count($clean) < 2) {
        throw new RuntimeException('A journal entry needs at least two lines.');
    }
    if (abs($debit - $credit) > 0.004) {
        throw new RuntimeException('Entry is not balanced. Debit ' . number_format($debit, 2) . ' vs credit ' . number_format($credit, 2) . '.');
    }

    $stmt = $pdo->prepare("INSERT INTO finance_journals (business_id, entry_no, entry_date, memo, source, source_id, created_by)
        VALUES (?, NULL, ?, ?, ?, ?, ?)");
    $stmt->execute([$businessId, $date, $memo, $source, $sourceId, $userId]);
    $journalId = (int)$pdo->lastInsertId();

    $pdo->prepare("UPDATE finance_journals SET entry_no = ? WHERE id = ?")
        ->execute(['JE-' . str_pad((string)$journalId, 6, '0', STR_PAD_LEFT), $journalId]);

    $insert = $pdo->prepare("INSERT INTO finance_journal_lines (journal_id, account_id, description, debit, credit)
        VALUES (?, ?, ?, ?, ?)");
    foreach ($clean as $line) {
        $insert->execute([$journalId, $line['account_id'], $line['description'], $line['debit'], $line['credit']]);
    }

    return $journalId;
}

/** Remove the journal entry that belongs to a source document (delete flows). */
function finance_delete_source(PDO $pdo, int $businessId, string $source, int $sourceId): void
{
    $stmt = $pdo->prepare("SELECT id FROM finance_journals WHERE business_id = ? AND source = ? AND source_id = ?");
    $stmt->execute([$businessId, $source, $sourceId]);
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        $pdo->prepare("DELETE FROM finance_journal_lines WHERE journal_id = ?")->execute([(int)$id]);
        $pdo->prepare("DELETE FROM finance_journals WHERE id = ? AND business_id = ?")->execute([(int)$id, $businessId]);
    }
}

/** Totals per account: [account_id => ['debit' => x, 'credit' => y]]. */
function finance_balances(PDO $pdo, int $businessId, ?string $upto = null): array
{
    $sql = "SELECT l.account_id, COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
            FROM finance_journal_lines l
            JOIN finance_journals j ON j.id = l.journal_id
            WHERE j.business_id = ?";
    $args = [$businessId];
    if ($upto !== null) {
        $sql .= " AND j.entry_date <= ?";
        $args[] = $upto;
    }
    $sql .= " GROUP BY l.account_id";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($args);
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $out[(int)$row['account_id']] = ['debit' => (float)$row['debit'], 'credit' => (float)$row['credit']];
    }
    return $out;
}

function finance_movements(PDO $pdo, int $businessId, string $from, string $to): array
{
    $stmt = $pdo->prepare("SELECT l.account_id, COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
        FROM finance_journal_lines l
        JOIN finance_journals j ON j.id = l.journal_id
        WHERE j.business_id = ? AND j.entry_date BETWEEN ? AND ?
        GROUP BY l.account_id");
    $stmt->execute([$businessId, $from, $to]);
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $out[(int)$row['account_id']] = ['debit' => (float)$row['debit'], 'credit' => (float)$row['credit']];
    }
    return $out;
}

/** Natural balance: positive when the account grows in its normal direction. */
function finance_signed(array $balance, string $type): float
{
    if ($type === 'Asset' || $type === 'Expense') {
        return (float)$balance['debit'] - (float)$balance['credit'];
    }
    return (float)$balance['credit'] - (float)$balance['debit'];
}

function finance_account_balance(PDO $pdo, int $businessId, int $accountId, ?string $upto = null): float
{
    $stmt = $pdo->prepare("SELECT a.type,
            COALESCE(SUM(CASE WHEN j.entry_date <= ? THEN l.debit ELSE 0 END), 0) AS d,
            COALESCE(SUM(CASE WHEN j.entry_date <= ? THEN l.credit ELSE 0 END), 0) AS c
        FROM finance_accounts a
        LEFT JOIN finance_journal_lines l ON l.account_id = a.id
        LEFT JOIN finance_journals j ON j.id = l.journal_id AND j.business_id = a.business_id
        WHERE a.id = ? AND a.business_id = ?
        GROUP BY a.id, a.type");
    $upto = $upto ?? '9999-12-31';
    $stmt->execute([$upto, $upto, $accountId, $businessId]);
    $row = $stmt->fetch();
    if (!$row) {
        return 0.0;
    }
    return finance_signed(['debit' => (float)$row['d'], 'credit' => (float)$row['c']], $row['type']);
}

/** Income / expense figures for one period, with per-account rows. */
function finance_pl_summary(PDO $pdo, int $businessId, string $from, string $to): array
{
    $accounts = finance_accounts($pdo, $businessId);
    $movements = finance_movements($pdo, $businessId, $from, $to);

    $income = [];
    $expenses = [];
    $totalIncome = 0.0;
    $totalExpense = 0.0;

    foreach ($accounts as $account) {
        $balance = $movements[(int)$account['id']] ?? ['debit' => 0, 'credit' => 0];
        $amount = finance_signed($balance, $account['type']);

        if ($account['type'] === 'Income') {
            $income[] = ['account' => $account, 'amount' => $amount];
            $totalIncome += $amount;
        } elseif ($account['type'] === 'Expense') {
            $expenses[] = ['account' => $account, 'amount' => $amount];
            $totalExpense += $amount;
        }
    }

    return [
        'income' => $income,
        'expenses' => $expenses,
        'total_income' => $totalIncome,
        'total_expense' => $totalExpense,
        'net' => $totalIncome - $totalExpense,
    ];
}

/** Balance sheet as of a date. Equity includes the profit earned so far. */
function finance_balance_sheet(PDO $pdo, int $businessId, string $asOf): array
{
    $accounts = finance_accounts($pdo, $businessId);
    $balances = finance_balances($pdo, $businessId, $asOf);

    $groups = ['Asset' => [], 'Liability' => [], 'Equity' => []];
    $totals = ['Asset' => 0.0, 'Liability' => 0.0, 'Equity' => 0.0];

    foreach ($accounts as $account) {
        $type = $account['type'];
        if (!isset($groups[$type])) {
            continue;
        }
        $amount = finance_signed($balances[(int)$account['id']] ?? ['debit' => 0, 'credit' => 0], $type);
        if (abs($amount) < 0.005) {
            continue;
        }
        $groups[$type][] = ['account' => $account, 'amount' => $amount];
        $totals[$type] += $amount;
    }

    // Profit not yet closed to retained earnings.
    $income = 0.0;
    $expense = 0.0;
    foreach ($accounts as $account) {
        $balance = $balances[(int)$account['id']] ?? ['debit' => 0, 'credit' => 0];
        if ($account['type'] === 'Income') {
            $income += finance_signed($balance, 'Income');
        } elseif ($account['type'] === 'Expense') {
            $expense += finance_signed($balance, 'Expense');
        }
    }
    $netProfit = $income - $expense;

    return [
        'assets' => $groups['Asset'],
        'liabilities' => $groups['Liability'],
        'equity' => $groups['Equity'],
        'total_assets' => $totals['Asset'],
        'total_liabilities' => $totals['Liability'],
        'total_equity' => $totals['Equity'] + $netProfit,
        'net_profit' => $netProfit,
    ];
}

/**
 * Ageing by party. Product workspace: open sales invoices. Service workspace:
 * unpaid service invoices.
 */
function finance_aging(PDO $pdo, int $businessId, string $businessType, string $kind): array
{
    $buckets = ['current' => 0.0, 'b30' => 0.0, 'b60' => 0.0, 'b90' => 0.0, 'total' => 0.0];
    $rows = [];
    $today = new DateTimeImmutable('today');

    $ageBucket = static function (string $date) use ($today): string {
        $days = (int)floor((strtotime($today->format('Y-m-d')) - strtotime($date)) / 86400);
        if ($days <= 30) {
            return 'current';
        }
        if ($days <= 60) {
            return 'b30';
        }
        if ($days <= 90) {
            return 'b60';
        }
        return 'b90';
    };

    if ($kind === 'receivable' && $businessType === 'service') {
        $stmt = $pdo->prepare("SELECT i.customer_id, i.due_date AS doc_date, (i.amount - i.paid_amount) AS remaining, c.name
            FROM invoices i JOIN customers c ON c.id = i.customer_id
            WHERE i.status <> 'Paid' AND i.voided_at IS NULL AND (i.business_id = ? OR i.business_id IS NULL)");
        $stmt->execute([$businessId]);
        foreach ($stmt->fetchAll() as $doc) {
            $remaining = (float)$doc['remaining'];
            if ($remaining <= 0.004) {
                continue;
            }
            $partyId = (int)$doc['customer_id'];
            if (!isset($rows[$partyId])) {
                $rows[$partyId] = ['party_id' => $partyId, 'name' => $doc['name'], 'current' => 0.0, 'b30' => 0.0, 'b60' => 0.0, 'b90' => 0.0, 'total' => 0.0];
            }
            $rows[$partyId][$ageBucket((string)$doc['doc_date'])] += $remaining;
            $rows[$partyId]['total'] += $remaining;
        }
    } elseif ($kind === 'receivable') {
        $stmt = $pdo->prepare("SELECT s.customer_id AS party_id, s.sale_date AS doc_date, s.total_amount, c.name
            FROM sales s JOIN customers c ON c.id = s.customer_id
            WHERE s.business_id = ? AND s.voided_at IS NULL ORDER BY s.sale_date ASC, s.id ASC");
        $stmt->execute([$businessId]);
        $docs = $stmt->fetchAll();

        $receipts = [];
        $stmt = $pdo->prepare("SELECT party_id, SUM(amount) FROM finance_payments
            WHERE business_id = ? AND direction = 'in' AND party_type = 'customer' GROUP BY party_id");
        $stmt->execute([$businessId]);
        foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $party => $amount) {
            $receipts[(int)$party] = (float)$amount;
        }

        $credits = [];
        $stmt = $pdo->prepare("SELECT customer_id, SUM(total_amount) FROM finance_credit_notes WHERE business_id = ? GROUP BY customer_id");
        $stmt->execute([$businessId]);
        foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $party => $amount) {
            $credits[(int)$party] = (float)$amount;
        }

        $grouped = [];
        foreach ($docs as $doc) {
            $party = (int)$doc['party_id'];
            $grouped[$party]['name'] = $doc['name'] ?: 'Walk-in Client';
            $grouped[$party]['docs'][] = ['date' => $doc['doc_date'], 'amount' => (float)$doc['total_amount']];
        }

        foreach ($grouped as $party => $partyData) {
            $pool = ($receipts[$party] ?? 0.0) + ($credits[$party] ?? 0.0);
            foreach ($partyData['docs'] as $index => $doc) {
                if ($pool <= 0) {
                    break;
                }
                $apply = min($pool, $doc['amount']);
                $grouped[$party]['docs'][$index]['amount'] -= $apply;
                $pool -= $apply;
            }

            $row = ['party_id' => $party, 'name' => $partyData['name'], 'current' => 0.0, 'b30' => 0.0, 'b60' => 0.0, 'b90' => 0.0, 'total' => 0.0];
            foreach ($grouped[$party]['docs'] as $doc) {
                if ($doc['amount'] <= 0.004) {
                    continue;
                }
                $row[$ageBucket((string)$doc['date'])] += $doc['amount'];
                $row['total'] += $doc['amount'];
            }
            if ($row['total'] > 0.004) {
                $rows[$party] = $row;
            }
        }
    } elseif ($kind === 'payable' && $businessType === 'product') {
        $stmt = $pdo->prepare("SELECT p.supplier_id AS party_id, p.purchase_date AS doc_date, p.total_amount, s.name
            FROM purchases p JOIN suppliers s ON s.id = p.supplier_id
            WHERE p.business_id = ? AND p.status = 'Received' AND p.voided_at IS NULL ORDER BY p.purchase_date ASC, p.id ASC");
        $stmt->execute([$businessId]);
        $docs = $stmt->fetchAll();

        $paid = [];
        $stmt = $pdo->prepare("SELECT party_id, SUM(amount) FROM finance_payments
            WHERE business_id = ? AND direction = 'out' AND party_type = 'supplier' GROUP BY party_id");
        $stmt->execute([$businessId]);
        foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $party => $amount) {
            $paid[(int)$party] = (float)$amount;
        }

        $grouped = [];
        foreach ($docs as $doc) {
            $party = (int)$doc['party_id'];
            $grouped[$party]['name'] = $doc['name'];
            $grouped[$party]['docs'][] = ['date' => $doc['doc_date'], 'amount' => (float)$doc['total_amount']];
        }

        foreach ($grouped as $party => $partyData) {
            $pool = $paid[$party] ?? 0.0;
            foreach ($partyData['docs'] as $index => $doc) {
                if ($pool <= 0) {
                    break;
                }
                $apply = min($pool, $doc['amount']);
                $grouped[$party]['docs'][$index]['amount'] -= $apply;
                $pool -= $apply;
            }

            $row = ['party_id' => $party, 'name' => $partyData['name'], 'current' => 0.0, 'b30' => 0.0, 'b60' => 0.0, 'b90' => 0.0, 'total' => 0.0];
            foreach ($grouped[$party]['docs'] as $doc) {
                if ($doc['amount'] <= 0.004) {
                    continue;
                }
                $row[$ageBucket((string)$doc['date'])] += $doc['amount'];
                $row['total'] += $doc['amount'];
            }
            if ($row['total'] > 0.004) {
                $rows[$party] = $row;
            }
        }
    }

    usort($rows, static fn($a, $b) => $b['total'] <=> $a['total']);
    foreach ($rows as $row) {
        foreach (['current', 'b30', 'b60', 'b90', 'total'] as $key) {
            $buckets[$key] += $row[$key];
        }
    }

    return ['rows' => array_values($rows), 'totals' => $buckets];
}

/**
 * Ledger lines for one customer, oldest first, with a running balance.
 */
function finance_customer_statement(PDO $pdo, int $businessId, string $businessType, int $customerId): array
{
    $entries = [];

    if ($businessType === 'product') {
        $stmt = $pdo->prepare("SELECT invoice_no AS ref, sale_date AS doc_date, total_amount AS debit, 0 AS credit, 'Sale invoice' AS kind
            FROM sales WHERE business_id = ? AND customer_id = ?");
        $stmt->execute([$businessId, $customerId]);
        $entries = $stmt->fetchAll();

        $stmt = $pdo->prepare("SELECT note_no AS ref, note_date AS doc_date, 0 AS debit, total_amount AS credit, 'Credit note' AS kind
            FROM finance_credit_notes WHERE business_id = ? AND customer_id = ?");
        $stmt->execute([$businessId, $customerId]);
        $entries = array_merge($entries, $stmt->fetchAll());
    } else {
        $stmt = $pdo->prepare("SELECT invoice_no AS ref, DATE(created_at) AS doc_date, amount AS debit, 0 AS credit, 'Service invoice' AS kind
            FROM invoices WHERE (business_id = ? OR business_id IS NULL) AND customer_id = ? AND voided_at IS NULL");
        $stmt->execute([$businessId, $customerId]);
        $entries = $stmt->fetchAll();
    }

    $stmt = $pdo->prepare("SELECT COALESCE(reference, payment_no) AS ref, payment_date AS doc_date, 0 AS debit, amount AS credit, 'Payment received' AS kind
        FROM finance_payments WHERE business_id = ? AND direction = 'in' AND party_type = 'customer' AND party_id = ?");
    $stmt->execute([$businessId, $customerId]);
    $entries = array_merge($entries, $stmt->fetchAll());

    usort($entries, static function ($a, $b) {
        return [$a['doc_date'], $a['ref']] <=> [$b['doc_date'], $b['ref']];
    });

    $balance = 0.0;
    foreach ($entries as $index => $entry) {
        $balance += (float)$entry['debit'] - (float)$entry['credit'];
        $entries[$index]['balance'] = $balance;
    }

    $opening = $pdo->prepare("SELECT name, email, phone, address FROM customers WHERE id = ? LIMIT 1");
    $opening->execute([$customerId]);

    return ['entries' => $entries, 'balance' => $balance, 'customer' => $opening->fetch() ?: null];
}

function finance_post_sale(PDO $pdo, int $businessId, int $saleId, string $date, float $net, float $tax, float $cogs, string $reference, ?int $userId = null): int
{
    $total = round($net + $tax, 2);
    $lines = [
        ['code' => '1100', 'description' => 'Invoice ' . $reference, 'debit' => $total],
        ['code' => '4000', 'description' => 'Sales revenue ' . $reference, 'credit' => $net],
    ];
    if ($tax > 0) {
        $lines[] = ['code' => '2100', 'description' => 'Tax on ' . $reference, 'credit' => $tax];
    }
    if ($cogs > 0) {
        $lines[] = ['code' => '5000', 'description' => 'Cost of goods sold ' . $reference, 'debit' => $cogs];
        $lines[] = ['code' => '1300', 'description' => 'Inventory released ' . $reference, 'credit' => $cogs];
    }
    return finance_post_journal($pdo, $businessId, $date, 'Sales invoice ' . $reference, 'sale', $saleId, $lines, $userId);
}

function finance_post_purchase(PDO $pdo, int $businessId, int $purchaseId, string $date, float $net, float $tax, string $reference, ?int $userId = null): int
{
    $total = round($net + $tax, 2);
    $lines = [
        ['code' => '1300', 'description' => 'Goods received ' . $reference, 'debit' => $net],
        ['code' => '2000', 'description' => 'Supplier bill ' . $reference, 'credit' => $total],
    ];
    if ($tax > 0) {
        $lines[] = ['code' => '1200', 'description' => 'Input tax on ' . $reference, 'debit' => $tax];
    }
    return finance_post_journal($pdo, $businessId, $date, 'Purchase order ' . $reference, 'purchase', $purchaseId, $lines, $userId);
}

function finance_post_expense(PDO $pdo, int $businessId, int $expenseId, string $date, float $amount, string $title, string $category, ?int $userId = null): int
{
    return finance_post_journal($pdo, $businessId, $date, 'Expense: ' . $title, 'expense', $expenseId, [
        ['code' => '6000', 'description' => $category . ' - ' . $title, 'debit' => $amount],
        ['code' => '1000', 'description' => 'Paid from cash / bank', 'credit' => $amount],
    ], $userId);
}

function finance_post_service_order(PDO $pdo, int $businessId, int $orderId, string $date, float $net, float $tax, string $reference, ?int $userId = null): int
{
    $total = round($net + $tax, 2);
    $lines = [
        ['code' => '1100', 'description' => 'Service invoice ' . $reference, 'debit' => $total],
        ['code' => '4100', 'description' => 'Service revenue ' . $reference, 'credit' => $net],
    ];
    if ($tax > 0) {
        $lines[] = ['code' => '2100', 'description' => 'Tax on ' . $reference, 'credit' => $tax];
    }
    return finance_post_journal($pdo, $businessId, $date, 'Service order ' . $reference, 'service_order', $orderId, $lines, $userId);
}

function finance_post_receipt(PDO $pdo, int $businessId, int $paymentId, string $date, float $amount, string $reference, ?int $userId = null): int
{
    return finance_post_journal($pdo, $businessId, $date, 'Receipt ' . $reference, 'payment', $paymentId, [
        ['code' => '1000', 'description' => 'Cash / bank received ' . $reference, 'debit' => $amount],
        ['code' => '1100', 'description' => 'Customer payment ' . $reference, 'credit' => $amount],
    ], $userId);
}

function finance_post_supplier_payment(PDO $pdo, int $businessId, int $paymentId, string $date, float $amount, string $reference, ?int $userId = null): int
{
    return finance_post_journal($pdo, $businessId, $date, 'Supplier payment ' . $reference, 'payment', $paymentId, [
        ['code' => '2000', 'description' => 'Supplier paid ' . $reference, 'debit' => $amount],
        ['code' => '1000', 'description' => 'Cash / bank paid ' . $reference, 'credit' => $amount],
    ], $userId);
}

function finance_post_credit_note(PDO $pdo, int $businessId, int $crediNoteId, string $date, float $subtotal, float $tax, float $cost, string $reference, ?int $userId = null): int
{
    $total = round($subtotal + $tax, 2);
    $lines = [
        ['code' => '4200', 'description' => 'Sales return ' . $reference, 'debit' => $subtotal],
        ['code' => '1100', 'description' => 'Credit to customer ' . $reference, 'credit' => $total],
    ];
    if ($tax > 0) {
        $lines[] = ['code' => '2100', 'description' => 'Tax reversed ' . $reference, 'debit' => $tax];
    }
    if ($cost > 0) {
        $lines[] = ['code' => '1300', 'description' => 'Stock returned ' . $reference, 'debit' => $cost];
        $lines[] = ['code' => '5000', 'description' => 'Cost of goods reversed ' . $reference, 'credit' => $cost];
    }
    return finance_post_journal($pdo, $businessId, $date, 'Credit note ' . $reference, 'credit_note', $crediNoteId, $lines, $userId);
}

/**
 * Post journals for documents that were created before accounting was enabled.
 * Idempotent: documents that already have a journal are skipped.
 */
function finance_backfill(PDO $pdo, int $businessId, string $businessType, ?int $userId = null): int
{
    $posted = 0;

    if ($businessType === 'product') {
        $stmt = $pdo->prepare("SELECT * FROM sales WHERE business_id = ? AND voided_at IS NULL ORDER BY id ASC");
        $stmt->execute([$businessId]);
        foreach ($stmt->fetchAll() as $sale) {
            if (finance_source_exists($pdo, $businessId, 'sale', (int)$sale['id'])) {
                continue;
            }
            $costStmt = $pdo->prepare("SELECT COALESCE(SUM(si.quantity * p.cost_price), 0) FROM sale_items si
                JOIN products p ON p.id = si.product_id WHERE si.sale_id = ?");
            $costStmt->execute([(int)$sale['id']]);
            $cogs = (float)$costStmt->fetchColumn();
            $tax = (float)($sale['tax_amount'] ?? 0);
            $net = round((float)$sale['total_amount'] - $tax, 2);
            finance_post_sale($pdo, $businessId, (int)$sale['id'], $sale['sale_date'], $net, $tax, $cogs, $sale['invoice_no'], $userId);
            $posted++;
        }

        // A pending purchase order is a draft: its bill is posted when the goods arrive.
        $stmt = $pdo->prepare("SELECT * FROM purchases WHERE business_id = ? AND status = 'Received' AND voided_at IS NULL ORDER BY id ASC");
        $stmt->execute([$businessId]);
        foreach ($stmt->fetchAll() as $purchase) {
            if (finance_source_exists($pdo, $businessId, 'purchase', (int)$purchase['id'])) {
                continue;
            }
            $tax = (float)($purchase['tax_amount'] ?? 0);
            $net = round((float)$purchase['total_amount'] - $tax, 2);
            finance_post_purchase($pdo, $businessId, (int)$purchase['id'], $purchase['purchase_date'], $net, $tax, $purchase['reference_no'], $userId);
            $posted++;
        }
    } else {
        $stmt = $pdo->prepare("SELECT * FROM service_orders WHERE (business_id = ? OR business_id IS NULL) ORDER BY id ASC");
        $stmt->execute([$businessId]);
        foreach ($stmt->fetchAll() as $order) {
            if (finance_source_exists($pdo, $businessId, 'service_order', (int)$order['id'])) {
                continue;
            }
            $tax = (float)($order['tax_amount'] ?? 0);
            $net = round((float)$order['total_amount'] - $tax, 2);
            finance_post_service_order($pdo, $businessId, (int)$order['id'], $order['order_date'], $net, $tax, $order['order_no'], $userId);
            $posted++;
        }
    }

    $scoped = ($businessType === 'product') ? "business_id = ?" : "(business_id = ? OR business_id IS NULL)";
    $stmt = $pdo->prepare("SELECT * FROM expenses WHERE $scoped ORDER BY id ASC");
    $stmt->execute([$businessId]);
    foreach ($stmt->fetchAll() as $expense) {
        if (finance_source_exists($pdo, $businessId, 'expense', (int)$expense['id'])) {
            continue;
        }
        finance_post_expense($pdo, $businessId, (int)$expense['id'], $expense['expense_date'], (float)$expense['amount'], $expense['title'], $expense['category'], $userId);
        $posted++;
    }

    return $posted;
}

/** Finance tab bar, shared by every finance page. */
function finance_nav(string $active = ''): void
{
    $tabs = [
        ['accounts.php', 'accounts', 'Chart of Accounts'],
        ['journal.php', 'journal', 'Journal'],
        ['ledger.php', 'ledger', 'Ledger'],
        ['trial_balance.php', 'trial', 'Trial Balance'],
        ['profit_loss.php', 'pl', 'Profit &amp; Loss'],
        ['balance_sheet.php', 'bs', 'Balance Sheet'],
        ['payments.php', 'payments', 'Payments'],
        ['receivables.php', 'receivables', 'Receivables'],
        ['payables.php', 'payables', 'Payables'],
        ['credit_notes.php', 'notes', 'Credit Notes'],
        ['tax.php', 'tax', 'Tax'],
        ['bank.php', 'bank', 'Bank &amp; Cash'],
        ['budgets.php', 'budgets', 'Budgets'],
        ['assets.php', 'assets', 'Fixed Assets'],
    ];

    echo '<nav class="fin-nav" aria-label="Finance sections"><div class="fin-nav-track">';
    foreach ($tabs as $tab) {
        $class = ($tab[1] === $active) ? ' fin-tab active' : ' fin-tab';
        echo '<a class="' . trim($class) . '" href="' . $tab[0] . '">' . $tab[2] . '</a>';
    }
    echo '</div></nav>';
}

}
