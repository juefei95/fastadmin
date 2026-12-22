<?php
namespace addons\feathercottage\library;

use think\Db;
use think\Cache;

class Profile
{
    public static function current($uid)
    {
        $row = Db::name('third')->alias('t')->join('__USER__ u','u.id=t.user_id')
            ->where(['t.user_id'=>$uid,'t.platform'=>'wechat','t.apptype'=>'miniapp'])
            ->field('t.openname,u.nickname,u.avatar')->order('t.logintime desc')->find();
        if ($row && $row['openname'] !== '' && $row['openname'] === $row['nickname'] && self::avatar($row['avatar'])) {
            return ['nickname'=>$row['nickname'],'avatar'=>$row['avatar']];
        }
        return self::fallback($uid);
    }

    public static function fallback($uid)
    {
        return ['nickname'=>Settings::read()['prefix'].$uid,'avatar'=>''];
    }

    private static function avatar($url)
    {
        return is_string($url) && strlen($url)<=255 &&
            preg_match('~^https://(?:[a-z0-9-]+\.)*qlogo\.cn/[a-zA-Z0-9_./?=&%+-]+$~D',$url);
    }

    public static function verify($data,$key)
    {
        $raw = $data['rawData'] ?? '';
        $signature = $data['signature'] ?? '';
        if (!$key || !is_string($raw) || !$raw || strlen($raw)>8192 || !is_string($signature)
            || !hash_equals(sha1($raw.$key),$signature)) {
            throw new \DomainException('微信资料验证失败，请重新授权。');
        }
        $profile = json_decode($raw,true);
        $name = $profile['nickName'] ?? '';
        $avatar = $profile['avatarUrl'] ?? '';
        if (!is_string($name) || trim($name)==='' || $name==='微信用户' || mb_strlen($name,'UTF-8')>32 ||
            preg_match('/[\x00-\x1F<>]/u',$name) || !self::avatar($avatar)) {
            throw new \DomainException('未取得可用的微信头像和昵称，可使用小鸟头像。');
        }
        return ['nickname'=>trim($name),'avatar'=>$avatar];
    }

    public static function sync($uid,$token,$input)
    {
        $cacheKey = 'miniapp_profile_'.hash('sha256',$token);
        $session = Cache::get($cacheKey);
        if (!$session || $session['uid']!=$uid) {
            throw new \DomainException('授权已过期，请重新获取微信资料。');
        }
        $profile = self::verify($input,$session['key']);
        Moderation::check($uid,$profile['nickname'],null,1);
        Db::transaction(function () use ($uid,$session,$profile) {
            $binding = Db::name('third')->where(['platform'=>'wechat','apptype'=>'miniapp',
                'user_id'=>$uid,'openid'=>$session['openid']])->lock(true)->find();
            if (!$binding) {
                throw new \DomainException('微信账号绑定已变更，请重新登录。');
            }
            Db::name('user')->where('id',$uid)->update($profile);
            Db::name('third')->where('id',$binding['id'])->update(['openname'=>$profile['nickname']]);
        });
        Cache::rm($cacheKey);
        return $profile;
    }
}
