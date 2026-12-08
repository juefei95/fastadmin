<?php
namespace addons\checkin\library;

class RewardConfig
{
    // Only expose reward amounts; plugin credentials must never enter public responses.
    public static function get($legacy = false)
    {
        $config = get_addon_config($legacy ? 'checkinlegacy' : 'checkin') ?: [];
        $defaults = ['weekday_reward' => $legacy ? 1 : 3, 'weekend_reward' => $legacy ? 2 : 5,
            'holiday_reward' => $legacy ? 3 : 7, 'initial_coin' => 5, 'ad_reward' => 1, 'invite_reward' => 1];
        foreach ($defaults as $key => $default) {
            $value = isset($config[$key]) ? (string)$config[$key] : '';
            $min = $key === 'initial_coin' ? 0 : 1;
            $defaults[$key] = ctype_digit($value) && (int)$value >= $min && (float)$value <= 1000000 ? (int)$value : $default;
        }
        return $defaults;
    }

    public static function dailyReward($legacy = false, $date = null)
    {
        $today = new \DateTimeImmutable($date ?: 'now', new \DateTimeZone('Asia/Shanghai'));
        $dateKey = $today->format('Y-m-d');
        $monthDay = $today->format('m-d');
        $holiday = $monthDay === '01-01' || $monthDay === '05-01'
            || ($monthDay >= '10-01' && $monthDay <= '10-07') || SpringFestival::contains($dateKey);
        $rewards = self::get($legacy);
        return $rewards[$holiday ? 'holiday_reward' : ((int)$today->format('N') >= 6 ? 'weekend_reward' : 'weekday_reward')];
    }
}
