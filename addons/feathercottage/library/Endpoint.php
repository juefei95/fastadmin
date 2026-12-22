<?php
namespace addons\feathercottage\library;

use app\common\controller\Api;
use think\Db;

abstract class Endpoint extends Api
{
    protected $noNeedLogin = ['*'];
    protected $noNeedRight = ['*'];
    protected $uid;
    protected $input;

    protected function run($handler, $private = true, $operation = 'gallery')
    {
        if (!$this->request->isPost()) {
            $this->error('请使用 POST 请求');
        }
        $raw = $this->request->getInput();
        $this->input = strlen($raw)<=100000 ? json_decode($raw,true,16) : null;
        if (!is_array($this->input)) {
            $this->error('请求数据无效');
        }
        $this->uid = $this->auth->isLogin() ? (int)$this->auth->id : 0;
        if ($private || ($this->input['tab'] ?? '')==='mine') {
            if (!$this->uid || !Db::name('third')->where(['user_id'=>$this->uid,'platform'=>'wechat','apptype'=>'miniapp'])->count()) {
                $this->error('请重新进入小游戏完成微信登录。',null,401);
            }
        }
        try {
            Settings::guard($operation);
            $result = $handler($this->input);
        } catch (\DomainException $e) {
            $this->error($e->getMessage());
        }
        $this->success('', $result ?? []);
    }

    protected function number($field)
    {
        $value = $this->input[$field] ?? 0;
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw new \DomainException('无效编号');
        }
        return max(0,(int)$value);
    }

    protected function text($key, $max)
    {
        $value = $this->input[$key] ?? null;
        $value = is_string($value) ? trim(preg_replace('/[\s\x00-\x1f\x7f]+/u',' ',$value)) : '';
        if ($value==='' || mb_strlen($value,'UTF-8')>$max) {
            throw new \DomainException('请检查文字长度。');
        }
        return $value;
    }

    protected function author()
    {
        if (($this->input['useWechat'] ?? false)!==true) {
            return Profile::fallback($this->uid);
        }
        $profile = Profile::current($this->uid);
        if (!$profile['avatar']) {
            throw new \DomainException('微信资料已变更，请重新授权。');
        }
        return $profile;
    }

    protected function checkText($nickname,$content,$scene)
    {
        if (Settings::read()['moderation']) {
            Moderation::check($this->uid,$nickname,$content,$scene);
        }
    }
}
