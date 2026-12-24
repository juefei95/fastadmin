<?php
namespace app\api\controller;
use app\common\controller\Api;
use fast\Http;
use think\Db;
use think\Env;

class Snackwars extends Api
{
    protected $noNeedLogin = ['*'];
    protected $noNeedRight = ['*'];

    public function login()
    {
        $code = $this->request->post('code/s', '');
        $config = function_exists('get_addon_config') ? (get_addon_config('snackwars') ?: []) : [];
        if (empty($config['snackwars_appid']) && empty($config['snackwars_secret']) && function_exists('get_addon_config')) $config = get_addon_config('third') ?: [];
        $configuredId = trim((string)($config['snackwars_appid'] ?? ''));
        $configuredSecret = trim((string)($config['snackwars_secret'] ?? ''));
        // A partially configured pair must never be mixed with another source.
        if ($configuredId !== '' || $configuredSecret !== '') {
            $appid = $configuredId;
            $secret = $configuredSecret;
        } else {
            $appid = Env::get('snackwars.appid', '');
            $secret = Env::get('snackwars.secret', '');
        }
        if (!$this->request->isPost() || !$code || strlen($code) > 256 || !$appid || !$secret) $this->error('登录配置或凭证无效');
        $response = Http::get('https://api.weixin.qq.com/sns/jscode2session', [
            'appid'=>$appid, 'secret'=>$secret, 'js_code'=>$code, 'grant_type'=>'authorization_code'
        ], [CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_TIMEOUT=>8]);
        $wechat = json_decode($response, true);
        if (!is_array($wechat) || empty($wechat['openid']) || !empty($wechat['errcode']) || strlen($wechat['openid']) > 128) $this->error('微信登录失败');
        $openid = $wechat['openid'];
        $token = bin2hex(random_bytes(32));
        $digest = hash('sha256', $token);
        $name = Db::name('snackwars_save')->getTable();
        Db::execute("INSERT INTO `{$name}` (openid,session_hash,progress,version,last_operation,session_expires) VALUES (?,?,'',0,'',?) ON DUPLICATE KEY UPDATE session_hash=VALUES(session_hash), session_expires=VALUES(session_expires)", [$openid, $digest, time()+2592000]);
        $row = Db::name('snackwars_save')->where('openid', $openid)->find();
        if (!$row || !hash_equals($row['session_hash'], $digest)) $this->error('账号已在其他设备登录', null, 409);
        $this->success('登录成功', $this->snapshot($row) + ['token'=>$token]);
    }

    private function authenticated()
    {
        $token = $this->request->header('x-snack-token', '');
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) $this->error('登录已失效', null, 401);
        $row = Db::name('snackwars_save')->where('session_hash', hash('sha256', $token))->find();
        if (!$row || (int)$row['session_expires'] < time()) $this->error('账号已在其他设备登录或登录已过期', null, 401);
        return $row;
    }

    private function snapshot($row)
    {
        $progress = $row['progress'] === '' ? null : json_decode($row['progress'], true);
        if ($row['progress'] !== '' && !$this->validProgress($progress)) $this->error('云存档损坏，请联系管理员');
        return ['player'=>(string)$row['id'], 'progress'=>$progress, 'version'=>(int)$row['version'], 'lastOperation'=>$row['last_operation']];
    }

    public function state() { $this->success('读取成功', $this->snapshot($this->authenticated())); }

    public function profile()
    {
        if (!$this->request->isPost()) $this->error('请求无效');
        $row = $this->authenticated();
        $nickname = trim($this->request->post('nickname/s', '', null));
        $avatar = trim($this->request->post('avatar/s', '', null));
        if ($nickname === '' || mb_strlen($nickname, 'UTF-8') > 32 || preg_match('/[\x00-\x1f\x7f<>]/u', $nickname)) $this->error('昵称格式无效');
        $parts = parse_url($avatar);
        $host = strtolower($parts['host'] ?? '');
        if (($parts['scheme'] ?? '') !== 'https' || !preg_match('/(^|\.)qlogo\.cn$/', $host) || isset($parts['user']) || isset($parts['port']) || strlen($avatar) > 1024) $this->error('头像地址无效');
        $table = Db::name('snackwars_profile')->getTable();
        Db::execute("INSERT INTO `{$table}` (player_id,nickname,avatar) SELECT id,?,? FROM " . Db::name('snackwars_save')->getTable() . " WHERE id=? AND session_hash=? AND session_expires>=? ON DUPLICATE KEY UPDATE nickname=VALUES(nickname),avatar=VALUES(avatar)", [$nickname,$avatar,$row['id'],$row['session_hash'],time()]);
        $this->authenticated();
        $this->success('资料已保存');
    }

    public function save()
    {
        if (!$this->request->isPost()) $this->error('请求无效');
        $row = $this->authenticated();
        $version = $this->request->post('version/d', -1);
        $operation = $this->request->post('operation/s', '');
        $json = $this->request->post('progress/s', '', null);
        if (!preg_match('/^[a-zA-Z0-9_-]{16,100}$/', $operation) || strlen($json) > 16384 || !$this->validProgress(json_decode($json, true))) $this->error('存档格式无效');
        if ($row['last_operation'] === $operation) {
            if ((int)$row['version'] !== $version+1 || $row['progress'] !== $json) $this->error('存档操作冲突', null, 409);
            $this->success('已保存', ['version'=>(int)$row['version']]);
        }
        $updated = Db::name('snackwars_save')->where('id', $row['id'])->where('session_hash', $row['session_hash'])->where('version', $version)
            ->where('session_expires', '>=', time())->update(['progress'=>$json, 'version'=>$version+1, 'last_operation'=>$operation]);
        if (!$updated) $this->error('登录已失效或存档已更新', null, 409);
        $this->success('保存成功', ['version'=>$version+1]);
    }

    private function validProgress($p)
    {
        if (!is_array($p) || !isset($p['coins'], $p['lastLevel'], $p['muted'], $p['stars'], $p['cleared'], $p['owned'], $p['scene'], $p['deck'], $p['guideSeen'])) return false;
        if (!is_int($p['coins']) || $p['coins'] < 0 || $p['coins'] > 1000000000 || !is_int($p['lastLevel']) || $p['lastLevel'] < 0 || $p['lastLevel'] > 2 || !is_bool($p['muted'])) return false;
        if (!is_array($p['stars']) || count($p['stars']) !== 3 || !is_array($p['cleared']) || count($p['cleared']) !== 3) return false;
        foreach ($p['stars'] as $v) if (!is_int($v) || $v < 0 || $v > 3) return false;
        foreach ($p['cleared'] as $v) if (!is_bool($v)) return false;
        foreach (['owned'=>30,'deck'=>6,'guideSeen'=>20] as $key=>$limit) {
            if (!is_array($p[$key]) || count($p[$key]) > $limit) return false;
            foreach ($p[$key] as $v) if (!is_string($v) || strlen($v) > 64) return false;
        }
        return is_string($p['scene']) && strlen($p['scene']) <= 64;
    }
}
