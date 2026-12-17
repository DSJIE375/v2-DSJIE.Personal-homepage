<?php
/**
 * DSJIE 个人主页 - 全局配置（模板）
 *
 * 说明：这是模板文件，程序首次运行会自动复制成 config.php。
 * 日常修改请改 config.php（这份模板在升级时会被新版覆盖，改这里没用）。
 */

// 数据目录（首次部署必须与站点有同一个 config.php）
define('DSJIE_ROOT', __DIR__);

// 数据文件（网站全部内容都在这里，备份站点 = 备份这个文件）
define('DATA_FILE',   __DIR__ . '/data/content.json');
define('ADMIN_FILE',  __DIR__ . '/data/admin.json');
define('IDENTITY_FILE', __DIR__ . '/data/identity.php');

// 上传目录
define('UPLOAD_DIR',  __DIR__ . '/uploads');   // 图库图片
define('FILES_DIR',   __DIR__ . '/files');     // 下载区文件

// 程序版本由根目录 version.txt 管理；升级时可更新版本号而保留站长自己的 config.php。
define('SITE_GITHUB_REPO', 'DSJIE375/v2-DSJIE.Personal-homepage');

// 后台默认账号（首次登录使用）
define('ADMIN_USER_DEFAULT', 'admin');
define('ADMIN_PASS_DEFAULT', '');

// 单个上传文件大小上限（MB）
define('MAX_UPLOAD_MB', 20);

// 留言最短提交间隔（秒）
define('GB_COOLDOWN', 8);

// 后台目录名（默认 admin）。装的时候可以换，之后在后台「后台入口」里也能改；
// 改这里之前先把服务器上的 admin 目录改成同名，否则后台会 404。
define('ADMIN_DIR', 'admin');

// 站点网址（可选）。填了之后 sitemap.xml 里就用这个域名；留空则按访问请求自动判断。
define('SITE_URL', '');

// 可信反向代理网段（逗号分隔 CIDR）。默认留空 = 不信任 X-Forwarded-For，
// 限流/日志只用 REMOTE_ADDR。只有当站点确实在自己控制的反向代理后面、
// 且代理会覆写 X-Forwarded-For 时才填代理地址，例如 '127.0.0.1/32,::1/128'。
// 填错会让访客能伪造 IP 绕过留言/登录限流，拿不准就留空。
define('TRUSTED_PROXIES', '');

// 在线地区解析（默认关闭）。开启后，无本地 IP 库时会把访客 IP 以 HTTPS
// 发给第三方接口换地区名；隐私说明页会据此披露。本地有 data/qqwry.dat 时不需要开。
define('GEOIP_REMOTE_ENABLED', false);

// 恢复密钥（可选，强烈建议设置一串足够长的随机字符并离线保存）。
// 身份文件丢失需要重装/重置时，安装向导要求输入它或放置一次性令牌文件，
// 防止别人抢先接管。不要把真实密钥提交到公开仓库。
define('RECOVERY_KEY', '');

// 调试开关：true 时向浏览器显示 PHP 错误详情（仅排障时临时开，平时保持 false）。
define('DSJIE_DEBUG', false);
