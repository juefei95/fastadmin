<?php
namespace addons\feathercottage\library;

use app\common\controller\Backend;
use think\Db;

abstract class Management extends Backend
{
    protected $kind;

    public function _initialize()
    {
        parent::_initialize();
        $actions = $this->kind==='like' ? ['index'] : ['index','moderate'];
        if (!in_array($this->request->action(),$actions,true)) {
            $this->error('不支持此操作');
        }
    }

    public function index()
    {
        $kind = $this->kind;
        if (!$this->request->isAjax()) {
            $this->view->assign('canManage',$this->auth->check("feathercottage/$kind/moderate") ? 1 : 0);
            return $this->view->fetch('feathercottage/gallery/index');
        }
        $q = Gallery::table($kind)->alias('a')->join('__USER__ u','u.id=a.user_id','LEFT');
        $fields = 'a.*,u.nickname AS member';
        if ($kind!=='work') {
            $q->join('__FEATHERCOTTAGE_WORK__ w','w.id=a.work_id');
            $fields .= ',w.title,w.room,w.nickname AS author,w.user_id AS owner';
        }
        $work = $kind==='work'?'a':'w';
        $search = $this->request->get('search/s','','trim');
        if ($search!=='') {
            $q->where(function ($sub) use ($work,$kind,$search) {
                $like = '%'.$search.'%';
                $sub->where($work.'.title','like',$like)->whereOr('u.nickname','like',$like);
                if ($kind!=='like') {
                    $sub->whereOr('a.nickname','like',$like);
                }
                if ($kind==='comment') {
                    $sub->whereOr('a.content','like',$like);
                }
                if (ctype_digit($search)) {
                    $sub->whereOr('a.user_id',(int)$search);
                }
            });
        }
        foreach (['user_id'=>'a.user_id','work_id'=>$work.'.id'] as $param=>$field) {
            $id = $this->request->get($param.'/d',0);
            if ($id>0) {
                $q->where($field,$id);
            }
        }
        $room = $this->request->get('room/s','');
        if (isset(Gallery::ROOMS[$room])) {
            $q->where($work.'.room',$room);
        }
        $status = $this->request->get('status/s','');
        if ($kind!=='like' && in_array($status,['normal','hidden'],true)) {
            $q->where('a.status',$status);
        }
        foreach (['start'=>'>=','end'=>'<='] as $key=>$op) {
            $date = $this->request->get($key.'/s','');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)) {
                $q->where('a.createtime',$op,strtotime($date.($key==='end'?' 23:59:59':' 00:00:00')));
            }
        }
        $total = (clone $q)->count();
        $sort = $kind==='work' && $this->request->get('sort')==='likes' ? 'likes':'id';
        $order = $this->request->get('order')==='asc'?'asc':'desc';
        $rows = $q->field($fields)->order("a.$sort $order".($sort==='likes'?',a.id desc':''))
            ->limit(max(0,$this->request->get('offset/d',0)),max(1,min(100,$this->request->get('limit/d',10))))->select();
        return json(compact('total','rows'));
    }

    public function moderate()
    {
        $id = $this->request->post('id/d',0);
        $status = $this->request->post('status/s','');
        if (!$this->request->isPost() || $this->request->header('X-Requested-With')!=='XMLHttpRequest' ||
            !in_array($status,['normal','hidden'],true) || $this->kind==='like') {
            $this->error('无效请求');
        }
        $workId = $this->kind==='work' ? $id : Gallery::table('comment')->where('id',$id)->value('work_id');
        $ok = Db::transaction(function () use ($workId,$id,$status) {
            if (!$workId || !Gallery::table('work')->where('id',$workId)->lock(true)->find()) {
                return false;
            }
            $changed = Gallery::table($this->kind)->where('id',$id)->update(['status'=>$status]);
            if ($this->kind==='comment') {
                Gallery::recount($workId,'comment');
            }
            return $changed;
        });
        if (!$ok) {
            $this->error('记录已变更，请刷新');
        }
        $this->success('状态已更新');
    }
}
