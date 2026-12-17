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

## 部署安全清单（Nginx / 宝塔必读）

PHP 要求：**8.0 或更高**（与 composer.json、README 口径一致），推荐 8.3。

Apache 靠随包 `.htaccess` 保护 `data/` 与上传目录；**Nginx 不读 .htaccess**，
必须在站点配置里加（宝塔：网站 → 设置 → 配置文件，放在 `location /` 之前）：

```nginx
# 数据目录：账号哈希、留言邮箱、备份，一律拒绝 Web 访问
location ^~ /data/ {
    deny all;
    return 403;
}
# 上传目录：禁止执行脚本，只当静态文件
location ^~ /uploads/ {
    location ~* \.(php[0-9]*|phtml|phar|cgi|pl|asp|aspx|jsp|shtml|html?)$ { deny all; return 403; }
    add_header X-Content-Type-Options nosniff;
}
location ^~ /files/ {
    location ~* \.(php[0-9]*|phtml|phar|cgi|pl|asp|aspx|jsp|shtml|html?)$ { deny all; return 403; }
    add_header X-Content-Type-Options nosniff;
}
# 配置与备份残留
location ~* (config\.php\.bak|\.bak|install-token\.txt)$ { deny all; return 403; }
```

`data/*.json` 还带 `<?php exit;//` 保护前缀、备份文件名是 32 位随机串，
但前缀只在文件被当作 PHP 执行时拦截，静态伺服 .json 时不生效——
这只是纵深防御，**不能代替上面的服务器规则**。
登录后台后访问 `/check.php` 可逐项体检（data 可达性、HTTPS、
display_errors、install.php 是否删除、robots 是否泄露后台名等）。

## 可信代理与真实 IP

默认**不信任** `X-Forwarded-For`，限流/日志只用 `REMOTE_ADDR`，
访客伪造转发头绕不过留言、点赞与登录限流。

只有当站点在自己控制的反向代理后面、且代理会覆写 XFF 时，
才在 `config.php` 里填代理网段，例如：

```php
define('TRUSTED_PROXIES', '127.0.0.1/32,::1/128');
```

宝塔/Nginx 反代 PHP-FPM 时，优先用 `set_real_ip_from` + `real_ip_header`
让 PHP 直接拿到真实 IP；拿不准就留空。

## 账号与恢复

- 管理员密码至少 10 位（字母/数字/符号至少两种），只存哈希。
- 后台登录失败限流：同一 IP+账号 15 分钟失败 5 次锁定，同一 IP 30 次锁定。
- 忘记密码不要只删一个身份文件：单文件缺失时安装向导不开放，
  需在 `data/` 放置 `install-token.txt`（内容为至少 16 位随机字符）
  或填写 `config.php` 预设的 `RECOVERY_KEY` 才能重设管理员。
  建议提前设置 `RECOVERY_KEY` 并离线保存。
- 开发者留言标签默认关闭，无内置凭据；站长可在后台自设 QQ 与口令
  （口令只存哈希）。历史版本内置的开发者凭据已删除并应视为已泄露。
- 装完删除 `install.php`；根目录不要留 `config.php.bak` 等 `.bak` 文件。

## 上传与图片隐私

- 上传按扩展名 + 文件头/MIME 双重校验；HTML 全站拒绝，
  安装包只进下载区 `files/`；SVG 会消毒脚本与事件属性，
  并以附件/沙盒方式提供。
- JPG/PNG 上传时用 GD 重编码剥离 EXIF（含 GPS）；服务器没装 GD 时
  原图保留，站长应自行处理后再上传。
- 缩略图宽度只允许预设档位，生成有频率限制与源图像素上限。

## 备份

- 备份文件名含 32 位随机串，存 `data/backups/`（0700）。
- 可选加密备份（AES-256-GCM，口令至少 10 位，忘记无法恢复）。
- 恢复只允许已知数据文件与上传区安全扩展名，`php/html/svg`
  等可脚本类型不从备份恢复；恢复前自动快照并校验关键 JSON。

## 在线升级

- 在线升级强制校验发布清单的 SHA256，缺失即拒绝；
  下载只允许 GitHub 官方 HTTPS 地址且有体积上限。
- 升级包条目做 Zip Slip 校验（拒绝 `../`、绝对路径、符号链接）；
  删除清单/回滚清单路径归一化并受保护范围约束；
  部分写入失败自动回滚，新增/删除文件都记录在回滚点里。
- `data/ uploads/ files/ custom/ config.php *.bak` 永不被升级覆盖或删除。

## 访客隐私实现

- 访问日志/点击统计按隐私页承诺的保留期**自动清理**（每日触发），
  不再依赖站长手动清理。
- 在线地区解析默认关闭；开启 `GEOIP_REMOTE_ENABLED` 后才会把访客 IP
  以 HTTPS 发给第三方接口，隐私页会据此披露。本地有 `data/qqwry.dat`
  时优先本地解析、不外发。
- 隐私页按实际启用的百度/Google/Cloudflare 统计动态披露第三方请求，
  且不对外展示精确版本号。
