# 通用钱包插件

钱包插件只负责账户、币种、余额与流水，不包含打卡或微信业务。余额为整数最小单位，当前币种 `coin` 表示金币。以后如需购买，可使用 `type=purchase`，并传入订单的 `source_type` 和 `source_id` 防止重复记账。

业务代码在 `Db::transaction()` 内调用 `\addons\wallet\library\Wallet::change($userId, $amount, $type, $memo, $currency, $sourceType, $sourceId)`。正数入账，负数扣费；余额不足会抛异常。交易记录和业务记录应在同一事务内提交。用户可通过 `/addons/wallet/api/balance` 与 `/addons/wallet/api/ledger` 查看自己的余额和流水，接口需要 FastAdmin 用户 token。

后台主菜单“钱包管理”下有“会员钱包”和“钱包流水”两个子菜单。会员钱包可按用户 ID 增减金币并填写原因，调整会写入 `admin_adjust` 流水。钱包流水可按会员、币种、类型筛选并分页。钱包插件安装时会创建 `wallet_account` 和 `wallet_ledger` 表。

会员新增时，插件通过注册钩子和会员模型新增事件创建零余额金币账户；会员删除时，通过删除钩子和模型删除事件清理该会员的钱包账户及流水。重复触发是幂等的。插件必须处于启用状态，钩子配置须随插件启用刷新。

从旧版本转换：先备份数据库，在 PHP 容器中运行 `php addons/wallet/migrate.php` 预览，再运行 `php addons/wallet/migrate.php --apply`。脚本将 `fa_user.score` 和 `fa_user_score_log` 复制到钱包表，不删除旧数据；再次运行不会重复复制。只迁移仍存在的会员，已删除会员的孤儿流水保留在旧表。

打卡插件依赖本插件和第三方登录插件；它的转换脚本另见 `addons/checkin/README.md`。

类型统计：后台钱包流水页点击“近7天统计”时，才会按当前用户 ID、币种和类型筛选实时汇总最近 7 天（北京时间，含今天）的流水；进入页面不会计算。弹窗默认展示每日流水笔数，可切换金币净变动及已返回的类型，无需重新请求。关闭后再次打开重新查询，不新增统计表、不保存统计结果，也没有定时任务。统计复用 `wallet/account/ledger?statistics=1`，与流水列表共用后台权限，统计范围不受分页影响。虚拟定位的三小时免费复用不产生流水，因此不计入流水笔数；此功能不是接口调用次数统计。直接覆盖代码时，需同步插件内与站点目录的控制器、视图和 JavaScript 文件。

统计验证：`php addons/wallet/tests/ledger_statistics_controller.php` 检查按需触发和筛选；`php addons/wallet/tests/ledger_statistics_database.php` 在配置的数据库中写入隔离样例并全部回滚，不修改表结构；`node --test tests/wallet-statistics.test.js` 使用安装了 Playwright Chromium 的环境验证实际模板、jQuery 和 Bootstrap 弹窗交互。

今日统计：流水页“今日统计”按钮使用同一接口并传 `period=today`，只查询北京时间今天 00:00:00 至本次查询时刻的流水；省略 `period` 或传 `week` 保持最近 7 天统计。两种统计均点击时计算，失败重试保留原统计范围，不新增表或定时任务。今日模式只展示一个日期列，仍支持笔数、金币净变动和类型切换。

App 版本：钱包流水仅新增一个可空字段 `app_version varchar(32)`。从 2.0.2 起，通过后台升级或重新启用钱包插件时会自动补齐该字段；重复安装到已有数据库也会检查补齐，新安装由 install.sql 创建。仅补字段，不修改已有余额或流水。直接覆盖代码而不经过插件生命周期时，仍需先执行 `php addons/wallet/app_version_schema.php --apply`；重复执行不会修改现有记录。虚拟定位请求可传 `app_version`，扣费时作为快照写入；省略或格式无效时记录 NULL，不影响旧客户端扣费。后台“App 版本”列对未上报的虚拟定位记录显示“未知”，其他类型显示“—”。三小时内免重复扣费时不新增流水，也不修改原版本。插件包与站点目录的后台控制器、视图需同步更新。回归验证：`php addons/wallet/tests/upgrade.php`；数据库集成验证：`php addons/wallet/tests/app_version.php`，测试数据全部回滚。
