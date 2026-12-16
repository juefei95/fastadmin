<?php
namespace app\admin\controller;

use app\common\controller\Backend;

class NoisyPlayer extends Backend
{
    protected $searchFields = 'id,username,nickname';
    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\User;
    }
    public function index()
    {
        if ($this->request->isAjax()) {
            list($where, $sort, $order, $offset, $limit) = $this->buildparams();
            $ids = \think\Db::name('noisy_player')->field('user_id')->buildSql();
            $list = $this->model->whereExp('id', 'IN ' . $ids)->where($where)->order($sort, $order)->paginate($limit);
            foreach ($list as $user) {
                if (!$user->avatar) $user->avatar = '/assets/img/noisychicks-avatar.svg';
                $user->visible(['id', 'avatar', 'nickname', 'jointime', 'logintime', 'status']);
            }
            return json(['total' => $list->total(), 'rows' => $list->items()]);
        }
        return $this->view->fetch();
    }
}
