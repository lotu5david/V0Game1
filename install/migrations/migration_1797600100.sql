CREATE TABLE IF NOT EXISTS `%PREFIX%eng_biolab_wallet` (
  `user_id` int(11) unsigned NOT NULL,
  `vxp` bigint(20) unsigned NOT NULL DEFAULT 0,
  `xenogen` bigint(20) unsigned NOT NULL DEFAULT 0,
  `artifacts` bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%eng_biolab_levels` (
  `user_id` int(11) unsigned NOT NULL,
  `research_code` varchar(64) NOT NULL,
  `level` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`user_id`, `research_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `%PREFIX%eng_biolab_queue` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned NOT NULL,
  `research_code` varchar(64) NOT NULL,
  `target_level` int(10) unsigned NOT NULL,
  `queued_at` int(10) unsigned NOT NULL,
  `started_at` int(10) unsigned NOT NULL,
  `completes_at` int(10) unsigned NOT NULL,
  `duration_seconds` int(10) unsigned NOT NULL,
  `cost_vxp` bigint(20) unsigned NOT NULL DEFAULT 0,
  `cost_xenogen` bigint(20) unsigned NOT NULL DEFAULT 0,
  `cost_artifacts` bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `user_queue` (`user_id`, `id`),
  KEY `completion` (`completes_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
