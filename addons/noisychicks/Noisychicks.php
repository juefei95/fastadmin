<?php
namespace addons\noisychicks;

use app\common\library\Menu;
use think\Addons;

class Noisychicks extends Addons
{
    public function install()
    {
        Menu::create([['name' => 'noisychicks', 'title' => '这群小鸡有点吵', 'icon' => 'fa fa-gamepad', 'sublist' => [
            ['name' => 'noisy_player', 'title' => '游戏玩家', 'icon' => 'fa fa-users', 'sublist' => [
                ['name' => 'noisy_player/index', 'title' => '查看'],
            ]],
        ]]]);
        return true;
    }
    public function enable() { if (!Menu::enable('noisychicks')) $this->install(); return true; }
    public function disable() { Menu::disable('noisychicks'); return true; }
    public function uninstall() { Menu::delete('noisychicks'); return true; }
}
