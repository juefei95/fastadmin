<?php
namespace app\admin\controller\checkin;

use app\common\controller\Backend;
use addons\checkin\library\Diagnostics;
use think\Db;

class Diagnostic extends Backend
{
    public function index()
    {
        $userId = max(0, (int)$this->request->get('user_id', 0));
        // Also clean up on view so expired reports are never displayed.
        Db::name('checkin_diagnostic_report')->where('createtime', '<', time() - Diagnostics::RETENTION_SECONDS)->delete();
        $policies = Db::name('checkin_diagnostic_policy')->alias('p')->join('__USER__ u', 'u.id=p.user_id', 'LEFT')
            ->field('p.user_id,p.enabled_until,u.username')->order('p.updatetime desc')->limit(100)->select();
        $reports = Db::name('checkin_diagnostic_report');
        if ($userId) $reports->where('user_id', $userId);
        $this->view->assign('policies', $policies);
        $this->view->assign('reports', $reports->order('id desc')->limit(30)->select());
        $this->view->assign('userId', $userId);
        return $this->view->fetch();
    }

    public function save()
    {
        if (!$this->request->isPost()) $this->error('请求方法错误');
        $this->token();
        $userId = (int)$this->request->post('user_id', 0);
        $minutes = (int)$this->request->post('minutes', 0);
        if ($userId < 1 || !Db::name('user')->where('id', $userId)->find()) $this->error('会员不存在');
        if (!in_array($minutes, [0, 15, 60, 1440], true)) $this->error('诊断时长无效');
        Db::transaction(function () use ($userId, $minutes) {
            // INSERT IGNORE preserves quota counters when a policy already exists.
            Db::execute('INSERT IGNORE INTO `' . config('database.prefix') . 'checkin_diagnostic_policy` (`user_id`) VALUES (?)', [$userId]);
            Db::name('checkin_diagnostic_policy')->where('user_id', $userId)->update([
                'enabled_until' => $minutes ? time() + $minutes * 60 : 0,
                'admin_id' => (int)$this->auth->id, 'updatetime' => time(),
            ]);
        });
        $this->success($minutes ? '已开启诊断，App 下次检查开关时生效' : '已关闭诊断');
    }
}
