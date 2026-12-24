CREATE TABLE IF NOT EXISTS `__PREFIX__snackwars_profile` (
  `player_id` bigint unsigned NOT NULL,
  `nickname` varchar(128) NOT NULL,
  `avatar` varchar(1024) NOT NULL,
  PRIMARY KEY (`player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
