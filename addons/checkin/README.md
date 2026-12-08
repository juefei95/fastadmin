# 打卡插件

从 2.0.8 起，安装、后台升级以及“停用后重新启用”都会自动检查本插件 install.sql 中的表和字段：缺表则创建，缺字段则追加，包括 App 诊断、公告、推广和充值相关表。不删除或覆盖已有数据，不修改已有字段类型，也不自动补建已有表的索引；重新启用时不执行初始化 INSERT，因此不会恢复已删除的默认套餐。数据库补全失败会明确报错并中止启用，不会显示成功。自动结构补全不替代历史业务数据的迁移或补录；下方手工建表脚本可用于旧版本或单独维护。验证：php addons/checkin/tests/menu_lifecycle.php；php addons/checkin/tests/schema_database.php（使用随机前缀隔离表并在结束时清理）。

打卡用户：仅新版小程序绑定的会员会加入 `checkin_user`；首次新版微信登录或使用打卡业务时自动建立关系，后台“打卡签到管理 → 打卡用户”可查询。共用会员状态不等于独立的打卡服务封禁状态。已安装的插件请先运行 `php addons/checkin/migrate_checkin_users.php` 预览已有绑定数量，再运行 `php addons/checkin/migrate_checkin_users.php --apply` 创建表并补录，重复执行不会覆盖已有关系。更新插件时需同步后台控制器和视图，重新启用插件补充菜单；加入时间对历史用户使用第三方绑定创建时间。

会员通过后台或会员接口删除后会同步移除打卡用户关系；签到及充值历史不在此处删除。启用更新后的插件以刷新钩子。历史孤立关系可用 `php addons/checkin/cleanup_orphan_users.php` 预览，确认后添加 `--apply` 清理。

充值套餐管理（开发中）：新安装时创建套餐和订单表；已安装的插件可先运行 `php addons/checkin/recharge_schema.php` 预览，再运行 `php addons/checkin/recharge_schema.php --apply` 升级表结构。已有套餐的名称、价格和排序不会被覆盖，已删除套餐不会重新创建。更新插件时需同步 `application/admin` 下的控制器和视图，并启用插件以创建后台权限菜单。套餐支持名称、金币、优惠价、原价、说明、推荐、状态和排序权重，权重越小越靠前；有订单的套餐不能删除，可改为停用。`GET /addons/checkin/api/rechargepackages` 返回已启用的套餐，金额单位为分。

微信 Native 扫码支付：`POST /addons/checkin/api/createrechargeorder` 需要会员 token 和 `package_id`，接受新版或旧版小程序绑定会员，按服务端套餐价格生成订单，调用 epay 的扫码下单并返回 `order_no` 和 `code_url`；`GET /addons/checkin/api/rechargeorder?order_no=...` 仅查询该会员自己的订单和钱包余额。微信回调为 `POST /addons/checkin/payment/wechatnotify`，验签使用 epay，校验订单中的 AppID、商户号和金额，目前仅支持普通商户。需配置与商户号绑定的 AppID、微信 Native 支付权限及公网 HTTPS 回调；服务器须启用 BCMath。下单超时可能已在微信创建订单，本地订单保留待支付，需要后续查单或人工对账。查询待支付订单时会限频向微信查单并尝试核对到账。真实支付通知、客户端及整个支付流程尚未联调，不能用于收款。

充值订单列表可对待支付微信订单使用“查询微信并核对”：微信确认支付后验证订单身份、金额和流水，再通过原结算事务发放金币；查询失败或支付尚未确认时不修改订单。更新插件时同步插件内充值后台控制器和订单视图，并重新启用插件以添加 `checkin/recharge/verifyorder` 权限；非超级管理员还需分配该权限。查单按订单限频，旧订单缺少支付身份信息时需要人工对账。

待支付微信订单也可在后台点击“关闭订单”：微信确认关闭后更新本地状态；若订单已支付则核对并结算，无法确认时保留订单。更新后重新启用插件添加 `checkin/recharge/closeorder` 权限，非超级管理员需分配该权限。

