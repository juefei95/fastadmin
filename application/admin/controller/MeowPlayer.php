<?php
namespace app\admin\controller;

use app\common\controller\Backend;

class MeowPlayer extends Backend
{
    protected $searchFields = 'id,username,nickname';
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\User;
    }

    public function index()
    {
        $this->request->filter(['strip_tags', 'trim']);
        if ($this->request->isAjax()) {
            list($where, $sort, $order, $offset, $limit) = $this->buildparams();
            $playerIds = \think\Db::name('meow_player')->field('user_id')->buildSql();
            $list = $this->model->whereExp('id', 'IN ' . $playerIds)->where($where)->order($sort, $order)->paginate($limit);
            foreach ($list as $user) {
                $user->visible(['id', 'username', 'nickname', 'avatar', 'jointime', 'logintime', 'status']);
            }
            return json(['total' => $list->total(), 'rows' => $list->items()]);
        }
        return $this->view->fetch();
    }
}
