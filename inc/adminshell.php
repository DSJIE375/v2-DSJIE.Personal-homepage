<?php
/**
 * 后台入口自定义 / 隐藏
 * ------------------------------------------------------------------
 * 默认后台在 /admin/。站长可以在安装向导里换，也可以随时在后台「后台入口」里改。
 * 做法：把服务器上的目录真的改名（不是遮掩），并把新名字写进 config.php 的 ADMIN_DIR，
 *       所以直接访问 /admin/ 会变成 404，扫描器找不到后台。
 * 改名后升级包里的 admin/ 会自动映射到新目录（tools/apply-update.php 和 inc/upgrade.php 都处理了）。
 */
require_once dirname(__DIR__) . '/lib.php';

function admin_dir_name(): string {
    if (defined('ADMIN_DIR')) {
        $v = trim((string)ADMIN_DIR);
        if (preg_match('/^[A-Za-z0-9_\-]{2,32}$/', $v) && $v !== '.' && $v !== '..') return $v;
    }
    return 'admin';
}

function admin_dir_reserved(): array {
    // 注意：不要放 'admin' —— 那是默认后台名，站长想从自定义名改回来时必须允许。
    // 目标目录已经存在的情况由 admin_dir_rename() 里的 file_exists 判断兜住。
    return ['data', 'uploads', 'files', 'img', 'assets', 'inc', 'tools', 'install-data', 'introduce',
        'api', 'index', 'install', 'setup', 'boot', 'lib', 'render', 'render2', 'theme',
        'search', 'thumb', 'feed', 'privacy', 'error', 'release', 'content_updates', 'docs', 'node'];
}

/**
 * 改后台目录名
 * @return array{ok:bool,msg:string,dir:string}
 */
function admin_dir_rename(string $new): array {
    $new = trim($new);
    $new = ltrim($new, '/');
    $new = rtrim($new, '/');
    if ($new === '') return ['ok' => false, 'msg' => '新目录名不能为空', 'dir' => admin_dir_name()];
    if (!preg_match('/^[A-Za-z0-9_\-]{2,32}$/', $new)) {
        return ['ok' => false, 'msg' => '只能用字母、数字、下划线和短横线，长度 2-32 位', 'dir' => admin_dir_name()];
    }
    $lower = strtolower($new);
    if (in_array($lower, admin_dir_reserved(), true)) {
        return ['ok' => false, 'msg' => '这个名称和站点已有文件/目录冲突，换一个', 'dir' => admin_dir_name()];
    }
    $root = defined('DSJIE_ROOT') ? DSJIE_ROOT : dirname(__DIR__);
    $current = admin_dir_name();
    if ($new === $current) return ['ok' => true, 'msg' => '后台地址没有变化', 'dir' => $current];

    $src = $root . '/' . $current;
    $dst = $root . '/' . $new;
    if (!is_dir($src)) return ['ok' => false, 'msg' => '没找到当前后台目录 ' . $current . '，请手动确认', 'dir' => $current];
    if (file_exists($dst)) return ['ok' => false, 'msg' => '目录 ' . $new . ' 已存在，换一个名字', 'dir' => $current];
    if (!is_writable($root)) return ['ok' => false, 'msg' => '站点根目录不可写，无法改名。请在宝塔/主机面板里把根目录权限放开后重试', 'dir' => $current];

    if (!@rename($src, $dst)) {
        return ['ok' => false, 'msg' => '改名失败，可能是文件权限或目录被占用。可先用 FTP 手动改名，再回来改配置', 'dir' => $current];
    }
    if (!admin_config_set('ADMIN_DIR', $new)) {
        // 配置没写进去就退回原目录，别把后台弄丢
        @rename($dst, $src);
        return ['ok' => false, 'msg' => '配置写入失败（config.php 不可写），已自动改回原目录', 'dir' => $current];
    }
    @file_put_contents($root . '/' . $new . '/.htaccess', "Options -Indexes\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule ^index\\.php$ - [L]\n</IfModule>\n");
    return ['ok' => true, 'msg' => '后台地址已改为 /' . $new . '/，请收藏新地址；旧地址 /' . $current . '/ 已经不存在了', 'dir' => $new];
}

/**
 * 读写 config.php 里的某个常量
 * 只替换/追加单行 define，不动站长其他配置，改之前先留一份 config.php.bak
 */
