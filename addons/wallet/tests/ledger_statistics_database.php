<?php
// Uses the existing ledger table; every fixture is rolled back, with no schema changes.
if (PHP_SAPI !== 'cli') exit(1);
define('APP_PATH', dirname(__DIR__, 3) . '/application/');
require dirname(__DIR__, 3) . '/thinkphp/base.php';
\think\App::initCommon();

use addons\wallet\library\LedgerStatistics;
use think\Db;

function expectStatistics($condition, $message) { if (!$condition) throw new RuntimeException($message); }
// Opt-in disposable-container mode; the temporary table exists only on this connection.
if (getenv('WALLET_STATISTICS_ISOLATED') === '1') {
    \think\Config::set('database', array_merge(config('database'), [
        'hostname' => '127.0.0.1', 'database' => 'wallet_statistics', 'username' => 'root', 'password' => '',
        'hostport' => '3306', 'prefix' => 'test_',
    ]));
    $schema = file_get_contents(dirname(__DIR__) . '/install.sql');
    $schema = substr($schema, strpos($schema, 'CREATE TABLE IF NOT EXISTS `__PREFIX__wallet_ledger`'));
    Db::execute(str_replace(['CREATE TABLE IF NOT EXISTS', '__PREFIX__'], ['CREATE TEMPORARY TABLE', 'test_'], $schema));
}
$currency = 'test_' . bin2hex(random_bytes(5));
$now = (new DateTimeImmutable('2026-12-09 15:00:00', new DateTimeZone('Asia/Shanghai')))->getTimestamp();
$start = (new DateTimeImmutable('2026-12-03 00:00:00', new DateTimeZone('Asia/Shanghai')))->getTimestamp();
$userId = random_int(1000000000, 1900000000);
$otherId = $userId + 1;
$timezone = date_default_timezone_get();
Db::startTrans();
try {
    $insert = function ($type, $amount, $time, $id = null, $coin = null) use ($userId, $currency) {
        Db::name('wallet_ledger')->insert([
            'user_id' => $id === null ? $userId : $id, 'currency' => $coin === null ? $currency : $coin,
            'type' => $type, 'amount' => $amount, 'before' => 100, 'after' => 100 + $amount, 'createtime' => $time,
        ]);
    };
    for ($i = 0; $i < 40; $i++) $insert('legacy_checkin', 1, $start);
    $insert('legacy_virtual', -2, $start + 86399);
    $insert('legacy_virtual', -2, $start + 86400);
    $insert('checkin', 5, $start + 86400);
    $insert('checkin', 1, $start + 86400, $otherId);
    $insert('admin_adjust', 8, $now);
    $insert('admin_adjust', -3, $now);
    $insert('custom_type', 4, $now);
    $insert('outside_window', 100, $start - 1);
    $insert('future_entry', 100, $now + 1);
    $insert('other_currency', 100, $now, $userId, 'test_other');

    // Neither PHP's default timezone nor MySQL's timezone may move a day boundary.
    date_default_timezone_set('UTC');
    $result = LedgerStatistics::summarize(0, $currency, '', $now);
    expectStatistics($result['dates'] === ['2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06', '2026-12-07', '2026-12-08', '2026-12-09'], 'Incorrect seven-day range');
    expectStatistics($result['queried_at'] === '2026-12-09 15:00:00', 'Incorrect query cutoff');
    $rows = array_column($result['rows'], null, 'type');
    expectStatistics(!isset($rows['outside_window']) && !isset($rows['future_entry']) && !isset($rows['other_currency']), 'Out-of-range entries included');
    expectStatistics($rows['legacy_checkin']['counts'][0] === 40, 'Pagination incorrectly limits statistics');
    expectStatistics($rows['legacy_virtual']['counts'] === [1, 1, 0, 0, 0, 0, 0], 'Midnight boundary or zero-fill incorrect');
    expectStatistics($rows['legacy_virtual']['amount_total'] === -4, 'Debit sign lost');
    expectStatistics($rows['admin_adjust']['count_total'] === 2 && $rows['admin_adjust']['amount_total'] === 5, 'Mixed credit/debit incorrect');
    expectStatistics($rows['custom_type']['label'] === 'custom_type', 'Unknown type lost');
    expectStatistics($rows['checkin']['label'] !== $rows['legacy_checkin']['label'], 'New and legacy types merged');
    expectStatistics($result['totals']['counts'] === [41, 3, 0, 0, 0, 0, 3], 'Daily counts incorrect');
    expectStatistics($result['totals']['count_total'] === 47 && $result['totals']['amount_total'] === 51, 'Grand totals incorrect');

    $filtered = LedgerStatistics::summarize($userId, $currency, 'checkin', $now);
    expectStatistics(count($filtered['rows']) === 1 && $filtered['totals']['count_total'] === 1 && $filtered['totals']['amount_total'] === 5, 'User/type filters ignored');
    $empty = LedgerStatistics::summarize(0, $currency, 'missing_type', $now);
    expectStatistics(count($empty['rows']) === 1 && $empty['rows'][0]['counts'] === array_fill(0, 7, 0), 'Empty selected type not zero-filled');
    $empty = LedgerStatistics::summarize(0, 'test_empty', '', $now);
    expectStatistics(!$empty['rows'] && $empty['totals']['amount_total'] === 0, 'Empty range incorrect');
    $insert('custom_type', 2, $now);
    $fresh = LedgerStatistics::summarize(0, $currency, '', $now);
    expectStatistics($fresh['totals']['count_total'] === 48 && $fresh['totals']['amount_total'] === 53, 'Requery did not see latest data');
    $todayStart = (new DateTimeImmutable('2026-12-09 00:00:00', new DateTimeZone('Asia/Shanghai')))->getTimestamp();
    $insert('today_boundary', 100, $todayStart - 1);
    $insert('today_boundary', 3, $todayStart);
    $today = LedgerStatistics::summarize(0, $currency, '', $now, 1);
    expectStatistics($today['dates'] === ['2026-12-09'], 'Today range includes other dates');
    expectStatistics($today['totals']['counts'] === [5] && $today['totals']['amounts'] === [14], 'Today totals include yesterday or future entries');
    $todayRows = array_column($today['rows'], null, 'type');
    expectStatistics(!isset($todayRows['legacy_checkin']) && $todayRows['today_boundary']['amounts'] === [3], 'Today query did not exclude earlier days');
    $midnight = LedgerStatistics::summarize(0, $currency, '', $todayStart, 1);
    expectStatistics($midnight['totals']['counts'] === [1] && $midnight['totals']['amounts'] === [3], 'Today midnight cutoff incorrect');
    $emptyToday = LedgerStatistics::summarize($otherId, $currency, 'missing_type', $now, 1);
    expectStatistics($emptyToday['rows'][0]['counts'] === [0] && $emptyToday['totals']['amounts'] === [0], 'Empty today query is not zero-filled');
    echo "PASS: today only, midnight boundary/cutoff, excluded yesterday/future records and one-day empty results\n";
    echo "PASS: SQL aggregation, 7 days, midnight/cutoff, all pages, filters, new/legacy/unknown types, signs, totals, empty results and requery\n";
} finally {
    date_default_timezone_set($timezone);
    Db::rollback();
}
expectStatistics((int)Db::name('wallet_ledger')->where('currency', $currency)->count() === 0, 'Fixtures were not rolled back');
echo "PASS: all test ledger entries rolled back; no schema changes\n";
