# 喵喵大寻找后台插件

安装并启用插件后，在插件配置中填写小游戏 AppID 和 AppSecret。插件使用 FastAdmin 会员表，并新建微信 OpenID 与会员的映射表；后台“游戏玩家”只显示通过此插件登录的会员。

小游戏通过 wx.login 获取 code，POST 至 `https://你的域名/addons/meowgame/api/login`，成功响应中 `data.user.token` 为 FastAdmin 令牌。服务端需启用 cURL 并可连接微信接口，微信后台需配置 HTTPS 合法请求域名。AppSecret 只保存在服务端，session_key 不返回客户端。

前端需要填写后端域名才能启用登录。卸载插件不会主动删除玩家或身份映射数据。
