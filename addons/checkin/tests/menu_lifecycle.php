<?php
namespace think { class Addons {} }
namespace addons\checkin\library {
    class Schema {
        public static $calls = [];
        public static $fail = false;
        public static function ensure($addon = 'checkin') { self::$calls[] = $addon; if (self::$fail) throw new \RuntimeException('schema failure'); }
    }
}
namespace app\admin\model { class AuthRule { public static function getByName($name) { return isset(\app\common\library\Menu::$rules[$name]) ? ['name' => $name, 'ismenu' => 1, 'title' => $name === 'checkinlegacy' ? '旧版打卡签到管理' : '打卡签到管理'] : null; } } }
namespace app\common\library {
    class Menu {
        public static $rules = [];
        public static function create($menu, $parent = 0) {
            foreach ($menu as $item) {
                if (isset(self::$rules[$item['name']])) throw new \RuntimeException('duplicate menu: ' . $item['name']);
                self::$rules[$item['name']] = true;
                if (!empty($item['sublist'])) self::create($item['sublist']);
            }
        }
        public static function upgrade($name, $menu) {
            foreach ($menu as $item) {
                self::$rules[$item['name']] = true;
                if (!empty($item['sublist'])) self::upgrade($name, $item['sublist']);
            }
            return true;
        }
        public static function enable($name) { foreach (self::$rules as $key => $value) if ($key === $name || strpos($key, $name . '/') === 0) self::$rules[$key] = true; return true; }
        public static function disable($name) { foreach (self::$rules as $key => $value) if ($key === $name || strpos($key, $name . '/') === 0) self::$rules[$key] = false; return true; }
        public static function refresh($name) { return true; }
    }
}
namespace {
    require dirname(__DIR__) . '/Checkin.php';
    require dirname(__DIR__, 2) . '/checkinlegacy/Checkinlegacy.php';
    $plugin = new \addons\checkin\Checkin();
    try {
        $plugin->install();
        if (\addons\checkin\library\Schema::$calls !== ['checkin']) throw new \RuntimeException('install skipped schema repair');
        $plugin->upgrade();
        foreach (['checkin/tutorial/index', 'checkin/tutorial/upload'] as $rule) {
            if (empty(\app\common\library\Menu::$rules[$rule])) throw new \RuntimeException('missing tutorial rule on install: ' . $rule);
        }
        unset(\app\common\library\Menu::$rules['checkin/tutorial/index'], \app\common\library\Menu::$rules['checkin/tutorial/upload']);
        $plugin->enable();
        if (count(\addons\checkin\library\Schema::$calls) !== 3) throw new \RuntimeException('upgrade or enable skipped schema repair');
        foreach (['checkin/tutorial/index', 'checkin/tutorial/upload'] as $rule) {
            if (empty(\app\common\library\Menu::$rules[$rule])) throw new \RuntimeException('missing tutorial rule on upgrade: ' . $rule);
        }
        $plugin->disable();
        $plugin->enable();
        unset(\app\common\library\Menu::$rules['checkin/user/index']);
        $plugin->disable();
        $plugin->enable();
        if (empty(\app\common\library\Menu::$rules['checkin/user/index'])) throw new \RuntimeException('missing user menu');
        unset(\app\common\library\Menu::$rules['checkin/config']);
        $plugin->enable();
        if (empty(\app\common\library\Menu::$rules['checkin/config'])) throw new \RuntimeException('missing config menu');
        unset(\app\common\library\Menu::$rules['checkin/diagnostic/index'], \app\common\library\Menu::$rules['checkin/diagnostic/save']);
        $plugin->enable();
        if (empty(\app\common\library\Menu::$rules['checkin/diagnostic/index']) || empty(\app\common\library\Menu::$rules['checkin/diagnostic/save'])) throw new \RuntimeException('missing diagnostics permissions');
        foreach (\app\common\library\Menu::$rules as $enabled) if (!$enabled) throw new \RuntimeException('menu remained disabled');
        $plugin->disable();
        $plugin->enable();
        $legacy = new \addons\checkinlegacy\Checkinlegacy();
        $legacy->install(); $legacy->upgrade(); $legacy->disable(); $legacy->enable();
        if (array_slice(\addons\checkin\library\Schema::$calls, -3) !== ['checkinlegacy', 'checkinlegacy', 'checkinlegacy']) throw new \RuntimeException('legacy lifecycle skipped schema repair');
        if (empty(\app\common\library\Menu::$rules['checkinlegacy/config'])) throw new \RuntimeException('missing legacy config menu on install');
        unset(\app\common\library\Menu::$rules['checkinlegacy/config']);
        $legacy->upgrade();
        if (empty(\app\common\library\Menu::$rules['checkinlegacy/config'])) throw new \RuntimeException('upgrade did not repair legacy config menu');
        unset(\app\common\library\Menu::$rules['checkinlegacy/config']);
        $legacy->disable(); $legacy->enable(); $legacy->enable();
        if (empty(\app\common\library\Menu::$rules['checkinlegacy/config'])) throw new \RuntimeException('enable did not repair legacy config menu');
        $configMenu = new \ReflectionMethod($legacy, 'configMenu');
        $configMenu->setAccessible(true);
        $rule = $configMenu->invoke(null);
        if ($rule['url'] !== 'addon/config?name=checkinlegacy' || $rule['menutype'] !== 'dialog') throw new \RuntimeException('legacy config menu targets the wrong plugin');
        foreach ([[$plugin, 'checkin'], [$legacy, 'checkinlegacy']] as [$instance, $name]) {
            $instance->disable();
            \addons\checkin\library\Schema::$fail = true;
            try { $instance->enable(); throw new \RuntimeException('schema error was swallowed'); }
            catch (\RuntimeException $e) { if ($e->getMessage() !== 'schema failure') throw $e; }
            if (\app\common\library\Menu::$rules[$name]) throw new \RuntimeException('plugin enabled after failed schema repair');
            \addons\checkin\library\Schema::$fail = false;
            $instance->enable();
        }
        echo "PASS: repeated disable/enable and schema hooks for both plugins\n";
    } catch (\Throwable $e) {
        fwrite(STDERR, "FAIL: " . $e->getMessage() . "\n");
        exit(1);
    }
}
