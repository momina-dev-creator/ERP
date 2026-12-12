<?php
/**
 * Dizoora ERP - Roles, permissions and demo accounts.
 *
 * Every workspace has four roles. The page map below decides which module a
 * role can open. Pages that are not in the map are open to all signed-in users.
 */

if (!function_exists('roles_definitions')) {

    function roles_definitions(string $type): array
    {
        if ($type === 'product') {
            return [
                'owner' => [
                    'label' => 'Owner',
                    'title' => 'Owner Dashboard',
                    'description' => 'Full access to stock, sales, purchases, finance and settings.',
                ],
                'manager' => [
                    'label' => 'Manager',
                    'title' => 'Manager Dashboard',
                    'description' => 'Daily operations, stock, sales, reports and business settings.',
                ],
                'cashier' => [
                    'label' => 'Cashier',
                    'title' => 'Cashier Dashboard',
                    'description' => 'Sales orders, customers and payment status. No stock buying or finance.',
                ],
                'storekeeper' => [
                    'label' => 'Storekeeper',
                    'title' => 'Stock Dashboard',
                    'description' => 'Products, stock, purchases and suppliers. No sales or finance.',
                ],
            ];
        }

        return [
            'owner' => [
                'label' => 'Owner',
                'title' => 'Owner Dashboard',
                'description' => 'Full access to jobs, billing, team, finance and settings.',
            ],
            'manager' => [
                'label' => 'Manager',
                'title' => 'Manager Dashboard',
                'description' => 'Daily operations, billing, team, reports and business settings.',
            ],
            'technician' => [
                'label' => 'Technician',
                'title' => 'Technician Dashboard',
                'description' => 'Assigned jobs, visits and client contact. No billing or finance.',
            ],
            'receptionist' => [
                'label' => 'Receptionist',
                'title' => 'Front Desk Dashboard',
                'description' => 'Clients, job orders, quotes, invoices and the appointment calendar.',
            ],
        ];
    }

    function roles_list(string $type): array
    {
        return array_keys(roles_definitions($type));
    }

    function role_label(string $type, string $role): string
    {
        $defs = roles_definitions($type);
        return $defs[$role]['label'] ?? 'Staff';
    }

    /** Current role from the session, limited to the current workspace. */
    function current_role(): string
    {
        $type = $_SESSION['business_type'] ?? 'product';
        $role = (string)($_SESSION['role'] ?? 'owner');
        return in_array($role, roles_list($type), true) ? $role : 'owner';
    }

    /**
     * Page => roles that may open it. A missing page means "all roles".
     */
    function roles_page_map(string $type): array
    {
        $all = roles_list($type);
        $managers = ['owner', 'manager'];

        if ($type === 'product') {
            return [
                'settings.php' => $all,
                'setup.php' => $managers,
                'products.php' => ['owner', 'manager', 'storekeeper'],
                'categories.php' => ['owner', 'manager', 'storekeeper'],
                'units.php' => ['owner', 'manager', 'storekeeper'],
                'inventory.php' => ['owner', 'manager', 'storekeeper'],
                'inventory_adjust.php' => ['owner', 'manager', 'storekeeper'],
                'inventory_ledger.php' => ['owner', 'manager', 'storekeeper'],
                'purchases.php' => ['owner', 'manager', 'storekeeper'],
                'purchases_create.php' => ['owner', 'manager', 'storekeeper'],
                'purchases_view.php' => ['owner', 'manager', 'storekeeper'],
                'purchases_return.php' => ['owner', 'manager', 'storekeeper'],
                'suppliers.php' => ['owner', 'manager', 'storekeeper'],
                'sales.php' => ['owner', 'manager', 'cashier'],
                'sales_create.php' => ['owner', 'manager', 'cashier'],
                'sales_view.php' => ['owner', 'manager', 'cashier'],
                'sales_return.php' => ['owner', 'manager', 'cashier'],
                'customers.php' => ['owner', 'manager', 'cashier'],
                'expenses.php' => $managers,
                'reports.php' => $managers,
                'report_view.php' => $managers,
            ];
        }

        return [
            'settings.php' => $all,
            'setup.php' => $managers,
            'services.php' => ['owner', 'manager', 'receptionist'],
            'categories.php' => ['owner', 'manager', 'receptionist'],
            'team.php' => $managers,
            'quotes.php' => ['owner', 'manager', 'receptionist'],
            'quote_create.php' => ['owner', 'manager', 'receptionist'],
            'quote_view.php' => ['owner', 'manager', 'receptionist'],
            'quote_print.php' => ['owner', 'manager', 'receptionist'],
            'contracts.php' => $managers,
            'invoices.php' => ['owner', 'manager', 'receptionist'],
            'invoice_view.php' => ['owner', 'manager', 'receptionist'],
            'expenses.php' => $managers,
            'reports.php' => $managers,
            'report_view.php' => $managers,
        ];
    }

    function role_page_allowed(string $type, string $role, string $page): bool
    {
        $map = roles_page_map($type);
        if (!isset($map[$page])) {
            return true;
        }
        return in_array($role, $map[$page], true);
    }

    /** Sidebar configuration for app.js. Server guards still enforce access. */
    function role_nav_config(): array
    {
        $type = $_SESSION['business_type'] ?? 'product';
        $role = current_role();
        $pages = ['dashboard.php', 'settings.php'];

        foreach (roles_page_map($type) as $page => $roles) {
            if (in_array($role, $roles, true)) {
                $pages[] = $page;
            }
        }

        return [
            'pages' => array_values(array_unique($pages)),
            'finance' => in_array($role, ['owner', 'manager'], true),
            'platform' => $role === 'owner',
        ];
    }

    /**
     * Add role columns to the users table and link old owners to their business.
     * Safe to call on every request. Fails quietly if the user cannot ALTER.
     */
    function roles_ensure_schema(PDO $pdo): void
    {
        static $done = [];
        $key = spl_object_id($pdo);
        if (!empty($done[$key])) {
            return;
        }
        $done[$key] = true;

        try {
            $columns = $pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('role', $columns, true)) {
                $pdo->exec("ALTER TABLE users ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'owner'");
            }
            if (!in_array('business_id', $columns, true)) {
                $pdo->exec('ALTER TABLE users ADD COLUMN business_id INT NULL DEFAULT NULL, ADD KEY idx_users_business (business_id)');
            }
            if (!in_array('must_change_password', $columns, true)) {
                $pdo->exec('ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0');
            }
            if (!in_array('is_demo', $columns, true)) {
                $pdo->exec('ALTER TABLE users ADD COLUMN is_demo TINYINT(1) NOT NULL DEFAULT 0');
            }

            // Old owner accounts: find the business through businesses.user_id.
            $pdo->exec('UPDATE users u JOIN businesses b ON b.user_id = u.id
                        SET u.business_id = b.id WHERE u.business_id IS NULL');
        } catch (Throwable $e) {
            // The page can still work without the new columns.
        }
    }

    function roles_demo_password(): string
    {
        return 'ChangeMe@123';
    }

    /** Demo accounts for one workspace, keyed by role. */
    function roles_demo_spec(string $type): array
    {
        $suffix = '@demo.dizoora.test';
        if ($type === 'product') {
            return [
                'owner' => ['name' => 'Demo Owner', 'email' => 'owner' . $suffix],
                'manager' => ['name' => 'Demo Manager', 'email' => 'manager' . $suffix],
                'cashier' => ['name' => 'Demo Cashier', 'email' => 'cashier' . $suffix],
                'storekeeper' => ['name' => 'Demo Storekeeper', 'email' => 'storekeeper' . $suffix],
            ];
        }

        return [
            'owner' => ['name' => 'Demo Owner', 'email' => 'owner' . $suffix],
            'manager' => ['name' => 'Demo Manager', 'email' => 'manager' . $suffix],
            'technician' => ['name' => 'Demo Technician', 'email' => 'technician' . $suffix],
            'receptionist' => ['name' => 'Demo Receptionist', 'email' => 'receptionist' . $suffix],
        ];
    }

    /**
     * Create the demo users for the first business of a workspace (once).
     * Returns the demo accounts that exist now.
     */
    function roles_demo_accounts(PDO $pdo, string $type): array
    {
        roles_ensure_schema($pdo);

        $business = $pdo->query('SELECT id, business_name FROM businesses ORDER BY id ASC LIMIT 1')->fetch();
        if (!$business) {
            return [];
        }

        $hash = password_hash(roles_demo_password(), PASSWORD_DEFAULT);
        $insert = $pdo->prepare('INSERT IGNORE INTO users
            (name, email, password, role, business_id, must_change_password, is_demo)
            VALUES (?, ?, ?, ?, ?, 1, 1)');

        foreach (roles_demo_spec($type) as $role => $account) {
            $insert->execute([$account['name'], $account['email'], $hash, $role, (int)$business['id']]);
        }

        $stmt = $pdo->prepare("SELECT name, email, role FROM users
            WHERE is_demo = 1 AND business_id = ? ORDER BY FIELD(role, 'owner', 'manager', 'cashier', 'storekeeper', 'technician', 'receptionist')");
        $stmt->execute([(int)$business['id']]);
        return $stmt->fetchAll();
    }
}
