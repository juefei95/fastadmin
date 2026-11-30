<?php
namespace addons\checkin\library;

use think\Db;

/** Authenticated, temporary diagnostics; never accepts a client-supplied user ID. */
class Diagnostics
{
    const MAX_BYTES = 65536;
    const RETENTION_SECONDS = 604800;

    public static function config($userId)
    {
        $row = Db::name('checkin_diagnostic_policy')->where('user_id', $userId)->find();
        $ttl = $row ? max(0, min(86400, (int)$row['enabled_until'] - time())) : 0;
        return ['enabled' => $ttl > 0, 'expires_in' => $ttl];
    }

    public static function validateBatch($batchId, $version, $device, $content)
    {
        if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $batchId)
            || strlen($version) > 128 || strlen($device) > 256 || $content === '' || strlen($content) > self::MAX_BYTES
            || !preg_match('//u', $content) || strpos($content, "\0") !== false) {
            throw new \InvalidArgumentException('诊断日志格式或大小无效');
        }
    }

    public static function clean($text)
    {
        $credential = <<<'REGEX'
~(?<![a-z0-9_-])(["']?(?:(?:[a-z0-9]+[_-])*(?:token|password|passwd|pwd|secret|key)|(?:access|refresh|id|auth|session|user|csrf)token|authorization|(?:api|private|signing)key|(?:client|app|api)secret|密码|密钥)["']?[ \t]*[:=][ \t]*)(?:(?:Bearer|Basic)[ \t]+)?(?:"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|[^\s,;}&?#"']+)~iu
REGEX;
        $text = preg_replace('~-----BEGIN (?:[A-Z]+ )?PRIVATE KEY-----[\s\S]*?-----END (?:[A-Z]+ )?PRIVATE KEY-----~', '[REDACTED]', $text);
        $text = preg_replace_callback($credential, function ($match) { return $match[1] . '[REDACTED]'; }, $text);
        $text = preg_replace_callback('~(https?://[^\s/@:]+:)[^\s/@]+(@)~i', function ($match) { return $match[1] . '[REDACTED]' . $match[2]; }, $text);
        return preg_replace('~\beyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\b~', '[REDACTED]', $text);
    }

    public static function receive($userId, $batchId, $version, $device, $content)
    {
        self::validateBatch($batchId, $version, $device, $content);
        return Db::transaction(function () use ($userId, $batchId, $version, $device, $content) {
            $now = time();
            // Serialize quota checks and deduplication across this user's devices.
            $policy = Db::name('checkin_diagnostic_policy')->where('user_id', $userId)->lock(true)->find();
            if (!$policy || (int)$policy['enabled_until'] <= $now) return ['accepted' => false, 'enabled' => false];
            if (Db::name('checkin_diagnostic_report')->where('user_id', $userId)->where('batch_id', $batchId)->find()) {
                return ['accepted' => true, 'enabled' => true];
            }
            $count = (int)$policy['window_start'] > $now - 3600 ? (int)$policy['report_count'] : 0;
            if ($count >= 60 || (int)$policy['last_report_at'] > $now - 10) throw new \RuntimeException('诊断上报过于频繁');
            Db::name('checkin_diagnostic_report')->insert([
                'user_id' => $userId, 'batch_id' => $batchId, 'app_version' => self::clean($version),
                'device' => self::clean($device), 'content' => self::clean($content), 'createtime' => $now,
            ]);
            Db::name('checkin_diagnostic_policy')->where('user_id', $userId)->update([
                'window_start' => $count ? $policy['window_start'] : $now,
                'report_count' => $count + 1, 'last_report_at' => $now,
            ]);
            // Bound storage even when no scheduled cleanup job is installed.
            $ids = Db::name('checkin_diagnostic_report')->where('user_id', $userId)->order('id desc')->limit(20)->column('id');
            Db::name('checkin_diagnostic_report')->where('user_id', $userId)->where('id', 'not in', $ids)->delete();
            Db::name('checkin_diagnostic_report')->where('createtime', '<', $now - self::RETENTION_SECONDS)->delete();
            return ['accepted' => true, 'enabled' => true];
        });
    }
}
