# 安全与隐私说明

## 不要公开运行数据

以下内容可能包含个人信息、访客数据、账号或密钥，不能提交到公开 Git 仓库：

- `data/content.json`
- `data/admin.json`
- `data/identity.php`
- `data/visits.php`、`data/events_*.php`、`data/online.php`
- `data/update_meta.json`、`data/privacy.json`、限流与垃圾留言日志
- `data/backups/`、`data/thumbs/`
- `uploads/`、`files/` 中的个人上传内容
- `.user.ini`（可能包含服务器绝对路径）

公开仓库只应包含 `data/content.example.json` 示例模板和必要的目录保护文件。

## 密码与密钥

- 管理员密码使用密码哈希保存；首次安装时设置强密码。
- `data/identity.php` 可能包含站长身份口令和 SMTP 授权信息，必须保密。
- 如果 SMTP 授权码曾经被放入公开仓库、截图或不可信压缩包，应立即在邮件服务商处撤销并重新生成。
- 不要把真实 API Key、密码、令牌或服务器路径写入 README、示例配置和 issue。

## 目录权限

- `data/`、`uploads/`、`files/` 只授予 PHP 运行用户所需的写权限。
- 不要使用 `chmod 777`。
- Nginx 需要显式拒绝访问 `/data/`，并阻止上传目录执行 PHP；Apache 可使用随源码提供的 `.htaccess`。

## 访客隐私

本站可记录匿名访问统计、板块浏览和访客留言。站长应在后台隐私设置中明确数据用途与保留期限，并按实际部署地区的法律法规更新隐私说明。公开源码包不携带任何真实访客日志。

## V2.8 新增的运行期数据

这些文件同样属于运行数据，不能进公开仓库（`.gitignore` 已覆盖 `data/*`）：

- `data/trash.json` —— 回收站（含被删内容的完整字段，保留 7 天）
- `data/likes.json` / `data/like_votes.json` —— 点赞数与访客去重记录
- `data/friend_apps.json` —— 友链申请（含访客填的邮箱）
- `data/geo_cache.json` —— IP → 地区缓存
- `data/upgrade_state.json`、`data/upgrades/` —— 升级状态与临时包
- `data/backups/` —— 升级与备份产生的副本

## V2.8 新增的防护

- 一键升级：包内文件逐个校验，`data/`、`uploads/`、`files/`、`img/`、`config.php`、`.user.ini` 永不写入/删除
- 点赞接口：内容必须存在、访客标识格式校验、60 次/分钟/IP
- 友链申请：CSRF + 蜜罐 + 提交耗时 + 每 IP 每小时 5 次 + 垃圾词检查
- 后台目录可改名，旧路径 404；改名失败自动回滚，不会把站长锁在外面
- Markdown 渲染前整体转义，原始 HTML 不执行；链接只允许 http(s) 与站内相对路径
