<?php
namespace addons\checkin\library;

use think\Db;

/** Additive schema repair only; never replay seed data or change existing columns. */
class Schema
{
    public static function ensure($addon = 'checkin')
    {
        if (!in_array($addon, ['checkin', 'checkinlegacy'], true)) throw new \InvalidArgumentException('Invalid addon');
        $prefix = (string)config('database.prefix');
        if (!preg_match('/^[a-zA-Z0-9_]*$/D', $prefix)) throw new \RuntimeException('Invalid table prefix');
        // The legacy API delegates its business logic to checkin.
        foreach ($addon === 'checkinlegacy' ? ['checkin', 'checkinlegacy'] : ['checkin'] as $name) {
            $file = dirname(__DIR__, 2) . '/' . $name . '/install.sql';
            $sql = file_get_contents($file);
            if ($sql === false || !preg_match_all('/CREATE TABLE IF NOT EXISTS `__PREFIX__([a-z0-9_]+)`\s*\((.*?)\)\s*ENGINE[^;]*;/si', $sql, $tables, PREG_SET_ORDER)) {
                throw new \RuntimeException('无法读取打卡插件建表定义：' . $name);
            }
            foreach ($tables as $table) {
                $tableName = $prefix . $table[1];
                try {
                    $exists = Db::query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $tableName . "'");
                    if (!$exists) {
                        Db::execute(str_replace('__PREFIX__', $prefix, $table[0]));
                        continue;
                    }
                    $columns = array_column(Db::query('SHOW COLUMNS FROM `' . $tableName . '`'), 'Field');
                    if (!preg_match_all('/^\s*`([a-z0-9_]+)`\s+([^\r\n]+)/mi', $table[2], $definitions, PREG_SET_ORDER)) {
                        throw new \RuntimeException('无法解析字段定义');
                    }
                    foreach ($definitions as $column) {
                        if (in_array($column[1], $columns, true)) continue;
                        $definition = rtrim(trim($column[2]), ',');
                        if (stripos($definition, 'AUTO_INCREMENT') !== false) {
                            if (Db::query("SHOW INDEX FROM `" . $tableName . "` WHERE Key_name = 'PRIMARY'")) {
                                throw new \RuntimeException('自增字段缺失且已有其他主键，需要人工核对：' . $column[1]);
                            }
                            $definition .= ' PRIMARY KEY';
                        }
                        Db::execute('ALTER TABLE `' . $tableName . '` ADD COLUMN `' . $column[1] . '` ' . $definition);
                    }
                } catch (\Throwable $e) {
                    throw new \RuntimeException('打卡数据库补全失败（' . $tableName . '）：' . $e->getMessage(), 0, $e);
                }
            }
        }
    }
}
