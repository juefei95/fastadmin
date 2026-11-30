<?php
// php addons/checkin/diagnostic_schema.php [--apply|--cleanup]
if (PHP_SAPI !== 'cli') exit(1);
if (!in_array('--apply', $argv, true) && !in_array('--cleanup', $argv, true)) {
    echo "Dry run: create diagnostic policy/report tables. --apply to create; --cleanup to delete reports older than 7 days.\n";
    exit;
}
$env = parse_ini_file(dirname(__DIR__, 2) . '/.env', true);
$db = $env['database'];
$prefix = $db['prefix'];
if (!preg_match('/^[a-zA-Z0-9_]*$/', $prefix)) throw new RuntimeException('Invalid table prefix');
$pdo = new PDO('mysql:host=' . (getenv('DATABASE_HOSTNAME') ?: $db['hostname']) . ';port=' . (getenv('DATABASE_HOSTPORT') ?: $db['hostport']) . ';dbname=' . (getenv('DATABASE_DATABASE') ?: $db['database']) . ';charset=utf8mb4', getenv('DATABASE_USERNAME') ?: $db['username'], getenv('DATABASE_PASSWORD') ?: $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (in_array('--apply', $argv, true)) {
    $sql = file_get_contents(__DIR__ . '/install.sql');
    foreach (['policy', 'report'] as $table) {
        if (!preg_match('/CREATE TABLE IF NOT EXISTS `__PREFIX__checkin_diagnostic_' . $table . '`.*?;/s', $sql, $match)) throw new RuntimeException('Diagnostic schema missing');
        $pdo->exec(str_replace('__PREFIX__', $prefix, $match[0]));
    }
    echo "Diagnostic tables ready.\n";
}
if (in_array('--cleanup', $argv, true)) {
    $statement = $pdo->prepare('DELETE FROM `' . $prefix . 'checkin_diagnostic_report` WHERE createtime < ?');
    $statement->execute([time() - 604800]);
    echo "Expired reports deleted: " . $statement->rowCount() . "\n";
}
