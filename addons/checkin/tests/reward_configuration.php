<?php
namespace think {
    class Addons {}
    class Db {
        public static $sources = []; public static $daily = [];
        public static function execute($sql, $params) {}
        public static function name($table) { return new Query($table); }
        public static function transaction($callback) {
            $snapshot = [self::$sources, self::$daily, \addons\wallet\library\Wallet::$credits, \addons\third\model\Third::$bindings];
            try { return $callback(); }
            catch (\Throwable $e) {
                [self::$sources, self::$daily, \addons\wallet\library\Wallet::$credits, \addons\third\model\Third::$bindings] = $snapshot;
                throw $e;
            }
        }
    }
    class Query {
        private $table; private $conditions = [];
        public function __construct($table) { $this->table = $table; }
        public function where($key, $value) { $this->conditions[$key] = $value; return $this; }
        public function lock($lock) { return $this; }
        public function find() {
            if ($this->table === 'wallet_ledger') return Db::$sources[($this->conditions['source_type'] ?? '') . ':' . ($this->conditions['source_id'] ?? '')] ?? null;
            if ($this->table === 'third') return \addons\third\model\Third::$bindings[$this->conditions['openid'] ?? 'inviter'] ?? null;
            return ['id' => 7];
        }
        public function insert($row) { Db::$daily[] = $row; }
    }
}
namespace addons\wallet\library {
    class Wallet {
        public static $credits = []; public static $fail = false;
        public static function balance($id) {
            return array_sum(array_column(array_filter(self::$credits, function ($row) use ($id) { return $row[0] === $id; }), 1));
        }
        public static function change($id, $amount, $type, $memo = '', $currency = 'coin', $sourceType = null, $sourceId = null) {
            if (self::$fail) throw new \RuntimeException('credit failed');
            if ($sourceType !== null) {
                $key = $sourceType . ':' . $sourceId;
                if (isset(\think\Db::$sources[$key])) throw new \RuntimeException('duplicate credit');
                \think\Db::$sources[$key] = true;
            }
            self::$credits[] = [$id, $amount, $type];
            return self::balance($id);
        }
    }
}
namespace addons\third\model {
    class Third {
        public static $bindings = ['inviter' => true];
        public static function where($key, $value) { return (new \think\Query('third'))->where($key, $value); }
    }
}
namespace addons\third\library {
    class Service {
        public static $fail = false;
        public static function connect($platform, $params) {
            if (self::$fail) return false;
            \addons\third\model\Third::$bindings[$params['openid']] = (object)['user_id' => \app\common\library\Auth::$idValue];
            return true;
        }
    }
}
namespace app\common\library {
    class Auth { public static $idValue = 7; public static function instance() { return (object)['id' => self::$idValue]; } }
}
namespace app\common\model {
    class User { public static function get($id) { return (object)['id' => $id, 'status' => 'normal']; } }
}
namespace fast { class Http { public static function get($url, $params) { return json_encode(['openid' => \TestRequest::$openid]); } } }
namespace app\common\controller {
    class Api {
        public $request; public $auth;
        public function __construct() { $this->request = new \TestRequest; $this->auth = new \TestAuth; }
        protected function error($message) { throw new \TestError($message); }
        protected function success($message, $data) { throw new \TestSuccess($data); }
    }
}
namespace {
    class TestRequest {
        public static $openid = 'new-legacy';
        public function isPost() { return true; }
        public function post($key, $default = '') { return $key === 'code' ? 'fixture-code' : ($key === 'addscorenum' ? 999999 : $default); }
    }
    class TestAuth {
        public $id = 7;
        public function direct($id) { return true; }
        public function getUserinfo() { return ['id' => 7, 'token' => 'fixture-token']; }
    }
    class TestError extends \Exception {}
    class TestSuccess extends \Exception {
        public $data;
        public function __construct($data) { parent::__construct(); $this->data = $data; }
    }
    function get_addon_config($name) { return $GLOBALS['configs'][$name] ?? []; }
    function config($key) { return 'fa_'; }
    function check($condition, $message) { if (!$condition) throw new \RuntimeException($message); }
    function response($controller, $method) {
        try { $controller->$method(); } catch (TestSuccess $e) { return $e->data; }
        throw new \RuntimeException('missing response');
    }
    require dirname(__DIR__) . '/library/SpringFestival.php';
    require dirname(__DIR__) . '/library/RewardConfig.php';
    require dirname(__DIR__) . '/library/RewardService.php';
    require dirname(__DIR__) . '/Checkin.php';
    require dirname(__DIR__) . '/controller/Api.php';
    require dirname(__DIR__, 2) . '/checkinlegacy/controller/Api.php';
    use addons\checkin\library\RewardConfig;
    use addons\checkin\library\RewardService;
    use addons\wallet\library\Wallet;

