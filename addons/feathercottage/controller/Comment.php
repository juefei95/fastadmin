<?php
namespace addons\feathercottage\controller;

use addons\feathercottage\library\Endpoint;
use addons\feathercottage\library\Gallery;
use addons\feathercottage\library\Settings;
use think\Db;

class Comment extends Endpoint
{
    public function index()
    {
        $this->run(function () {
            return Gallery::comments(Gallery::work($this->number('id')),$this->uid,$this->number('offset'));
        },false);
    }

    public function add()
    {
        $this->run(function () {
            $id = $this->number('id');
            Gallery::work($id);
            $content = $this->text('text',80);
            ['nickname'=>$nickname,'avatar'=>$avatar] = $this->author();
            $this->checkText($nickname,$content,2);
            Db::transaction(function () use ($id,$content,$nickname,$avatar) {
                Gallery::work($id,true);
                Gallery::rate($this->uid,'comment',Settings::read()['commentLimit']);
                Gallery::table('comment')->insert(compact('content','nickname','avatar')+
                    ['work_id'=>$id,'user_id'=>$this->uid,'createtime'=>time()]);
                Gallery::recount($id,'comment');
            });
        },true,'comment');
    }

    public function remove()
    {
        $this->run(function () {
            Db::transaction(function () {
                $work = Gallery::work($this->number('id'),true);
                $key = ['work_id'=>$work['id'],'id'=>$this->number('comment')];
                $comment = Gallery::table('comment')->where($key)->find();
                if (!$comment || ($comment['user_id']!=$this->uid && $work['user_id']!=$this->uid)) {
                    throw new \DomainException('你不能删除这条评论。');
                }
                Gallery::table('comment')->where($key)->delete();
                Gallery::recount($work['id'],'comment');
            });
        });
    }
}
