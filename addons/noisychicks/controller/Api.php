<?php
namespace addons\noisychicks\controller;

use app\common\controller\Api as BaseApi;
use app\common\library\Auth;
use app\common\model\User;
use fast\Random;
use think\Db;

class Api extends BaseApi
{
    protected $noNeedLogin = ['login'];
    protected $noNeedRight = '*';

    public function login()
    {
        if (!$this->request->isPost()) $this->error('请使用 POST');
        $code = $this->request->post('code', '', 'trim');
        $config = get_addon_config('noisychicks');
        $appid = ($config['appid'] ?? '') ?: getenv('WECHAT_MINIGAME_APPID');
        $secret = ($config['appsecret'] ?? '') ?: getenv('WECHAT_MINIGAME_SECRET');
        if (!$code || strlen($code) > 256 || !$appid || !$secret || !function_exists('curl_init')) $this->error('微信登录参数或服务配置无效');
        $url = 'https://api.weixin.qq.com/sns/jscode2session?' . http_build_query(['appid'=>$appid,'secret'=>$secret,'js_code'=>$code,'grant_type'=>'authorization_code']);
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_CONNECTTIMEOUT=>5]);
        $body = curl_exec($curl);
        curl_close($curl);
        $result = json_decode((string)$body, true);
        if (empty($result['openid'])) $this->error('微信登录验证失败');
        $openid = (string)$result['openid'];
        $player = Db::name('noisy_player')->where('openid', $openid)->find();
        $auth = Auth::instance();
        if (!$player) {
            $name = 'wx_' . substr(hash('sha256', $appid . ':' . $openid), 0, 29);
            $user = User::getByUsername($name);
            if ($user) {
                if ($user->status !== 'normal' || !$auth->direct($user->id)) $this->error('账号无法登录');
            } elseif (!$auth->register($name, Random::alnum(32))) $this->error('创建账号失败');
            Db::name('noisy_player')->insert(['user_id'=>$auth->id,'openid'=>$openid,'createtime'=>time()]);
        } else {
            $user = User::get($player['user_id']);
            if (!$user || $user->status !== 'normal' || !$auth->direct($user->id)) $this->error('账号无法登录');
        }
        $this->success('登录成功', ['token'=>$auth->getToken(),'userinfo'=>$auth->getUserinfo()]);
    }

    public function submitScore()
    {
        if (!$this->request->isPost()) $this->error('请使用 POST');
        $config = get_addon_config('noisychicks');
        if (isset($config['score_record_enabled']) && !$config['score_record_enabled']) $this->error('成绩记录已关闭');
        $score = $this->request->post('score/d', -1);
        $duration = $this->request->post('duration/d', -1);
        if ($score < 0 || $score > 1000000 || $duration < 0 || $duration > 86400) $this->error('成绩数据无效');
        $uid = (int)$this->auth->id;
        if (!Db::name('noisy_player')->where('user_id', $uid)->find()) $this->error('玩家不存在');
        Db::name('noisy_score')->insert(['user_id'=>$uid,'score'=>$score,'duration'=>$duration,'createtime'=>time()]);
        $this->success('成绩已保存');
    }
}
