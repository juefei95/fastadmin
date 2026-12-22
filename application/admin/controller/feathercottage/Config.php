<?php
namespace app\admin\controller\feathercottage;

class Config extends \app\admin\controller\Addon
{
    public function _initialize()
    {
        if ($this->request->action() !== 'index') {
            abort(404);
        }
        parent::_initialize();
    }

    public function index()
    {
        $credentials = \addons\feathercottage\library\WechatCredentials::read();
        $this->view->assign('miniappAppId',$credentials['appid']);
        $this->view->assign('miniappConfigured',!empty($credentials['secret']));
        return parent::config('feathercottage');
    }

}
