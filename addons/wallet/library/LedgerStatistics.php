<?php
namespace addons\wallet\library;

use think\Db;

class LedgerStatistics
{
    public static function summarize($userId, $currency, $type = '', $now = null, $days = 7)
    {
        if (!in_array($days, [1, 7], true)) throw new \InvalidArgumentException('统计范围无效');
        $now = $now === null ? time() : (int)$now;
        $timezone = new \DateTimeZone('Asia/Shanghai');
        $queriedAt = (new \DateTimeImmutable('@' . $now))->setTimezone($timezone);
        $firstDay = $queriedAt->setTime(0, 0)->modify('-' . ($days - 1) . ' days');
        $start = $firstDay->getTimestamp();
        $dates = [];
        for ($day = 0; $day < $days; $day++) $dates[] = $firstDay->modify('+' . $day . ' days')->format('Y-m-d');

        // Timestamp buckets keep the day boundaries independent of MySQL's timezone.
        $query = Db::name('wallet_ledger')->where('currency', $currency)
            ->where('createtime', '>=', $start)->where('createtime', '<=', $now);
        if ($userId) $query->where('user_id', $userId);
        if ($type !== '') $query->where('type', $type);
        $bucket = $days === 1 ? '0' : 'FLOOR((createtime - ' . $start . ') / 86400)';
        $groups = $query->field('type,' . $bucket . ' AS day_index,COUNT(*) AS entry_count,SUM(amount) AS net_amount')
            ->group($days === 1 ? 'type' : 'type,day_index')->order('type', 'asc')->select();

        $names = [
            'checkin' => '新版 · 每日签到', 'checkin_ad' => '新版 · 广告奖励',
            'checkin_invite' => '新版 · 邀请奖励', 'checkin_register' => '新版 · 注册赠送',
            'virtual_location' => '新版 · 虚拟定位', 'legacy_checkin' => '旧版 · 每日签到',
            'legacy_ad' => '旧版 · 广告奖励', 'legacy_invite' => '旧版 · 邀请奖励',
            'legacy_register' => '旧版 · 注册赠送', 'legacy_virtual' => '旧版 · 虚拟定位',
            'ad_reward' => '广告奖励', 'admin_adjust' => '管理员调整', 'legacy' => '旧数据', 'purchase' => '充值到账',
        ];
        $empty = ['counts' => array_fill(0, $days, 0), 'amounts' => array_fill(0, $days, 0), 'count_total' => 0, 'amount_total' => 0];
        $rows = [];
        $totals = $empty;
        // A selected type remains visible, even when it has no entries in this range.
        if ($type !== '') $rows[$type] = array_merge(['type' => $type, 'label' => $names[$type] ?? $type], $empty);
        foreach ($groups as $group) {
            $key = $group['type'];
            $day = (int)$group['day_index'];
            if (!isset($rows[$key])) $rows[$key] = array_merge(['type' => $key, 'label' => $names[$key] ?? $key], $empty);
            $count = (int)$group['entry_count'];
            $amount = (int)$group['net_amount'];
            $rows[$key]['counts'][$day] = $count;
            $rows[$key]['amounts'][$day] = $amount;
            $rows[$key]['count_total'] += $count;
            $rows[$key]['amount_total'] += $amount;
            $totals['counts'][$day] += $count;
            $totals['amounts'][$day] += $amount;
            $totals['count_total'] += $count;
            $totals['amount_total'] += $amount;
        }
        return [
            'dates' => $dates, 'timezone' => 'Asia/Shanghai', 'queried_at' => $queriedAt->format('Y-m-d H:i:s'),
            'filters' => ['user_id' => (int)$userId, 'currency' => $currency, 'type' => $type],
            'rows' => array_values($rows), 'totals' => $totals,
        ];
    }
}
