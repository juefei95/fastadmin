CREATE TABLE IF NOT EXISTS `__PREFIX__noisy_player` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `openid` varchar(128) NOT NULL,
  `createtime` int unsigned NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `openid` (`openid`), UNIQUE KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `__PREFIX__noisy_score` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `score` int unsigned NOT NULL DEFAULT 0,
  `duration` int unsigned NOT NULL DEFAULT 0,
  `createtime` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_time` (`user_id`,`createtime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='小游戏每局分数记录';

CREATE TABLE IF NOT EXISTS `__PREFIX__noisy_rank` (
  `user_id` int unsigned NOT NULL,
  `best_score` int unsigned NOT NULL DEFAULT 0,
  `is_public` tinyint unsigned NOT NULL DEFAULT 0,
  `updatetime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`user_id`), KEY `public_score` (`is_public`,`best_score`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='小游戏历史排行';
