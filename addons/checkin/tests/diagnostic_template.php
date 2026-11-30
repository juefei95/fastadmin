<?php
// Compile/render the real ThinkPHP view with hostile log content, without a database.
define('APP_PATH', dirname(__DIR__, 3) . '/application/');
require dirname(__DIR__, 3) . '/thinkphp/base.php';
function build_heading() { return ''; }
function token() { return '<input name="__token__" value="test">'; }
function url($path, $params = []) { return '/' . $path . '?' . http_build_query($params); }
$cache = sys_get_temp_dir() . '/checkin-diagnostic-template-' . uniqid() . '/';
mkdir($cache);
$template = new \think\Template(['view_path'=>APP_PATH . 'admin/view/', 'cache_path'=>$cache, 'tpl_cache'=>false]);
$auth = new class { public function check($name) { return true; } };
$hostile = '<script>alert("unsafe")</script>';
ob_start();
$template->fetch(APP_PATH . 'admin/view/checkin/diagnostic/index.html', [
    'auth'=>$auth, 'userId'=>5,
    'policies'=>[['user_id'=>5, 'username'=>$hostile, 'enabled_until'=>time() + 3600]],
    'reports'=>[['user_id'=>5, 'app_version'=>'2', 'device'=>$hostile, 'content'=>$hostile . "\nevent", 'createtime'=>time()]],
]);
$html = ob_get_clean();
if (strpos($html, $hostile) !== false || strpos($html, '&lt;script&gt;') === false || strpos($html, 'diagnostic-policy') === false) throw new RuntimeException('Unsafe or missing diagnostics view');
foreach (glob($cache . '*') as $file) unlink($file);
rmdir($cache);
echo "PASS: real diagnostics template renders and escapes log content\n";
