<?php
namespace addons\meowgame;

use app\common\library\Menu;
use think\Addons;

class Meowgame extends Addons
{
    public function install()
    {
        Menu::create([['name' => 'meow_player', 'title' => '游戏玩家', 'icon' => 'fa fa-users', 'sublist' => [
            ['name' => 'meow_player/index', 'title' => '查看'],
        ]]]);
        return true;
    }

    public function uninstall() { Menu::delete('meow_player'); return true; }
    public function enable() { Menu::enable('meow_player'); return true; }
    public function disable() { Menu::disable('meow_player'); return true; }
}
