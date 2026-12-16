CREATE TABLE IF NOT EXISTS `__PREFIX__noisy_rank` (
  `user_id` int unsigned NOT NULL,
  `best_score` int unsigned NOT NULL DEFAULT 0,
  `is_public` tinyint unsigned NOT NULL DEFAULT 0,
  `updatetime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`user_id`), KEY `public_score` (`is_public`,`best_score`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='小游戏历史排行';

INSERT IGNORE INTO `__PREFIX__noisy_rank` (user_id,best_score,is_public,updatetime)
SELECT user_id,MAX(score),0,UNIX_TIMESTAMP() FROM `__PREFIX__noisy_score` GROUP BY user_id;
