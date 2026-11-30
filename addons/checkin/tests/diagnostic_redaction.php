<?php
require dirname(__DIR__) . '/library/Diagnostics.php';
use addons\checkin\library\Diagnostics;
function same($expected, $actual) { if ($expected !== $actual) throw new RuntimeException('Diagnostic redaction mismatch'); }
$raw = 'username=alice account=alice phone=13812345678 email=alice@example.com latitude=31.230416 longitude=121.473701 Location[gps 31.2,121.4 hAcc=10] appId=1234567 client_id=public-client requestId=0123456789abcdef0123456789abcdef code=907135000';
same($raw, Diagnostics::clean($raw));
same("error\r\n" . str_repeat('a', 8000), Diagnostics::clean("error\r\n" . str_repeat('a', 8000)));
same('https://example.com/path?token=[REDACTED]&lat=31.230416&code=42#result', Diagnostics::clean('https://example.com/path?token=hidden&lat=31.230416&code=42#result'));
same('https://alice:[REDACTED]@example.com/path', Diagnostics::clean('https://alice:secret@example.com/path'));
same('Authorization: [REDACTED]', Diagnostics::clean('Authorization: Bearer secret-value'));
same('Authorization: [REDACTED]', Diagnostics::clean('Authorization: Basic dXNlcjpwYXNz'));
same('jwt [REDACTED]', Diagnostics::clean('jwt eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.signature'));
same('{"token":[REDACTED], "password":[REDACTED], "username":"alice"}', Diagnostics::clean('{"token":"abc", "password":"a\\"b", "username":"alice"}'));
same("before\n[REDACTED]\nafter", Diagnostics::clean("before\n-----BEGIN PRIVATE KEY-----\nSENSITIVEKEY\n-----END PRIVATE KEY-----\nafter"));
foreach (['token','access_token','accessToken','refresh-token','sessionToken','password','db_password','passwd','pwd','apiKey','x-api-key','app_secret','clientSecret','privateKey','signing_key','密码','密钥'] as $name) {
    same($name . '=[REDACTED]', Diagnostics::clean($name . '=sensitive-value'));
}
echo "PASS: credentials hidden; accounts, locations, URLs, identifiers, long text and line breaks preserved\n";
