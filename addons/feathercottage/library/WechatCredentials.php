<?php
namespace addons\feathercottage\library;

use think\Env;
use think\Exception;

class WechatCredentials
{
    private const DEFAULT_APP_ID = 'wx3898ea80da8e932a';
    private const STORE = '.feathercottage-wechat.json';

    public static function read()
    {
        $path = ROOT_PATH.self::STORE;
        if (is_file($path)) {
            $stored = json_decode((string)file_get_contents($path), true);
            if (!is_array($stored) || empty($stored['appid']) || empty($stored['secret'])) {
                throw new Exception('羽邻小屋微信配置文件无法读取');
            }
            return $stored;
        }
        return [
            'appid' => Env::get('third.miniapp_id', self::DEFAULT_APP_ID),
            'secret' => Env::get('third.miniapp_secret', ''),
        ];
    }

    public static function prepare(&$fields)
    {
        $submitted = [];
        foreach ($fields as &$field) {
            if ($field['name'] === 'miniappAppId' || $field['name'] === 'miniappSecret') {
                $submitted[$field['name']] = trim((string)$field['value']);
                // 插件配置只保存空的表单字段，密钥不会出现在模板或插件 ZIP 中。
                $field['value'] = '';
            }
        }
        unset($field);
        $existing = self::read();
        $appid = $submitted['miniappAppId'] ?? '';
        $secret = $submitted['miniappSecret'] ?? '';
        if ($appid === '' && $secret === '') {
            return null;
        }
        if ($secret === '') {
            if ($appid === $existing['appid']) {
                return null;
            }
            throw new Exception('更换小游戏 AppID 时，请同时填写该小游戏的 AppSecret');
        }
        $appid = $appid ?: $existing['appid'];
        if (!preg_match('/^wx[a-f0-9]{16}$/iD', $appid) || !preg_match('/^[a-f0-9]{32}$/iD', $secret)) {
            throw new Exception('小游戏 AppID 或 AppSecret 格式不正确');
        }
        return compact('appid', 'secret');
    }

    public static function save(array $credentials)
    {
        // 保存在 FastAdmin 根目录下，位于 public 和插件打包目录之外。
        $tmp = tempnam(ROOT_PATH, '.feather-wechat-');
        if ($tmp === false) {
            throw new Exception('FastAdmin 根目录不可写，无法保存微信配置');
        }
        try {
            if (DIRECTORY_SEPARATOR !== '\\' && !chmod($tmp, 0600)) {
                throw new Exception('无法设置微信配置文件权限');
            }
            $json = json_encode($credentials);
            if (file_put_contents($tmp, $json, LOCK_EX) !== strlen($json) || !rename($tmp, ROOT_PATH.self::STORE)) {
                throw new Exception('写入羽邻小屋微信配置失败');
            }
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }
}