function admin_config_set(string $key, string $value): bool {
    $file = (defined('DSJIE_ROOT') ? DSJIE_ROOT : dirname(__DIR__)) . '/config.php';
    if (!is_file($file) || !is_writable($file)) return false;
    $src = (string)file_get_contents($file);
    $line = "define('" . $key . "', " . var_export((string)$value, true) . ');';
    $pattern = "/^[ \\t]*define\\(\\s*['\"]" . preg_quote($key, '/') . "['\"]\\s*,.*?\\);[ \\t]*$/m";
    if (preg_match($pattern, $src)) {
        $new = preg_replace($pattern, $line, $src, 1);
    } else {
        // 有闭合标签就插在它前面，没有就追加到文件末尾
        if (preg_match('/\\?>\\s*$/', $src)) {
            $new = preg_replace('/\\?>\\s*$/', "\n" . $line . "\n", $src, 1);
        } else {
            $new = rtrim($src, "\n") . "\n\n" . $line . "\n";
        }
    }
    if (!is_string($new) || $new === $src) return false;
    @copy($file, $file . '.bak');
    return write_auto($file, $new);
}

/** 当前后台地址（给后台页面显示用） */
function admin_dir_url(): string {
    return '/' . admin_dir_name() . '/';
}

/* =====================================================================
 * 后台外壳：7 组导航 / 全局搜索索引 / 模块显隐
 * ---------------------------------------------------------------------
 * 导航按「做事顺序」分组，不再按程序模块平铺 23 个入口。
 * 每个导航项：[section键, 显示名, 锚点(可选)]。锚点项（如社交账号）指向某个设置页内的具体位置，不单独占一个页面。
 * 旧 ?p= 链接保持兼容：visits/analytics/insight 由 model.php 映射到
 * 数据中心页签，其余键名不变。
 * ===================================================================== */

/** 7 组导航定义（顺序即后台显示顺序） */
function admin_nav_groups(): array {
    return [
        '概览' => [
            ['overview', '概览'],
        ],
        '内容' => [
            ['works', '作品'],
            ['essays', '笔记'],
            ['gallery', '图库'],
            ['updates', '动态'],
            ['downloads', '下载'],
            ['friends', '友链'],
            ['music', '音乐'],
            ['media', '媒体库'],
        ],
        '页面与外观' => [
            ['about', '关于我'],
            ['site', '社交账号', 'set-socials'],
            ['studio', '装修中心'],
        ],
        '站点设置' => [
            ['site', '站点设置'],
            ['seo', 'SEO'],
            ['mail', '邮件通知'],
            ['langs', '多语言'],
        ],
        '互动' => [
            ['messages', '留言'],
            ['friendapps', '友链申请'],
            ['subscribers', '订阅名单'],
        ],
        '数据' => [
            ['data', '数据中心'],
        ],
        '系统' => [
            ['backup', '备份恢复'],
            ['trash', '回收站'],
            ['export', '数据导出'],
            ['release', '版本升级'],
            ['perf', '部署体检'],
            ['loginlog', '登录日志'],
            ['account', '账号'],
        ],
    ];
}

/** 可隐藏的后台模块（键 => 显示名）。隐藏只收起后台入口，不删数据、前台不受影响。 */
function admin_hideable_modules(): array {
    return [
        'music'     => '音乐播放器',
        'langs'     => '多语言',
        'app'       => 'App 下载（站点设置里的那一组）',
        'downloads' => '下载管理',
        'gallery'   => '图库管理',
        'mail'      => '邮件通知',
        'seo'       => 'SEO 管理',
        'media'     => '媒体库',
    ];
}

/** 当前被隐藏的模块键列表（存 site.admin_hidden_modules，逗号分隔，兼容旧数据：无此字段=全显示） */
function admin_hidden_modules(array $data): array {
    $raw = (string)($data['site']['admin_hidden_modules'] ?? '');
    if ($raw === '') return [];
    $keys = array_filter(array_map('trim', explode(',', $raw)));
    return array_values(array_intersect($keys, array_keys(admin_hideable_modules())));
}

function admin_module_hidden(array $data, string $key): bool {
    return in_array($key, admin_hidden_modules($data), true);
}

/**
 * 后台全局搜索索引：每条 [标题, 关键词, p, 锚点, 一句说明, 前台位置]
 * 字段级条目由 model.php 的 $TYPES 自动生成（见 admin_search_index_from_types），
 * 这里是页面级与常用说法（邮箱/备案/背景/SMTP…）的手工条目。
 */
