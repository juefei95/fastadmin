<?php

namespace app\admin\controller\feathercottage;

use app\common\controller\Backend;
use think\Db;

class Player extends Backend
{
    public function _initialize()
    {
        parent::_initialize();
        if ($this->request->action() !== 'index') {
            $this->error('玩家信息仅供查看');
        }
    }

    public function index()
    {
        if (!$this->request->isAjax()) {
            return $this->view->fetch();
        }
        $search = $this->request->get('search/s', '', 'trim');
        $query = Db::name('third')->alias('t')
            ->join('__USER__ u', 'u.id = t.user_id')
            ->where('t.platform', 'wechat')->where('t.apptype', 'miniapp');
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('u.nickname', 'like', '%' . $search . '%');
                if (ctype_digit($search)) {
                    $q->whereOr('u.id', (int)$search);
                }
            });
        }
        $total = (clone $query)->count('DISTINCT u.id');
        $offset = max(0, $this->request->get('offset/d', 0));
        $limit = min(100, max(1, $this->request->get('limit/d', 10)));
        $rows = $query->field('u.id,u.nickname,u.status,u.avatar,u.jointime,MIN(t.createtime) AS createtime,MAX(t.logintime) AS logintime')
            ->group('u.id,u.nickname,u.status,u.avatar,u.jointime')->order('logintime desc,u.id desc')->limit($offset, $limit)->select();
        if ($rows) {
            $ids = array_column($rows,'id');
            $works = Db::name('feathercottage_work')->where('user_id','in',$ids)
                ->field('user_id,COUNT(*) AS amount,SUM(likes) AS received')->group('user_id')->select();
            $stats = array_column($works,null,'user_id');
            $comments = Db::name('feathercottage_comment')->where('user_id','in',$ids)
                ->field('user_id,COUNT(*) AS amount')->group('user_id')->select();
            $counts = array_column($comments,'amount','user_id');
            foreach ($rows as &$row) {
                $row['works'] = $stats[$row['id']]['amount'] ?? 0;
                $row['likes'] = $stats[$row['id']]['received'] ?? 0;
                $row['comments'] = $counts[$row['id']] ?? 0;
            }
            unset($row);
        }
        return json(compact('total', 'rows'));
    }
}
