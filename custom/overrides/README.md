# 模板覆盖（custom/overrides/）

需要改首页**结构**（不只是颜色/间距）时，把默认模板复制到这里同名路径再改，
程序会优先用覆盖版；升级永不覆盖 `custom/`，所以改动不会丢。

可覆盖的模板（与 `templates/home/` 一一对应）：

| 覆盖路径 | 默认模板 | 说明 |
|---|---|---|
| `custom/overrides/layout.php` | `templates/home/layout.php` | 整页骨架（head/标题栏/脚本） |
| `custom/overrides/sidebar.php` | `templates/home/sidebar.php` | 头像/名字/口号/社交侧栏 |
| `custom/overrides/navigation.php` | `templates/home/navigation.php` | 板块导航按钮 |
| `custom/overrides/sections/about.php` | `templates/home/sections/about.php` | 关于板块 |
| `custom/overrides/sections/works.php` | 同名 | 作品板块 |
| `custom/overrides/sections/essays.php` | 同名 | 笔记板块 |
| `custom/overrides/sections/gallery.php` | 同名 | 图库板块 |
| `custom/overrides/sections/updates.php` | 同名 | 动态板块 |
| `custom/overrides/sections/friends.php` | 同名 | 友链板块 |
| `custom/overrides/sections/downloads.php` | 同名 | 下载板块 |
| `custom/overrides/sections/guestbook.php` | 同名 | 留言板（含联系卡） |
| `custom/overrides/sections/app.php` | 同名 | App 下载板块 |
| `custom/overrides/sections/copyright.php` | 同名 | 版权板块 |

约定：

- 板块覆盖文件必须定义与默认模板**同名的 `render_*` 函数**（如 works.php 定义 `render_works(array $d): string`），
  否则板块会报错；公共助手（`sect_head()`、`e()` 等）可直接用。
- 只改颜色/圆角/字号/间距：不要覆盖模板，写 `custom/custom.css` 即可（见 `docs/改UI速查表.md`）。
- 覆盖后若页面异常，删掉对应覆盖文件即可恢复默认，无需改其他地方。
