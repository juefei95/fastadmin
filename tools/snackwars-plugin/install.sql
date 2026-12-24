CREATE TABLE IF NOT EXISTS `__PREFIX__snackwars_save` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `openid` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `session_hash` char(64) NOT NULL,
  `session_expires` int unsigned NOT NULL,
  `progress` mediumtext NOT NULL,
  `version` int unsigned NOT NULL DEFAULT 0,
  `last_operation` varchar(100) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`), UNIQUE KEY `openid` (`openid`), UNIQUE KEY `session_hash` (`session_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `__PREFIX__snackwars_profile` (
  `player_id` bigint unsigned NOT NULL,
  `nickname` varchar(128) NOT NULL,
  `avatar` varchar(1024) NOT NULL,
  PRIMARY KEY (`player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
