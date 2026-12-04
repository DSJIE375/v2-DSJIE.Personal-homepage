# 开发者正式发布检查清单

此清单仅供项目维护者使用。普通站长不需要也不应该在自己的站点后台创建版本记录。

## 发布前

- [ ] 确认 `version.txt` 是本次唯一的程序版本号来源，例如 `V2.7.8-Personal-homepage`。
- [ ] 更新 `CHANGELOG.md`，写清楚新增、修复、兼容性变化和升级注意事项。
- [ ] 更新 `README.md` 与 `docs/` 中的版本号和安装/升级说明。
- [ ] 检查 `.gitignore`，确认 `data/` 运行数据、账号、身份密钥、SMTP 配置、日志、备份、缩略图、上传文件、下载文件和 `.user.ini` 不会进入公开包。
- [ ] 确认 `data/content.example.json` 不包含真实个人资料、邮箱、联系方式或私密内容。
- [ ] 确认 `config.php` 没有默认弱密码、真实令牌或服务器信息。
- [ ] 检查 Nginx/Apache 安全规则、上传目录 PHP 执行限制和目录权限说明。
- [ ] 在 PHP 8.0 至 8.4 环境运行 CI；宝塔实际 PHP 8.0 环境另做一次验收。
- [ ] 检查前台、后台、留言、搜索、装修、备份恢复、隐私、更新中心和移动端。

## 发布步骤

1. 将已验收源码合并到正式分支。
2. 在 GitHub 创建标签 `v2.7.8-Personal-homepage`，指向本次通过检查的提交。
3. 创建正式 Release，标题写 `V2.7.8-Personal-homepage - DSJIE 个人主页`。
4. 粘贴 `CHANGELOG.md` 对应版本的更新内容。
5. 上传经隐私扫描的开源源码 ZIP（可选，但推荐）；不要上传完整运行备份。
6. 发布后通过 `https://api.github.com/repos/DSJIE375/v2-DSJIE.Personal-homepage/releases/latest` 验证 `tag_name`、`html_url` 和 `zipball_url`。
7. 使用一台测试站点检查后台更新中心是否识别新版本。

## 站长升级保护

站长下载 Release 源码后，必须保留自己的 `data/`、`uploads/`、`files/`、`config.php` 和 `.user.ini`。只更新程序文件及 `version.txt`。升级前先备份。
