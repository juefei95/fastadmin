<?php

namespace addons\feathercottage\controller;

use addons\third\library\Service;
use addons\third\model\Third;
use app\common\controller\Api;
use fast\Http;
use addons\feathercottage\library\WechatCredentials;

class Miniapp extends Api
{
    protected $noNeedLogin = ['login'];

    protected $noNeedRight = ['*'];

    public function login()
    {
        try {
            \addons\feathercottage\library\Settings::guard('profile');
        } catch (\DomainException $e) {
            $this->error($e->getMessage());
        }
        $code = $this->request->post('code/s', '');
        if (!$this->request->isPost() || !$code || strlen($code) > 256 || $this->auth->isLogin()) {
            $this->error('请使用新的微信登录凭证');
        }
        if (!class_exists(Service::class) || !class_exists(Third::class)) {
            $this->error('后台尚未安装第三方登录插件');
        }
        $credentials = WechatCredentials::read();
        $secret = $credentials['secret'];
        if (!$secret) {
            $this->error('后台尚未配置微信小游戏密钥');
        }
        $session = json_decode(Http::get('https://api.weixin.qq.com/sns/jscode2session', [
            'appid' => $credentials['appid'],
            'secret' => $secret,
            'js_code' => $code,
            'grant_type' => 'authorization_code',
        ], [
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 6,
        ]), true);
        if (empty($session['openid']) || !empty($session['errcode'])) {
            $this->error('微信登录失败，请重新进入小游戏');
        }
        $this->connect($session['openid'], $session['unionid'] ?? '', $session['session_key'] ?? '');
    }

    protected function connect($openid, $unionid, $sessionKey = '')
    {
        $key = ['platform' => 'wechat', 'openid' => $openid];
        $binding = Third::get($key, 'user');
        $account = $binding;
        if (!$account && $unionid) {
            $account = Third::get(['platform' => 'wechat', 'unionid' => $unionid], 'user');
        }
        if ($account && $account->user && $account->user->status !== 'normal') {
            $this->error('会员已停用');
        }

        $params = $key + ['apptype' => 'miniapp', 'unionid' => $unionid];
        if (!Service::connect('wechat', $params, [], 2592000)) {
            $this->error('第三方登录失败');
        }
        // Service 按 UnionID 复用其他端的会员时，不会自动添加本端绑定。
        $record = Third::get($key);
        if (!$record) {
            Third::create($params + ['user_id' => $this->auth->id, 'logintime' => time()]);
        } else {
            $record->save(['apptype' => 'miniapp', 'logintime' => time(),
                'unionid' => $unionid ?: $record->unionid]);
        }
        // 仅在服务端短期保留微信验签所需的会话信息，绑定本次会员登录。
        if ($sessionKey) {
            \think\Cache::set('miniapp_profile_'.hash('sha256',$this->auth->getToken()), [
                'uid'=>$this->auth->id,'openid'=>$openid,'key'=>$sessionKey
            ],1800);
        }
        $this->success('登录成功', ['id' => $this->auth->id, 'token' => $this->auth->getToken()]);
    }
}
