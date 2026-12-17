# 安装与首次部署

## 1. 环境准备

推荐 PHP 8.0 或更高版本。宝塔面板中创建 PHP 网站，建议启用 `fileinfo`、`openssl`、`mbstring`、`curl`、`gd` 扩展。项目不依赖 MySQL，也不需要 Composer。

## 2. 上传源码

1. 下载 GitHub Releases 里的 `dsjie-universal-<版本>.zip`（新站、老站都是这一个包）。
2. 解压到电脑。
3. 把解压出来的文件上传到网站根目录（`index.php` 所在的那一层）。
4. 不用手动建 `data/`、`uploads/`、`files/`，第一次访问会自动创建；也不用手动准备 `config.php`，程序会用 `config.example.php` 生成一份。
5. 示例内容来自 `install-data/content.example.php`，安装向导会据此生成 `data/content.json`。

不要把运行中的网站数据包或备份包上传到公开仓库。

## 3. 权限设置

需要 PHP 网站运行用户能够写入：

- `data/`
- `uploads/`
- `files/`

宝塔常见 PHP-FPM 用户为 `www`。请在宝塔文件管理器中确认这些目录的属主与 PHP 运行用户一致。项目提供 `fixperm.sh` 作为权限辅助脚本，不会使用 `chmod 777`；若服务器 PHP 用户不是 `www`，请按实际用户调整属主。

## 4. 完成安装

1. 浏览器打开网站域名。
2. 首次访问会进入 `install.php`。
3. 设置站点名称、管理员账号和强密码（至少 6 位，建议使用更长的唯一密码）。
4. 完成后登录 `/admin/`。
5. 删除安装向导 `install.php`，或按安全策略限制其访问。
6. 登录后台修改站点内容，并检查「站点体检」结果。

项目不提供通用默认管理员密码。管理员密码由首次安装时设置，并以哈希形式保存。

## 5. Nginx / Apache 安全规则

Apache 环境使用 `data/.htaccess` 阻止直接访问数据目录。Nginx 不读取 `.htaccess`，需要在站点配置中增加类似规则：

```nginx
location ^~ /data/ { deny all; }
location ~* ^/(uploads|files)/.*\.php(?:$|/) { deny all; }
```

请确认 `uploads/` 与 `files/` 中的 PHP 文件不能被执行。

---

## 音乐模块（v2.9.0 起）

- 音频上传目录：`uploads/music/`，与 `uploads/` 使用同一套权限（755，属主为 PHP 运行用户）。
- 单曲上限取服务器 `upload_max_filesize` / `post_max_size` 与 64MB 的较小值；改大需要同时改 PHP 配置和 `config.php` 的 `MAX_UPLOAD_MB`。
- 不需要额外扩展或 ffmpeg；音频原样保存，播放由浏览器解码。
- 入口：后台左侧导航「音乐播放器」。

## 5. 自定义后台目录（2.8 起）

安装向导里有「后台目录名」一栏：

- 留空 = 使用默认的 `admin/`
- 填 `my-panel-2026` 之类的名字 = 装完后台就在 `/<这个名字>/`

改名是真实的目录改名 + 写入 `config.php` 的 `ADMIN_DIR`，所以 `/admin/` 会直接 404，扫描器扫不到。
装完之后还能在「站点设置 → 后台入口」里随时改。改完记得去「SEO 管理」重新生成一次 `robots.txt`。

## 6. 装完之后建议做的事

1. 删除 `install.php`
2. 后台「账号管理」改一次密码（12 位以上）
3. 后台「SEO 管理」填站点网址 → 点「重新生成 sitemap / robots」
4. 后台「站点设置」填 SMTP，然后「邮件通知」发一封测试邮件
5. Nginx 环境手动加一条 `location ^~ /data/ { deny all; }`


## 装完必做（安全）

1. 删除 `install.php`；
2. Nginx 部署按 `docs/SECURITY.md` 加 `data/` 拒绝访问与上传目录禁执行规则；
3. 在 `config.php` 设置 `RECOVERY_KEY` 并离线保存；
4. 登录后台后访问 `/check.php` 做部署体检，逐项处理 CHECK 项。
