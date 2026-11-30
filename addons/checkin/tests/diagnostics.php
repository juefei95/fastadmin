<?php
namespace think {
    class Db {
        public static $tables = []; public static $sequence = 0;
        public static function name($name) { return new Query($name); }
        public static function transaction($fn) {
            $snapshot = self::$tables;
            try { return $fn(); } catch (\Throwable $e) { self::$tables = $snapshot; throw $e; }
        }
        public static function execute($sql, $params) {
            foreach (self::$tables['checkin_diagnostic_policy'] as $row) if ($row['user_id'] === $params[0]) return;
            self::$tables['checkin_diagnostic_policy'][] = ['user_id'=>$params[0], 'enabled_until'=>0, 'window_start'=>0, 'report_count'=>0, 'last_report_at'=>0];
        }
    }
    class Query {
        private $name; private $conditions = []; private $descending = false; private $limit = PHP_INT_MAX;
        public function __construct($name) { $this->name = $name; }
        public function where($key, $op, $value = null) { $this->conditions[] = [$key, func_num_args() === 2 ? '=' : $op, func_num_args() === 2 ? $op : $value]; return $this; }
        public function lock($value) { return $this; }
        public function order($value) { $this->descending = true; return $this; }
        public function limit($value) { $this->limit = $value; return $this; }
        private function matches($row) {
            foreach ($this->conditions as [$key, $op, $value]) {
                if ($op === '=' && $row[$key] != $value) return false;
                if ($op === '<' && !($row[$key] < $value)) return false;
                if ($op === 'not in' && in_array($row[$key], $value)) return false;
            }
            return true;
        }
        private function rows() {
            $rows = array_values(array_filter(Db::$tables[$this->name] ?? [], function ($r) { return $this->matches($r); }));
            if ($this->descending) usort($rows, function ($a, $b) { return $b['id'] <=> $a['id']; });
            return array_slice($rows, 0, $this->limit);
        }
        public function find() { return $this->rows()[0] ?? null; }
        public function column($key) { return array_column($this->rows(), $key); }
        public function insert($row) { $row['id'] = ++Db::$sequence; Db::$tables[$this->name][] = $row; }
        public function update($data) { foreach (Db::$tables[$this->name] as &$row) if ($this->matches($row)) $row = array_merge($row, $data); }
        public function delete() { Db::$tables[$this->name] = array_values(array_filter(Db::$tables[$this->name] ?? [], function ($r) { return !$this->matches($r); })); }
    }
}
namespace app\common\controller {
    class Api {
        public $request; public $auth;
        public function __construct() { $this->request = new \TestRequest; $this->auth = (object)['id'=>5]; }
        protected function error($message, $data = null) { throw new \TestError($message); }
        protected function success($message, $data = null) { throw new \TestSuccess($data); }
    }
    class Backend extends Api {
        protected function token() { if (empty($this->request->data['__token__'])) throw new \TestError('CSRF'); }
    }
}
namespace {
    use addons\checkin\library\Diagnostics;
    use think\Db;
    class TestRequest {
        public $data = []; public $post = true;
        public function isPost() { return $this->post; }
        public function post($key, $default = null, $filter = '') { return $this->data[$key] ?? $default; }
    }
    class TestError extends \Exception {}
    class TestSuccess extends \Exception { public $data; public function __construct($data) { $this->data = $data; } }
    function config($key) { return 'fa_'; }
    function check($value, $message) { if (!$value) throw new \RuntimeException($message); }
    function batch($id) { return sprintf('00000000-0000-4000-8000-%012d', $id); }
    function policy($user, $expiry) { return ['user_id'=>$user, 'enabled_until'=>$expiry, 'window_start'=>0, 'report_count'=>0, 'last_report_at'=>0]; }
    require dirname(__DIR__) . '/library/Diagnostics.php';
    require dirname(__DIR__) . '/controller/Api.php';
    require dirname(__DIR__) . '/application/admin/controller/checkin/Diagnostic.php';

    Db::$tables = ['checkin_diagnostic_policy'=>[], 'checkin_diagnostic_report'=>[], 'user'=>[['id'=>5]]];
    check(Diagnostics::config(5)['enabled'] === false, 'default must be off');
    check(Diagnostics::receive(5, batch(1), '1', 'Android', 'test')['accepted'] === false, 'disabled upload accepted');
    Db::$tables['checkin_diagnostic_policy'] = [policy(5, time() - 1)];
    check(!Diagnostics::config(5)['enabled'], 'expired policy enabled');
    Db::$tables['checkin_diagnostic_policy'] = [policy(5, time() + 3600)];
    check(Diagnostics::config(5)['expires_in'] <= 3600, 'TTL invalid');

