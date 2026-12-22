<?php
namespace addons\feathercottage\library;

use fast\Http;
use think\Cache;
use think\Db;
use think\Env;

class Moderation
{
    public static function check($uid, $nickname, $content, $scene)
    {
        $openid = Db::name('third')->where(['user_id'=>$uid,'platform'=>'wechat','apptype'=>'miniapp'])
            ->order('logintime desc')->value('openid');
        $appid = Env::get('third.miniapp_id', 'wx3898ea80da8e932a');
        $secret = Env::get('third.miniapp_secret');
        $error = '微信内容检测暂不可用，请稍后再试。';
        if (!$openid || !$secret) {
            throw new \DomainException($error);
        }
        $options = [CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_FOLLOWLOCATION=>false, CURLOPT_TIMEOUT=>5, CURLOPT_HTTPHEADER=>['Content-Type: application/json']];
        $key = 'feather_token_'.$appid;
        $token = Cache::get($key);
        if (!$token) {
            $result = json_decode(Http::post('https://api.weixin.qq.com/cgi-bin/stable_token', json_encode([
                'grant_type'=>'client_credential','appid'=>$appid,'secret'=>$secret
            ]), $options), true);
            if (empty($result['access_token'])) {
                throw new \DomainException($error);
            }
            $token = $result['access_token'];
            Cache::set($key, $token, max(1, ($result['expires_in'] ?? 7200)-300));
        }
        foreach (($content===null ? [[1,$nickname]] : [[1,$nickname],[$scene,$content]]) as [$type,$text]) {
            $result = json_decode(Http::post('https://api.weixin.qq.com/wxa/msg_sec_check?access_token='.rawurlencode($token),
                json_encode(['openid'=>$openid,'scene'=>$type,'version'=>2,'content'=>$text], JSON_UNESCAPED_UNICODE), $options), true);
            if (in_array($result['errcode'] ?? null, [40001,40014,42001], true)) {
                Cache::rm($key);
            }
            if (($result['errcode'] ?? -1) !== 0 || empty($result['result']['suggest'])) {
                throw new \DomainException($error);
            }
            if ($result['result']['suggest'] !== 'pass') {
                throw new \DomainException('文字未通过内容检查，请修改后重试。');
            }
        }
    }
}
