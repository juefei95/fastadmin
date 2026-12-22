<?php
namespace addons\feathercottage\controller;

use addons\feathercottage\library\Endpoint;
use addons\feathercottage\library\Profile as MemberProfile;

class Profile extends Endpoint
{
    public function index()
    {
        $this->run(function () {
            return MemberProfile::current($this->uid);
        },true,'profile');
    }

    public function sync()
    {
        $this->run(function ($data) {
            return MemberProfile::sync($this->uid,$this->auth->getToken(),$data);
        },true,'profile');
    }
}
