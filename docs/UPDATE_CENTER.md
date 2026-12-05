# 版本更新中心与安全升级

## 更新发布权

版本由项目维护者统一发布到 GitHub：

<https://github.com/DSJIE375/v2-DSJIE.Personal-homepage/releases>

只有项目维护者在 GitHub 创建并发布正式 Release 后，站点后台才会检测到新版本。普通站长只能：

1. 在后台「版本更新中心」点击「立即检查 GitHub 更新」。
2. 查看 GitHub 最新正式 Release 的版本号和更新说明。
3. 自行决定是否打开 Release 页面下载源码。
4. 手动备份并替换程序文件。

站长不能在自己的网站里添加、编辑、删除或推送公共版本记录。每个站点本地只缓存远端检查结果，不会产生一套站长自定义的版本历史。

## 开发者如何发布新版本

只有仓库维护者执行以下操作：

1. 将通过测试的源码提交到仓库目标分支。
2. 打开 GitHub 仓库 → **Releases** → **Draft a new release**。
3. 创建新标签，例如 `V2.7.8-Personal-homepage`，并选择对应的源码分支作为目标。
4. 填写 Release 标题和更新说明，确认发布内容不包含 `data/` 运行数据、账号密钥、上传文件或 `.user.ini`。
5. 点击 **Publish release**。

正式 Release 发布后，站长进入各自网站后台的「版本更新中心」检查，才会读到新版本。不要在每个站长的网站里重复录入版本记录。

## GitHub 检查机制

- 更新源固定为 `DSJIE375/v2-DSJIE.Personal-homepage`。
- 使用 GitHub REST API 的 `releases/latest`，只认正式发布的 Release，不把草稿或预发布版当成正式更新。
- 检查结果缓存在 `data/update_meta.json`，缓存时间 30 分钟。
- 服务器无法访问 GitHub、API 限流或仓库尚未发布正式 Release 时，会提示检查失败；不会伪造版本号，也不会自动覆盖网站文件。
- 站点不执行自动更新，不会把下载的压缩包直接解压到生产目录。

## 站长手动升级步骤

1. 登录后台 →「备份恢复」，创建一次完整备份并下载到电脑。
2. 打开 GitHub Release 页面，下载对应版本的 `Source code (zip)`。
3. 在电脑上解压源码包。
4. 将新版程序文件上传到网站根目录并覆盖同名程序文件。
5. **不要覆盖或删除以下站点运行数据：**

   ```text
   data/       站点内容、管理员账号、身份密钥、统计与运行配置
   uploads/    站长上传的图片
   files/      下载区文件与站点文件
   .user.ini   宝塔 / PHP 的站点本地配置（如存在）
   config.php  站点本地配置，建议保留自己的文件
   ```

6. 根目录的 `version.txt` 属于程序版本文件，应随新版源码更新。
7. 检查 `data/`、`uploads/`、`files/` 的属主与权限；不要设置为 777。
8. 刷新前台、登录后台，检查搜索、导航、留言、装修、备份和主要内容模块。

> GitHub 开源包里的 `data/` 仅包含 `.htaccess` 和 `content.example.json` 示例模板。升级时请不要整目录覆盖 `data/`，否则可能影响站点数据。

## 回滚

如果升级后出现问题：

1. 先暂停继续操作，不要反复覆盖。
2. 用升级前备份恢复程序文件和数据。
3. 确认前台、后台正常后，再定位问题并重新升级。

---

## 三种升级包（v2.9.0 起）

更新中心只负责「告诉站长有新版本、给下载入口」，下载下来的包分三种：

| 包 | 给谁 | 会不会动数据 |
| --- | --- | --- |
| `dsjie-update-<版本>.zip` | 按版本跟进的站长 | 不会，只含改动的程序文件 |
| `dsjie-update-from-<旧>-to-<新>.zip` | 跳过好几个版本的站长 | 不会，跨版本程序文件合集 |
| `dsjie-universal-<版本>.zip` | 所有站长：新站安装、老站覆盖升级都用它 | 不会，包里不含运行数据 |

升级脚本 `tools/apply-update.php` 会硬性跳过 `data/`、`uploads/`、`files/`、`img/`、
`config.php`、`.user.ini`，并支持 `--backup` / `--dry-run`。

完整流程（含 GitHub 发版、跨版本升级、回滚）见 [UPGRADE.md](UPGRADE.md)。
