<?php
namespace addons\noisychicks\controller;

use app\common\controller\Api as BaseApi;
use app\common\library\Auth;
use app\common\model\User;
use fast\Random;
use think\Cache;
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
            } elseif (!$auth->register($name, Random::alnum(32), '', '', [
                'nickname' => '小鸡' . strtoupper(substr(hash('sha256', $openid), 0, 10)),
                'avatar' => '/assets/img/noisychicks-avatar.svg',
            ])) $this->error('创建账号失败');
            Db::name('noisy_player')->insert(['user_id'=>$auth->id,'openid'=>$openid,'createtime'=>time()]);
        } else {
            $user = User::get($player['user_id']);
            if (!$user || $user->status !== 'normal' || !$auth->direct($user->id)) $this->error('账号无法登录');
        }
        // Keep the WeChat session key server-side for a short time to verify profile signatures.
        if (!empty($result['session_key'])) {
            Cache::set('noisychicks_sk_' . hash('sha256', $auth->getToken()), $result['session_key'], 600);
        }
        $this->success('登录成功', ['token'=>$auth->getToken(),'userinfo'=>$auth->getUserinfo()]);
    }

    public function updateProfile()
    {
        if (!$this->request->isPost()) $this->error('请使用 POST');
        $uid = $this->playerId();
        $raw = $this->request->post('rawData', '', null);
        $signature = $this->request->post('signature', '', null);
        if (!is_string($raw) || strlen($raw) > 4096 || !is_string($signature) ||
            !preg_match('/^[a-f0-9]{40}$/i', $signature)) $this->error('微信资料参数无效');
        $key = Cache::get('noisychicks_sk_' . hash('sha256', $this->auth->getToken()));
        if (!$key || !hash_equals(sha1($raw . $key), strtolower($signature))) {
            $this->error('微信资料验证已过期，请重新授权');
        }
        $profile = json_decode($raw, true);
        $nickname = $profile['nickName'] ?? '';
        $avatar = $profile['avatarUrl'] ?? '';
        if (!is_string($nickname) || trim($nickname) === '' || !mb_check_encoding($nickname, 'UTF-8') ||
            mb_strlen($nickname, 'UTF-8') > 50 || preg_match('/[\x00-\x1F\x7F<>]/u', $nickname) ||
            !is_string($avatar) || strlen($avatar) > 255 ||
            !filter_var($avatar, FILTER_VALIDATE_URL) ||
            !preg_match('~^https?://(?:[a-z0-9-]+\.)*qlogo\.cn/[^\s]*$~i', $avatar)) {
            $this->error('微信昵称或头像格式无效');
        }
        $avatar = preg_replace('~^http://~i', 'https://', $avatar);
        Db::name('user')->where('id', $uid)->update([
            'nickname'=>$nickname, 'avatar'=>$avatar, 'updatetime'=>time()
        ]);
        $this->success('微信资料已保存', ['nickname'=>$nickname, 'avatar'=>$avatar]);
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
        $now = time();
        $rankReady = $this->rankTableReady();
        $table = Db::name('noisy_rank')->getTable();
        Db::startTrans();
        try {
            Db::name('noisy_score')->insert(['user_id'=>$uid,'score'=>$score,'duration'=>$duration,'createtime'=>$now]);
            if ($rankReady) {
                Db::execute("INSERT INTO `{$table}` (user_id,best_score,is_public,updatetime) VALUES (?,?,1,?)
                    ON DUPLICATE KEY UPDATE best_score=GREATEST(best_score,VALUES(best_score)),is_public=1,updatetime=VALUES(updatetime)",
                    [$uid, $score, $now]);
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
        $this->success($rankReady ? '成绩已保存' : '成绩已保存，排行榜数据表待升级', ['rankPending'=>!$rankReady]);
    }

    private function rankTableReady()
    {
        $table = Db::name('noisy_rank')->getTable();
        try {
            Db::query("SELECT 1 FROM `{$table}` LIMIT 1");
            return true;
        } catch (\Throwable $e) {
            if (preg_match('/42S02|1146|doesn.t exist|does not exist/i', $e->getMessage())) return false;
            throw $e;
        }
    }

    private function requireRankTable()
    {
        if (!$this->rankTableReady()) $this->error('排行榜数据表未升级，请联系管理员');
    }

    private function playerId()
    {
        $uid = (int)$this->auth->id;
        if (!Db::name('noisy_player')->where('user_id', $uid)->find()) $this->error('玩家不存在');
        return $uid;
    }

    private function displayName($user)
    {
        $nickname = (string)($user['nickname'] ?? '');
        return !$nickname || preg_match('/^wx_[a-f0-9]+$/i', $nickname) ? '小鸡' . $user['id'] : $nickname;
    }

    public function ranking()
    {
        $this->playerId();
        $this->requireRankTable();
        $page = max(1, min(20, $this->request->get('page/d', 1)));
        // Rank only the per-player best-score table. Legacy public flags may be 0.
        $rows = Db::name('noisy_rank')->where(function ($query) {
            $query->where('best_score', '>', 0)->whereOr('is_public', 1);
        })
            ->order('best_score desc,user_id asc')->limit(100)->select();
        $pages = max(1, (int)ceil(count($rows) / 5));
        $page = min($page, $pages);
        $rank = 0; $previous = null;
        foreach ($rows as $i => &$row) {
            if ($previous !== $row['best_score']) $rank = $i + 1;
            $previous = $row['best_score'];
            $row['rank'] = $rank;
        }
        unset($row);
        $rows = array_slice($rows, ($page - 1) * 5, 5);
        $ids = array_column($rows, 'user_id');
        $users = $ids ? Db::name('user')->where('id', 'in', $ids)->field('id,nickname,avatar')->select() : [];
        $byId = [];
        foreach ($users as $user) $byId[$user['id']] = $user;
        $result = [];
        foreach ($rows as $row) {
            $user = $byId[$row['user_id']] ?? ['id'=>$row['user_id']];
            $result[] = ['id'=>(int)$row['user_id'], 'nickname'=>$this->displayName($user),
                'avatar'=>($user['avatar'] ?? '') ?: '/assets/img/noisychicks-avatar.svg',
                'score'=>(int)$row['best_score'], 'rank'=>(int)$row['rank']];
        }
        $this->success('查询成功', ['rows'=>$result, 'page'=>$page, 'pages'=>$pages]);
    }

    public function myRank()
    {
        $uid = $this->playerId();
        $this->requireRankTable();
        $row = Db::name('noisy_rank')->where('user_id', $uid)->find();
        $score = (int)($row['best_score'] ?? 0);
        $public = $row && ($score > 0 || !empty($row['is_public']));
        $rank = $public
            ? 1 + Db::name('noisy_rank')->where('best_score', '>', $score)->count() : null;
        $this->success('查询成功', ['id'=>$uid, 'score'=>$score, 'public'=>$public, 'rank'=>$rank]);
    }

    public function setPublic()
    {
        if (!$this->request->isPost()) $this->error('请使用 POST');
        $uid = $this->playerId();
        $this->requireRankTable();
        $enabled = $this->request->post('enabled/d', -1);
        if (!in_array($enabled, [0, 1], true)) $this->error('参数无效');
        $table = Db::name('noisy_rank')->getTable();
        Db::execute("INSERT INTO `{$table}` (user_id,best_score,is_public,updatetime) VALUES (?,0,?,?)
            ON DUPLICATE KEY UPDATE is_public=VALUES(is_public),updatetime=VALUES(updatetime)", [$uid, $enabled, time()]);
        $this->success('设置已保存');
    }

    public function deleteRank()
    {
        if (!$this->request->isPost()) $this->error('请使用 POST');
        $uid = $this->playerId();
        $this->requireRankTable();
        $table = Db::name('noisy_rank')->getTable();
        Db::execute("INSERT INTO `{$table}` (user_id,best_score,is_public,updatetime) VALUES (?,0,0,?)
            ON DUPLICATE KEY UPDATE best_score=0,is_public=0,updatetime=VALUES(updatetime)", [$uid, time()]);
        $this->success('个人排行记录已删除');
    }
}
