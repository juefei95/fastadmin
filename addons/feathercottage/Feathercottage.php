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

    public function upgrade()
    {
        if (!$this->install()) {
            throw new \think\Exception('更新羽邻小屋菜单失败');
        }
        Menu::disable('feathercottage');
        return true;
    }

    public function config($name, $fields)
    {
        $request = request();
        $token = $request->post('__token__');
        if (!\think\Validate::make()->check(['__token__'=>$token], ['__token__'=>'require|token'])) {
            $request->token();
            throw new \think\Exception(__('Token verification error'));
        }
        $request->token();
        $credentials = \addons\feathercottage\library\WechatCredentials::prepare($fields);
        if ($credentials !== null) {
            \addons\feathercottage\library\WechatCredentials::save($credentials);
        }
    }

    private static function menus()
    {
        $children = [];
        foreach (['config'=>['游戏配置','cog'],'player'=>['游戏玩家','users'],'work'=>['作品管理','picture-o'],
                  'comment'=>['评论管理','comments'],'like'=>['点赞记录','thumbs-up']] as $key=>$item) {
            $name = 'feathercottage/'.$key;
            $actions = [['name'=>$name.'/index','title'=>'查看']];
            if (in_array($key,['work','comment'])) {
                $actions[] = ['name'=>$name.'/moderate','title'=>$key==='work'?'下架 / 恢复':'隐藏 / 恢复'];
            }
            $children[] = ['name'=>$name,'title'=>$item[0],'icon'=>'fa fa-'.$item[1],'weigh'=>$key==='config'?100:0,'sublist'=>$actions];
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
