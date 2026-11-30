-- Subscription clients on scharge's rails (App\Services\Settlement::unitFees): the per-unit monthly fee is taken from
-- collections once per unit per month, only for units that paid that month. One row per unit per month.
-- Hand-applied SQL (not a migration). Run once.
CREATE TABLE IF NOT EXISTS `unit_fee_charges` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint unsigned NOT NULL,
  `unit_id` bigint unsigned NOT NULL,
  `month` char(7) NOT NULL,                 -- YYYY-MM, Nairobi
  `amount` decimal(12,2) NOT NULL,
  `sweep_id` bigint unsigned DEFAULT NULL,  -- the settlement it came off
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unit_fee_charges_unit_month_unique` (`unit_id`, `month`),
  KEY `unit_fee_charges_company_month_index` (`company_id`, `month`),
  KEY `unit_fee_charges_sweep_index` (`sweep_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
