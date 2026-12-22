<?php
namespace addons\feathercottage\controller;

use addons\feathercottage\library\Endpoint;
use addons\feathercottage\library\Gallery;
use addons\feathercottage\library\Settings;
use think\Db;

class Work extends Endpoint
{
    public function index()
    {
        $this->run(function ($data) {
            $tab = $data['tab'] ?? 'top';
            $room = $data['room'] ?? '';
            if (!in_array($tab,['top','new','mine'],true) || !is_string($room) || ($room!=='' && !isset(Gallery::ROOMS[$room]))) {
                throw new \DomainException('未知榜单或关卡');
            }
            $q = Gallery::table('work')->where('status','normal');
            if ($tab==='mine') {
                $q->where('user_id',$this->uid);
            }
            if ($room!=='') {
                $q->where('room',$room);
            }
            $rows = $q->order($tab==='top'?'likes desc,id desc':'id desc')->limit($this->number('offset'),11)->select();
            $works = [];
            foreach (array_slice($rows,0,10) as $row) {
                $works[] = Gallery::present($row,$this->uid);
            }
            return ['works'=>$works,'more'=>count($rows)>10];
        },false);
    }

    public function detail()
    {
        $this->run(function () {
            $work = Gallery::work($this->number('id'));
            $liked = $this->uid && Gallery::table('like')->where(['work_id'=>$work['id'],'user_id'=>$this->uid])->count();
            return ['work'=>Gallery::present($work,$this->uid,$liked)] + Gallery::comments($work,$this->uid,$this->number('offset'));
        },false);
    }

    public function publish()
    {
        $this->run(function ($data) {
            $room = $data['room'] ?? '';
            $layout = Gallery::layout($room,$data['layout'] ?? null);
            $title = $this->text('title',24);
            ['nickname'=>$nickname,'avatar'=>$avatar] = $this->author();
            $this->checkText($nickname,$title,3);
            return Db::transaction(function () use ($room,$layout,$title,$nickname,$avatar) {
                Gallery::rate($this->uid,'work',Settings::read()['publishLimit']);
                $id = Gallery::table('work')->insertGetId(compact('room','layout','title','nickname','avatar')+
                    ['user_id'=>$this->uid,'createtime'=>time()]);
                return ['id'=>$id];
            });
        },true,'publish');
    }

    public function like()
    {
        $this->run(function ($data) {
            if (!is_bool($data['liked'] ?? null)) {
                throw new \DomainException('点赞状态无效');
            }
            Db::transaction(function () use ($data) {
                $work = Gallery::work($this->number('id'),true);
                if ($work['user_id']==$this->uid) {
                    throw new \DomainException('不能给自己的作品点赞。');
                }
                $key = ['work_id'=>$work['id'],'user_id'=>$this->uid];
                $exists = Gallery::table('like')->where($key)->find();
                if ($data['liked'] && !$exists) {
                    Gallery::table('like')->insert($key+['createtime'=>time()]);
                } elseif (!$data['liked'] && $exists) {
                    Gallery::table('like')->where($key)->delete();
                }
                Gallery::recount($work['id'],'like');
            });
        },true,'like');
    }

    public function remove()
    {
        $this->run(function () {
            Db::transaction(function () {
                $work = Gallery::work($this->number('id'),true);
                if ($work['user_id']!=$this->uid) {
                    throw new \DomainException('只能删除自己的作品。');
                }
                Gallery::table('work')->where('id',$work['id'])->delete();
            });
        });
    }
}
