<?php
// Uses isolated tables with a random prefix; never alters the site's business tables.
if (PHP_SAPI !== 'cli') exit(1);
define('APP_PATH', dirname(__DIR__, 3) . '/application/');
require dirname(__DIR__, 3) . '/thinkphp/base.php';
\think\App::initCommon();

use think\Config;
use think\Db;
use addons\checkin\library\Schema;

function expectSchema($condition, $message) { if (!$condition) throw new RuntimeException($message); }
$originalPrefix = config('database.prefix');
$prefix = 'test_checkin_schema_' . bin2hex(random_bytes(6)) . '_';
$names = ['checkin_user', 'checkin_daily', 'checkin_recharge_package', 'checkin_recharge_order', 'checkin_announcement', 'checkin_promotion', 'checkin_diagnostic_policy', 'checkin_diagnostic_report', 'legacy_checkin_daily'];
try {
    Config::set('database.prefix', $prefix);
    $plugin = new \addons\checkin\Checkin('checkin');
    $legacy = new \addons\checkinlegacy\Checkinlegacy('checkinlegacy');
    $plugin->upgrade();
    expectSchema(count(Db::query('SHOW COLUMNS FROM `' . $prefix . 'checkin_diagnostic_report`')) === 7, 'Missing diagnostic report table');
    expectSchema(!Db::query('SELECT * FROM `' . $prefix . 'checkin_recharge_package`'), 'Schema repair replayed default package data');
    Db::execute('INSERT INTO `' . $prefix . 'checkin_user` (user_id,createtime) VALUES (44,123)');
    Db::execute('INSERT INTO `' . $prefix . 'checkin_recharge_package` (id,name,coins,price_fen,original_price_fen,enabled) VALUES (9,?,777,321,654,0)', ['custom package']);
    Db::execute('INSERT INTO `' . $prefix . 'checkin_recharge_order` (id,order_no,user_id,package_id,coins,price_fen,pay_type,status,createtime) VALUES (1,?,44,9,777,321,?,?,123)', ['existing-order', 'wechat', 'paid']);
    Db::execute('INSERT INTO `' . $prefix . 'checkin_diagnostic_report` (user_id,batch_id,app_version,device,content,createtime) VALUES (44,?,?,?,?,123)', ['existing-batch', '2.1.1', 'existing-device', 'existing-content']);
    // Simulate known old schemas and missing diagnostic tables on an existing site.
    Db::execute('ALTER TABLE `' . $prefix . 'checkin_recharge_package` DROP COLUMN description, DROP COLUMN recommended, MODIFY name varchar(120) NOT NULL');
    Db::execute('ALTER TABLE `' . $prefix . 'checkin_recharge_order` DROP COLUMN payment_appid, DROP COLUMN merchant_id');
    Db::execute('ALTER TABLE `' . $prefix . 'checkin_diagnostic_report` DROP COLUMN app_version, DROP COLUMN device');
    Db::execute('DROP TABLE `' . $prefix . 'checkin_diagnostic_policy`');
    $plugin->upgrade();
    $package = Db::query('SELECT * FROM `' . $prefix . 'checkin_recharge_package`');
    expectSchema(count($package) === 1 && $package[0]['name'] === 'custom package' && (int)$package[0]['coins'] === 777 && (int)$package[0]['price_fen'] === 321 && (int)$package[0]['enabled'] === 0, 'Existing package changed or deleted defaults were recreated');
    expectSchema(isset($package[0]['description'], $package[0]['recommended']), 'Missing package fields');
    $nameColumn = Db::query('SHOW COLUMNS FROM `' . $prefix . 'checkin_recharge_package` LIKE \'name\'');
    expectSchema($nameColumn[0]['Type'] === 'varchar(120)', 'Existing field definition was changed');
    $order = Db::query('SELECT * FROM `' . $prefix . 'checkin_recharge_order`');
    expectSchema($order[0]['status'] === 'paid' && (int)$order[0]['price_fen'] === 321 && isset($order[0]['payment_appid'], $order[0]['merchant_id']), 'Order data or field repair failed');
    $report = Db::query('SELECT * FROM `' . $prefix . 'checkin_diagnostic_report`');
    expectSchema($report[0]['content'] === 'existing-content' && isset($report[0]['app_version'], $report[0]['device']), 'Diagnostic content changed or fields missing');
    expectSchema(count(Db::query('SHOW COLUMNS FROM `' . $prefix . 'checkin_diagnostic_policy`')) === 7, 'Missing policy table was not restored');
    $legacy->upgrade();
    Db::execute('INSERT INTO `' . $prefix . 'legacy_checkin_daily` (user_id,check_date,reward,createtime) VALUES (44,?,3,123)', ['2026-12-01']);
    Db::execute('ALTER TABLE `' . $prefix . 'legacy_checkin_daily` DROP COLUMN reward');
    $legacy->upgrade();
    $daily = Db::query('SELECT * FROM `' . $prefix . 'legacy_checkin_daily`');
    expectSchema($daily[0]['check_date'] === '2026-12-01' && isset($daily[0]['reward']), 'Legacy daily table was not repaired');
    $before = [];
    foreach ($names as $name) $before[$name] = Db::query('SELECT * FROM `' . $prefix . $name . '` ORDER BY 1');
    $plugin->upgrade(); $legacy->upgrade();
    foreach ($names as $name) expectSchema(Db::query('SELECT * FROM `' . $prefix . $name . '` ORDER BY 1') === $before[$name], 'Repeated repair changed data: ' . $name);
    echo "PASS: new/legacy tables, missing fields, diagnostics, existing data, custom definitions, no seed replay and repeated upgrades\n";
} finally {
    Config::set('database.prefix', $originalPrefix);
    foreach ($names as $name) Db::execute('DROP TABLE IF EXISTS `' . $prefix . $name . '`');
}
