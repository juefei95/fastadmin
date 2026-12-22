<?php
namespace addons\feathercottage\controller;

use addons\feathercottage\library\Settings;
use app\common\controller\Api;

class Config extends Api
{
    protected $noNeedLogin = ['index'];
    protected $noNeedRight = ['index'];

    public function index()
    {
        $data = array_diff_key(Settings::read(),array_flip(['moderation','publishLimit','commentLimit']));
        $this->success('', $data, 1, 'json', ['Cache-Control'=>'no-store']);
    }
}
