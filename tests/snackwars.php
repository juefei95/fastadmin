<?php
// Isolated controller contract test; no database, network or production credentials.
namespace app\common\controller {
    class Reply extends \Exception { public $data; public function __construct($code,$data){parent::__construct('', $code);$this->data=$data;} }
    class Api {
        protected $request;
        public function __construct($request){$this->request=$request;}
        protected function success($message='', $data=null, $code=1){throw new Reply($code,$data);}
        protected function error($message='', $data=null, $code=0){throw new Reply($code,$data);}
    }
}
namespace fast { class Http { public static $lastParams; public static function get($url,$params,$options){self::$lastParams=$params;return json_encode(['openid'=>$params['js_code']]);} } }
namespace think {
    class Env { public static function get($key,$default=''){return 'test';} }
    class Db {
        public static $rows=[];
        public static function name($name){return new Query();}
        public static function execute($sql,$args){
            [$openid,$digest,$expiry]=$args;
            if(!isset(self::$rows[$openid]))self::$rows[$openid]=['id'=>count(self::$rows)+1,'openid'=>$openid,'progress'=>'','version'=>0,'last_operation'=>''];
            self::$rows[$openid]['session_hash']=$digest;self::$rows[$openid]['session_expires']=$expiry;
        }
    }
    class Query {
        private $where=[];
        public function getTable(){return 'fa_snackwars_save';}
        public function where($key,$operator,$value=null){$this->where[]=[$key,$value===null?'=':$operator,$value===null?$operator:$value];return $this;}
        private function matches($r){foreach($this->where as [$k,$op,$v])if($op==='>=' ? $r[$k]<$v : $r[$k]!=$v)return false;return true;}
        public function find(){foreach(Db::$rows as $r)if($this->matches($r))return $r;return null;}
        public function update($values){foreach(Db::$rows as &$r)if($this->matches($r)){$r=array_merge($r,$values);return 1;}return 0;}
    }
}
namespace {
    $GLOBALS['snackwars_test_config'] = [];
    function get_addon_config($name){return $GLOBALS['snackwars_test_config'];}
    define('CURLOPT_SSL_VERIFYPEER',64);define('CURLOPT_SSL_VERIFYHOST',81);define('CURLOPT_FOLLOWLOCATION',52);define('CURLOPT_TIMEOUT',13);
    require __DIR__.'/../application/api/controller/Snackwars.php';
    class Request {
        private $data;private $token;
        public function __construct($data=[],$token=''){$this->data=$data;$this->token=$token;}
        public function isPost(){return true;}
        public function post($key,$default=null,$filter=''){return $this->data[explode('/',$key)[0]] ?? $default;}
        public function header($key,$default=''){return $this->token;}
    }
    function callApi($action,$data=[],$token=''){
        try{(new \app\api\controller\Snackwars(new Request($data,$token)))->$action();throw new \Exception('no response');}
        catch(\app\common\controller\Reply $r){return $r;}
    }
    function check($value,$message){if(!$value)throw new \Exception($message);}
    $alice=callApi('login',['code'=>'alice']);$token=$alice->data['token'];
    check(\fast\Http::$lastParams['appid']==='test','environment fallback failed');
    $GLOBALS['snackwars_test_config']=['snackwars_appid'=>'game-id','snackwars_secret'=>'game-secret'];
    callApi('login',['code'=>'config-test']);
    check(\fast\Http::$lastParams['appid']==='game-id' && \fast\Http::$lastParams['secret']==='game-secret','plugin configuration ignored');
    $GLOBALS['snackwars_test_config']=['snackwars_appid'=>'game-id','snackwars_secret'=>''];
    check(callApi('login',['code'=>'incomplete'])->getCode()===0,'partial configuration accepted');
    $GLOBALS['snackwars_test_config']=[];
    $save=['coins'=>10,'lastLevel'=>0,'muted'=>false,'stars'=>[0,0,0],'cleared'=>[false,false,false],'owned'=>[],'scene'=>'biscuit','deck'=>['firewood'],'guideSeen'=>[]];
    $payload=['version'=>0,'operation'=>'operation_123456789','progress'=>json_encode($save)];
    check(callApi('save',$payload,$token)->getCode()===1,'save failed');
    check(callApi('save',$payload,$token)->getCode()===1,'retry not idempotent');
    $changed=$payload;$changed['progress']=json_encode(array_merge($save,['coins'=>99]));
    check(callApi('save',$changed,$token)->getCode()===409,'operation reuse with altered data accepted');
    $stale=$payload;$stale['operation']='operation_123456780';
    check(callApi('save',$stale,$token)->getCode()===409,'stale version accepted');
    check(callApi('state',[],$token)->data['version']===1,'version incorrect');
    $new=callApi('login',['code'=>'alice']);check($new->data['progress']===$save,'restore failed');
    check(callApi('state',[],$token)->getCode()===401,'old session active');
    check(callApi('save',$payload,$token)->getCode()===401,'old session can overwrite');
    $bob=callApi('login',['code'=>'bob']);check($bob->data['progress']===null,'account data leaked');
    $bad=$payload;$bad['operation']='operation_987654321';$bad['progress']='{"coins":999}';
    check(callApi('save',$bad,$new->data['token'])->getCode()===0,'invalid save accepted');
    echo "Snackwars controller contract tests passed\n";
}
