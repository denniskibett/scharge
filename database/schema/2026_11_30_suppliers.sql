-- scharge: suppliers (expense management and payroll, included for clients whose rent scharge collects).
-- Payees become proper suppliers / staff, like Breve's suppliers: contact person, KRA PIN, a default expense
-- category, how to pay them (M-Pesa number, Paybill + account, Till, bank + branch + account, or cash), notes and
-- active / inactive. type stays staff / vendor / utility ('vendor' is shown as "Supplier"). Rows keep company_id
-- (database/schema/2026_11_10_business_payees.sql), so each business sees only its own plus the shared ones.
-- App\Http\Controllers\PayeeController only writes the columns that exist, so the app works before this is applied.
-- Hand-applied SQL (not a migration). Safe to run more than once (each column is added only if missing):
--   mysql scha_main < database/schema/2026_11_30_suppliers.sql
-- (AFTER positions assume the earlier columns exist; each add is guarded, so the order below matters.)

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'id_number');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `id_number` varchar(20) DEFAULT NULL AFTER `email`', 'SELECT ''payees.id_number already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'kra_pin');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `kra_pin` varchar(50) DEFAULT NULL AFTER `id_number`', 'SELECT ''payees.kra_pin already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'nssf_number');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `nssf_number` varchar(20) DEFAULT NULL AFTER `kra_pin`', 'SELECT ''payees.nssf_number already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'sha_number');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `sha_number` varchar(20) DEFAULT NULL AFTER `nssf_number`', 'SELECT ''payees.sha_number already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'contact_person');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `contact_person` varchar(255) DEFAULT NULL AFTER `name`', 'SELECT ''payees.contact_person already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'location');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `location` varchar(255) DEFAULT NULL AFTER `email`', 'SELECT ''payees.location already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'expense_category_id');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `expense_category_id` bigint unsigned DEFAULT NULL AFTER `type`', 'SELECT ''payees.expense_category_id already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'payment_method');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `payment_method` varchar(20) DEFAULT NULL AFTER `sha_number`', 'SELECT ''payees.payment_method already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'mpesa_number');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `mpesa_number` varchar(20) DEFAULT NULL AFTER `payment_method`', 'SELECT ''payees.mpesa_number already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'paybill_number');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `paybill_number` varchar(20) DEFAULT NULL AFTER `mpesa_number`', 'SELECT ''payees.paybill_number already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'paybill_account');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `paybill_account` varchar(60) DEFAULT NULL AFTER `paybill_number`', 'SELECT ''payees.paybill_account already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'till_number');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `till_number` varchar(20) DEFAULT NULL AFTER `paybill_account`', 'SELECT ''payees.till_number already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'bank_name');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `bank_name` varchar(120) DEFAULT NULL AFTER `till_number`', 'SELECT ''payees.bank_name already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'bank_branch');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `bank_branch` varchar(120) DEFAULT NULL AFTER `bank_name`', 'SELECT ''payees.bank_branch already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'bank_account');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `bank_account` varchar(60) DEFAULT NULL AFTER `bank_branch`', 'SELECT ''payees.bank_account already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'notes');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `notes` text DEFAULT NULL AFTER `bank_account`', 'SELECT ''payees.notes already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND COLUMN_NAME = 'is_active');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD COLUMN `is_active` tinyint(1) NOT NULL DEFAULT 1 AFTER `notes`', 'SELECT ''payees.is_active already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payees' AND INDEX_NAME = 'payees_company_type_index');
SET @sql := IF(@has = 0, 'ALTER TABLE `payees` ADD INDEX `payees_company_type_index` (`company_id`, `type`)', 'SELECT ''payees_company_type_index already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
