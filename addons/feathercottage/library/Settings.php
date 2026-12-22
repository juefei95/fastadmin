<?php
namespace addons\feathercottage\library;

class Settings
{
    public static function read()
    {
        $values = [];
        foreach (include dirname(__DIR__).'/settings.php' as $field) {
            if (!in_array($field['name'],['miniappAppId','miniappSecret'],true)) {
                $values[$field['name']] = $field['value'];
            }
        }
        $values = array_replace($values, array_intersect_key(get_addon_config('feathercottage'), $values));
        foreach (['enabled','gallery','publish','comment','like','moderation','prompt'] as $key) {
            $values[$key] = (bool)$values[$key];
        }
        foreach (['publishLimit','commentLimit'] as $key) {
            $values[$key] = max(1,min(100,(int)$values[$key]));
        }
        return $values;
    }

    public static function guard($operation)
    {
        $settings = self::read();
        if (!$settings['enabled']) {
            throw new \DomainException($settings['maintenance']);
        }
        if ($operation==='profile') {
            return;
        }
        if (!$settings['gallery']) {
            throw new \DomainException('作品榜暂未开放');
        }
        $messages = ['publish'=>'暂时无法发布作品','comment'=>'暂时无法发表评论','like'=>'暂时无法点赞'];
        if (isset($messages[$operation]) && !$settings[$operation]) {
            throw new \DomainException($messages[$operation]);
        }
    }
}
