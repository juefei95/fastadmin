<?php
namespace addons\meowgame\controller;
use app\common\controller\Api as BaseApi;
use fast\Random;
use think\Db;

class Api extends BaseApi
{
    protected $noNeedLogin = ['login', 'ranking'];
    protected $noNeedRight = ['*'];
    public function progress()
    {
        if (!$this->request->isPost()) $this->error('请使用 POST 请求');
        $levels = json_decode($this->request->post('levels', ''), true);
        if (!is_array($levels) || count($levels) > 20) $this->error('通关数据无效');
        $ids = [];
        foreach ($levels as $level) {
            if (!is_int($level) || $level < 1 || $level > 20) $this->error('关卡编号无效');
            $ids[$level] = $level;
        }
        $uid = (int)$this->auth->id;
        if (!Db::name('meow_player')->where('user_id', $uid)->find()) $this->error('玩家不存在');
        $table = Db::name('meow_progress')->getTable();
        foreach ($ids as $id) Db::execute('INSERT IGNORE INTO `' . $table . '` (user_id,level_id,createtime) VALUES (?,?,?)', [$uid, $id, time()]);
        $saved = Db::name('meow_progress')->where('user_id', $uid)->order('level_id', 'asc')->column('level_id');
        $this->success('同步成功', ['levels' => array_map('intval', $saved)]);
    }
    public function ranking()
    {
        $rows = Db::name('meow_progress')->alias('p')
            ->join('__USER__ u', 'u.id=p.user_id')
            ->join('__MEOW_PLAYER__ player', 'player.user_id=p.user_id')
            ->where('u.status', 'normal')->field('u.id,u.nickname,u.username,u.avatar,COUNT(*) AS completed')
            ->group('u.id,u.nickname,u.username,u.avatar')->order('completed desc,u.id asc')->limit(50)->select();
        $result = [];
        $previous = null;
        $rank = 0;
        foreach ($rows as $index => $row) {
            $name = trim($row['nickname']);
            if (!$name || $name === $row['username']) $name = '玩家' . $row['id'];
            $count = (int)$row['completed'];
            if ($previous !== $count) $rank = $index + 1;
            $previous = $count;
            $result[] = ['name'=>$name, 'completed'=>$count, 'rank'=>$rank, 'avatar'=>$row['avatar'] ? cdnurl($row['avatar'], true) : ''];
        }
        $me = null;
        if ($this->auth->isLogin() && Db::name('meow_player')->where('user_id', $this->auth->id)->find()) {
            $count = (int)Db::name('meow_progress')->where('user_id', $this->auth->id)->count();
            $rank = null;
            if ($count) {
                $table = Db::name('meow_progress')->getTable();
                $users = Db::name('user')->getTable();
                $players = Db::name('meow_player')->getTable();
                $sql = 'SELECT COUNT(*) AS total FROM (SELECT p.user_id FROM `' . $table . '` p INNER JOIN `' . $users . '` u ON u.id=p.user_id INNER JOIN `' . $players . '` player ON player.user_id=p.user_id WHERE u.status = ? GROUP BY p.user_id HAVING COUNT(*) > ?) ranked';
                $higher = Db::query($sql, ['normal', $count]);
                $rank = (int)$higher[0]['total'] + 1;
            }
            $me = ['rank'=>$rank, 'completed'=>$count];
        }
        $this->success('', ['players'=>$result, 'me'=>$me]);
    }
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
        $curlError = curl_errno($curl);
        $httpStatus = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        $data = json_decode($response ?: '', true);
        if (empty($data['openid']) || !empty($data['errcode'])) {
            \think\Log::record('小游戏登录微信验证失败: curl=' . (int)$curlError . ', HTTP=' . (int)$httpStatus . ', 微信错误码=' . (int)($data['errcode'] ?? 0), 'error');
            $this->error('微信登录失败，请重试');
        }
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
                \think\Log::record('小游戏玩家创建失败: ' . get_class($e), 'error');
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
