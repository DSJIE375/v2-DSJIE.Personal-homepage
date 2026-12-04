# DSJIE 个人主页 · V2.7.8-Personal-homepage

一个基于 PHP 的个人主页与内容管理系统。无需数据库，内容以 JSON 文件保存在站点本地；支持作品、笔记、图库、动态、友链、下载、留言、统计分析、装修中心、备份恢复和 GitHub 版本检查。

> 当前源码版本：**V2.7.8-Personal-homepage**。程序更新由项目维护者在 GitHub Releases 发布；部署者只负责检查更新、下载和手动升级，不会在自己的网站上创建公共版本记录。

## 官方项目

- 官方 GitHub：[https://github.com/DSJIE375/v2-DSJIE.Personal-homepage](https://github.com/DSJIE375/v2-DSJIE.Personal-homepage)
- 最新版本与下载：[https://github.com/DSJIE375/v2-DSJIE.Personal-homepage/releases](https://github.com/DSJIE375/v2-DSJIE.Personal-homepage/releases)

## 文档导航

- [安装与首次部署](docs/INSTALL.md)
- [版本更新中心与安全升级](docs/UPDATE_CENTER.md)
- [备份、迁移与恢复](docs/BACKUP.md)
- [安全与隐私说明](docs/SECURITY.md)
- [版本更新日志](CHANGELOG.md)
- [开发者发布检查清单](docs/RELEASE_CHECKLIST.md)

## 项目作者与品牌

作者：**DSJIE**。官方 GitHub：[DSJIE 个人主页源码仓库](https://github.com/DSJIE375/v2-DSJIE.Personal-homepage)。项目默认示例资料会引导访问官方仓库；站点版权板块保留作者署名。

新版品牌资源位于 `files/dsjie-logo.svg`（静态）和 `files/dsjie-logo-animated.svg`（动态描边）。

## 功能概览

### 访客前台

- 关于、作品、笔记、图库、动态、友链、下载、留言、App、版权等板块。
- 桌面侧栏导航、移动端导航、键盘切换、URL 锚点。
- 全站公开内容搜索（`Ctrl + K` / `⌘ + K`）。
- 深色/浅色主题、访客个人外观设置、新手引导、隐私说明。
- 图片懒加载、缩略图接口、PWA/RSS。

### 管理后台

- 站点设置、内容管理、留言管理、访问统计与数据分析。
- 装修中心、备份恢复、站点体检、账号管理。
- 版本更新中心：只读取本项目 GitHub Releases，不提供站长新增、编辑或删除版本的入口。

## 技术要求

- PHP **8.0+ 推荐**；源码兼容目标为 PHP 7.4+。
- 无需 MySQL，无需 Composer。
- 推荐启用 `mbstring`、`fileinfo`、`openssl`、`curl`、`gd`；缺少 `mbstring` 时有基础 UTF-8 兼容回退，缺少 `curl` 时更新检查会尝试 PHP HTTPS Stream。
- `gd` 用于图片处理能力；没有 GD 时，依赖 GD 的图片转换/缩略图功能会回退或不可用。
- 网站运行用户需要对 `data/`、`uploads/`、`files/` 具备适当写权限。

## 重要目录

```text
index.php / index_part*.php   前台入口与模板
admin/                        管理后台
assets/                       前端样式、脚本与字体
inc/                          安全、媒体、备份、更新等模块
render*.php                   内容渲染
config.php                    站点运行配置（升级时保留自己的文件）
version.txt                   程序版本号（升级时随源码更新）
data/                         站点内容、账号、密钥、日志、缓存（必须保留）
uploads/                      站长上传的图片（必须保留）
files/                        下载区文件与站点文件（必须保留）
.user.ini                     主机 PHP 配置（如存在，必须保留）
```

**请勿公开上传运行中的 `data/`、`uploads/`、`files/` 内容或 `.user.ini`。** 开源源码包只带 `data/content.example.json` 示例模板。

## 许可证提示

当前源码包没有擅自添加 MIT / Apache 等许可证。公开仓库前，请确认你希望采用的授权条款；如果没有 LICENSE 文件，GitHub 上的公开代码默认仍受著作权保护，其他人不自动获得复制、修改或再发布权限。详见 [许可证确认说明](docs/LICENSE_GUIDANCE.md)。
