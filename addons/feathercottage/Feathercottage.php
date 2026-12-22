<?php

namespace addons\feathercottage;

use app\common\library\Menu;
use think\Addons;

class Feathercottage extends Addons
{
    public function install()
    {
        return Menu::upgrade('feathercottage', self::menus());
    }

    private static function menus()
    {
        $children = [];
        foreach (['player'=>['游戏玩家','users'],'work'=>['作品管理','picture-o'],
                  'comment'=>['评论管理','comments'],'like'=>['点赞记录','thumbs-up']] as $key=>$item) {
            $name = 'feathercottage/'.$key;
            $actions = [['name'=>$name.'/index','title'=>'查看']];
            if (in_array($key,['work','comment'])) {
                $actions[] = ['name'=>$name.'/moderate','title'=>$key==='work'?'下架 / 恢复':'隐藏 / 恢复'];
            }
            $children[] = ['name'=>$name,'title'=>$item[0],'icon'=>'fa fa-'.$item[1],'sublist'=>$actions];
        }
        return [['name'=>'feathercottage','title'=>'羽邻小屋','icon'=>'fa fa-home','sublist'=>$children]];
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
