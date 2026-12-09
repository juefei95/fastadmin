<?php
namespace addons\wallet\library {
    class LedgerStatistics {
        public static $calls = [];
        public static $fail = false;
        public static function summarize($userId, $currency, $type, $now = null, $days = 7) {
            self::$calls[] = [$userId, $currency, $type, $days];
            if (self::$fail) throw new \RuntimeException('database detail must not leak');
            return ['dates' => ['fixture-date']];
        }
    }
}
namespace think { class Db { public static $queries = 0; public static function name($name) { self::$queries++; return new \TestQuery; } } }
namespace app\common\controller {
    class Backend {
        public $request, $view;
        protected function success($message, $url, $data, $wait, $headers) { throw new \TestResponse(1, $message, $data, $headers); }
        protected function error($message) { throw new \TestResponse(0, $message); }
    }
}
namespace {
    class TestQuery {
        public function __call($name, $arguments) { return $this; }
        public function items() { return []; }
        public function render() { return ''; }
    }
    class TestView {
        public function assign($key, $value) {}
        public function fetch() { return 'ledger-page'; }
    }
    class TestRequest {
        public $params = [];
        public function get($key, $default = null) { return $this->params[$key] ?? $default; }
    }
    class TestResponse extends \Exception {
        public $data, $headers;
        public function __construct($code, $message, $data = null, $headers = []) { parent::__construct($message, $code); $this->data = $data; $this->headers = $headers; }
    }
    function expectController($condition, $message) { if (!$condition) throw new \RuntimeException($message); }
    require dirname(__DIR__) . '/application/admin/controller/wallet/Account.php';
    $controller = new \app\admin\controller\wallet\Account;
    $controller->request = new TestRequest;
    $controller->view = new TestView;
    expectController($controller->ledger() === 'ledger-page' && !\addons\wallet\library\LedgerStatistics::$calls, 'Normal page load triggered statistics');
    $queries = \think\Db::$queries;
    $controller->request->params = ['statistics' => '1', 'user_id' => '5', 'currency' => 'coin', 'type' => 'legacy_ad'];
    try { $controller->ledger(); } catch (TestResponse $result) {
        expectController($result->getCode() === 1 && $result->headers['Cache-Control'] === 'no-store', 'Statistics response/cache policy incorrect');
    }
    expectController(\addons\wallet\library\LedgerStatistics::$calls === [[5, 'coin', 'legacy_ad', 7]] && \think\Db::$queries === $queries, 'Filters lost or statistics performed a paginated query');
    $controller->request->params['period'] = 'today';
    try { $controller->ledger(); } catch (TestResponse $result) { expectController($result->getCode() === 1, 'Today query failed'); }
    expectController(\addons\wallet\library\LedgerStatistics::$calls[1] === [5, 'coin', 'legacy_ad', 1], 'Today query did not restrict the date range');
    $controller->request->params['period'] = 'invalid';
    try { $controller->ledger(); throw new \RuntimeException('Invalid period accepted'); } catch (TestResponse $result) {
        expectController($result->getCode() === 0 && count(\addons\wallet\library\LedgerStatistics::$calls) === 2, 'Invalid period reached statistics query');
    }
    unset($controller->request->params['period']);
    $controller->request->params['type'] = 'invalid type';
    try { $controller->ledger(); throw new \RuntimeException('Invalid filter accepted'); } catch (TestResponse $result) {
        expectController($result->getCode() === 0 && count(\addons\wallet\library\LedgerStatistics::$calls) === 2, 'Invalid filters reached statistics query');
    }
    $controller->request->params['type'] = '';
    \addons\wallet\library\LedgerStatistics::$fail = true;
    try { $controller->ledger(); throw new \RuntimeException('Query failure accepted'); } catch (TestResponse $result) {
        expectController($result->getCode() === 0 && $result->getMessage() === '统计失败，请稍后重试', 'Query failure leaked database detail');
    }
    echo "PASS: ordinary page skips aggregation; statistics preserves filters, skips pagination, validates inputs, disables caching and handles query failures\n";
}
