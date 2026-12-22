<?php
// CLI-only integration smoke test. WeChat and the login boundary are simulated.
if (PHP_SAPI !== 'cli') exit;
define('APP_PATH',dirname(__DIR__).'/application/');
require dirname(__DIR__).'/thinkphp/base.php';
think\App::initCommon();
use think\Db;
use addons\feathercottage\library\Gallery;

function verifyGallery($ok,$label) {
    if (!$ok) throw new RuntimeException($label);
}
trait GalleryProbe {
    public function __construct($id,$body) {
        $this->auth = new class($id) {
            public $id;
            public function __construct($id){ $this->id=$id; }
            public function isLogin(){ return !!$this->id; }
        };
        $this->request = new class($body) {
            private $body;
            public function __construct($body){ $this->body=$body; }
            public function getInput(){ return json_encode($this->body); }
            public function isPost(){ return true; }
            public function server($key){ return time(); }
        };
    }
    protected function checkText($nickname,$content,$scene) {
        verifyGallery(in_array($scene,[2,3],true),'scene');
    }
}
class GalleryWorkProbe extends addons\feathercottage\controller\Work {use GalleryProbe;}
class GalleryCommentProbe extends addons\feathercottage\controller\Comment {use GalleryProbe;}
function galleryCall($id,$route,$body,$expected=1) {
    [$controller,$action]=explode('/',$route);
    $class=$controller==='work'?GalleryWorkProbe::class:GalleryCommentProbe::class;
    try {
        (new $class($id,$body))->$action();
    } catch(think\exception\HttpResponseException $e) {
        $data=$e->getResponse()->getData();
        verifyGallery($data['code']===$expected,$route.' '.$data['msg']);
        return $data['data'];
    }
    throw new RuntimeException($route);
}
class AdminGalleryProbe extends addons\feathercottage\library\Management {
    public function __construct($kind,$post=[]) {
        $this->kind=$kind;
        $this->request=think\Request::instance();
        $this->request->server(['HTTP_X_REQUESTED_WITH'=>'XMLHttpRequest','REQUEST_METHOD'=>'POST']);
        $this->request->header(['x-requested-with'=>'XMLHttpRequest']);
        $this->request->post($post);
    }
    protected function success($msg='',$url=null,$data='',$wait=3,array $header=[]){return;}
    protected function error($msg='',$url=null,$data='',$wait=3,array $header=[]){throw new RuntimeException($msg);}
}
Db::startTrans();
try {
    $a=random_int(80000000,90000000);
    $b=$a+1;
    foreach([$a,$b] as $id) {
        Db::name('third')->insert(['user_id'=>$id,'platform'=>'wechat','apptype'=>'miniapp','openid'=>uniqid('gallery')]);
    }
    $data=['room'=>'ramen','nickname'=>'测试','title'=>'测试小屋',
        'layout'=>['door-curtains'=>['x'=>574,'y'=>405,'surface'=>'door-frame']]];
    galleryCall(0,'work/index',['tab'=>'mine'],401);
    galleryCall($a,'work/publish',['layout'=>['bad'=>[]]]+$data,0);
    $key=galleryCall($a,'work/publish',$data);
    $id=$key['id'];
    verifyGallery(count(galleryCall($a,'work/index',['tab'=>'mine','room'=>'ramen'])['works'])===1,'mine');
    galleryCall($a,'work/like',$key+['liked'=>true],0);
    galleryCall($b,'work/remove',$key,0);
    foreach([true,true,false,true] as $liked) galleryCall($b,'work/like',$key+compact('liked'));
    galleryCall($b,'comment/add',$key+['text'=>'好看','nickname'=>'访客']);
    $detail=galleryCall($b,'work/detail',$key);
    verifyGallery($detail['work']['liked'] && $detail['work']['likes']===1 && $detail['work']['comments']===1,'counts');
    verifyGallery($detail['work']['nickname']==='小鸟玩家'.$a && $detail['work']['avatar']==='','ignore spoofed author');
    verifyGallery($detail['comments'][0]['nickname']==='小鸟玩家'.$b,'ignore spoofed commenter');
    $raw=json_encode(['nickName'=>'小羽','avatarUrl'=>'https://wx.qlogo.cn/example']);
    $signed=['rawData'=>$raw,'signature'=>sha1($raw.'fixture')];
    verifyGallery(\addons\feathercottage\library\Profile::verify($signed,'fixture')['nickname']==='小羽','profile signature');
    try {
        \addons\feathercottage\library\Profile::verify($signed,'different');
        throw new RuntimeException('invalid signature accepted');
    } catch (DomainException $expected) {}
    $cid=$detail['comments'][0]['id'];
    foreach(['work','like','comment'] as $kind) {
        $result=(new AdminGalleryProbe($kind))->index()->getData();
        verifyGallery($result['total']>=1 && count($result['rows']),'admin '.$kind);
    }
    foreach(['hidden','normal'] as $status) {
        (new AdminGalleryProbe('comment',['id'=>$cid,'status'=>$status]))->moderate();
        verifyGallery(count(galleryCall(0,'comment/index',$key)['comments'])===($status==='hidden'?0:1),'visibility');
    }
    foreach(['hidden','normal'] as $status) {
        (new AdminGalleryProbe('work',['id'=>$id,'status'=>$status]))->moderate();
        galleryCall(0,'work/detail',$key,$status==='hidden'?0:1);
    }
    $other=galleryCall($b,'work/publish',$data);
    $top=galleryCall(0,'work/index',['tab'=>'top','room'=>'ramen']);
    $new=galleryCall(0,'work/index',['tab'=>'new','room'=>'ramen']);
    verifyGallery($new['works'][0]['id']==$other['id'],'latest');
    $positions=array_flip(array_column($top['works'],'id'));
    verifyGallery(!isset($positions[$other['id']]) || $positions[$id]<$positions[$other['id']],'ranking');
    verifyGallery(!galleryCall($a,'work/index',['tab'=>'mine','room'=>'tea'])['works'],'room');
    verifyGallery(!galleryCall($b,'work/index',['tab'=>'mine','offset'=>1])['works'],'pagination');
    think\Request::instance()->get(['search'=>'测试','room'=>'ramen','user_id'=>$a,'sort'=>'likes']);
    $results=(new AdminGalleryProbe('work'))->index()->getData();
    verifyGallery($results['total']===1,'search filters');
    galleryCall($a,'comment/remove',$key+['comment'=>$cid]);
    galleryCall($a,'work/remove',$key);
    verifyGallery(!Gallery::table('like')->where('work_id',$id)->count(),'cleanup');
    echo "Gallery smoke test passed\n";
} finally {
    Db::rollback();
}
