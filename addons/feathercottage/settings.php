<?php

$groups = [
    '基础配置' => [
        'gameName' => ['游戏名称', 'string', '羽邻小屋', 'required;length(1~12)'],
        'enabled' => ['游戏开放', 'switch', '1'],
        'maintenance' => ['维护提示', 'string', '游戏维护中，请稍后再试', 'required;length(1~80)'],
        'imageBase' => ['图片资源地址', 'string', ''],
        'audioBase' => ['音频资源地址', 'string', ''],
        'version' => ['资源版本号', 'string', '1.0.0', 'required;length(1~32)'],
    ],
    '作品榜配置' => [
        'gallery' => ['作品榜', 'switch', '1'],
        'publish' => ['发布作品', 'switch', '1'],
        'comment' => ['发表评论', 'switch', '1'],
        'like' => ['点赞', 'switch', '1'],
        'publishLimit' => ['每分钟发布上限', 'number', '3', 'required;integer;range(1~100)'],
        'commentLimit' => ['每分钟评论上限', 'number', '8', 'required;integer;range(1~100)'],
        'moderation' => ['作品及评论内容检测', 'switch', '1'],
    ],
    '登录配置' => [
        'miniappAppId' => ['小游戏 AppID', 'string', ''],
        'miniappSecret' => ['小游戏 AppSecret', 'password', ''],
        'prompt' => ['启动时提示授权头像昵称', 'switch', '1'],
        'prefix' => ['默认玩家昵称前缀', 'string', '小鸟玩家', 'required;length(1~16)'],
        'defaultAvatar' => ['默认玩家头像地址', 'string', ''],
    ],
];
$config = [];
foreach ($groups as $group => $fields) {
    foreach ($fields as $name => $field) {
        $config[] = [
            'name' => $name, 'title' => $field[0], 'type' => $field[1],
            'value' => $field[2], 'rule' => $field[3] ?? '', 'group' => $group,
            'tip' => in_array($name, ['imageBase','audioBase','defaultAvatar'], true)
                ? '填写 HTTPS 地址，留空使用默认资源' : '',
            'content' => [], 'msg' => '', 'ok' => '',
            'extend' => $name==='miniappSecret'?'autocomplete="new-password"':'',
        ];
    }
}
return $config;
