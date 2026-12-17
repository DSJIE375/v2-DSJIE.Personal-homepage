# 改 UI 速查表

首页是一套响应式 DOM（桌面侧栏窗口 / 768–900 紧凑桌面 / 手机顶部栏纵向流共用同一份
头像、名字、导航、内容）。改外观先看这张表，多数需求只动一个文件。

## 样式一条覆盖链（后加载覆盖先加载）

```
assets/css/tokens.css      变量（颜色/圆角/字体/触控尺寸）
assets/css/base.css        重置与排版基础
assets/css/layout.css      骨架与三档断点重排
assets/css/components.css  各组件样式（原 8 个 CSS 按原顺序合并）
assets/misans/MiSans.min.css   字体（font_mode=system 时不加载）
装修中心变量（内联）        theme.php 色板 + setup.php 的 --ui-radius，只生成变量
custom/custom.css          ★ 站长自定义，最后加载、优先级最高，升级永不覆盖
```

注：访客在「Aa 外观面板」里选的配色/字号存在访客浏览器并以行内样式生效，
优先级高于 custom.css——那是访客自己的选择，不影响其他访客。

## 我想改……去哪改

| 需求 | 改哪里 | 例子 |
|---|---|---|
| 主色/强调色 | 后台装修中心主色，或 `custom/custom.css` 覆盖变量 | `:root{--accent:#2563eb}` |
| 背景/卡片/文字颜色 | `custom/custom.css` 覆盖 `--bg/--card/--t1/--t2/--t3`（深色另写 `html[data-theme="dark"]{...}`） | 见 tokens.css 变量表 |
| 圆角 | 后台装修中心，或覆盖 `--ui-radius` | `:root{--ui-radius:14px}` |
| 字号/行距 | `custom/custom.css` 改对应选择器（如 `.para{font-size:17px}`） | 正文 `.para`、标题 `.shead h2` |
| 字体（MiSans/系统字体） | 后台写 `site.font_mode`：`system`=系统字体不加载 MiSans；留空/`misans`=现状 | 字段在 content.json 的 site 里 |
| 板块显隐/标题 | 后台装修中心（隐藏板块、自定义中英文标题） | 不用改代码 |
| 侧栏显示项（在线人数/社交/备案） | 后台装修中心侧栏设置 | 不用改代码 |
| 某个板块的结构/排版 | 复制 `templates/home/sections/<板块>.php` 到 `custom/overrides/sections/` 再改 | 见 custom/overrides/README.md |
| 头像/名字/口号区结构 | 覆盖 `custom/overrides/sidebar.php` | 同上 |
| 导航按钮 | 覆盖 `custom/overrides/navigation.php`（手机底部标签栏按钮由 JS 按板块生成，不用改） | 同上 |
| 整页骨架/head | 覆盖 `custom/overrides/layout.php` | 同上 |
| 手机端专属样式 | `custom/custom.css` 里写 `@media(max-width:767px){...}` | 断点：手机 ≤767、紧凑桌面 768–900、桌面 ≥901 |
| 深色模式专属样式 | `html[data-theme="dark"]{...}` | 主题跟随系统/手动切换由 theme-init.js + home.js 处理 |
| 减少动画 | 系统「减少动态效果」或后台装修中心关动效，CSS 已自动适配 | 不用改代码 |

## 文件地图（首页相关）

- 入口：`index.php` → `templates/home/layout.php`（组装）+ `sidebar.php` + `navigation.php`
  + `sections/{about,works,essays,gallery,updates,friends,downloads,guestbook,app,copyright}.php`
- 数据装配：`setup.php`（读 content.json、过滤草稿/定时、生成装修变量）；色板派生：`theme.php`
- 旧 `render.php` / `render2.php` / `render_contact.php` 是薄包装，函数名不变，不要往里加新代码
- JS 按功能拆分在 `assets/js/`：`home`（板块/留言/阅读器）、`theme-init`（首屏主题）、
  `appearance`（Aa 面板）、`navigation`（hash/键盘）、`heatmap`、`search`、`music`、`i18n`（语言/点赞）、
  `typewriter`（口号）、`intro`（开场两栏）、`tour`（新手引导）、`runtime`（导航同步/无障碍）、
  `scrollbar`、`live`（实时更新）、`notify`、`birthday`、`enhancements`（PWA/标签/表情）
- 模板里找不到的节点（搜索按钮、音乐开关、底部标签、留言列表、雷达图等）由 JS 动态生成，
  来源标注在 `templates/home/layout.php` 头部注释

## 改完怎么验证

1. 刷新首页，桌面/手机宽度各看一遍（浏览器设备模拟即可）。
2. 切深色、切板块、发一条留言、点一次赞，确认无异常。
3. 改坏了：删掉 `custom/custom.css` 里新增内容或对应 overrides 文件即恢复默认。
