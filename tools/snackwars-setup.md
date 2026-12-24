# 零食战争云存档部署

本接口独立于其他游戏，不修改其他游戏的登录绑定。部署前备份数据库，确认配置的小游戏 AppID 与前端项目一致。

1. 在 MySQL 数据库执行 `tools/snackwars.sql` 和 `tools/snackwars-profile.sql`，将 `__PREFIX__` 替换为实际表前缀，例如 `fa_`。脚本用于首次建表；如果已执行过早期草稿，`CREATE TABLE IF NOT EXISTS` 不会升级旧表，需要先备份并手动迁移缺失字段，不要直接删除现有数据。
2. 在后台“插件管理 → 第三方登录 → 配置”填写“零食战争 AppID”和“零食战争 AppSecret”。两项均留空时，后端读取 `.env` 的 `[snackwars]` 中 `appid` 和 `secret`；只填写其中一项会拒绝登录。插件配置文件 `addons/third/config.php` 被 Git 忽略，部署到其他服务器时需要在服务器上的第三方登录插件配置中补充这两个配置项，再在后台填写。密钥仅留在服务器，勿提交仓库或放入前端。
3. PHP 需启用 cURL、OpenSSL 和 MySQL PDO 扩展，服务器需能访问微信登录接口，并配置有效 HTTPS。确保 FastAdmin 路由可访问 `/api/snackwars/login`、`/api/snackwars/state`、`/api/snackwars/save`。
4. 前端 `cloud-config.js` 填写 HTTPS 根地址，在微信公众平台配置 request 合法域名。使用微信开发者工具与真机验证微信登录、不同账号隔离、存档恢复和重连。

本地不连接数据库的控制器契约测试：`php -n tests/snackwars.php`。该测试使用模拟的微信接口与数据库，不能替代真实 MySQL 和微信端到端验证。
