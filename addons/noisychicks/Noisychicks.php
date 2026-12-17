<?php
namespace addons\noisychicks;

use app\common\library\Menu;
use think\Addons;

class Noisychicks extends Addons
{
    public function install()
    {
        \addons\noisychicks\library\GameLogin::requireThird();
        Menu::create([['name' => 'noisychicks', 'title' => '这群小鸡有点吵', 'icon' => 'fa fa-gamepad', 'sublist' => [
            ['name' => 'noisy_player', 'title' => '游戏玩家', 'icon' => 'fa fa-users', 'sublist' => [
                ['name' => 'noisy_player/index', 'title' => '查看'],
            ]],
            ['name' => 'noisy_score', 'title' => '玩家记录', 'icon' => 'fa fa-list-ol', 'sublist' => [
                ['name' => 'noisy_score/index', 'title' => '查看'],
            ]],
            ['name' => 'noisychicks/config', 'title' => '游戏配置', 'icon' => 'fa fa-cog', 'ismenu' => 1, 'url' => 'addon/config?name=noisychicks', 'menutype' => 'dialog'],
        ]]]);
        return true;
    }
    public function enable()
    {
        \addons\noisychicks\library\GameLogin::requireThird();
        if (!Menu::enable('noisychicks')) { $this->install(); return true; }
        foreach ([
            ['name' => 'noisy_score', 'title' => '玩家记录', 'icon' => 'fa fa-list-ol', 'sublist' => [['name' => 'noisy_score/index', 'title' => '查看']]],
            ['name' => 'noisychicks/config', 'title' => '游戏配置', 'icon' => 'fa fa-cog', 'ismenu' => 1, 'url' => 'addon/config?name=noisychicks', 'menutype' => 'dialog'],
        ] as $rule) {
            $existing = \app\admin\model\AuthRule::getByName($rule['name']);
            if (!$existing) Menu::create([$rule], 'noisychicks');
            else $existing->save(['title' => $rule['title']]);
        }
        return true;
    }
    public function disable() { Menu::disable('noisychicks'); return true; }
    public function uninstall() { Menu::delete('noisychicks'); return true; }
}
