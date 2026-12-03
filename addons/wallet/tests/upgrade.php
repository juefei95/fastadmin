<?php
namespace think {
    class Addons {}
    class Db {
        public static $exists = true;
        public static $column = false;
        public static $alters = 0;
        public static $rows = [['id' => 1, 'amount' => -2, 'after' => 98]];
        public static function query($sql, $params = []) {
            if (strpos($sql, 'SELECT TABLE_NAME FROM information_schema.TABLES') === 0) return self::$exists ? [['TABLE_NAME' => 'fa_wallet_ledger']] : [];
            if (strpos($sql, 'SHOW COLUMNS') === 0) return self::$column ? [['Field' => 'app_version']] : [];
            if (strpos($sql, 'SELECT') === 0 && self::$column) return self::$rows;
            throw new \RuntimeException("Unknown column 'l.app_version' in 'field list'");
        }
        public static function execute($sql) {
            if (!self::$exists || self::$column || strpos($sql, 'ALTER TABLE `fa_wallet_ledger` ADD COLUMN `app_version`') !== 0) throw new \RuntimeException('Unexpected schema change');
            self::$column = true; self::$alters++;
        }
    }
    class Cache { public static function rm($key) {} }
}
namespace app\common\library {
    class Menu {
        public static function create($menu) {}
        public static function enable($name) {
            if (!\think\Db::$column) throw new \RuntimeException('Menu enabled before database migration');
        }
    }
}
namespace app\admin\model { class AuthRule { public static function getByName($name) { return null; } } }
namespace {
    function config($key) { return 'fa_'; }
    $schema = dirname(__DIR__) . '/library/Schema.php';
    if (is_file($schema)) require $schema;
    require dirname(__DIR__) . '/Wallet.php';
    $plugin = new \addons\wallet\Wallet;
    $originalRows = \think\Db::$rows;
    // Existing installation: enable must repair a missing field before the updated page is used.
    $plugin->enable();
    \think\Db::query('SELECT l.app_version FROM fa_wallet_ledger l');
    if (!method_exists($plugin, 'upgrade')) throw new \RuntimeException('Missing plugin upgrade hook');
    \think\Db::$column = false;
    $plugin->upgrade();
    $plugin->upgrade();
    $plugin->enable();
    if (\think\Db::$alters !== 2 || \think\Db::$rows !== $originalRows) throw new \RuntimeException('Upgrade must be idempotent and preserve ledger data');
    // Reinstall over an old database must also migrate; a clean install uses install.sql later.
    \think\Db::$column = false;
    $plugin->install();
    if (!\think\Db::$column) throw new \RuntimeException('Reinstall did not migrate the old table');
    \think\Db::$exists = false; \think\Db::$column = false;
    $plugin->install();
    echo "PASS: enable, upgrade, reinstall, clean-install ordering, idempotence and existing data\n";
}
