<?php
/**
 * Dizoora ERP - Automated Database Schema & Sample Data Initializer
 */

require_once __DIR__ . '/config/database.php';

function initializeDizooraDatabases() {
    $results = [];

    // --- 1. PRODUCT DATABASE SCHEMA & SEED ---
    try {
        $pdoProd = getProductDBConnection();

        // Users table
        $pdoProd->exec("CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(150) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Businesses table
        $pdoProd->exec("CREATE TABLE IF NOT EXISTS businesses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            business_name VARCHAR(150) NOT NULL,
            address TEXT NOT NULL,
            phone VARCHAR(50) NOT NULL,
            logo VARCHAR(255) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Categories
        $pdoProd->exec("CREATE TABLE IF NOT EXISTS categories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            description TEXT DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Suppliers
        $pdoProd->exec("CREATE TABLE IF NOT EXISTS suppliers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            company VARCHAR(150) DEFAULT NULL,
            email VARCHAR(150) DEFAULT NULL,
            phone VARCHAR(50) DEFAULT NULL,
            address TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Customers
        $pdoProd->exec("CREATE TABLE IF NOT EXISTS customers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            email VARCHAR(150) DEFAULT NULL,
            phone VARCHAR(50) DEFAULT NULL,
            address TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Units (Global Master)
        $pdoProd->exec("CREATE TABLE IF NOT EXISTS units (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(80) NOT NULL UNIQUE,
            short_name VARCHAR(20) NOT NULL,
            allow_decimal TINYINT(1) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Seed default units if empty
        $unitCount = (int)$pdoProd->query("SELECT COUNT(*) FROM units")->fetchColumn();
        if ($unitCount === 0) {
            $pdoProd->exec("INSERT INTO units (name, short_name, allow_decimal) VALUES
                ('Piece', 'pcs', 0),
                ('Box', 'box', 0),
                ('Carton', 'ctn', 0),
                ('Dozen', 'dz', 0),
                ('Pack', 'pack', 0),
                ('Kilogram', 'kg', 1),
                ('Gram', 'g', 1),
                ('Liter', 'L', 1),
                ('Milliliter', 'mL', 1)
            ");
        }

        // Products
        $pdoProd->exec("CREATE TABLE IF NOT EXISTS products (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sku VARCHAR(50) NOT NULL UNIQUE,
            name VARCHAR(150) NOT NULL,
            category_id INT DEFAULT NULL,
            cost_price DECIMAL(12,2) DEFAULT 0.00,
            selling_price DECIMAL(12,2) DEFAULT 0.00,
            stock_quantity INT DEFAULT 0,
            min_stock_level INT DEFAULT 5,
            unit VARCHAR(20) DEFAULT 'pcs',
            base_unit_id INT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
            FOREIGN KEY (base_unit_id) REFERENCES units(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Product Alternative Units & Conversions
        $pdoProd->exec("CREATE TABLE IF NOT EXISTS product_units (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL,
            unit_id INT NOT NULL,
            conversion_factor DECIMAL(12,4) NOT NULL DEFAULT 1.0000,
            is_default_sale TINYINT(1) DEFAULT 0,
            is_default_purchase TINYINT(1) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_product_unit (product_id, unit_id),
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
            FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Safe column migrations for existing databases
        $migrations = [
            "ALTER TABLE products ADD COLUMN base_unit_id INT DEFAULT NULL",
            "ALTER TABLE purchase_items ADD COLUMN unit_id INT DEFAULT NULL",
            "ALTER TABLE purchase_items ADD COLUMN conversion_factor DECIMAL(12,4) NOT NULL DEFAULT 1.0000",
            "ALTER TABLE sale_items ADD COLUMN unit_id INT DEFAULT NULL",
            "ALTER TABLE sale_items ADD COLUMN conversion_factor DECIMAL(12,4) NOT NULL DEFAULT 1.0000"
        ];
        foreach ($migrations as $sql) {
            try { $pdoProd->exec($sql); } catch (PDOException $e) { /* column already exists */ }
        }

        // Purchases
        $pdoProd->exec("CREATE TABLE IF NOT EXISTS purchases (
            id INT AUTO_INCREMENT PRIMARY KEY,
            reference_no VARCHAR(50) NOT NULL UNIQUE,
            supplier_id INT NOT NULL,
            total_amount DECIMAL(12,2) NOT NULL,
            status ENUM('Pending', 'Received', 'Cancelled') DEFAULT 'Received',
            purchase_date DATE NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (supplier_id) REFERENCES suppliers(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Purchase Items
        $pdoProd->exec("CREATE TABLE IF NOT EXISTS purchase_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            purchase_id INT NOT NULL,
            product_id INT NOT NULL,
            quantity INT NOT NULL,
            unit_cost DECIMAL(12,2) NOT NULL,
            total_cost DECIMAL(12,2) NOT NULL,
            FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE,
            FOREIGN KEY (product_id) REFERENCES products(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Sales
        $pdoProd->exec("CREATE TABLE IF NOT EXISTS sales (
            id INT AUTO_INCREMENT PRIMARY KEY,
            invoice_no VARCHAR(50) NOT NULL UNIQUE,
            customer_id INT DEFAULT NULL,
            total_amount DECIMAL(12,2) NOT NULL,
            payment_status ENUM('Paid', 'Pending', 'Partial') DEFAULT 'Paid',
            sale_date DATE NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Sale Items
        $pdoProd->exec("CREATE TABLE IF NOT EXISTS sale_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sale_id INT NOT NULL,
            product_id INT NOT NULL,
            quantity INT NOT NULL,
            unit_price DECIMAL(12,2) NOT NULL,
            subtotal DECIMAL(12,2) NOT NULL,
            FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
            FOREIGN KEY (product_id) REFERENCES products(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Expenses
        $pdoProd->exec("CREATE TABLE IF NOT EXISTS expenses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            category VARCHAR(100) NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            expense_date DATE NOT NULL,
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Stock logs
        $pdoProd->exec("CREATE TABLE IF NOT EXISTS stock_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL,
            type ENUM('In', 'Out', 'Adjustment') NOT NULL,
            quantity INT NOT NULL,
            reason VARCHAR(255) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Seed demo data for Product DB if empty
        $stmtUser = $pdoProd->query("SELECT COUNT(*) FROM users");
        if ($stmtUser->fetchColumn() == 0) {
            $passHash = 'password123';
            $pdoProd->exec("INSERT INTO users (name, email, password) VALUES ('Apex Wholesale Admin', 'demo.product@dizoora.com', '{$passHash}')");
            $userId = $pdoProd->lastInsertId();

            $pdoProd->exec("INSERT INTO businesses (user_id, business_name, address, phone) VALUES ({$userId}, 'Apex Wholesale Ltd.', '100 Enterprise Way, Industrial Park', '+1 (555) 019-2831')");

            $pdoProd->exec("INSERT INTO categories (name, description) VALUES 
                ('Electronics', 'Gadgets, appliances, and electronic components'),
                ('Office Supplies', 'Paper, stationery, and furniture'),
                ('Hardware & Tools', 'Industrial tools and hardware parts')");

            $pdoProd->exec("INSERT INTO suppliers (name, company, email, phone, address) VALUES
                ('TechGlobal Wholesalers', 'TechGlobal Inc.', 'contact@techglobal.com', '+1 (555) 234-5678', '452 Silicon Ave, CA'),
                ('OfficeCraft Direct', 'OfficeCraft Supplies', 'sales@officecraft.com', '+1 (555) 987-6543', '88 Paper Street, NY')");

            $pdoProd->exec("INSERT INTO customers (name, email, phone, address) VALUES
                ('Nexus Retailers', 'buying@nexusretail.com', '+1 (555) 111-2222', '12 Commercial Rd'),
                ('Vanguard Corp', 'procurement@vanguard.com', '+1 (555) 333-4444', '500 Business Blvd')");

            $pdoProd->exec("INSERT INTO products (sku, name, category_id, cost_price, selling_price, stock_quantity, min_stock_level, unit) VALUES
                ('PRD-1001', 'UltraHD LED Monitor 27\"', 1, 180.00, 260.00, 45, 10, 'pcs'),
                ('PRD-1002', 'Wireless Mechanical Keyboard', 1, 45.00, 85.00, 3, 8, 'pcs'),
                ('PRD-1003', 'Ergonomic Executive Chair', 2, 120.00, 210.00, 18, 5, 'pcs'),
                ('PRD-1004', 'Precision Heavy Duty Drill', 3, 65.00, 115.00, 2, 6, 'pcs'),
                ('PRD-1005', 'USB-C Docking Hub Pro', 1, 35.00, 75.00, 60, 15, 'pcs')");

            $pdoProd->exec("INSERT INTO purchases (reference_no, supplier_id, total_amount, status, purchase_date) VALUES
                ('PO-2026-001', 1, 3600.00, 'Received', '2026-09-15'),
                ('PO-2026-002', 2, 2400.00, 'Received', '2026-09-20')");

            $pdoProd->exec("INSERT INTO sales (invoice_no, customer_id, total_amount, payment_status, sale_date) VALUES
                ('INV-2026-101', 1, 1560.00, 'Paid', '2026-09-25'),
                ('INV-2026-102', 2, 850.00, 'Paid', '2026-09-28'),
                ('INV-2026-103', 1, 630.00, 'Pending', '2026-10-01')");

            $pdoProd->exec("INSERT INTO expenses (title, category, amount, expense_date, notes) VALUES
                ('Warehouse Electricity', 'Utilities', 450.00, '2026-09-28', 'Monthly utility bill'),
                ('Logistics Freight Delivery', 'Transport', 320.00, '2026-09-30', 'Bulk delivery shipment')");
        }

        $results['product'] = "Product Database initialized successfully.";

    } catch (Exception $e) {
        $results['product_error'] = "Product DB Error: " . $e->getMessage();
    }

    // --- 2. SERVICE DATABASE SCHEMA & SEED ---
    try {
        $pdoServ = getServiceDBConnection();

        // Users table
        $pdoServ->exec("CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(150) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Businesses table
        $pdoServ->exec("CREATE TABLE IF NOT EXISTS businesses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            business_name VARCHAR(150) NOT NULL,
            address TEXT NOT NULL,
            phone VARCHAR(50) NOT NULL,
            logo VARCHAR(255) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Service Categories
        $pdoServ->exec("CREATE TABLE IF NOT EXISTS service_categories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            description TEXT DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Customers
        $pdoServ->exec("CREATE TABLE IF NOT EXISTS customers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            email VARCHAR(150) DEFAULT NULL,
            phone VARCHAR(50) DEFAULT NULL,
            address TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Services
        $pdoServ->exec("CREATE TABLE IF NOT EXISTS services (
            id INT AUTO_INCREMENT PRIMARY KEY,
            category_id INT DEFAULT NULL,
            name VARCHAR(150) NOT NULL,
            description TEXT DEFAULT NULL,
            price DECIMAL(12,2) NOT NULL,
            duration_mins INT DEFAULT 60,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (category_id) REFERENCES service_categories(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Service Orders
        $pdoServ->exec("CREATE TABLE IF NOT EXISTS service_orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_no VARCHAR(50) NOT NULL UNIQUE,
            customer_id INT NOT NULL,
            total_amount DECIMAL(12,2) NOT NULL,
            status ENUM('Pending', 'In Progress', 'Completed', 'Cancelled') DEFAULT 'Pending',
            payment_status ENUM('Unpaid', 'Paid', 'Partial') DEFAULT 'Unpaid',
            order_date DATE NOT NULL,
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (customer_id) REFERENCES customers(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Order Items
        $pdoServ->exec("CREATE TABLE IF NOT EXISTS order_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            service_id INT NOT NULL,
            quantity INT DEFAULT 1,
            unit_price DECIMAL(12,2) NOT NULL,
            subtotal DECIMAL(12,2) NOT NULL,
            FOREIGN KEY (order_id) REFERENCES service_orders(id) ON DELETE CASCADE,
            FOREIGN KEY (service_id) REFERENCES services(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Invoices
        $pdoServ->exec("CREATE TABLE IF NOT EXISTS invoices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            invoice_no VARCHAR(50) NOT NULL UNIQUE,
            order_id INT NOT NULL,
            customer_id INT NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            paid_amount DECIMAL(12,2) DEFAULT 0.00,
            status ENUM('Unpaid', 'Partially Paid', 'Paid') DEFAULT 'Unpaid',
            due_date DATE NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (order_id) REFERENCES service_orders(id),
            FOREIGN KEY (customer_id) REFERENCES customers(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Appointments
        $pdoServ->exec("CREATE TABLE IF NOT EXISTS appointments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            appointment_no VARCHAR(50) NOT NULL UNIQUE,
            customer_id INT NOT NULL,
            service_id INT NOT NULL,
            appointment_date DATETIME NOT NULL,
            status ENUM('Scheduled', 'Confirmed', 'Completed', 'Cancelled') DEFAULT 'Scheduled',
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (customer_id) REFERENCES customers(id),
            FOREIGN KEY (service_id) REFERENCES services(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Expenses
        $pdoServ->exec("CREATE TABLE IF NOT EXISTS expenses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            category VARCHAR(100) NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            expense_date DATE NOT NULL,
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Seed demo data for Service DB if empty
        $stmtUser = $pdoServ->query("SELECT COUNT(*) FROM users");
        if ($stmtUser->fetchColumn() == 0) {
            $passHash = 'password123';
            $pdoServ->exec("INSERT INTO users (name, email, password) VALUES ('Stratton Consulting Director', 'demo.service@dizoora.com', '{$passHash}')");
            $userId = $pdoServ->lastInsertId();

            $pdoServ->exec("INSERT INTO businesses (user_id, business_name, address, phone) VALUES ({$userId}, 'Stratton Digital Solutions', '75 Financial Tower, Plaza Suite 400', '+1 (555) 890-1234')");

            $pdoServ->exec("INSERT INTO service_categories (name, description) VALUES
                ('IT & Software', 'Software engineering, cloud infrastructure & DevOps'),
                ('Digital Advisory', 'Business strategy & transformation consultancy'),
                ('Design & Branding', 'UI/UX design, brand identity & creative assets')");

            $pdoServ->exec("INSERT INTO customers (name, email, phone, address) VALUES
                ('AeroTech Global', 'contact@aerotech.com', '+1 (555) 777-8888', '12 Skyway Ave'),
                ('Horizon Healthcare', 'info@horizonhealth.org', '+1 (555) 444-9999', '88 Medical Plaza')");

            $pdoServ->exec("INSERT INTO services (category_id, name, description, price, duration_mins) VALUES
                (1, 'Cloud Infrastructure Migration', 'Complete AWS/Azure cloud architecture migration and security setup', 3500.00, 480),
                (1, 'Enterprise Security Audit', 'Vulnerability assessment, code security review and compliance check', 1800.00, 240),
                (2, 'Digital Strategy Consultation', 'Executive level digital transformation advisory roadmap', 1200.00, 120),
                (3, 'Brand & UI Design Systems', 'Design system creation, tokenization, and web UI components', 2500.00, 360)");

            $pdoServ->exec("INSERT INTO service_orders (order_no, customer_id, total_amount, status, payment_status, order_date, notes) VALUES
                ('SORD-2026-01', 1, 5300.00, 'In Progress', 'Partial', '2026-09-18', 'AWS migration + audit'),
                ('SORD-2026-02', 2, 2500.00, 'Completed', 'Paid', '2026-09-22', 'UI Design system delivery'),
                ('SORD-2026-03', 1, 1200.00, 'Pending', 'Unpaid', '2026-10-01', 'Strategy consultation session')");

            $pdoServ->exec("INSERT INTO invoices (invoice_no, order_id, customer_id, amount, paid_amount, status, due_date) VALUES
                ('SINV-2026-101', 1, 1, 5300.00, 2500.00, 'Partially Paid', '2026-10-15'),
                ('SINV-2026-102', 2, 2, 2500.00, 2500.00, 'Paid', '2026-10-05'),
                ('SINV-2026-103', 3, 1, 1200.00, 0.00, 'Unpaid', '2026-10-20')");

            $pdoServ->exec("INSERT INTO appointments (appointment_no, customer_id, service_id, appointment_date, status, notes) VALUES
                ('APT-2026-501', 1, 3, '2026-10-05 10:00:00', 'Confirmed', 'Executive strategy review meeting'),
                ('APT-2026-502', 2, 2, '2026-10-08 14:30:00', 'Scheduled', 'Security audit kickoff session')");

            $pdoServ->exec("INSERT INTO expenses (title, category, amount, expense_date, notes) VALUES
                ('Software Licenses (JetBrains / AWS)', 'Software', 680.00, '2026-09-25', 'Monthly dev tool subscriptions'),
                ('Contractor Consultant Fee', 'Subcontracting', 1500.00, '2026-09-29', 'Senior DevOps specialist')");
        }

        $results['service'] = "Service Database initialized successfully.";

    } catch (Exception $e) {
        $results['service_error'] = "Service DB Error: " . $e->getMessage();
    }

    return $results;
}

// Auto-run if executed directly or included
$initResults = initializeDizooraDatabases();
?>
