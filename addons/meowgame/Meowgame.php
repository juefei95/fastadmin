<?php
namespace addons\meowgame;

use app\common\library\Menu;
use think\Addons;

class Meowgame extends Addons
{
    public function install()
    {
        Menu::create([['name' => 'meowgame', 'title' => '喵喵大发现', 'icon' => 'fa fa-gamepad', 'sublist' => [
            ['name' => 'meow_player', 'title' => '游戏玩家', 'icon' => 'fa fa-users', 'sublist' => [
                ['name' => 'meow_player/index', 'title' => '查看'],
            ]],
            ['name' => 'meow_progress', 'title' => '玩家通关记录', 'icon' => 'fa fa-trophy', 'sublist' => [
                ['name' => 'meow_progress/index', 'title' => '查看'],
            ]],
            ['name' => 'meowgame/config', 'title' => '游戏配置', 'icon' => 'fa fa-cog', 'ismenu' => 1, 'url' => 'addon/config?name=meowgame', 'menutype' => 'dialog'],
        ]]]);
        return true;
    }

    public function uninstall() { Menu::delete('meowgame'); return true; }
    public function enable()
    {
        if (!Menu::enable('meowgame')) $this->install();
        return true;
    }
    public function disable() { Menu::disable('meowgame'); return true; }
}