分享与广告奖励：`POST /addons/checkin/api/todayrewards` 返回今天的签到、广告和邀请奖励；`POST /addons/checkin/api/adreward` 发放广告奖励；`POST /addons/checkin/api/claiminvitation` 按本插件 invite_reward 配置为首次受邀会员的邀请者发放金币。这些逻辑由 `library/RewardService.php` 统一实现，旧接口插件只调用此服务并适配旧响应。

依赖 `wallet` 和 `third` 插件。微信小程序登录通过微信 `code` 获取 OpenID，以 `fa_third` 中的 `platform=wechat`、`apptype=miniapp` 绑定 FastAdmin 会员；首次登录由 `third` 插件创建会员及绑定，后续登录复用绑定。无需在 `fa_user` 增加 `wechatopenid` 字段。金币由钱包插件管理。配置页可设置微信小程序 AppID 与 AppSecret，未设置时兼容原站点配置。新会员初始金币也可在插件配置页设置，默认 5，仅在本小程序首次注册时发放到钱包并记录流水，不改变已有会员余额。

接口：`POST /addons/checkin/api/login` 传微信 `code`；`POST /addons/checkin/api/accountlogin` 用用户名和密码重新登录；`POST /addons/checkin/api/changeusername`、`POST /addons/checkin/api/changepwdwithoutold` 用于已登录会员设置账号和密码；`POST /addons/checkin/api/checkin` 每天一次；`GET /addons/checkin/api/checkinstatus` 返回当前会员今天的签到奖励和钱包余额，供多设备同步；`GET /addons/checkin/api/rewardconfig` 返回三档签到奖励，供小程序展示；`POST /addons/checkin/api/virtuallocation` 扣 2 金币、3 小时内不重复扣。签到奖励在插件配置页分别设置工作日、周末和指定节日的金币数。指定节日为元旦、农历正月初一至初七、劳动节当天及国庆 1 至 7 日，优先于周末；实际发放由服务端按同一配置计算，客户端传来的奖励数不参与计算。春节日期使用香港天文台公历农历对照表生成的 2026–2100 年离线数据；更新数据可运行 `addons/checkin/tools/generate_spring_festival_dates.ps1`。

仅从旧项目迁移历史数据时才运行 `php addons/checkin/migrate.php` 预览及 `php addons/checkin/migrate.php --apply` 转换。新安装不需要运行迁移脚本。脚本保留旧列和旧流水；没有旧 `wechatopenid` 列时跳过旧微信绑定转换。

Android 公告：新安装自动创建公告表。已安装的站点执行 `php addons/checkin/announcement_schema.php` 预览，再执行 `php addons/checkin/announcement_schema.php --apply`；同步插件内 `application/admin/controller/checkin/Announcement.php` 和 `application/admin/view/checkin/announcement/index.html` 到站点对应目录，然后重新启用插件补充菜单及权限。后台可维护多条公告，排序值越小越优先，同排序取最新一条；时间为北京时间，结束时间为不包含的边界。`GET /addons/checkin/api/announcement` 无需登录，返回当前公告及北京时间日期。保存公告不会重置用户选择，点击“重新向所有设备弹出”才增加版本号。关闭选择保存在设备本地。

Android 首页推广：新安装自动建表。已安装站点运行 `php addons/checkin/promotion_schema.php --apply`，同步插件内 `application/admin/controller/checkin/Promotion.php` 与 `application/admin/view/checkin/promotion/index.html` 到站点对应路径，并重新启用插件补充权限菜单。后台可配置名称、简介、类型、目标、启用状态和排序；未启用时不展示。网页只支持 HTTPS，小程序需使用微信生成的 URL Scheme，应用需填写已安装的 Android 包名。`GET /addons/checkin/api/promotions` 无需登录，最多返回 100 项。


## Android App 诊断

