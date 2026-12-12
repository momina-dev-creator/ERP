-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: dizoora_product_db
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Current Database: `dizoora_product_db`
--

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `dizoora_product_db` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci */;

USE `dizoora_product_db`;

--
-- Table structure for table `businesses`
--

DROP TABLE IF EXISTS `businesses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `businesses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `business_name` varchar(150) NOT NULL,
  `address` text NOT NULL,
  `phone` varchar(50) NOT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `businesses_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `businesses`
--

LOCK TABLES `businesses` WRITE;
/*!40000 ALTER TABLE `businesses` DISABLE KEYS */;
INSERT INTO `businesses` VALUES (1,1,'Apex Wholesale Ltd.','100 Enterprise Way, Industrial Park','+1 (555) 019-2831',NULL,'2026-10-02 13:54:54'),(2,2,'abc','jdkaf df sjd','0300 1234567',NULL,'2026-10-02 14:36:00'),(3,3,'new tech','kad','0300 1234567',NULL,'2026-12-08 14:49:14'),(4,4,'Admin','jafkc','0332 6253234',NULL,'2026-12-08 15:38:05'),(5,5,'Tech','test','0332 6253234',NULL,'2026-12-09 19:16:36');
/*!40000 ALTER TABLE `businesses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `categories`
--

DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_categories_business_id` (`business_id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES (1,1,'Electronics','Gadgets, appliances, and electronic components'),(2,1,'Office Supplies','Paper, stationery, and furniture'),(3,1,'Hardware & Tools','Industrial tools and hardware parts');
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customers`
--

DROP TABLE IF EXISTS `customers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `customers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_customers_business_id` (`business_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customers`
--

LOCK TABLES `customers` WRITE;
/*!40000 ALTER TABLE `customers` DISABLE KEYS */;
INSERT INTO `customers` VALUES (1,1,'Nexus Retailers','buying@nexusretail.com','+1 (555) 111-2222','12 Commercial Rd','2026-10-02 13:54:54'),(2,1,'Vanguard Corp','procurement@vanguard.com','+1 (555) 333-4444','500 Business Blvd','2026-10-02 13:54:54');
/*!40000 ALTER TABLE `customers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `expenses`
--

DROP TABLE IF EXISTS `expenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `expenses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) DEFAULT NULL,
  `title` varchar(150) NOT NULL,
  `category` varchar(100) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `expense_date` date NOT NULL,
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_expenses_business_id` (`business_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `expenses`
--

LOCK TABLES `expenses` WRITE;
/*!40000 ALTER TABLE `expenses` DISABLE KEYS */;
INSERT INTO `expenses` VALUES (1,1,'Warehouse Electricity','Utilities',450.00,'2026-09-28','Monthly utility bill','2026-10-02 13:54:54'),(2,1,'Logistics Freight Delivery','Transport',320.00,'2026-09-30','Bulk delivery shipment','2026-10-02 13:54:54');
/*!40000 ALTER TABLE `expenses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `finance_accounts`
--

DROP TABLE IF EXISTS `finance_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `finance_accounts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) NOT NULL,
  `code` varchar(12) NOT NULL,
  `name` varchar(120) NOT NULL,
  `type` enum('Asset','Liability','Equity','Income','Expense') NOT NULL,
  `subtype` varchar(40) DEFAULT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fin_account_code` (`business_id`,`code`),
  KEY `idx_fin_accounts_business` (`business_id`)
) ENGINE=InnoDB AUTO_INCREMENT=33 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `finance_accounts`
--

LOCK TABLES `finance_accounts` WRITE;
/*!40000 ALTER TABLE `finance_accounts` DISABLE KEYS */;
INSERT INTO `finance_accounts` VALUES (1,1,'1000','Cash & Bank','Asset','cash',1,1,'2026-12-09 20:10:12'),(2,1,'1100','Accounts Receivable','Asset','receivable',1,1,'2026-12-09 20:10:12'),(3,1,'1200','Tax Recoverable','Asset','tax_input',1,1,'2026-12-09 20:10:12'),(4,1,'1300','Inventory','Asset','inventory',1,1,'2026-12-09 20:10:12'),(5,1,'1500','Fixed Assets','Asset','fixed_asset',1,1,'2026-12-09 20:10:12'),(6,1,'1590','Accumulated Depreciation','Asset','accumulated_depreciation',1,1,'2026-12-09 20:10:12'),(7,1,'2000','Accounts Payable','Liability','payable',1,1,'2026-12-09 20:10:12'),(8,1,'2100','Tax Payable','Liability','tax_output',1,1,'2026-12-09 20:10:12'),(9,1,'3000','Owner\'s Equity','Equity','equity',1,1,'2026-12-09 20:10:12'),(10,1,'3900','Retained Earnings','Equity','retained',1,1,'2026-12-09 20:10:12'),(11,1,'4000','Sales Revenue','Income','sales',1,1,'2026-12-09 20:10:12'),(12,1,'4100','Service Revenue','Income','service',1,1,'2026-12-09 20:10:12'),(13,1,'4200','Sales Returns','Income','sales_returns',1,1,'2026-12-09 20:10:12'),(14,1,'5000','Cost of Goods Sold','Expense','cogs',1,1,'2026-12-09 20:10:12'),(15,1,'6000','Operating Expenses','Expense','operating',1,1,'2026-12-09 20:10:12'),(16,1,'6100','Depreciation Expense','Expense','depreciation',1,1,'2026-12-09 20:10:12'),(17,5,'1000','Cash & Bank','Asset','cash',1,1,'2026-12-09 20:11:25'),(18,5,'1100','Accounts Receivable','Asset','receivable',1,1,'2026-12-09 20:11:25'),(19,5,'1200','Tax Recoverable','Asset','tax_input',1,1,'2026-12-09 20:11:25'),(20,5,'1300','Inventory','Asset','inventory',1,1,'2026-12-09 20:11:25'),(21,5,'1500','Fixed Assets','Asset','fixed_asset',1,1,'2026-12-09 20:11:25'),(22,5,'1590','Accumulated Depreciation','Asset','accumulated_depreciation',1,1,'2026-12-09 20:11:25'),(23,5,'2000','Accounts Payable','Liability','payable',1,1,'2026-12-09 20:11:25'),(24,5,'2100','Tax Payable','Liability','tax_output',1,1,'2026-12-09 20:11:25'),(25,5,'3000','Owner\'s Equity','Equity','equity',1,1,'2026-12-09 20:11:25'),(26,5,'3900','Retained Earnings','Equity','retained',1,1,'2026-12-09 20:11:25'),(27,5,'4000','Sales Revenue','Income','sales',1,1,'2026-12-09 20:11:25'),(28,5,'4100','Service Revenue','Income','service',1,1,'2026-12-09 20:11:25'),(29,5,'4200','Sales Returns','Income','sales_returns',1,1,'2026-12-09 20:11:25'),(30,5,'5000','Cost of Goods Sold','Expense','cogs',1,1,'2026-12-09 20:11:25'),(31,5,'6000','Operating Expenses','Expense','operating',1,1,'2026-12-09 20:11:25'),(32,5,'6100','Depreciation Expense','Expense','depreciation',1,1,'2026-12-09 20:11:25');
/*!40000 ALTER TABLE `finance_accounts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `finance_assets`
--

DROP TABLE IF EXISTS `finance_assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `finance_assets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `category` varchar(60) DEFAULT NULL,
  `purchase_date` date NOT NULL,
  `cost` decimal(14,2) NOT NULL DEFAULT 0.00,
  `salvage_value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `useful_life_months` int(11) NOT NULL DEFAULT 60,
  `accumulated_depreciation` decimal(14,2) NOT NULL DEFAULT 0.00,
  `last_depreciated` char(7) DEFAULT NULL,
  `status` enum('Active','Disposed') NOT NULL DEFAULT 'Active',
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_fin_assets_business` (`business_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `finance_assets`
--

LOCK TABLES `finance_assets` WRITE;
/*!40000 ALTER TABLE `finance_assets` DISABLE KEYS */;
/*!40000 ALTER TABLE `finance_assets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `finance_budgets`
--

DROP TABLE IF EXISTS `finance_budgets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `finance_budgets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) NOT NULL,
  `account_id` int(11) NOT NULL,
  `period` char(7) NOT NULL,
  `amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fin_budget` (`business_id`,`account_id`,`period`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `finance_budgets`
--

LOCK TABLES `finance_budgets` WRITE;
/*!40000 ALTER TABLE `finance_budgets` DISABLE KEYS */;
/*!40000 ALTER TABLE `finance_budgets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `finance_credit_notes`
--

DROP TABLE IF EXISTS `finance_credit_notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `finance_credit_notes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) NOT NULL,
  `note_no` varchar(24) DEFAULT NULL,
  `note_date` date NOT NULL,
  `customer_id` int(11) NOT NULL,
  `sales_id` int(11) DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `subtotal` decimal(14,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `cost_reversed` decimal(14,2) NOT NULL DEFAULT 0.00,
  `restock` tinyint(1) NOT NULL DEFAULT 0,
  `journal_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fin_credit_no` (`business_id`,`note_no`),
  KEY `idx_fin_credit_business` (`business_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `finance_credit_notes`
--

LOCK TABLES `finance_credit_notes` WRITE;
/*!40000 ALTER TABLE `finance_credit_notes` DISABLE KEYS */;
/*!40000 ALTER TABLE `finance_credit_notes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `finance_journal_lines`
--

DROP TABLE IF EXISTS `finance_journal_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `finance_journal_lines` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `journal_id` int(11) NOT NULL,
  `account_id` int(11) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `debit` decimal(14,2) NOT NULL DEFAULT 0.00,
  `credit` decimal(14,2) NOT NULL DEFAULT 0.00,
  `is_cleared` tinyint(1) NOT NULL DEFAULT 0,
  `cleared_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_fin_line_journal` (`journal_id`),
  KEY `idx_fin_line_account` (`account_id`)
) ENGINE=InnoDB AUTO_INCREMENT=75 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `finance_journal_lines`
--

LOCK TABLES `finance_journal_lines` WRITE;
/*!40000 ALTER TABLE `finance_journal_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `finance_journal_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `finance_journals`
--

DROP TABLE IF EXISTS `finance_journals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `finance_journals` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) NOT NULL,
  `entry_no` varchar(24) DEFAULT NULL,
  `entry_date` date NOT NULL,
  `memo` varchar(255) DEFAULT NULL,
  `source` varchar(24) NOT NULL DEFAULT 'manual',
  `source_id` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fin_journal_no` (`business_id`,`entry_no`),
  KEY `idx_fin_journal_date` (`business_id`,`entry_date`),
  KEY `idx_fin_journal_source` (`business_id`,`source`,`source_id`)
) ENGINE=InnoDB AUTO_INCREMENT=31 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `finance_journals`
--

LOCK TABLES `finance_journals` WRITE;
/*!40000 ALTER TABLE `finance_journals` DISABLE KEYS */;
/*!40000 ALTER TABLE `finance_journals` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `finance_payments`
--

DROP TABLE IF EXISTS `finance_payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `finance_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) NOT NULL,
  `payment_no` varchar(24) DEFAULT NULL,
  `payment_date` date NOT NULL,
  `direction` enum('in','out') NOT NULL,
  `party_type` enum('customer','supplier') NOT NULL,
  `party_id` int(11) DEFAULT NULL,
  `amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `method` varchar(24) NOT NULL DEFAULT 'Cash',
  `reference` varchar(80) DEFAULT NULL,
  `doc_ref` varchar(50) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `journal_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fin_payment_no` (`business_id`,`payment_no`),
  KEY `idx_fin_payment_party` (`business_id`,`party_type`,`party_id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `finance_payments`
--

LOCK TABLES `finance_payments` WRITE;
/*!40000 ALTER TABLE `finance_payments` DISABLE KEYS */;
/*!40000 ALTER TABLE `finance_payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `finance_settings`
--

DROP TABLE IF EXISTS `finance_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `finance_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) NOT NULL,
  `tax_label` varchar(24) NOT NULL DEFAULT 'Sales Tax',
  `tax_rate` decimal(6,3) NOT NULL DEFAULT 0.000,
  `tax_number` varchar(60) DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fin_settings_business` (`business_id`)
) ENGINE=InnoDB AUTO_INCREMENT=242 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `finance_settings`
--

LOCK TABLES `finance_settings` WRITE;
/*!40000 ALTER TABLE `finance_settings` DISABLE KEYS */;
INSERT INTO `finance_settings` VALUES (1,1,'Sales Tax',0.000,NULL,'2026-12-09 20:13:46'),(17,5,'Sales Tax',0.000,NULL,'2026-12-09 20:11:25');
/*!40000 ALTER TABLE `finance_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `platform_api_tokens`
--

DROP TABLE IF EXISTS `platform_api_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `platform_api_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) NOT NULL,
  `name` varchar(80) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `token_prefix` varchar(12) NOT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_platform_token_hash` (`token_hash`),
  KEY `idx_platform_tokens_business` (`business_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `platform_api_tokens`
--

LOCK TABLES `platform_api_tokens` WRITE;
/*!40000 ALTER TABLE `platform_api_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `platform_api_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `platform_attachments`
--

DROP TABLE IF EXISTS `platform_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `platform_attachments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) NOT NULL,
  `doc_type` varchar(16) NOT NULL,
  `doc_id` int(11) NOT NULL,
  `original_name` varchar(180) NOT NULL,
  `stored_name` varchar(180) NOT NULL,
  `mime` varchar(80) NOT NULL,
  `size` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_platform_attachments_doc` (`business_id`,`doc_type`,`doc_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `platform_attachments`
--

LOCK TABLES `platform_attachments` WRITE;
/*!40000 ALTER TABLE `platform_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `platform_attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `platform_settings`
--

DROP TABLE IF EXISTS `platform_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `platform_settings` (
  `business_id` int(11) NOT NULL,
  `settings_json` text DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`business_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `platform_settings`
--

LOCK TABLES `platform_settings` WRITE;
/*!40000 ALTER TABLE `platform_settings` DISABLE KEYS */;
INSERT INTO `platform_settings` VALUES (1,'{\"email_subject\":\"Invoice {invoice} from {business}\",\"email_body\":\"Hello {customer}, please pay invoice {invoice} for PKR {amount}.\",\"payment_provider\":\"Bank Transfer\",\"payment_link\":\"https://pay.example.com/{invoice}/{amount}\",\"allowed_extensions\":\"pdf,png,jpg,jpeg\",\"max_upload_mb\":\"5\"}','2026-12-10 10:50:13');
/*!40000 ALTER TABLE `platform_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `product_units`
--

DROP TABLE IF EXISTS `product_units`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `product_units` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `unit_id` int(11) NOT NULL,
  `conversion_factor` decimal(12,4) NOT NULL DEFAULT 1.0000,
  `is_default_sale` tinyint(1) DEFAULT 0,
  `is_default_purchase` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_product_unit` (`product_id`,`unit_id`),
  KEY `unit_id` (`unit_id`),
  CONSTRAINT `product_units_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `product_units_ibfk_2` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_units`
--

LOCK TABLES `product_units` WRITE;
/*!40000 ALTER TABLE `product_units` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_units` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `products`
--

DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) DEFAULT NULL,
  `sku` varchar(50) NOT NULL,
  `name` varchar(150) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `cost_price` decimal(12,2) DEFAULT 0.00,
  `selling_price` decimal(12,2) DEFAULT 0.00,
  `stock_quantity` int(11) DEFAULT 0,
  `min_stock_level` int(11) DEFAULT 5,
  `unit` varchar(20) DEFAULT 'pcs',
  `created_at` datetime DEFAULT current_timestamp(),
  `base_unit_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sku` (`sku`),
  KEY `category_id` (`category_id`),
  KEY `idx_products_business_id` (`business_id`),
  CONSTRAINT `products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `products`
--

LOCK TABLES `products` WRITE;
/*!40000 ALTER TABLE `products` DISABLE KEYS */;
INSERT INTO `products` VALUES (1,1,'PRD-1001','UltraHD LED Monitor 27\"',1,180.00,260.00,45,10,'pcs','2026-10-02 13:54:54',NULL),(2,1,'PRD-1002','Wireless Mechanical Keyboard',1,45.00,85.00,3,8,'pcs','2026-10-02 13:54:54',NULL),(3,1,'PRD-1003','Ergonomic Executive Chair',2,120.00,210.00,18,5,'pcs','2026-10-02 13:54:54',NULL),(4,1,'PRD-1004','Precision Heavy Duty Drill',3,65.00,115.00,2,6,'pcs','2026-10-02 13:54:54',NULL),(5,1,'PRD-1005','USB-C Docking Hub Pro',1,35.00,75.00,60,15,'pcs','2026-10-02 13:54:54',NULL);
/*!40000 ALTER TABLE `products` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `purchase_items`
--

DROP TABLE IF EXISTS `purchase_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `purchase_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `purchase_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `unit_cost` decimal(12,2) NOT NULL,
  `total_cost` decimal(12,2) NOT NULL,
  `unit_id` int(11) DEFAULT NULL,
  `conversion_factor` decimal(12,4) NOT NULL DEFAULT 1.0000,
  PRIMARY KEY (`id`),
  KEY `purchase_id` (`purchase_id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `purchase_items_ibfk_1` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `purchase_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `purchase_items`
--

LOCK TABLES `purchase_items` WRITE;
/*!40000 ALTER TABLE `purchase_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `purchase_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `purchase_return_items`
--

DROP TABLE IF EXISTS `purchase_return_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `purchase_return_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `return_id` int(11) NOT NULL,
  `purchase_item_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `unit_cost` decimal(12,2) NOT NULL DEFAULT 0.00,
  `subtotal` decimal(14,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_purchase_return_items_return` (`return_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `purchase_return_items`
--

LOCK TABLES `purchase_return_items` WRITE;
/*!40000 ALTER TABLE `purchase_return_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `purchase_return_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `purchase_returns`
--

DROP TABLE IF EXISTS `purchase_returns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `purchase_returns` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) NOT NULL,
  `purchase_id` int(11) NOT NULL,
  `return_no` varchar(24) DEFAULT NULL,
  `return_date` date NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `subtotal` decimal(14,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `journal_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_purchase_return_no` (`business_id`,`return_no`),
  KEY `idx_purchase_returns_purchase` (`business_id`,`purchase_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `purchase_returns`
--

LOCK TABLES `purchase_returns` WRITE;
/*!40000 ALTER TABLE `purchase_returns` DISABLE KEYS */;
/*!40000 ALTER TABLE `purchase_returns` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `purchases`
--

DROP TABLE IF EXISTS `purchases`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `purchases` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) DEFAULT NULL,
  `reference_no` varchar(50) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `total_amount` decimal(12,2) NOT NULL,
  `paid_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `tax_rate` decimal(6,3) NOT NULL DEFAULT 0.000,
  `tax_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `status` enum('Pending','Received','Cancelled') DEFAULT 'Received',
  `purchase_date` date NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `voided_at` datetime DEFAULT NULL,
  `void_reason` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reference_no` (`reference_no`),
  KEY `supplier_id` (`supplier_id`),
  KEY `idx_purchases_business_id` (`business_id`),
  CONSTRAINT `purchases_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `purchases`
--

LOCK TABLES `purchases` WRITE;
/*!40000 ALTER TABLE `purchases` DISABLE KEYS */;
INSERT INTO `purchases` VALUES (1,1,'PO-2026-001',1,3600.00,0.00,0.000,0.00,'Received','2026-09-15','2026-10-02 13:54:54',NULL,NULL),(2,1,'PO-2026-002',2,2400.00,0.00,0.000,0.00,'Received','2026-09-20','2026-10-02 13:54:54',NULL,NULL);
/*!40000 ALTER TABLE `purchases` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sale_items`
--

DROP TABLE IF EXISTS `sale_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sale_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sale_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `unit_price` decimal(12,2) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL,
  `unit_id` int(11) DEFAULT NULL,
  `conversion_factor` decimal(12,4) NOT NULL DEFAULT 1.0000,
  PRIMARY KEY (`id`),
  KEY `sale_id` (`sale_id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `sale_items_ibfk_1` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sale_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sale_items`
--

LOCK TABLES `sale_items` WRITE;
/*!40000 ALTER TABLE `sale_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `sale_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sales`
--

DROP TABLE IF EXISTS `sales`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sales` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) DEFAULT NULL,
  `invoice_no` varchar(50) NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `total_amount` decimal(12,2) NOT NULL,
  `paid_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `tax_rate` decimal(6,3) NOT NULL DEFAULT 0.000,
  `tax_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `payment_status` enum('Paid','Pending','Partial') DEFAULT 'Paid',
  `sale_date` date NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `voided_at` datetime DEFAULT NULL,
  `void_reason` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoice_no` (`invoice_no`),
  KEY `customer_id` (`customer_id`),
  KEY `idx_sales_business_id` (`business_id`),
  CONSTRAINT `sales_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sales`
--

LOCK TABLES `sales` WRITE;
/*!40000 ALTER TABLE `sales` DISABLE KEYS */;
INSERT INTO `sales` VALUES (1,1,'INV-2026-101',1,1560.00,1560.00,0.000,0.00,'Paid','2026-09-25','2026-10-02 13:54:54',NULL,NULL),(2,1,'INV-2026-102',2,850.00,850.00,0.000,0.00,'Paid','2026-09-28','2026-10-02 13:54:54',NULL,NULL),(3,1,'INV-2026-103',1,630.00,0.00,0.000,0.00,'Pending','2026-10-01','2026-10-02 13:54:54',NULL,NULL);
/*!40000 ALTER TABLE `sales` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sales_return_items`
--

DROP TABLE IF EXISTS `sales_return_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sales_return_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `return_id` int(11) NOT NULL,
  `sale_item_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `unit_price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `subtotal` decimal(14,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_sales_return_items_return` (`return_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sales_return_items`
--

LOCK TABLES `sales_return_items` WRITE;
/*!40000 ALTER TABLE `sales_return_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `sales_return_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sales_returns`
--

DROP TABLE IF EXISTS `sales_returns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sales_returns` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) NOT NULL,
  `sale_id` int(11) NOT NULL,
  `return_no` varchar(24) DEFAULT NULL,
  `return_date` date NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `subtotal` decimal(14,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `cost_returned` decimal(14,2) NOT NULL DEFAULT 0.00,
  `restock` tinyint(1) NOT NULL DEFAULT 1,
  `journal_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sales_return_no` (`business_id`,`return_no`),
  KEY `idx_sales_returns_sale` (`business_id`,`sale_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sales_returns`
--

LOCK TABLES `sales_returns` WRITE;
/*!40000 ALTER TABLE `sales_returns` DISABLE KEYS */;
/*!40000 ALTER TABLE `sales_returns` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `schema_migrations`
--

DROP TABLE IF EXISTS `schema_migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `schema_migrations` (
  `version` int(11) NOT NULL,
  `name` varchar(120) NOT NULL,
  `applied_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `schema_migrations`
--

LOCK TABLES `schema_migrations` WRITE;
/*!40000 ALTER TABLE `schema_migrations` DISABLE KEYS */;
INSERT INTO `schema_migrations` VALUES (1,'Sales invoice paid amount','2026-12-10 10:49:28'),(2,'Purchase order paid amount','2026-12-10 10:49:28'),(3,'Payment document reference','2026-12-10 10:49:28'),(4,'Platform tables','2026-12-10 10:49:28'),(5,'Returns and void support','2026-12-10 11:06:51');
/*!40000 ALTER TABLE `schema_migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_logs`
--

DROP TABLE IF EXISTS `stock_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) DEFAULT NULL,
  `product_id` int(11) NOT NULL,
  `type` enum('In','Out','Adjustment') NOT NULL,
  `quantity` int(11) NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  KEY `idx_stock_logs_business_id` (`business_id`),
  CONSTRAINT `stock_logs_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_logs`
--

LOCK TABLES `stock_logs` WRITE;
/*!40000 ALTER TABLE `stock_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `suppliers`
--

DROP TABLE IF EXISTS `suppliers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `suppliers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `company` varchar(150) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_suppliers_business_id` (`business_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `suppliers`
--

LOCK TABLES `suppliers` WRITE;
/*!40000 ALTER TABLE `suppliers` DISABLE KEYS */;
INSERT INTO `suppliers` VALUES (1,1,'TechGlobal Wholesalers','TechGlobal Inc.','contact@techglobal.com','+1 (555) 234-5678','452 Silicon Ave, CA','2026-10-02 13:54:54'),(2,1,'OfficeCraft Direct','OfficeCraft Supplies','sales@officecraft.com','+1 (555) 987-6543','88 Paper Street, NY','2026-10-02 13:54:54');
/*!40000 ALTER TABLE `suppliers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `units`
--

DROP TABLE IF EXISTS `units`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `units` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) DEFAULT NULL,
  `name` varchar(80) NOT NULL,
  `short_name` varchar(20) NOT NULL,
  `allow_decimal` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  KEY `idx_units_business_id` (`business_id`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `units`
--

LOCK TABLES `units` WRITE;
/*!40000 ALTER TABLE `units` DISABLE KEYS */;
INSERT INTO `units` VALUES (1,1,'Piece','pcs',0,'2026-12-08 15:08:28'),(2,1,'Box','box',0,'2026-12-08 15:08:28'),(3,1,'Carton','ctn',0,'2026-12-08 15:08:28'),(4,1,'Dozen','dz',0,'2026-12-08 15:08:28'),(5,1,'Pack','pack',0,'2026-12-08 15:08:28'),(6,1,'Kilogram','kg',1,'2026-12-08 15:08:28'),(7,1,'Gram','g',1,'2026-12-08 15:08:28'),(8,1,'Liter','L',1,'2026-12-08 15:08:28'),(9,1,'Milliliter','mL',1,'2026-12-08 15:08:28');
/*!40000 ALTER TABLE `units` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'Apex Wholesale Admin','demo.product@dizoora.com','$2y$10$prf5ak1RiJnXukuHekTKzezYUVcvbFz1.FW3OKtx/2.TivLszpQ.6','2026-10-02 13:54:54'),(2,'abc','abc123@gmail.com','$2y$10$F/NG77z39UbMdzQ/mv1UBOVKxh13M5Am6BupJUbRIA/fyWhLGQTvm','2026-10-02 14:35:27'),(3,'Admin','admin@gmail.com','$2y$10$y2oF9LnXSijk1KTQY31Ig.xIyEyqF9TtKz9vYEpGGeGB4UYFcZEMe','2026-12-08 14:46:56'),(4,'Admin','admin@dizoora.com','$2y$10$SAFg3H1g6VBxUPj1NswAiehm4VcZ6F0VmV0GO37zFvmEKSlfD9Q0q','2026-12-08 15:37:47'),(5,'Momina Faisal','mominaatwork00@gmail.com','momina123','2026-12-09 19:16:15');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'dizoora_product_db'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-10 11:35:43
