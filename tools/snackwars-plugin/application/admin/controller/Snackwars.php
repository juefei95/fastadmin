<?php
namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;

/** 零食战争玩家存档（只读）。 */
class Snackwars extends Backend
{
    public function config()
    {
        $full = get_addon_fullconfig('snackwars');
        if (!is_array($full) || !get_addon_instance('snackwars')) $this->error('请先安装零食战争插件');
        $config = get_addon_config('snackwars') ?: [];
        $currentId = trim((string)($config['snackwars_appid'] ?? ''));
        $currentSecret = (string)($config['snackwars_secret'] ?? '');
        if ($this->request->isPost()) {
            $this->token();
            $appid = trim($this->request->post('appid/s', ''));
            // "password" is intentionally masked by FastAdmin's admin operation log.
            $secret = trim($this->request->post('password/s', '', null));
            if (!preg_match('/^wx[a-zA-Z0-9]{16}$/', $appid)) $this->error('请输入正确的小游戏 AppID');
            if ($secret === '' && ($currentSecret === '' || $appid !== $currentId)) $this->error('首次配置或更换 AppID 时，请填写对应的 AppSecret');
            if ($secret !== '' && !preg_match('/^[a-zA-Z0-9]{16,128}$/', $secret)) $this->error('AppSecret 格式不正确');
            $fields = ['snackwars_appid'=>['title'=>'零食战争 AppID','type'=>'string','value'=>$appid], 'snackwars_secret'=>['title'=>'零食战争 AppSecret','type'=>'password','value'=>$secret !== '' ? $secret : $currentSecret]];
            foreach ($full as &$entry) if (isset($fields[$entry['name']])) { $entry['value'] = $fields[$entry['name']]['value']; unset($fields[$entry['name']]); }
            unset($entry);
            foreach ($fields as $name=>$field) $full[] = ['name'=>$name,'title'=>$field['title'],'type'=>$field['type'],'content'=>[],'value'=>$field['value'],'rule'=>'','msg'=>'','tip'=>'零食战争小游戏登录配置','ok'=>'','extend'=>''];
            try { set_addon_fullconfig('snackwars', $full); } catch (\Exception $e) { $this->error('配置保存失败，请检查服务器文件权限'); }
            $this->success('保存成功');
        }
        $this->view->assign('appid', $currentId);
        $this->view->assign('hasSecret', $currentSecret !== '');
        return $this->view->fetch();
    }

    public function index()
    {
        $page = Db::name('snackwars_save')->alias('s')->join('__SNACKWARS_PROFILE__ p', 'p.player_id=s.id', 'LEFT')->field('s.id,s.progress,s.version,p.nickname,p.avatar')->order('s.id', 'desc')->paginate(20);
        $rows = [];
        foreach ($page as $row) {
            $data = json_decode($row['progress'], true);
            $valid = is_array($data);
            $stars = $valid && isset($data['stars']) && is_array($data['stars']) ? $data['stars'] : [];
            $rows[] = [
                'id'=>(int)$row['id'], 'version'=>(int)$row['version'], 'nickname'=>$row['nickname'] ?: '未设置', 'avatar'=>$row['avatar'] ?: '',
                'coins'=>$valid ? max(0, (int)($data['coins'] ?? 0)) : 0,
                'level'=>$valid ? min(3, max(1, (int)($data['lastLevel'] ?? 0)+1)) : 1,
                'stars'=>array_sum(array_map('intval', $stars)),
                'state'=>$row['progress'] === '' ? '尚无存档' : ($valid ? '正常' : '存档异常'),
            ];
        }
        $this->view->assign('rows', $rows);
        $this->view->assign('total', $page->total());
        $this->view->assign('pagination', $page->render());
        return $this->view->fetch();
    }
}
