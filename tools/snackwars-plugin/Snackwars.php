<?php
namespace addons\snackwars;

use app\common\library\Menu;
use think\Addons;
use think\Db;

class Snackwars extends Addons
{
    public function install()
    {
        $root = Db::name('auth_rule')->where('name', 'snackwars')->find();
        if ($root || Db::name('auth_rule')->where('name', 'in', ['snackwars/index','snackwars/config'])->find()) throw new \Exception('已存在零食战争菜单，请先备份并处理原有安装');
        Menu::create([['name'=>'snackwars', 'title'=>'零食战争', 'icon'=>'fa fa-gamepad', 'sublist'=>[
            ['name'=>'snackwars/index', 'title'=>'玩家存档', 'icon'=>'fa fa-users', 'ismenu'=>1],
            ['name'=>'snackwars/config', 'title'=>'游戏配置', 'icon'=>'fa fa-cog', 'ismenu'=>1],
        ]]]);
        return true;
    }
    public function uninstall() { Menu::delete('snackwars'); return true; }
    public function enable() { Menu::enable('snackwars'); return true; }
    public function disable() { Menu::disable('snackwars'); return true; }
}
