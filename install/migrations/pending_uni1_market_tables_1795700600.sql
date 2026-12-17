-- PENDING. Do not run on the live 117 database.
-- Not a MigrationRunner file (name does not match migration_<revision>.sql).
-- P3 market center tables (design 6 / 9.4). Independent of classic trades/marketplace.
-- Player-facing 903 remains 氘雾; column deuterium unchanged.
-- Timestamps stored UTC.

ALTER TABLE `%PREFIX%users`
  ADD COLUMN `email_verified_at` datetime DEFAULT NULL AFTER `email`;

CREATE TABLE IF NOT EXISTS `%PREFIX%market_order` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `universe` int(11) NOT NULL,
  `user_id` int(11) unsigned NOT NULL,
  `planet_id` int(11) unsigned DEFAULT NULL,
  `offer_res` enum('metal','crystal','deut','silica','soft_currency') NOT NULL,
  `offer_amount` bigint(20) NOT NULL,
  `offer_remain` bigint(20) NOT NULL,
  `want_res` enum('metal','crystal','deut','silica','soft_currency') NOT NULL,
  `want_amount` bigint(20) NOT NULL,
  `ratio` decimal(18,8) NOT NULL,
  `fee_paid` int(11) NOT NULL,
  `duration_hours` smallint(5) NOT NULL,
  `expires_at` datetime NOT NULL,
  `status` enum('open','partial','filled','expired','cancelled') NOT NULL DEFAULT 'open',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `uni_status_expires` (`universe`,`status`,`expires_at`),
  KEY `user_status` (`user_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `%PREFIX%market_trade` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `universe` int(11) NOT NULL,
  `order_id` bigint(20) unsigned NOT NULL,
  `maker_id` int(11) unsigned NOT NULL,
  `taker_id` int(11) unsigned NOT NULL,
  `offer_amount` bigint(20) NOT NULL,
  `want_amount` bigint(20) NOT NULL,
  `tax_amount` bigint(20) NOT NULL DEFAULT 0,
  `tax_res` enum('metal','crystal','deut','silica','soft_currency') NOT NULL,
  `fulfill_mode` enum('instant','self_ship','proxy_ship') NOT NULL,
  `escrow_status` enum('holding','released','refunded') NOT NULL,
  `escrow_deadline` datetime DEFAULT NULL,
  `proxy_fee_emblem` int(11) NOT NULL DEFAULT 0,
  `proxy_cut_amount` bigint(20) NOT NULL DEFAULT 0,
  `arrive_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `escrow` (`escrow_status`,`escrow_deadline`,`arrive_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `%PREFIX%market_transfer` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `universe` int(11) NOT NULL,
  `from_id` int(11) unsigned NOT NULL,
  `to_id` int(11) unsigned NOT NULL,
  `amount` int(11) NOT NULL,
  `fee` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `from_created` (`from_id`,`created_at`),
  KEY `to_created` (`to_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `%PREFIX%market_volume_window` (
  `user_a` int(11) unsigned NOT NULL,
  `user_b` int(11) unsigned NOT NULL,
  `used_equivalent` bigint(20) NOT NULL DEFAULT 0,
  `window_start` datetime NOT NULL,
  PRIMARY KEY (`user_a`,`user_b`,`window_start`),
  KEY `pair_window` (`user_a`,`user_b`,`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `%PREFIX%world_supply_snapshot` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `universe` int(11) NOT NULL,
  `at` datetime NOT NULL,
  `res` enum('metal','crystal','deut','silica','soft_currency') NOT NULL,
  `volume_24h` bigint(20) NOT NULL DEFAULT 0,
  `mid_ratio_vs_metal` decimal(18,8) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uni_at_res` (`universe`,`at`,`res`),
  KEY `uni_at` (`universe`,`at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `%PREFIX%market_command_pool` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `universe` int(11) NOT NULL,
  `pool_date` date NOT NULL,
  `emblem_booked` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uni_date` (`universe`,`pool_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
