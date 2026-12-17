<?php
namespace addons\noisychicks\library;

use addons\third\library\Service;
use app\common\library\Auth;
use think\Db;

class GameLogin
{
    public static function requireThird()
    {
        $info = get_addon_info('third');
        if (empty($info['state']) || !is_callable([Service::class, 'connect'])) {
            throw new \DomainException('请先安装并启用第三方登录插件 third');
        }
    }

    /** Only pass identity values returned by WeChat's code2Session endpoint. */
    public static function connect($openid, $unionid)
    {
        $auth = Auth::instance();
        if ($auth->isLogin()) {
            throw new \DomainException('请重新发起微信登录');
        }
        $identity = ['openid' => $openid, 'unionid' => $unionid, 'apptype' => 'miniapp'];
        $defaults = [
            'nickname' => '小鸡' . strtoupper(bin2hex(random_bytes(4))),
            'avatar' => '/assets/img/noisychicks-avatar.svg',
        ];
        if (!Service::connect('wechat', $identity, $defaults, 30 * 86400)) {
            throw new \DomainException('第三方会员登录失败，请重试');
        }
        if ($auth->getUser()->status !== 'normal') {
            $auth->logout();
            throw new \DomainException('账号无法登录');
        }
        $table = Db::name('noisy_game_user')->getTable();
        Db::execute("INSERT INTO `{$table}` (user_id, createtime) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)", [$auth->id, time()]);
    }
}
