# 安装与首次部署

## 1. 环境准备

推荐 PHP 8.0 或更高版本。宝塔面板中创建 PHP 网站，建议启用 `fileinfo`、`openssl`、`mbstring`、`curl`、`gd` 扩展。项目不依赖 MySQL，也不需要 Composer。

## 2. 上传源码

1. 下载 GitHub Releases 中的源码 ZIP。
2. 解压到电脑。
3. 将源码文件上传到网站根目录。
4. 首次安装使用源码包自带的 `data/content.example.json`，安装向导会初始化 `data/content.json`。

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
