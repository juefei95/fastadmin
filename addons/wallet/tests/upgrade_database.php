<?php
// Verify upgrade on an isolated old-schema table, leaving the real wallet tables untouched.
if (PHP_SAPI !== 'cli') exit(1);
define('APP_PATH', dirname(__DIR__, 3) . '/application/');
require dirname(__DIR__, 3) . '/thinkphp/base.php';
\think\App::initCommon();

use think\Config;
use think\Db;

$originalPrefix = config('database.prefix');
$prefix = 'test_wallet_upgrade_' . bin2hex(random_bytes(6)) . '_';
$table = $prefix . 'wallet_ledger';
try {
    Db::execute('CREATE TABLE `' . $table . '` (`id` int PRIMARY KEY, `memo` varchar(100), `amount` bigint, `before` bigint, `after` bigint) ENGINE=InnoDB');
    Db::execute('INSERT INTO `' . $table . '` VALUES (1, ?, -2, 100, 98)', ['existing debit']);
    Config::set('database.prefix', $prefix);
    $plugin = new \addons\wallet\Wallet('wallet');
    $plugin->upgrade();
    $column = Db::query('SHOW COLUMNS FROM `' . $table . '` LIKE \'app_version\'');
    if (!$column || $column[0]['Null'] !== 'YES') throw new RuntimeException('Upgrade did not add a nullable version column');
    $rows = Db::query('SELECT * FROM `' . $table . '`');
    if (count($rows) !== 1 || $rows[0]['memo'] !== 'existing debit' || (int)$rows[0]['amount'] !== -2 || (int)$rows[0]['before'] !== 100 || (int)$rows[0]['after'] !== 98 || $rows[0]['app_version'] !== null) {
        throw new RuntimeException('Existing ledger data changed');
    }
    Db::execute('UPDATE `' . $table . '` SET app_version=? WHERE id=1', ['2.1.1']);
    $plugin->upgrade();
    $rows = Db::query('SELECT * FROM `' . $table . '`');
    if (count($rows) !== 1 || $rows[0]['app_version'] !== '2.1.1' || (int)$rows[0]['after'] !== 98) throw new RuntimeException('Repeated upgrade changed existing data');
    echo "PASS: real upgrade hook adds the column on old schema and repeated upgrade preserves data\n";
} finally {
    Config::set('database.prefix', $originalPrefix);
    Db::execute('DROP TABLE IF EXISTS `' . $table . '`');
}
