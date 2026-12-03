<?php
// Integration check against the configured database. All test rows are rolled back.
if (PHP_SAPI !== 'cli') exit(1);
define('APP_PATH', dirname(__DIR__, 3) . '/application/');
require dirname(__DIR__, 3) . '/thinkphp/base.php';
\think\App::initCommon();

use think\Db;
use addons\wallet\library\Wallet;
use addons\checkin\library\RewardService;

function expect($condition, $message)
{
    if (!$condition) throw new RuntimeException($message);
}

do { $userId = random_int(1000000000, 2000000000); }
while (Db::name('wallet_account')->where('user_id', $userId)->find() || Db::name('user')->where('id', $userId)->find());

Db::startTrans();
try {
    Wallet::change($userId, 20, 'admin_adjust', 'test credit');
    $result = RewardService::virtualLocation($userId, false, '2.1.1');
    $row = Db::name('wallet_ledger')->where('user_id', $userId)->where('type', 'virtual_location')->find();
    expect($result['deducted'] === 2 && $row['app_version'] === '2.1.1', 'New identity version was not recorded');
    $result = RewardService::virtualLocation($userId, false, '2.2.0');
    $row = Db::name('wallet_ledger')->where('id', $row['id'])->find();
    expect($result['deducted'] === 0 && $row['app_version'] === '2.1.1', 'Free reuse changed the original debit version');
    expect(Db::name('wallet_ledger')->where('user_id', $userId)->where('type', 'virtual_location')->count() === 1, 'Free reuse added a ledger row');
    $result = RewardService::virtualLocation($userId, true, '2.1.1-beta');
    $row = Db::name('wallet_ledger')->where('user_id', $userId)->where('type', 'legacy_virtual')->find();
    expect($result['deducted'] === 2 && $row['app_version'] === '2.1.1-beta', 'Legacy identity version was not recorded');
    foreach ([null, '', str_repeat('1', 33), ['2.1.1'], '<script>'] as $version) {
        Wallet::change($userId, -1, 'virtual_location', 'test debit', 'coin', null, null, $version);
        $row = Db::name('wallet_ledger')->where('user_id', $userId)->order('id desc')->find();
        expect($row['app_version'] === null, 'Missing or invalid version must be NULL');
    }
    $row = Db::name('wallet_ledger')->where('user_id', $userId)->where('type', 'admin_adjust')->find();
    expect($row['app_version'] === null, 'Other wallet changes should remain compatible');
    echo "PASS: version stored for both identities; old clients and invalid input accepted as NULL; free reuse unchanged\n";
} finally {
    Db::rollback();
}
expect(!Db::name('wallet_account')->where('user_id', $userId)->find(), 'Test account was not rolled back');
expect(!Db::name('wallet_ledger')->where('user_id', $userId)->find(), 'Test ledger rows were not rolled back');
echo "PASS: all test data rolled back\n";
