CREATE TABLE IF NOT EXISTS `%PREFIX%void_commanders_profile` (
  `user_id` int(11) unsigned NOT NULL,
  `universe_id` int(11) unsigned NOT NULL,
  `profile_json` mediumtext NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`universe_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
