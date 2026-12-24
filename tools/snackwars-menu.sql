-- 将 __PREFIX__ 替换为实际数据库前缀；重复执行不会覆盖已有权限配置。
INSERT INTO `__PREFIX__auth_rule` (`type`,`pid`,`name`,`title`,`icon`,`ismenu`,`menutype`,`createtime`,`updatetime`,`weigh`,`status`)
SELECT 'file',0,'snackwars','零食战争','fa fa-gamepad',1,'addtabs',UNIX_TIMESTAMP(),UNIX_TIMESTAMP(),98,'normal'
WHERE NOT EXISTS (SELECT 1 FROM `__PREFIX__auth_rule` WHERE `name`='snackwars');
INSERT INTO `__PREFIX__auth_rule` (`type`,`pid`,`name`,`title`,`icon`,`ismenu`,`menutype`,`createtime`,`updatetime`,`weigh`,`status`)
SELECT 'file',`id`,'snackwars/index','玩家存档','fa fa-users',1,'addtabs',UNIX_TIMESTAMP(),UNIX_TIMESTAMP(),0,'normal'
FROM `__PREFIX__auth_rule` WHERE `name`='snackwars'
AND NOT EXISTS (SELECT 1 FROM (SELECT `name` FROM `__PREFIX__auth_rule`) AS existing WHERE existing.`name`='snackwars/index');
INSERT INTO `__PREFIX__auth_rule` (`type`,`pid`,`name`,`title`,`icon`,`ismenu`,`menutype`,`createtime`,`updatetime`,`weigh`,`status`)
SELECT 'file',`id`,'snackwars/config','游戏配置','fa fa-cog',1,'addtabs',UNIX_TIMESTAMP(),UNIX_TIMESTAMP(),-1,'normal'
FROM `__PREFIX__auth_rule` WHERE `name`='snackwars'
AND NOT EXISTS (SELECT 1 FROM (SELECT `name` FROM `__PREFIX__auth_rule`) AS existing WHERE existing.`name`='snackwars/config');
