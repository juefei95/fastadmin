<?php
namespace addons\meowgame\controller;
use app\common\controller\Api as BaseApi;
use fast\Random;
use think\Db;

class Api extends BaseApi
{
    protected $noNeedLogin = ['login', 'ranking'];
    protected $noNeedRight = ['*'];
    public function profile()
    {
        $uid = (int)$this->auth->id;
        if (!Db::name('meow_player')->where('user_id', $uid)->find()) $this->error('玩家不存在');
        $user = $this->auth->getUser();
        if (!$this->request->isPost()) {
            $name = trim((string)$user->nickname);
            $this->success('', ['nickname' => $name === $user->username ? '' : $name, 'avatar' => $user->getData('avatar') ? cdnurl($user->getData('avatar'), true) : '']);
        }
        $nickname = trim($this->request->post('nickname', '', null));
        $file = $this->request->file('avatar');
        $wechatAvatar = trim($this->request->post('avatar_url', '', null));
        if ($wechatAvatar !== '') {
            $parts = parse_url($wechatAvatar);
            if (strlen($wechatAvatar) > 2048 || !$parts || ($parts['scheme'] ?? '') !== 'https' || !in_array(strtolower($parts['host'] ?? ''), ['thirdwx.qlogo.cn', 'wx.qlogo.cn'], true) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment']) || preg_match('/[\x00-\x20\x7f]/', $wechatAvatar)) $this->error('微信头像地址无效');
        }
        if ($nickname === '' && !$file && $wechatAvatar === '') $this->error('请填写昵称或选择头像');
        if ($nickname !== '' && (!mb_check_encoding($nickname, 'UTF-8') || mb_strlen($nickname, 'UTF-8') > 20 || preg_match('/[\x00-\x1F\x7F<>]/u', $nickname) || preg_match('/https?:\/\/|www\./i', $nickname))) $this->error('昵称须为1至20个字符，不能包含链接或特殊控制字符');
        // 仅保存微信头像地址，不在服务器请求用户提供的 URL。
        $avatar = $wechatAvatar !== '' ? $wechatAvatar : null;
        $target = null;
        if ($file) {
            $info = $file->getInfo();
            if (($info['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || empty($info['tmp_name']) || !is_uploaded_file($info['tmp_name']) || ($info['size'] ?? 0) < 1 || $info['size'] > 2 * 1024 * 1024) $this->error('头像文件须小于2MB');
            $imageInfo = @getimagesize($info['tmp_name']);
            if (!$imageInfo || !in_array($imageInfo[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) || $imageInfo[0] < 1 || $imageInfo[1] < 1 || $imageInfo[0] > 4096 || $imageInfo[1] > 4096 || $imageInfo[0] * $imageInfo[1] > 12000000) $this->error('头像须为尺寸不超过4096像素的 JPEG 或 PNG 图片');
            if (!function_exists('imagecreatefromstring')) $this->error('服务器未启用图片处理');
            $source = @imagecreatefromstring(file_get_contents($info['tmp_name']));
            if (!$source) $this->error('头像图片无效');
            $size = min($imageInfo[0], $imageInfo[1]);
            $dest = imagecreatetruecolor(256, 256);
            imagealphablending($dest, false); imagesavealpha($dest, true);
            imagecopyresampled($dest, $source, 0, 0, (int)(($imageInfo[0]-$size)/2), (int)(($imageInfo[1]-$size)/2), 256, 256, $size, $size);
            $dir = ROOT_PATH . 'public' . DS . 'uploads' . DS . 'meowavatar';
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) { imagedestroy($source); imagedestroy($dest); $this->error('头像保存失败'); }
            $filename = bin2hex(random_bytes(16)) . '.png';
            $target = $dir . DS . $filename;
            $ok = imagepng($dest, $target);
            imagedestroy($source); imagedestroy($dest);
            if (!$ok) $this->error('头像保存失败');
            $avatar = '/uploads/meowavatar/' . $filename;
        }
        try {
            $changes = [];
            if ($nickname !== '') $changes['nickname'] = $nickname;
            if ($avatar !== null) $changes['avatar'] = $avatar;
            Db::name('user')->where('id', $uid)->update($changes);
        } catch (\Exception $e) {
            if ($target && is_file($target)) @unlink($target);
            $this->error('资料保存失败');
        }
        $savedName = $nickname !== '' ? $nickname : ((string)$user->nickname === (string)$user->username ? '' : (string)$user->nickname);
        $this->success('资料已保存', ['nickname'=>$savedName, 'avatar'=>$avatar === null ? ($user->getData('avatar') ? cdnurl($user->getData('avatar'), true) : '') : cdnurl($avatar, true)]);
    }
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
        $isNew = false;
        $player = Db::name('meow_player')->where('openid', $openid)->find();
        if (!$player) {
            Db::startTrans();
            try {
                if (!$this->auth->register('wx_' . bin2hex(random_bytes(12)), Random::alnum(32))) throw new \Exception('创建用户失败');
                Db::name('meow_player')->insert(['user_id'=>$this->auth->id, 'openid'=>$openid, 'createtime'=>time()]);
                Db::commit();
                $isNew = true;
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
        $this->success('登录成功', ['user'=>$this->auth->getUserinfo(), 'is_new'=>$isNew]);
    }
}