function admin_search_index(): array {
    $rows = [
        ['概览', '首页 待办 待处理 总览 dashboard', 'overview', '', '待处理留言、友链和最近内容', '后台首页'],
        ['媒体库', '图片 上传 图片库 素材 清理 无引用', 'media', '', '已上传图片复用与清理', '图库/正文插图'],
        ['数据中心', '访问日志 点击统计 数据分析 访客 流量 统计', 'data', '', '访问、点击与分析三页签', '仅后台可见'],
        ['访问日志', '访客 IP 访问记录 日志', 'data', 'tab-visits', '谁来过、从哪来', '仅后台可见'],
        ['点击统计', '点击 互动 统计', 'data', 'tab-analytics', '访客点了什么', '仅后台可见'],
        ['数据分析', '分析 趋势 来源 设备', 'data', 'tab-insight', '30 天趋势与来源', '仅后台可见'],
        ['部署体检', '体检 健康 安全 https data robots install 检查', 'perf', '', '部署是否安全，一眼看清', '仅后台可见'],
        ['登录日志', '登录 记录 爆破 异常 失败', 'loginlog', '', '谁在什么时候登录过后台', '仅后台可见'],
        ['备份恢复', '备份 还原 恢复 下载备份', 'backup', '', '备份与恢复站点数据', '仅后台可见'],
        ['回收站', '删除 恢复 误删', 'trash', '', '删掉的内容 7 天内可恢复', '仅后台可见'],
        ['版本升级', '升级 更新 版本', 'release', '', '检查并升级到新版本', '仅后台可见'],
        ['账号', '密码 改密码 用户名 登录账号', 'account', '', '后台登录账号与密码', '后台登录页'],
        ['留言管理', '留言 评论 回复 垃圾词 审核 待审核 带链接审核', 'messages', '', '回复、删除访客留言，审核带链接留言', '首页留言板'],
        ['友链申请', '友链 申请 审核 通过', 'friendapps', '', '审核访客提交的友链', '首页友链区'],
        ['装修中心', '外观 主题 颜色 圆角 背景 板块显隐 字体', 'studio', '', '改颜色、背景与板块显隐', '全站外观'],
        ['社交账号', '社交 链接 github 微博 b站 账号链接', 'site', 'set-socials', '页脚/侧栏的社交链接', '侧栏与页脚'],
        ['背景图片', '背景 背景图 壁纸 bg', 'studio', '', '在装修中心改全站背景图', '全站背景'],
        ['背景模糊', '背景 模糊 毛玻璃 面板 实底 透明 壁纸透出', 'studio', '', '在装修中心调背景模糊与面板实底', '全站背景'],
        ['联系邮箱', '邮箱 email 联系方式 电话 手机 地址', 'site', 'set-ct_email', '前台展示的联系方式', '首页联系区'],
        ['备案信息', '备案 ICP 公安备案 备案号', 'site', 'set-icp_text', '页脚备案号', '页脚'],
        ['SMTP 邮件设置', 'smtp 邮箱服务器 发信 通知邮件 授权码', 'site', 'set-smtp_host', '发通知邮件用的邮箱设置', '留言通知邮件'],
        ['邮件通知开关', '邮件 通知 新留言提醒 回复提醒', 'mail', '', '哪些事要发邮件提醒', '你的收件箱'],
        ['SEO 设置', 'seo 标题 描述 关键词 搜索引擎 百度验证', 'seo', '', '搜索引擎里显示的标题与描述', '搜索结果/分享卡片'],
        ['多语言', '语言 英文 翻译 i18n 词条', 'langs', '', '多语言词条与语言列表', '前台语言切换'],
        ['头像', '头像 avatar 头像图', 'site', 'set-avatar_img', '侧栏头像', '侧栏顶部'],
        ['站点名与口号', '站名 昵称 标题 口号 欢迎语 logo', 'site', 'set-name', '站点名、口号与欢迎语', '页头与首屏'],
        ['生日彩蛋', '生日 倒计时 祝福 彩蛋', 'site', 'set-birthday_enabled', '生日倒计时与祝福', '首页'],
        ['出生年份与生肖', '生肖 出生年份 属相 小动物 蛋糕', 'site', 'set-birthday_year', '生日蛋糕上的生肖小动物', '首页生日彩蛋'],
        ['App 下载', 'app 应用 安装包 apk 下载模块', 'site', 'set-app_title', 'App 下载板块', '首页 App 区'],
        ['年度回顾', '年度回顾 回顾 这一年 统计 热门', 'studio', '', '在装修中心板块显隐里开关回顾板块', '首页回顾区'],
        ['站长留言身份', '站长标签 qq 口令 身份', 'site', 'set-master_qq', '留言时显示站长标签', '留言板'],
        ['后台地址', '后台入口 改地址 隐藏后台 目录名', 'site', 'set-admin-access', '修改后台登录地址', '后台入口'],
        ['模块显示', '隐藏模块 关闭音乐 关闭多语言 显示隐藏', 'overview', 'set-modules', '用不到的模块收起来', '后台导航'],
        ['关于我', '简介 技能 雷达图 自我介绍', 'about', '', '简介与技能评分', '首页关于区'],
        ['音乐播放器', '音乐 歌曲 播放器 歌单', 'music', '', '曲目与播放器设置', '前台播放器'],
        ['订阅名单', '订阅 邮箱订阅 访客订阅 退订', 'subscribers', '', '订阅更新提醒的访客邮箱', '访客收件箱'],
        ['自动备份到邮箱', '自动备份 备份邮箱 定时备份', 'backup', '', '到期自动打包备份发到邮箱', '你的收件箱'],
        ['两步验证', 'totp 动态码 二次验证 验证器 恢复码', 'account', '', '登录加手机动态码', '后台登录页'],
        ['友链最新动态', '友链动态 rss 聚合 对方文章', 'friendapps', '', '友链区显示对方最新文章', '首页友链区'],
    ];
    return array_map(static function ($r) {
        return ['t' => $r[0], 'k' => $r[1], 'p' => $r[2], 'a' => $r[3], 'd' => $r[4], 'w' => $r[5]];
    }, $rows);
}

