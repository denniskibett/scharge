-- Rent advances (App\Services\RentAdvance, config/credit.php): landlords who collect through scharge's rails take
-- credit ahead of time from our licensed lending partner (via Sharet Pay); instalments come off their settlements.
-- Hand-applied SQL (not a migration). Run once.
CREATE TABLE IF NOT EXISTS `rent_advances` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint unsigned NOT NULL,
  `amount` decimal(12,2) NOT NULL,                 -- principal advanced
  `rate_monthly` decimal(5,2) NOT NULL,            -- % a month, simple, on principal
  `term_months` tinyint unsigned NOT NULL,
  `interest` decimal(12,2) NOT NULL,
  `total` decimal(12,2) NOT NULL,                  -- principal + interest
  `instalment` decimal(12,2) NOT NULL,             -- total / term, per month
  `repaid` decimal(12,2) NOT NULL DEFAULT 0,
  `status` varchar(20) NOT NULL DEFAULT 'requested', -- requested, approved, declined, disbursed, repaid, cancelled
  `limit_at_request` decimal(12,2) DEFAULT NULL,
  `basis` json DEFAULT NULL,                       -- history months, average monthly collections, share used
  `requested_by` bigint unsigned DEFAULT NULL,
  `decided_by` bigint unsigned DEFAULT NULL,
  `decided_at` timestamp NULL DEFAULT NULL,
  `decline_reason` varchar(255) DEFAULT NULL,
  `disbursed_at` timestamp NULL DEFAULT NULL,
  `disbursed_ref` varchar(120) DEFAULT NULL,
  `repaid_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `rent_advances_company_status_index` (`company_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rent_advance_repayments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `rent_advance_id` bigint unsigned NOT NULL,
  `company_id` bigint unsigned NOT NULL,
  `sweep_id` bigint unsigned DEFAULT NULL,         -- the settlement it came off
  `amount` decimal(12,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `rent_advance_repayments_advance_index` (`rent_advance_id`),
  KEY `rent_advance_repayments_sweep_index` (`sweep_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
