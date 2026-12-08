<?php

return array (
  0 => 
  array (
    'name' => 'wxapp_appid',
    'title' => '旧小程序 AppID',
    'type' => 'string',
    'value' => '',
    'content' => 
    array (
    ),
    'rule' => 'required',
    'msg' => '',
    'tip' => '',
    'ok' => '',
    'extend' => '',
  ),
  1 => 
  array (
    'name' => 'wxapp_secret',
    'title' => '旧小程序 AppSecret',
    'type' => 'password',
    'value' => '',
    'content' => 
    array (
    ),
    'rule' => 'required',
    'msg' => '',
    'tip' => '',
    'ok' => '',
    'extend' => '',
  ),
  2 =>
  array (
    'name' => 'initial_coin',
    'title' => '新会员初始金币',
    'type' => 'number',
    'value' => '5',
    'content' => array (),
    'rule' => 'required;integer;range(0~1000000)',
    'msg' => '',
    'tip' => '仅首次注册生效，重复登录不再赠送',
    'ok' => '',
    'extend' => 'min="0" max="1000000" step="1"',
    'group' => '金币奖励',
  ),
  3 =>
  array (
    'name' => 'weekday_reward',
    'title' => '工作日签到金币',
    'type' => 'number',
    'value' => '1',
    'content' => array (),
    'rule' => 'required;integer;range(1~1000000)',
    'msg' => '',
    'tip' => '周一至周五，指定节日除外',
    'ok' => '',
    'extend' => 'min="1" max="1000000" step="1"',
    'group' => '金币奖励',
  ),
  4 =>
  array (
    'name' => 'weekend_reward',
    'title' => '周末签到金币',
    'type' => 'number',
    'value' => '2',
    'content' => array (),
    'rule' => 'required;integer;range(1~1000000)',
    'msg' => '',
    'tip' => '周六、周日，指定节日除外',
    'ok' => '',
    'extend' => 'min="1" max="1000000" step="1"',
    'group' => '金币奖励',
  ),
  5 =>
  array (
    'name' => 'holiday_reward',
    'title' => '指定节日签到金币',
    'type' => 'number',
    'value' => '3',
    'content' => array (),
    'rule' => 'required;integer;range(1~1000000)',
    'msg' => '',
    'tip' => '元旦、春节正月初一至初七、劳动节、国庆节',
    'ok' => '',
    'extend' => 'min="1" max="1000000" step="1"',
    'group' => '金币奖励',
  ),
  6 =>
  array (
    'name' => 'ad_reward',
    'title' => '观看视频奖励金币',
    'type' => 'number',
    'value' => '1',
    'content' => array (),
    'rule' => 'required;integer;range(1~1000000)',
    'msg' => '',
    'tip' => '每次完整观看视频后发放，由服务端决定金额',
    'ok' => '',
    'extend' => 'min="1" max="1000000" step="1"',
    'group' => '金币奖励',
  ),
  7 =>
  array (
    'name' => 'invite_reward',
    'title' => '邀请好友奖励金币',
    'type' => 'number',
    'value' => '1',
    'content' => array (),
    'rule' => 'required;integer;range(1~1000000)',
    'msg' => '',
    'tip' => '好友首次打开并登录后发给邀请人，每个受邀会员只奖励一次',
    'ok' => '',
    'extend' => 'min="1" max="1000000" step="1"',
    'group' => '金币奖励',
  ),
);
