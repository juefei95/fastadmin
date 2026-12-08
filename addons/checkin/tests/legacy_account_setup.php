<?php
// Run without a database: exercise the real legacy controller and Auth methods.
namespace think {
    class Config { public static function get($key) { return []; } }
    class Db {
        public static function startTrans() {}
        public static function commit() {}
        public static function rollback() {}
    }
    class Hook { public static function listen($event, &$user) {} }
    class Validate {
        public static function is($value, $rule) { return filter_var($value, FILTER_VALIDATE_EMAIL) !== false; }
        public static function regex($value, $pattern) { return preg_match($pattern, $value); }
    }
}
namespace fast { class Random { public static function alnum() { return 'fixture-salt'; } } }
namespace app\common\model {
    class User {
        public static $rows = [];
        public $id = 1, $username = 'fixture_user', $mobile = '', $status = 'normal';
        public $password = '', $salt = 'old-salt', $loginfailure = 0, $loginfailuretime = 0;
        public static function get($conditions) {
            if (!is_array($conditions)) return self::$rows[$conditions] ?? null;
            foreach (self::$rows as $row) {
                foreach ($conditions as $key => $value) if ($row->$key !== $value) continue 2;
                return $row;
            }
            return null;
        }
        public static function where($key, $value) { return (new \UserQuery)->where($key, $value); }
        public function save($values = []) { foreach ($values as $key => $value) $this->$key = $value; }
    }
}
namespace addons\third\model {
    class Third {
        public static function where($key, $value) { return new ThirdQuery; }
    }
    class ThirdQuery {
        public function where($key, $value) { return $this; }
        public function find() { return true; }
    }
}
namespace addons\wallet\library { class Wallet { public static function balance($id) { return 10; } } }
namespace app\common\library { class Token { public static function delete($token) {} } }
namespace app\common\controller {
    class Api {
        public $auth, $request;
        protected function success($message, $data = null) { throw new \TestResponse(1, $message, $data); }
        protected function error($message) { throw new \TestResponse(0, $message); }
    }
}
namespace {
    function __($message) { return $message; }
    class UserQuery {
        private $conditions = [];
        public function where($key, $operator, $value = null) {
            $this->conditions[] = [$key, $value === null ? '=' : $operator, $value === null ? $operator : $value];
            return $this;
        }
        public function find() {
            foreach (\app\common\model\User::$rows as $row) {
                foreach ($this->conditions as [$key, $operator, $value]) {
                    if ($operator === '<>' ? $row->$key == $value : $row->$key != $value) continue 2;
                }
                return $row;
            }
            return null;
        }
    }
    class TestRequest {
        public $data = [];
        public function isPost() { return true; }
        public function post($key, $default = '') { return $this->data[$key] ?? $default; }
    }
    class TestResponse extends \Exception {
        public $data;
        public function __construct($code, $message, $data = null) { parent::__construct($message, $code); $this->data = $data; }
    }
    require dirname(__DIR__, 3) . '/application/common/library/Auth.php';
    require dirname(__DIR__, 2) . '/checkinlegacy/controller/Api.php';
    class TestAuth extends \app\common\library\Auth {
        public function attach($user) { $this->_user = $user; $this->_logined = true; }
        public function direct($id) { $this->attach(\app\common\model\User::get($id)); return true; }
        public function getUserinfo() { return ['id' => $this->id, 'token' => 'fixture-new-token']; }
    }
    function invoke($controller, $method, $data) {
        $controller->request->data = $data;
        try { $controller->$method(); } catch (TestResponse $response) { return $response; }
        throw new \RuntimeException('Missing response');
    }
    function check($condition, $message) { if (!$condition) throw new \RuntimeException($message); }
    $controller = new \addons\checkinlegacy\controller\Api;
    $controller->request = new TestRequest;
    foreach (['13800138000', 'fixture_new', '12345678901'] as $username) {
        $user = new \app\common\model\User;
        $user->mobile = '13900139000';
        \app\common\model\User::$rows = [1 => $user];
        $controller->auth = new TestAuth;
        $controller->auth->attach($user);
        $result = invoke($controller, 'changeusername', ['username' => $username]);
        check($result->getCode() === 1, 'Username save failed');
        $result = invoke($controller, 'changepwdwithoutold', ['newpassword' => 'fixture-pass', 'repassword' => 'fixture-pass']);
        check($result->getCode() === 1, 'Password save failed');
        $controller->auth = new TestAuth;
        $result = invoke($controller, 'accountlogin', ['account' => $username, 'password' => 'fixture-pass']);
        check($result->getCode() === 1, 'Relogin failed after saving username and password: ' . $result->getMessage());
        check($result->data['userinfo']['id'] === 1 && $result->data['userinfo']['token'], 'Wrong account or missing token');
        check($user->mobile === (preg_match('/^1\d{10}$/', $username) ? $username : '13900139000'), 'Incorrect mobile update');
        $controller->auth = new TestAuth;
        check(invoke($controller, 'accountlogin', ['account' => $username, 'password' => 'wrong-pass'])->getCode() === 0, 'Wrong password accepted');
    }
    foreach (['username', 'mobile'] as $field) {
        $user = new \app\common\model\User;
        $other = new \app\common\model\User;
        $other->id = 2;
        $other->username = 'other_user';
        $other->$field = '13800138000';
        \app\common\model\User::$rows = [1 => $user, 2 => $other];
        $controller->auth = new TestAuth;
        $controller->auth->attach($user);
        $result = invoke($controller, 'changeusername', ['username' => '13800138000']);
        check($result->getCode() === 0, 'Occupied ' . $field . ' accepted');
        check($user->username === 'fixture_user' && $user->mobile === '', 'Conflict changed current account');
    }
    // Saving the same phone username again must not conflict with the current user.
    $user = new \app\common\model\User;
    $user->username = $user->mobile = '13800138000';
    \app\common\model\User::$rows = [1 => $user];
    $controller->auth = new TestAuth;
    $controller->auth->attach($user);
    check(invoke($controller, 'changeusername', ['username' => '13800138000'])->getCode() === 1, 'Current phone rejected');
    echo "PASS: phone and normal usernames relogin; wrong passwords and occupied usernames/mobiles rejected\n";
}
