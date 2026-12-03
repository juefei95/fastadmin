<?php
// php addons/wallet/app_version_schema.php [--apply]
if (PHP_SAPI !== 'cli') exit(1);
if (!in_array('--apply', $argv, true)) {
    echo "Dry run: add nullable wallet_ledger.app_version. Pass --apply to execute.\n";
    exit;
}
$env = parse_ini_file(dirname(__DIR__, 2) . '/.env', true);
$db = $env['database'];
$prefix = getenv('DATABASE_PREFIX') ?: $db['prefix'];
if (!preg_match('/^[a-zA-Z0-9_]*$/D', $prefix)) throw new RuntimeException('Invalid table prefix');
$pdo = new PDO('mysql:host=' . (getenv('DATABASE_HOSTNAME') ?: $db['hostname']) . ';port=' . (getenv('DATABASE_HOSTPORT') ?: $db['hostport']) . ';dbname=' . (getenv('DATABASE_DATABASE') ?: $db['database']) . ';charset=utf8mb4', getenv('DATABASE_USERNAME') ?: $db['username'], getenv('DATABASE_PASSWORD') ?: $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (!$pdo->query('SHOW COLUMNS FROM `' . $prefix . 'wallet_ledger` LIKE "app_version"')->fetch(PDO::FETCH_ASSOC)) {
    $pdo->exec('ALTER TABLE `' . $prefix . 'wallet_ledger` ADD COLUMN `app_version` varchar(32) DEFAULT NULL COMMENT \'扣费时客户端上报的App版本\' AFTER `memo`');
}
echo "wallet_ledger.app_version ready.\n";
