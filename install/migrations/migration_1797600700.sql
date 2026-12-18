ALTER TABLE `%PREFIX%users`
  ADD COLUMN IF NOT EXISTS `soft_currency` bigint(20) unsigned NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `soft_currency_frac` decimal(12,9) NOT NULL DEFAULT 0;
