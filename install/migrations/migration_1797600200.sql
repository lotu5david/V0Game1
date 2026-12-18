CREATE TABLE `%PREFIX%government_choices` (
  `user_id` int(11) unsigned NOT NULL,
  `tier` tinyint(3) unsigned NOT NULL,
  `doctrine` varchar(32) NOT NULL,
  `changed_at` int(11) unsigned NOT NULL,
  PRIMARY KEY (`user_id`, `tier`),
  KEY `changed_at` (`changed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
