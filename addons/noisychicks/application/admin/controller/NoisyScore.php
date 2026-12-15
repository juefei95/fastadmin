<?php
namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;

class NoisyScore extends Backend
{
    protected $searchFields = 'id,user_id';
    public function index()
    {
        if ($this->request->isAjax()) {
            list($where, $sort, $order, $offset, $limit) = $this->buildparams();
            $query = Db::name('noisy_score')->where($where);
            $total = (clone $query)->count();
            $rows = $query->order($sort ?: 'id', $order ?: 'desc')->limit($offset, $limit)->select();
            $ids = array_unique(array_column($rows, 'user_id'));
            $users = $ids ? Db::name('user')->where('id', 'in', $ids)->column('nickname', 'id') : [];
            foreach ($rows as &$row) $row['nickname'] = $users[$row['user_id']] ?? '';
            return json(['total' => $total, 'rows' => $rows]);
        }
        return $this->view->fetch();
    }
}
