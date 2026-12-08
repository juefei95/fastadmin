<?php
namespace addons\checkin\library;

use addons\third\model\Third;
use addons\wallet\library\Wallet;
use app\common\model\User;
use think\Db;

class RewardService
{
    private static function types($legacy)
    {
        return $legacy
            ? ['daily' => 'legacy_checkin_daily', 'checkin' => 'legacy_checkin', 'ad' => 'legacy_ad', 'invite' => 'legacy_invite', 'platform' => 'wechat_legacy']
            : ['daily' => 'checkin_daily', 'checkin' => 'checkin', 'ad' => 'checkin_ad', 'invite' => 'checkin_invite', 'platform' => 'wechat'];
    }

    public static function registerMiniapp($openid, $legacy = false)
    {
        return Db::transaction(function () use ($openid, $legacy) {
            $platform = self::types($legacy)['platform'];
            if (!\addons\third\library\Service::connect($platform, ['openid' => $openid, 'apptype' => 'miniapp'])) {
                throw new \RuntimeException('微信注册失败');
            }
            $userId = (int)\app\common\library\Auth::instance()->id;
            $amount = RewardConfig::get($legacy)['initial_coin'];
            $type = $legacy ? 'legacy_register' : 'checkin_register';
            Db::name('user')->where('id', $userId)->lock(true)->find();
            if ($amount > 0 && !Db::name('wallet_ledger')->where('source_type', $type)->where('source_id', $userId)->find()) {
                Wallet::change($userId, $amount, $type, '新会员初始金币', 'coin', $type, $userId);
            }
            return true;
        });
    }

    public static function checkin($userId, $reward, $legacy = false)
    {
        if ($reward < 1) throw new \InvalidArgumentException('签到奖励无效');
        $types = self::types($legacy);
        $date = date('Y-m-d');
        return Db::transaction(function () use ($userId, $reward, $types, $date) {
            Db::name($types['daily'])->insert(['user_id' => $userId, 'check_date' => $date, 'reward' => $reward, 'createtime' => time()]);
            return Wallet::change($userId, $reward, $types['checkin'], '每日签到');
        });
    }

    public static function checkedToday($userId, $legacy = false)
    {
        $types = self::types($legacy);
        return (bool)Db::name($types['daily'])->where('user_id', $userId)->where('check_date', date('Y-m-d'))->find();
    }

    public static function todayRewards($userId, $legacy = false)
    {
        $types = self::types($legacy);
        $start = strtotime('today');
        $checkin = (int)Db::name($types['daily'])->where('user_id', $userId)->where('check_date', date('Y-m-d'))->sum('reward');
        $ad = (int)Db::name('wallet_ledger')->where('user_id', $userId)->where('type', $types['ad'])->where('createtime', '>=', $start)->sum('amount');
        $share = (int)Db::name('wallet_ledger')->where('user_id', $userId)->where('type', $types['invite'])->where('createtime', '>=', $start)->sum('amount');
        return ['checkin' => $checkin, 'ad' => $ad, 'share' => $share, 'total' => $checkin + $ad + $share, 'score' => Wallet::balance($userId)];
    }

    public static function adReward($userId, $amount, $legacy = false)
    {
        $amount = RewardConfig::get($legacy)['ad_reward'];
        $type = self::types($legacy)['ad'];
        return Db::transaction(function () use ($userId, $amount, $type) {
            return Wallet::change($userId, $amount, $type, '观看视频广告');
        });
    }

    public static function claimInvitation($visitorId, $inviterId, $legacy = false)
    {
        if ($inviterId <= 0 || $inviterId === $visitorId) throw new \InvalidArgumentException('无效的邀请');
        $types = self::types($legacy);
        $amount = RewardConfig::get($legacy)['invite_reward'];
        return Db::transaction(function () use ($visitorId, $inviterId, $types, $amount) {
            if (!User::get($inviterId) || !Third::where('user_id', $inviterId)->where('platform', $types['platform'])->where('apptype', 'miniapp')->find()) return false;
            Db::name('user')->where('id', $visitorId)->lock(true)->find();
            if (Db::name('wallet_ledger')->where('source_type', $types['invite'])->where('source_id', $visitorId)->find()) return false;
            Wallet::change($inviterId, $amount, $types['invite'], '邀请好友:' . $visitorId, 'coin', $types['invite'], $visitorId);
            return true;
        });
    }

    public static function virtualLocation($userId, $legacy = false, $appVersion = null)
    {
        $type = $legacy ? 'legacy_virtual' : 'virtual_location';
        return Db::transaction(function () use ($userId, $type, $appVersion) {
            Db::name('wallet_account')->where('user_id', $userId)->where('currency', 'coin')->lock(true)->find();
            $recent = Db::name('wallet_ledger')->where('user_id', $userId)->where('currency', 'coin')
                ->where('type', $type)->where('createtime', '>=', time() - 10800)->find();
            if ($recent) return ['score' => Wallet::balance($userId), 'deducted' => 0];
            return ['score' => Wallet::change($userId, -2, $type, '虚拟定位', 'coin', null, null, $appVersion), 'deducted' => 2];
        });
    }
}