    foreach (['checkin', 'checkinlegacy'] as $addon) {
        $GLOBALS['configs'][$addon] = array_column(require dirname(__DIR__, 2) . '/' . $addon . '/config.php', 'value', 'name');
        check(RewardConfig::get($addon === 'checkinlegacy')['initial_coin'] === 5, 'registration default must be 5');
    }
    $GLOBALS['configs']['checkin'] = ['weekday_reward' => '4', 'weekend_reward' => '6', 'holiday_reward' => '8', 'initial_coin' => '9', 'ad_reward' => '2', 'invite_reward' => '3'];
    $GLOBALS['configs']['checkinlegacy'] = ['weekday_reward' => '11', 'weekend_reward' => '12', 'holiday_reward' => '13', 'initial_coin' => '15', 'ad_reward' => '16', 'invite_reward' => '17', 'wxapp_appid' => 'fixture', 'wxapp_secret' => 'private'];
    foreach ([false, true] as $legacy) {
        $expected = $legacy ? [11, 12, 13] : [4, 6, 8];
        foreach (['2026-12-08', '2026-12-12', '2026-02-17'] as $index => $date) check(RewardConfig::dailyReward($legacy, $date) === $expected[$index], 'weekday/weekend/lunar holiday or plugin isolation failed');
        $controller = $legacy ? new \addons\checkinlegacy\controller\Api : new \addons\checkin\controller\Api;
        check(count(response($controller, 'rewardconfig')) === 6, 'public response leaked extra config');
        $data = response($controller, 'checkin');
        check($data['reward'] === RewardConfig::dailyReward($legacy), 'client overrode checkin reward');
        check(end(\think\Db::$daily)['reward'] === $data['reward'], 'checkin ledger amount differs');
        $data = response($controller, 'adreward');
        check($data['reward'] === ($legacy ? 16 : 2), 'client overrode video reward');
    }
    check(response(new \addons\checkinlegacy\controller\Api, 'wechatregister')['userinfo']['score'] > 0, 'registration failed');
    $before = count(Wallet::$credits);
    response(new \addons\checkinlegacy\controller\Api, 'wechatregister');
    check(count(Wallet::$credits) === $before && Wallet::$credits[$before - 1][1] === 15, 'repeat login or configured registration grant failed');
    (new \addons\checkin\Checkin)->userRegisterSuccessed(new \app\common\model\User);
    check(count(Wallet::$credits) === $before, 'global registration hook still grants coins');
    \app\common\library\Auth::$idValue = 8;
    RewardService::registerMiniapp('new-miniapp');
    check(end(Wallet::$credits)[1] === 9, 'new miniapp registration used legacy config');
    TestRequest::$openid = 'rollback-user';
    Wallet::$fail = true;
    try { response(new \addons\checkinlegacy\controller\Api, 'wechatregister'); throw new \RuntimeException('failed credit accepted'); } catch (TestError $e) {}
    check(!isset(\addons\third\model\Third::$bindings['rollback-user']), 'registration credit failure did not roll back');
    Wallet::$fail = false;
    foreach ([false, true] as $legacy) {
        check(RewardService::claimInvitation(9, 8, $legacy), 'first invitation failed');
        check(end(Wallet::$credits)[1] === ($legacy ? 17 : 3), 'invitation did not use plugin config');
        check(!RewardService::claimInvitation(9, 8, $legacy), 'invitation rewarded twice');
    }
    $GLOBALS['configs']['checkinlegacy']['ad_reward'] = '21';
    $before = Wallet::balance(7);
    check(RewardService::adReward(7, 999999, true) === $before + 21, 'changed plugin config did not apply');
    $GLOBALS['configs']['checkinlegacy']['initial_coin'] = '0';
    $before = count(Wallet::$credits);
    RewardService::registerMiniapp('zero-bonus', true);
    check(count(Wallet::$credits) === $before, 'zero registration bonus still credits coins');
    $GLOBALS['configs']['checkinlegacy']['ad_reward'] = '-1';
    check(RewardConfig::get(true)['ad_reward'] === 1, 'invalid config fallback failed');
    echo "PASS: independent plugin configuration, public whitelist, calendar rules, actual responses, ignored client amounts, one-time registration/invitation, rollback, zero bonus, changed config\n";
}
