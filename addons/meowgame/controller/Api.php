<?php
namespace addons\meowgame\controller;
use app\common\controller\Api as BaseApi;
use fast\Random;
use think\Db;

class Api extends BaseApi
{
    protected $noNeedLogin = ['login'];
    protected $noNeedRight = ['*'];
    public function login()
    {
        if (!$this->request->isPost()) $this->error('请使用 POST 请求');
        $code = $this->request->post('code', '', 'trim');
        $config = get_addon_config('meowgame');
        if (!$code || empty($config['appid']) || empty($config['secret'])) $this->error('登录凭证或服务器配置缺失');
        if (!function_exists('curl_init')) $this->error('服务器缺少 cURL 扩展');
        $url = 'https://api.weixin.qq.com/sns/jscode2session?' . http_build_query(['appid'=>$config['appid'], 'secret'=>$config['secret'], 'js_code'=>$code, 'grant_type'=>'authorization_code']);
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>10, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2]);
        $response = curl_exec($curl);
        curl_close($curl);
        $data = json_decode($response ?: '', true);
        if (empty($data['openid']) || !empty($data['errcode'])) $this->error('微信登录失败，请重试');
        $openid = $data['openid'];
        $player = Db::name('meow_player')->where('openid', $openid)->find();
        if (!$player) {
            Db::startTrans();
            try {
                if (!$this->auth->register('wx_' . bin2hex(random_bytes(12)), Random::alnum(32))) throw new \Exception('创建用户失败');
                Db::name('meow_player')->insert(['user_id'=>$this->auth->id, 'openid'=>$openid, 'createtime'=>time()]);
                Db::commit();
            } catch (\Exception $e) {
                Db::rollback();
                $this->auth->logout();
                $player = Db::name('meow_player')->where('openid', $openid)->find();
                if (!$player) $this->error('创建用户失败，请重试');
            }
        }
        if ($player) {
            $user = \app\common\model\User::get($player['user_id']);
            if (!$user || $user->status !== 'normal' || !$this->auth->direct($player['user_id'])) $this->error('用户不可登录');
        }
        $this->success('登录成功', ['user'=>$this->auth->getUserinfo()]);
    }
}
