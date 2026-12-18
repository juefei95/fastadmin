<?php

namespace addons\feathercottage;

use app\common\library\Menu;
use think\Addons;

class Feathercottage extends Addons
{
    public function install()
    {
        Menu::create([[
            'name' => 'feathercottage', 'title' => '羽邻小屋', 'icon' => 'fa fa-home',
            'sublist' => [[
                'name' => 'feathercottage/player', 'title' => '游戏玩家', 'icon' => 'fa fa-users',
                'sublist' => [['name' => 'feathercottage/player/index', 'title' => '查看']]
            ]]
        ]]);
        return true;
    }

    public function enable()
    {
        Menu::enable('feathercottage');
        return true;
    }

    public function disable()
    {
        Menu::disable('feathercottage');
        return true;
    }

    public function uninstall()
    {
        Menu::delete('feathercottage');
        return true;
    }
}