    $api = new \addons\checkin\controller\Api;
    $api->request->data = ['user_id'=>999, 'batch_id'=>batch(1), 'app_version'=>'2', 'device'=>'Android', 'content'=>"token=secret password=hidden 31.230416,121.473701\nUI_MESSAGE success=false"];
    try { $api->diagnosticreport(); } catch (TestSuccess $e) { check($e->data['accepted'], 'upload failed'); }
    $row = Db::$tables['checkin_diagnostic_report'][0];
    check($row['user_id'] === 5, 'client could spoof owner');
    foreach (['secret','hidden'] as $secret) check(strpos($row['content'], $secret) === false, 'redaction failed');
    check(strpos($row['content'], "\nUI_MESSAGE") !== false, 'lost log line boundary');
    check(strpos($row['content'], '31.230416,121.473701') !== false, 'coordinates were unexpectedly redacted');
    Diagnostics::receive(5, batch(1), '2', 'Android', 'duplicate');
    check(count(Db::$tables['checkin_diagnostic_report']) === 1 && Db::$tables['checkin_diagnostic_policy'][0]['report_count'] === 1, 'retry not idempotent');
    try { Diagnostics::receive(5, batch(2), '2', 'Android', 'too soon'); throw new \LogicException('rate limit missing'); }
    catch (\RuntimeException $e) { check(!($e instanceof \LogicException), 'rate limit missing'); }
    foreach (['', str_repeat('a', 65537), "bad\xff", "bad\0"] as $bad) {
        try { Diagnostics::receive(5, batch(2), '2', 'Android', $bad); throw new \LogicException('invalid content accepted'); }
        catch (\InvalidArgumentException $e) {}
    }
    // Storage bounds apply across batches while quota counters survive pruning.
    for ($i = 2; $i <= 25; $i++) {
        Db::$tables['checkin_diagnostic_policy'][0]['last_report_at'] = 0;
        Diagnostics::receive(5, batch($i), '2', 'Android', 'event');
    }
    check(count(Db::$tables['checkin_diagnostic_report']) === 20, 'storage retention missing');
    Db::$tables['checkin_diagnostic_policy'][0]['report_count'] = 60;
    Db::$tables['checkin_diagnostic_policy'][0]['last_report_at'] = 0;
    try { Diagnostics::receive(5, batch(26), '2', 'Android', 'quota'); throw new \LogicException('hour quota missing'); }
    catch (\RuntimeException $e) { check(!($e instanceof \LogicException), 'hour quota missing'); }
    check(count(Db::$tables['checkin_diagnostic_report']) === 20, 'failed request modified reports');
    Db::$tables['checkin_diagnostic_policy'][0]['window_start'] = time() - 3601;
    Db::$tables['checkin_diagnostic_report'][] = ['id'=>999, 'user_id'=>6, 'batch_id'=>batch(99), 'createtime'=>time() - 604801];
    Diagnostics::receive(5, batch(26), '2', 'Android', 'new quota window');
    check(Db::$tables['checkin_diagnostic_policy'][0]['report_count'] === 1, 'quota window did not reset');
    check(count(Db::$tables['checkin_diagnostic_report']) === 20, 'expired report not removed');
    $admin = new \app\admin\controller\checkin\Diagnostic;
    $admin->request->data = ['user_id'=>5, 'minutes'=>0];
    try { $admin->save(); throw new \LogicException('CSRF missing'); } catch (TestError $e) { check($e->getMessage() === 'CSRF', 'CSRF wrong result'); }
    $admin->request->data['__token__'] = 'test';
    try { $admin->save(); } catch (TestSuccess $e) {}
    check(!Diagnostics::config(5)['enabled'], 'admin disable failed');
    check(!Diagnostics::receive(5, batch(27), '2', 'Android', 'closed')['accepted'], 'disabled server still accepts');
    $defaults = (new \ReflectionClass($api))->getDefaultProperties();
    check(!in_array('diagnosticconfig', $defaults['noNeedLogin']) && !in_array('diagnosticreport', $defaults['noNeedLogin']), 'diagnostic routes bypass login');
    echo "PASS: default/expiry, authenticated owner, redaction, retry, quota, retention, CSRF and disable\n";
}
