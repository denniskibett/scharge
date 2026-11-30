-- Per-property payment models and settlement accounts (App\Services\SettlementRoutes, owner 30 Nov 2026).
-- A client company can hold several payout accounts (rent account, garbage account, water account...), send each
-- charge of each property to one of them, and choose per property how it pays scharge (rent collection: % of what we
-- collect; or per unit per month). Each settlement becomes one payout per account (sharet_sweep_lines).
-- Hand-applied SQL (not a migration). Run once.

CREATE TABLE IF NOT EXISTS `payout_accounts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint unsigned NOT NULL,
  `label` varchar(80) NOT NULL,                     -- e.g. "Rent account", "Garbage account"
  `type` varchar(20) NOT NULL,                      -- mpesa | paybill | till | bank | sharet
  `phone` varchar(20) DEFAULT NULL,
  `paybill` varchar(10) DEFAULT NULL,
  `account` varchar(60) DEFAULT NULL,               -- paybill account number
  `till` varchar(10) DEFAULT NULL,
  `bank` varchar(80) DEFAULT NULL,
  `bank_account` varchar(40) DEFAULT NULL,
  `sharet_account` varchar(40) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `payout_accounts_company_index` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payout_routes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint unsigned NOT NULL,
  `property_id` bigint unsigned DEFAULT NULL,       -- null = every property of the company
  `charge` varchar(30) NOT NULL,                    -- rent | water | service_charge | garbage | deposit | other | default
  `payout_account_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payout_routes_unique` (`company_id`, `property_id`, `charge`),
  KEY `payout_routes_account_index` (`payout_account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `property_settlement` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint unsigned NOT NULL,
  `property_id` bigint unsigned NOT NULL,
  `pricing` varchar(20) DEFAULT NULL,               -- collection | subscription | null = the company's choice
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `property_settlement_property_unique` (`property_id`),
  KEY `property_settlement_company_index` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sharet_sweep_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sweep_id` bigint unsigned NOT NULL,
  `company_id` bigint unsigned NOT NULL,
  `payout_account_id` bigint unsigned DEFAULT NULL, -- null = the company's single destination
  `label` varchar(80) DEFAULT NULL,
  `charges` json DEFAULT NULL,                      -- {"rent": 9000, "garbage": 500} collected into this payout
  `gross` decimal(12,2) NOT NULL DEFAULT 0,
  `fee` decimal(12,2) NOT NULL DEFAULT 0,           -- processing fee + transaction charge on this payout
  `deducted` decimal(12,2) NOT NULL DEFAULT 0,      -- unit fees, scharge bills, advance instalments taken here
  `net` decimal(12,2) NOT NULL DEFAULT 0,
  `destination` json DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',  -- paying | paid | failed
  `attempts` int unsigned NOT NULL DEFAULT 0,
  `sharet_payment_id` varchar(80) DEFAULT NULL,
  `failure` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sharet_sweep_lines_sweep_index` (`sweep_id`),
  KEY `sharet_sweep_lines_status_index` (`status`),
  KEY `sharet_sweep_lines_payment_index` (`sharet_payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The bill lines the tenant ticked on the pay page ({invoice_item_id: amount}), so their payment goes to exactly those
-- charges (and their accounts) instead of being split by size. Added only if missing.
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sharet_payment_requests' AND COLUMN_NAME = 'lines');
SET @sql := IF(@has = 0, 'ALTER TABLE `sharet_payment_requests` ADD COLUMN `lines` json DEFAULT NULL AFTER `amount`', 'SELECT ''sharet_payment_requests.lines already there'' AS note');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