/** 从 $TYPES 字段定义自动生成字段级搜索条目（标题+说明+前台位置；分组标题也入索引） */
function admin_search_index_from_types(array $types): array {
    $out = [];
    foreach ($types as $p => $def) {
        if (!in_array($def['kind'] ?? '', ['settings'], true)) continue;
        $fields = (array)($def['fields'] ?? []);
        foreach ($fields as $i => $f) {
            $title = (string)($f['label'] ?? $f['key']);
            if (($f['type'] ?? '') === 'heading') {
                // 分组标题（如「基本信息」）本身也要能搜到，锚点落在分组标题上；
                // 把组内字段名并入关键词，搜组名或组内任一设置都能找到这一组。
                $members = [];
                for ($j = $i + 1; $j < count($fields); $j++) {
                    if (($fields[$j]['type'] ?? '') === 'heading') break;
                    $members[] = (string)($fields[$j]['label'] ?? $fields[$j]['key']);
                }
                $out[] = [
                    't' => $title,
                    'k' => $title . ' ' . implode(' ', $members) . ' ' . (string)$f['key'],
                    'p' => $p,
                    'a' => 'set-' . (string)$f['key'],
                    'd' => $members ? '这一组包括：' . implode('、', $members) : '',
                    'w' => (string)($def['label'] ?? ''),
                ];
                continue;
            }
            $out[] = [
                't' => $title,
                'k' => $title . ' ' . (string)($f['help'] ?? '') . ' ' . (string)($f['key'] ?? ''),
                'p' => $p,
                'a' => 'set-' . (string)$f['key'],
                'd' => (string)($f['help'] ?? ''),
                'w' => (string)($f['where'] ?? ''),
            ];
        }
    }
    return $out;
}

/**
 * 合并手工条目与字段条目并去重：同一页面同一锚点只留一条
 * （如「联系邮箱」手工与字段各一条，合并关键词/说明后只显示一条）。
 * 无锚点的页面级条目按「页面+标题」去重，背景图片/背景模糊这类同页不同题保留。
 */
function admin_search_merge(array $manual, array $fields): array {
    $out = [];
    $pos = [];
    foreach (array_merge($manual, $fields) as $r) {
        $anchor = (string)($r['a'] ?? '');
        $key = (string)$r['p'] . '#' . ($anchor !== '' ? $anchor : 't:' . (string)$r['t']);
        if (!isset($pos[$key])) {
            $pos[$key] = count($out);
            $out[] = $r;
            continue;
        }
        $i = $pos[$key];
        // 关键词并集（去重），标题保留先到的手工说法，说明/位置取更完整的一份
        $words = array_filter(array_map('trim', preg_split('/\s+/u', (string)$out[$i]['k'] . ' ' . (string)$r['k'] . ' ' . (string)$r['t'])));
        $out[$i]['k'] = implode(' ', array_unique($words));
        if (mb_strlen((string)($r['d'] ?? '')) > mb_strlen((string)($out[$i]['d'] ?? ''))) $out[$i]['d'] = $r['d'];
        if ((string)($out[$i]['w'] ?? '') === '') $out[$i]['w'] = (string)($r['w'] ?? '');
    }
    return $out;
}