新增“打卡签到管理 → App 诊断”：按共用会员 ID 开启 15 分钟、1 小时或 24 小时的诊断，默认关闭。App 进程运行时约每分钟检查并上传本应用的脱敏日志，用户无需导出文件。服务端按 token 绑定身份，不采信客户端会员 ID；开启权限与查看权限分别为 `checkin/diagnostic/save` 和 `checkin/diagnostic/index`。

升级时先执行 `php addons/checkin/diagnostic_schema.php` 预览，再用 `--apply` 创建策略和日志表；同步插件内新后台控制器/视图（本仓库已同步两份），重新启用插件补菜单，并给非超级管理员分配权限。接口为需要会员登录的 `GET /addons/checkin/api/diagnosticconfig` 和 `POST /addons/checkin/api/diagnosticreport`，不依赖新版打卡用户关系，兼容旧版绑定会员。未迁移时开关接口安全返回关闭，原有接口继续工作。

日志正文单批上限 64 KiB，每会员每 10 秒最多一批、每小时最多 60 批，批次 ID 在保留期内幂等。服务器再次脱敏，后台转义显示；每会员最多保留 20 批，上报/查看时清理 7 天前的记录。无访问时的定期清理由服务器计划任务每天运行 `php addons/checkin/diagnostic_schema.php --cleanup`。后台关闭后立即拒收，App 在下次检查或本地有效期到期后停止记录。

自动诊断只对已登录、已安装支持此功能的 App 有效；App 自身日志不能证明其他应用的位置结果。更新时应同步对用户说明临时问题诊断的数据用途。测试命令：`php addons/checkin/tests/diagnostics.php`、`php addons/checkin/tests/diagnostic_template.php`、`php addons/checkin/tests/menu_lifecycle.php`；逻辑测试采用内存数据库替身，模板使用真实 ThinkPHP 编译器，生产 MySQL 与真机仍需联调。

诊断日志现在只隐藏密码、token、密钥及 Authorization 凭证；其他已采集内容（账号、手机号、邮箱、坐标、URL、错误信息和换行）原样保留。不会因此新增请求正文或坐标采集，容量与保留时间限制不变。历史已脱敏日志无法恢复，需要新版 App 重新复现；额外测试命令：`php addons/checkin/tests/diagnostic_redaction.php`。

Android 使用教程：后台入口为“打卡签到管理 → 使用教程”，支持上传并替换不超过 10MB 的 PDF（另受 PHP 和网关上传限制）。更新已安装站点时，同步插件代码与 application/admin 下的教程控制器、视图，重新启用 checkin 插件以补充菜单；非超级管理员需分配 checkin/tutorial/index 和 checkin/tutorial/upload 权限。插件包已包含对应的后台控制器和视图。发布地址固定为 /uploads/checkin/usage_tutorial.pdf，public/uploads/checkin 目录需要 PHP 写入权限；该目录不受 Git 管理，部署时应保留。无需新增数据表或开放全站 PDF 上传。App 安装支持远程教程的版本后，每次打开教程读取后端文件，失败使用本地缓存或内置教程。追加页面时保留前两页按钮布局，第二个按钮固定在第二页。测试：php addons/checkin/tests/tutorial_pdf.php（需先放置一份真实教程 PDF）。

## 金币奖励配置

注册赠送、工作日/周末/节日签到、观看视频和邀请好友奖励均读取本插件自己的配置。默认注册赠送 5 金币、视频 1 金币、邀请 1 金币；签到保留本插件的配置值。修改配置仅影响后续奖励，不改变已有余额或流水。注册奖励只在本小程序首次建号的事务中发放，不通过通用会员注册钩子赠送，避免两个插件重复发放。

`rewardconfig` 仅公开六个奖励金额，不返回微信或支付凭据。签到及视频响应增加 `reward` 实际发放金额；客户端传入的奖励金额不参与计算。节日按北京时间和春节农历日期判断。旧接口配置地址为 POST `/api/user/rewardconfig`，新小程序继续使用 checkin 插件的 `rewardconfig` 接口。
