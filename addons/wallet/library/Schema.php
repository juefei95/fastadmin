<?php
namespace addons\wallet\library;

use think\Db;

class Schema
{
    public static function ensureAppVersion($allowMissingTable = false)
    {
        $prefix = (string)config('database.prefix');
        if (!preg_match('/^[a-zA-Z0-9_]*$/D', $prefix)) throw new \RuntimeException('Invalid table prefix');
        $table = $prefix . 'wallet_ledger';
        if (!Db::query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $table . "'")) {
            // FastAdmin calls install() before importing install.sql on a fresh installation.
            if ($allowMissingTable) return;
            throw new \RuntimeException('钱包流水表不存在，请先安装钱包插件');
        }
        if (!Db::query('SHOW COLUMNS FROM `' . $table . '` LIKE \'app_version\'')) {
            Db::execute('ALTER TABLE `' . $table . '` ADD COLUMN `app_version` varchar(32) DEFAULT NULL COMMENT \'扣费时客户端上报的App版本\' AFTER `memo`');
        }
    }
}
