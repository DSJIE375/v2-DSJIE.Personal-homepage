# 升级指南（V2.8.6）

## 2.8.5 → 2.8.6 特别说明

- 后台点「检查更新 → 一键升级」即可，数据零迁移：内容、账号、设置、上传文件不会被覆盖（已实测）。
- **升级前先整站备份**（后台备份 + 面板整站压缩）。本次跨度大，回滚按钮不可靠。
- 需要 PHP 8.0+；升级后若后台没变化/白屏，重启 PHP 或清 OPcache 再强刷。
- Apache：升级包不再覆盖 .htaccess；自定义错误页规则请手动合并。
- 手动解压覆盖的，覆盖后按包内 REMOVED.txt 删除旧文件；在线/上传升级自动删。
- 手改过程序文件的会被覆盖，以后改 custom/custom.css 与 custom/overrides/。

---

这一版开始，升级只有一句话：**程序文件随便覆盖，数据目录永远不碰。**

---

## 一、升级前先备份

三种方式，选一种就行：

1. 后台「备份恢复」→ 一键备份（可勾选连同 `uploads/`）
2. 宝塔 / 主机面板里压缩整个站点目录
3. 命令行：`tar czf site-backup-$(date +%F).tgz .`

数据都在 `data/`（内容、账号、日志、回收站、点赞、**多语言词条**）、`uploads/`（图片音频）、`files/`（附件），
备份这三个目录 + `config.php` 就够。

> V2.8.5 起，多语言语言包是 `data/i18n.json`：属于数据目录，覆盖升级不会动它。

---

## 二、三种升级方式

### 方式 A：后台一键升级（推荐）

后台 →「版本与升级」（上半部分）：

1. 点「检查更新」——读 GitHub Release 的 `latest.json`
2. 有新版本 → 点「一键升级到最新版」
3. 系统依次做：下载 → 校验 SHA256 → 备份 `data/` → 覆盖程序文件 → 回滚点存档 → 重建 sitemap
4. 刷新页面、重新登录一次后台

失败可点「回滚到这一版」还原程序文件（数据不受影响）。

> 国内服务器连不上 GitHub 时用下面的方式 B。

### 方式 B：上传升级包

1. 在能上网的电脑上下载 `dsjie-universal-<版本>.zip`
2. 后台 →「版本与升级」→「升级包上传」→ 选文件 → 上传并升级
3. 可选填 SHA256（`SHA256SUMS.txt` 里的那串），填了就强制校验

### 方式 C：手动覆盖（最原始）

1. 把 zip 解压
2. 把里面的文件覆盖到站点根目录
3. 完成。不需要执行 SQL，不需要改配置

**为什么覆盖不会丢数据**：包里根本没有 `data/`、`uploads/`、`files/`、`config.php` —— 不是「跳过」，是压根不存在。所以拖拽覆盖、FTP 覆盖、解压覆盖都安全。

---

## 三、关于后台目录改名

如果你在安装时或「站点设置 → 后台入口」里把 `admin/` 改成了别的名字（比如 `my-panel-2026`）：

- 后台一键升级：自动识别，把包里的 `admin/` 写进你的实际目录
- 命令行升级：`tools/apply-update.php` 会读 `config.php` 的 `ADMIN_DIR` 做同样映射
- 手动覆盖：**注意**，手动解压会重新生成一个 `admin/` 目录。两种处理方式：
  - 升级完把 `admin/` 里的文件挪进你的自定义目录，然后删掉 `admin/`
  - 或者升级前临时把 `ADMIN_DIR` 改回 `admin`、把目录改回 `admin`，升级完再改回去

---

## 四、跳版本升级（比如 2.7 → 3.0）

直接覆盖最新包即可。

- 本项目**没有数据库表结构变更**，也不往 `data/` 里写新文件（新增的回收站、点赞、友链申请都是运行期按需创建）
- 老站用的 `config.php` 缺少新常量时，`boot.php` 会自动补默认值，不会报「未定义常量」

唯一需要注意的是：如果某个版本的 CHANGELOG 明确写了「需要数据迁移」，就按那一版的说明逐版升。

---

## 五、升级后自检清单

1. 前台打开首页 → 内容、配色、音乐播放器都在
2. 登录后台 → 页脚显示的站点名对、模块数 26
3. 「回收站」「数据分析」「SEO 管理」点开不报错
4. 「SEO 管理」点一次「重新生成 sitemap / robots」（换域名后必做）
5. 发一条测试留言 → 能收到邮件提醒（如果开了）
6. 后台「版本与升级」显示当前版本号正确

---

## 六、命令行升级（不用后台）

```bash
# 预演：只列出会改哪些文件
php tools/apply-update.php dsjie-universal-2.8.5.zip --dry-run

# 正式升级，并先备份 data/uploads/files
php tools/apply-update.php dsjie-universal-2.8.5.zip --backup
```

保护名单（不写入、不删除、不改名）：

```
data/  uploads/  files/  img/  dist/  .git/
config.php  .user.ini  sitemap.xml  robots.txt  tools/apply-update.php
```

---

## 七、发版（站长是开发者的场景）

```bash
bash tools/release.sh 3.0.1        # 版本号会写回 version.txt
git add -A && git commit -m "V2.8.5"
git tag v2.8.5 && git push origin main --tags
```

`dist/` 里会得到：

| 文件 | 用途 |
|---|---|
| `dsjie-universal-3.0.1.zip` | 通用包，新站老站都用它 |
| `SHA256SUMS.txt` | 站长可 `sha256sum -c` 校验 |
| `latest.json` | 后台「版本与升级」读这个 |

仓库自带 `.github/workflows/release.yml`，推 tag 会自动跑一遍语法检查、打包并挂到 Release。
手动建 Release 时，把这三个文件一起传上去即可。
