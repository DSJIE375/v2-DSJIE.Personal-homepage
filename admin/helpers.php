<?php
/**
 * 后台共享助手（概览 / 媒体库 / 部署体检 / 登录日志 / 内容状态共用）
 * ------------------------------------------------------------------
 * 草稿约定（与前台衔接）：
 *   存草稿时写 status='draft'，同时把 publish_at 设为远未来哨兵值
 *   ADMIN_DRAFT_PUBLISH_AT。前台已有的 sched_filter_data() 会把
 *   「还没到点」的内容全部过滤掉，所以草稿现在就不会出现在前台、
 *   搜索、RSS 与单篇页，不需要等前台改代码。
 *   用户原本填的定时时间保存在 publish_at_plan，点「发布」时恢复：
 *   恢复后若仍是未来时间 = 定时发布，留空/已过去 = 立即发布。
 *   前台同事后续可再按 status==='draft' 做显式过滤（双保险）。
 */

const ADMIN_DRAFT_PUBLISH_AT = '2099-01-01 00:00';

/** 内容状态：draft 草稿 / scheduled 定时 / live 已发布（兼容旧数据：无 status 按 publish_at 判断） */
function admin_item_state(array $item): string {
    if ((string)($item['status'] ?? '') === 'draft') return 'draft';
    if ((string)($item['publish_at'] ?? '') === ADMIN_DRAFT_PUBLISH_AT) return 'draft';
    return function_exists('sched_state') ? sched_state($item) : 'live';
}

/** 列表/概览里展示的标题（各类型标题字段不同） */
function admin_item_title(array $item): string {
    foreach (['title', 'caption', 'name'] as $k) {
        $v = trim((string)($item[$k] ?? ''));
        if ($v !== '') return $v;
    }
    return '未命名';
}

/** 前台查看地址（已发布才有意义）；无单篇页的类型回首页对应板块 */
function admin_item_front_url(string $type, array $item): string {
    $id = (string)($item['id'] ?? '');
    if ($id !== '' && in_array($type, ['works', 'essays', 'gallery', 'updates', 'downloads'], true)) {
        return '../item.php?type=' . $type . '&id=' . rawurlencode($id);
    }
    return '../index.php';
}

/** 某类型已用过的分类 / 标签（常用项点选的数据源） */
function admin_common_terms(array $data, string $type, string $field): array {
    $seen = [];
    foreach ((array)($data[$type] ?? []) as $row) {
        if (!is_array($row)) continue;
        $vals = $field === 'tags'
            ? (preg_split('/[,，]/u', (string)($row['tags'] ?? '')) ?: [])
            : [(string)($row['cat'] ?? '')];
        foreach ($vals as $v) {
            $v = trim((string)$v);
            if ($v !== '') $seen[$v] = ($seen[$v] ?? 0) + 1;
        }
    }
    arsort($seen);
    return array_slice(array_keys($seen), 0, 12);
}

/** 摘要自动生成：去掉 Markdown 记号，取前 120 字 */
function admin_auto_excerpt(string $text, int $len = 120): string {
    $t = preg_replace('/```.*?```/s', ' ', $text) ?? $text;
    $t = preg_replace('/!\[[^\]]*\]\([^)]*\)/', ' ', $t) ?? $t;
    $t = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $t) ?? $t;
    $t = str_replace(['#', '*', '`', '>', '~', '|'], ' ', $t);
    $t = trim(preg_replace('/\s+/u', ' ', strip_tags($t)) ?? $t);
    // 截断要带省略号，不然摘要像没写完就断了
    return mb_strlen($t, 'UTF-8') > $len ? rtrim(mb_substr($t, 0, $len, 'UTF-8')) . '…' : $t;
}

/** 保存反馈分类：ok 成功 / err 失败 / info 提示（决定 flash 样式与读屏角色） */
function admin_flash_type(string $msg): string {
    if ($msg === '') return 'info';
    foreach (['失败', '无效', '不存在', '已过期', '请先', '请填写', '请上传', '请检查', '不能为空', '不正确', '太频繁', '被锁定', '无法', '错误', '没有选中', '格式不对', '还没配好', '中止', '只支持', '未删除', '未覆盖'] as $bad) {
        if (strpos($msg, $bad) !== false) return 'err';
    }
    foreach (['已保存', '已发布', '已存草稿', '已删除', '已移入', '已恢复', '已复制', '已切换', '已调整', '已置顶', '已取消', '已清理', '已生成', '成功', '已更新', '已通过', '已拒绝', '已清空', '已改为', '已把', '已设置', '已生成', '已撤销'] as $ok) {
        if (strpos($msg, $ok) !== false) return 'ok';
    }
    return 'info';
}

/* =====================================================================
 * 登录日志：data/login-log.json（带 <?php exit;// 前缀，沿用限流文件写法）
 * 只记时间 / IP / 账号名 / 成功失败 / UA 摘要，绝不记密码。
 * ===================================================================== */
function admin_login_log_file(): string {
    return dirname(DATA_FILE) . '/login-log.json';
}

function admin_login_log_read(int $limit = 200): array {
    $file = admin_login_log_file();
    if (!is_file($file)) return [];
    $raw = (string)@file_get_contents($file);
    $raw = preg_replace('/^<\?php exit;\/\//', '', $raw) ?? $raw;
    $j = json_decode($raw, true);
    if (!is_array($j)) return [];
    return array_slice(array_reverse($j), 0, max(1, $limit));
}

function admin_login_log_add(bool $ok, string $user, string $note = ''): void {
    $file = admin_login_log_file();
    $rows = [];
    if (is_file($file)) {
        $raw = preg_replace('/^<\?php exit;\/\//', '', (string)@file_get_contents($file)) ?? '';
        $j = json_decode($raw, true);
        if (is_array($j)) $rows = $j;
    }
    $rows[] = [
        't'    => date('Y-m-d H:i:s'),
        'ip'   => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
        'user' => mb_substr($user, 0, 40, 'UTF-8'),
        'ok'   => $ok ? 1 : 0,
        'note' => mb_substr($note, 0, 60, 'UTF-8'),
        'ua'   => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120, 'UTF-8'),
    ];
    if (count($rows) > 300) $rows = array_slice($rows, -300);
    $json = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json !== false) @write_auto($file, '<?php exit;//' . $json);
}

/* =====================================================================
 * 部署体检：只读检查（生成保护文件需站长在体检页手动点击确认）
 * 返回 [level, 标题, 人话说明, 可选动作键]
 * ===================================================================== */
function admin_health_checks(): array {
    $root = dirname(__DIR__);
    $rows = [];

    // data/ 可达性：程序内无法可靠自测 HTTP 可达（不同服务器规则不同），
    // 检查保护文件是否齐全，并给出 Nginx 规则让站长对照。
    $hasHt = is_file($root . '/data/.htaccess');
    $hasIdx = is_file($root . '/data/index.php');
    if ($hasHt && $hasIdx) {
        $rows[] = ['ok', 'data/ 数据目录保护', '保护文件齐全。Nginx 不读 .htaccess，请确认配置含 location ^~ /data/ { deny all; }，并测试访问 /data/content.json 应被拒绝。', ''];
    } else {
        $rows[] = ['bad', 'data/ 数据目录保护', '缺少保护文件（' . (!$hasHt ? '.htaccess ' : '') . (!$hasIdx ? 'index.php' : '') . '），data/ 数据可能被直接下载。请点右侧按钮补齐；Nginx 还需在配置中添加 location ^~ /data/ { deny all; }。', 'fix_data'];
    }

    // uploads/ 禁执行
    $upHt = $root . '/uploads/.htaccess';
    $upBody = is_file($upHt) ? (string)@file_get_contents($upHt) : '';
    if ($upBody !== '' && (stripos($upBody, 'php') !== false)) {
        $rows[] = ['ok', 'uploads/ 上传目录禁执行', '已配置禁止在上传目录运行 PHP。Nginx 请另加：location ^~ /uploads/ { location ~ \\.php$ { deny all; } }。', ''];
    } else {
        $rows[] = ['warn', 'uploads/ 上传目录禁执行', '未发现禁执行规则。请点右侧按钮生成保护文件；Nginx 还需在服务器配置中添加规则。', 'fix_uploads'];
    }

    // HTTPS
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
    $rows[] = $https
        ? ['ok', 'HTTPS 加密访问', '当前后台走 HTTPS，登录密码在传输中是加密的。', '']
        : ['warn', 'HTTPS 加密访问', '当前未启用 HTTPS，登录密码可能被截获。请在主机面板开启 SSL 证书并强制跳转 HTTPS。', ''];

    // display_errors
    $de = strtolower(trim((string)ini_get('display_errors')));
    $deOn = in_array($de, ['1', 'on', 'true', 'yes'], true);
    $rows[] = $deOn
        ? ['warn', '错误信息显示（display_errors）', '当前已开启，程序出错时会向访客显示服务器路径。正式站点请关闭 display_errors，错误改记日志。', '']
        : ['ok', '错误信息显示（display_errors）', '已关闭，访客看不到服务器内部路径。', ''];

    // install.php（改名也算还在：按向导特征扫描根目录 php 文件）
    $wizardFiles = admin_install_wizard_files($root);
    $rows[] = $wizardFiles
        ? ['warn', '安装向导 install.php', '安装向导文件还在（' . implode('、', $wizardFiles) . '，改名也算）。建议删除；重装时可从程序包恢复。', '']
        : ['ok', '安装向导 install.php', '已删除，安装入口不存在。', ''];

    // robots 是否泄露后台名（robots.txt 或 inc/seo 生成逻辑不在本域，这里只查现存文件）
    $adminName = function_exists('admin_dir_name') ? admin_dir_name() : 'admin';
    $robots = is_file($root . '/robots.txt') ? (string)@file_get_contents($root . '/robots.txt') : '';
    if ($robots !== '' && $adminName !== '' && strpos($robots, $adminName) !== false) {
        $rows[] = ['bad', 'robots.txt 泄露后台地址', 'robots.txt 里写了后台目录名「' . $adminName . '」，会公开后台地址。请删除 robots.txt 中含该名称的行。', ''];
    } elseif ($robots !== '') {
        $rows[] = ['ok', 'robots.txt', '未发现后台目录名泄露。', ''];
    } else {
        $rows[] = ['info', 'robots.txt', '根目录暂无 robots.txt（可能由程序动态生成）。请确认生成内容不含后台目录名。', ''];
    }

    // config 备份文件
    $rows[] = is_file($root . '/config.php.bak')
        ? ['warn', 'config.php.bak 备份文件', '根目录存在配置备份文件，可能被直接下载。确认不需要后请删除。', '']
        : ['ok', 'config.php.bak 备份文件', '未发现可被下载的配置备份。', ''];

    // 目录可写
    $rows[] = is_writable(dirname(DATA_FILE))
        ? ['ok', 'data/ 可写', '后台保存、留言、日志都能正常写入。', '']
        : ['bad', 'data/ 可写', 'data/ 不可写，后台保存会失败。请把 data/ 属主设为运行 PHP 的用户、权限 755。', ''];
    $rows[] = is_dir($root . '/uploads') && is_writable($root . '/uploads')
        ? ['ok', 'uploads/ 可写', '图片上传可正常保存。', '']
        : ['warn', 'uploads/ 可写', 'uploads/ 不可写或不存在，上传图片会失败。请建好目录并给写权限（755）。', ''];

    // 自定义错误页（403/404/500）：文件在不在只是第一步，服务器不指向它们就不会显示。
    // Apache 靠根目录 .htaccess 的 ErrorDocument；Nginx 不读 .htaccess，
    // 必须在站点配置里写 error_page，程序内无法替站长改服务器配置，只能如实说明。
    $errFiles = is_file($root . '/403.php') && is_file($root . '/404.php') && is_file($root . '/500.php')
        && is_file($root . '/403.html') && is_file($root . '/404.html') && is_file($root . '/500.html');
    $rootHt = is_file($root . '/.htaccess') ? (string)@file_get_contents($root . '/.htaccess') : '';
    $htOk = strpos($rootHt, 'ErrorDocument 404') !== false && strpos($rootHt, 'ErrorDocument 403') !== false;
    // Nginx 推荐指向静态 .html：状态码由 error_page 保留，且不受 fastcgi 错误拦截
    // 影响（拦截开启时 PHP 错误页正文会被默认页替换）。已指向 .php 的也兼容：
    // 403.php 等在 Nginx 下会直接输出同名静态页内容并返回真实状态码。
    $nginxSnippet = 'error_page 403 /403.html; error_page 404 /404.html; error_page 500 502 503 504 /500.html;';
    if (!$errFiles) {
        $rows[] = ['warn', '自定义错误页（403/404/500）', '根目录缺少 403/404/500 错误页文件，访客将看到服务器默认报错页。请从程序包补回这六个文件。', ''];
    } elseif ($htOk) {
        $rows[] = ['ok', '自定义错误页（403/404/500）', '错误页文件齐全，Apache 已生效。Nginx 不读 .htaccess，请在宝塔「网站 → 设置 → 配置文件」的 server 段内加入：' . $nginxSnippet . ' 保存后重载 Nginx，已有 error_page 行请替换。完成后访问不存在的地址，应显示本站 404 页。', ''];
    } else {
        $rows[] = ['warn', '自定义错误页（403/404/500）', '错误页文件齐全，但尚未配置指向。Apache 请在根目录 .htaccess 添加 ErrorDocument 403 /403.php、404 /404.php、500 /500.php；Nginx 请在宝塔「网站 → 设置 → 配置文件」的 server 段内加入：' . $nginxSnippet . ' 保存后重载 Nginx，已有 error_page 行请替换。', ''];
    }

    // PHP 版本
    $rows[] = version_compare(PHP_VERSION, '8.0', '>=')
        ? ['ok', 'PHP 版本', '当前 PHP ' . PHP_VERSION . '，满足运行要求（8.0+）。', '']
        : ['warn', 'PHP 版本', '当前 PHP ' . PHP_VERSION . '，低于建议的 8.0，部分功能可能异常，请在主机面板切换到 PHP 8.x。', ''];

    return $rows;
}

/** 体检页「一键补齐」：只生成缺失的保护文件，绝不覆盖已有文件 */
function admin_health_fix(string $which): string {
    $root = dirname(__DIR__);
    if ($which === 'fix_data') {
        $done = [];
        if (!is_file($root . '/data/.htaccess')) {
            if (@file_put_contents($root . '/data/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n") !== false) $done[] = 'data/.htaccess';
        }
        if (!is_file($root . '/data/index.php')) {
            if (@file_put_contents($root . '/data/index.php', "<?php http_response_code(403); exit(\"Forbidden\");\n") !== false) $done[] = 'data/index.php';
        }
        return $done ? '已生成保护文件：' . implode('、', $done) . '（Nginx 还需在服务器配置里加 deny 规则）' : '保护文件已齐全，无需生成';
    }
    if ($which === 'fix_uploads') {
        $f = $root . '/uploads/.htaccess';
        if (is_file($f)) return 'uploads/.htaccess 已存在，未覆盖；请确认里面有禁止运行 PHP 的规则';
        $body = "# 上传目录只放图片/附件，禁止运行程序\n"
            . "<FilesMatch \"\\.(php|phtml|php\\d|cgi|pl|asp|aspx|jsp|shtml)$\">\n"
            . "    <IfModule mod_authz_core.c>\n        Require all denied\n    </IfModule>\n"
            . "    <IfModule !mod_authz_core.c>\n        Order allow,deny\n        Deny from all\n    </IfModule>\n</FilesMatch>\n"
            . "Options -ExecCGI\nphp_admin_flag engine off\n";
        return @file_put_contents($f, $body) !== false
            ? '已生成 uploads/.htaccess 禁执行规则（Nginx 需另在服务器配置加规则）'
            : '生成失败：uploads/ 目录不可写，请检查权限后重试';
    }
    return '未知操作';
}

/* =====================================================================
 * 媒体库：全站资产汇总（图片 / 音乐 / 歌词 / 视频 / 文件 / 其他）
 * 扫描范围：uploads/（含 uploads/music/ 音频与 LRC）+ files/（下载与
 *   App 安装包）+ images/、img/、assets/uploads/、upload/、media/ 等
 *   常见旧目录（如存在），再补上数据里引用到、且站内文件真实存在的
 *   本地路径——图库/作品展示图/笔记配图/头像/Logo/背景图/友链头像/
 *   音乐文件/音乐封面/歌词/下载文件/App 安装包/关于与动态内嵌图，
 *   素材库上线之前老版本传的文件，打开媒体库就能自动补录显示。
 * 排除：程序自带素材（assets/brand、assets/pwa、files/dsjie-* 等，
 *   含内置 Logo/PWA 图标/开发者收款码）、缩略图/缓存目录、data/
 *   内部文件、程序代码与配置文件（php/html/js/css 等不进媒体库）。
 * 删除保护：只有 uploads/ 内未引用的文件可删；旧目录/引用补录的
 *   只显示 + 标引用状态，防误删程序文件或站长手动放的文件。
 * 引用判断：结构化解析内容/设置/歌单得出「被哪里引用」，再用
 *   data/*.json|php 文本兜底搜索。宁可误报「已引用」也不误删。
 * ===================================================================== */

/** 媒体类型：kind => [中文名, 扩展名表]；不在表里的安全文件归「其他」 */
function admin_media_kinds(): array {
    return [
        'image'  => ['图片', ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif', 'bmp', 'ico']],
        'audio'  => ['音乐', ['mp3', 'm4a', 'aac', 'ogg', 'oga', 'opus', 'wav', 'flac', 'weba']],
        'lyrics' => ['歌词', ['lrc']],
        'video'  => ['视频', ['mp4', 'webm', 'mov', 'm4v', 'mkv', 'avi']],
        'file'   => ['文件', ['pdf', 'txt', 'md', 'csv', 'json', 'zip', 'rar', '7z',
                              'apk', 'exe', 'msi', 'dmg', 'ipa', 'appx', 'aab',
                              'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
                              'odt', 'ods', 'odp', 'epub']],
        'other'  => ['其他', []],
    ];
}

function admin_media_kind(string $ext): string {
    $ext = strtolower($ext);
    foreach (admin_media_kinds() as $kind => $def) {
        if (in_array($ext, $def[1], true)) return $kind;
    }
    return 'other';
}

function admin_media_kind_label(string $kind): string {
    $kinds = admin_media_kinds();
    return $kinds[$kind][0] ?? '其他';
}

/** 来源分类：key => 中文名（筛选下拉与卡片标注共用） */
function admin_media_source_labels(): array {
    return [
        'upload'     => '上传',
        'gallery'    => '图库',
        'works'      => '作品',
        'essays'     => '笔记',
        'updates'    => '动态',
        'about'      => '关于我',
        'background' => '背景图',
        'avatar'     => '头像',
        'logo'       => 'Logo/图标',
        'music'      => '音乐',
        'cover'      => '音乐封面',
        'lyrics'     => '歌词',
        'download'   => '下载',
        'app'        => 'App安装包',
        'friend'     => '友链头像',
        'message'    => '留言',
        'social'     => '社交链接',
        'files'      => '下载目录',
        'legacy'     => '旧目录',
        'reference'  => '内容引用',
        'other'      => '其他引用',
        'external'   => '外链',
        'missing'    => '文件缺失',
    ];
}

/** 媒体库排除判断：程序自带素材 / 缓存 / data 内部文件 / 代码配置不进媒体库 */
function admin_media_excluded(string $rel): bool {
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    foreach (['data/', 'assets/brand/', 'assets/pwa/', 'assets/css/', 'assets/js/',
              'assets/misans/', 'custom/', 'inc/', 'admin/', 'templates/', 'src/',
              'tools/', 'install-data/', 'introduce/', 'docs/'] as $pre) {
        if (strpos($rel, $pre) === 0) return true;
    }
    $parts = explode('/', $rel);
    foreach ($parts as $seg) {
        if (in_array(strtolower($seg), ['thumbs', 'thumb', 'thumbnails', 'cache', '.cache', '_thumb', '.git'], true)) return true;
    }
    $base = strtolower((string)end($parts));
    if (in_array($base, ['index.php', 'index.html', '.htaccess', '.gitkeep', 'config.php'], true)) return true;
    $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
    if (in_array($ext, ['php', 'phtml', 'html', 'htm', 'js', 'css', 'scss', 'map',
                         'ini', 'log', 'sql', 'sh', 'bat', 'lock', 'dist'], true)) return true;
    if (strpos($rel, 'files/') === 0 && strpos($base, 'dsjie-') === 0) return true;
    foreach (['dsjie-logo', 'dsjie-icon', 'dev-wechat-qr', 'dev-alipay-qr', 'gonganlogo', 'icplogo'] as $brand) {
        if (strpos($base, $brand) === 0) return true;
    }
    return false;
}

/**
 * 把字段值归一化成站内相对路径；外链/穿越/data URI 返回 null。
 * 本站完整 URL（同域名）取路径部分；站外 URL 只有路径里含
 * uploads/files 等站内目录段时才认（防外站同名路径误报引用）。
 */
function admin_media_norm_ref(string $value): ?string {
    $v = trim($value);
    $v = trim($v, " \t\n\r\0\x0B\"'()[]<>`");
    if ($v === '' || preg_match('#^(data:|javascript:|mailto:|tel:)#i', $v)) return null;
    if (preg_match('#^(?:https?:)?//#i', $v)) {
        $parts = parse_url(strpos($v, '//') === 0 ? 'https:' . $v : $v);
        if (!is_array($parts) || empty($parts['path'])) return null;
        $host = strtolower((string)($parts['host'] ?? ''));
        $self = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        $path = urldecode((string)$parts['path']);
        if ($host !== '' && $self !== '' && $host === $self) {
            $v = $path;
        } elseif (preg_match('#/(uploads|files|images|img|media|upload)/(.+)$#', $path, $m)) {
            $v = $m[1] . '/' . $m[2];
        } elseif (preg_match('/\.[A-Za-z0-9]{1,10}$/', $path)) {
            // 外站/旧域名链接（如主站配置复制到 demo 后 logo 仍指主站）：
            // 保留路径作引用候选，站内同路径文件存在才补录并标已引用，防误删。
            $v = $path;
        } else {
            return null;
        }
    }
    $v = str_replace('\\', '/', $v);
    $v = (string)preg_replace('/[?#].*$/', '', $v);
    $v = urldecode(trim($v));
    $v = ltrim($v, '/');
    while (strpos($v, './') === 0 || strpos($v, '../') === 0) {
        $v = substr($v, strpos($v, '/') + 1);
    }
    if ($v === '' || strpos($v, '..') !== false || strpos($v, ':') !== false) return null;
    if (!preg_match('/\.[A-Za-z0-9]{1,10}$/', $v)) return null;
    return $v;
}

/** 从正文/HTML/Markdown 里抽站内文件路径（配图、附件链接等） */
function admin_media_extract_refs(string $text): array {
    if ($text === '') return [];
    $exts = [];
    foreach (admin_media_kinds() as $def) $exts = array_merge($exts, $def[1]);
    $out = [];
    $pat = '#(?:https?://[^\s"\'<>()\[\]\\\\]+|/?[^\s"\'<>()\[\]\\\\]+)\.(?:' . implode('|', $exts) . ')(?:\?[^\s"\'<>\\\\]*)?#iu';
    if (preg_match_all($pat, str_replace('\\/', '/', $text), $m)) {
        foreach (array_slice(array_unique($m[0]), 0, 2000) as $cand) {
            $rel = admin_media_norm_ref((string)$cand);
            if ($rel !== null) $out[$rel] = true;
        }
    }
    return array_keys($out);
}

/**
 * 结构化引用地图：rel => ['keys' => 来源key表, 'labels' => 「图库《x》」表]
 * 覆盖站点设置（Logo/头像/背景/App 包）、各内容类型、歌单、留言、社交链接。
 */
function admin_media_ref_map(array $data): array {
    $map = [];
    $add = static function (?string $rel, string $key, string $label) use (&$map): void {
        if ($rel === null || $rel === '' || admin_media_excluded($rel)) return;
        if (!isset($map[$rel])) $map[$rel] = ['keys' => [], 'labels' => []];
        if (!in_array($key, $map[$rel]['keys'], true)) $map[$rel]['keys'][] = $key;
        if (!in_array($label, $map[$rel]['labels'], true) && count($map[$rel]['labels']) < 8) {
            $map[$rel]['labels'][] = $label;
        }
    };
    $addField = static function ($value, string $key, string $label) use ($add): void {
        if (!is_string($value) || trim($value) === '') return;
        $rel = admin_media_norm_ref($value);
        $add($rel, $key, $label);
        if ($rel !== null && strpos($rel, '/') === false) {
            // 裸文件名兼容：头像/logo 老数据可能只写文件名，实际文件在 uploads/
            $add('uploads/' . $rel, $key, $label);
            $add('files/' . $rel, $key, $label);
        } elseif ($rel !== null) {
            // 路径对不上时同名文件也算引用（宁可误报已引用，不误删 logo/头像）
            $add('uploads/' . basename($rel), $key, $label);
        }
    };
    $addText = static function ($value, string $key, string $label) use ($add): void {
        if (!is_string($value) || $value === '') return;
        foreach (admin_media_extract_refs($value) as $rel) $add($rel, $key, $label);
    };
    $title = static function (array $item, string $fallback): string {
        $t = admin_item_title($item);
        return $t === '未命名' ? $fallback : '《' . mb_substr($t, 0, 24, 'UTF-8') . '》';
    };

    $site = (array)($data['site'] ?? []);
    $addField($site['logo'] ?? '', 'logo', 'Logo/图标（分享图）');
    $addField($site['avatar_img'] ?? '', 'avatar', '头像');
    $addField($site['bg_image'] ?? '', 'background', '背景图');
    $addField($site['app_file'] ?? '', 'app', 'App安装包');
    foreach ((array)($site['socials'] ?? []) as $s) {
        if (is_array($s)) $addField($s['url'] ?? '', 'social', '社交链接');
    }
    // 站点设置兜底：递归扫全部字符串字段（logo/头像/背景/分享图等新旧字段都覆盖）
    $walkSite = static function ($v) use (&$walkSite, $addText): void {
        if (is_array($v)) { foreach ($v as $x) $walkSite($x); return; }
        if (is_string($v) && $v !== '') $addText($v, 'other', '站点设置');
    };
    $walkSite($site);
    $addText((string)($data['about']['intro'] ?? ''), 'about', '关于我');

    foreach ((array)($data['works'] ?? []) as $item) {
        if (!is_array($item)) continue;
        $lb = '作品' . $title($item, '');
        $addField($item['pic'] ?? '', 'works', $lb);
        $addText((string)($item['desc'] ?? ''), 'works', $lb);
    }
    foreach ((array)($data['essays'] ?? []) as $item) {
        if (!is_array($item)) continue;
        $lb = '笔记' . $title($item, '');
        $addText((string)($item['content'] ?? ''), 'essays', $lb);
        $addText((string)($item['excerpt'] ?? ''), 'essays', $lb);
    }
    foreach ((array)($data['gallery'] ?? []) as $item) {
        if (is_array($item)) $addField($item['img'] ?? '', 'gallery', '图库' . $title($item, ''));
    }
    foreach ((array)($data['downloads'] ?? []) as $item) {
        if (is_array($item)) $addField($item['file'] ?? '', 'download', '下载' . $title($item, ''));
    }
    foreach ((array)($data['friends'] ?? []) as $item) {
        if (is_array($item)) $addField($item['avatar'] ?? '', 'friend', '友链' . $title($item, '') . '头像');
    }
    foreach ((array)($data['updates'] ?? []) as $item) {
        if (!is_array($item)) continue;
        $lb = '动态' . $title($item, '');
        $addText((string)($item['text'] ?? ''), 'updates', $lb);
    }
    foreach ((array)($data['messages'] ?? []) as $msg) {
        if (!is_array($msg)) continue;
        $addText((string)($msg['text'] ?? ''), 'message', '留言');
        foreach ((array)($msg['replies'] ?? []) as $r) {
            if (is_array($r)) $addText((string)($r['text'] ?? ''), 'message', '留言回复');
        }
    }

    // 友链申请 data/friend_apps.json：申请者头像（待审核也算引用，防误删）
    $faFile = dirname(DATA_FILE) . '/friend_apps.json';
    if (is_file($faFile)) {
        $raw = preg_replace('/^<\?php exit;\/\//', '', (string)@file_get_contents($faFile)) ?? '';
        $apps = json_decode(ltrim($raw, "\xEF\xBB\xBF"), true);
        foreach ((array)$apps as $app) {
            if (is_array($app)) $addField($app['avatar'] ?? '', 'friend', '友链申请头像');
        }
    }

    // 歌单 data/music.json：音频 / 封面 / 歌词
    $musicFile = dirname(DATA_FILE) . '/music.json';
    if (is_file($musicFile)) {
        $raw = preg_replace('/^<\?php exit;\/\//', '', (string)@file_get_contents($musicFile)) ?? '';
        $music = json_decode(ltrim($raw, "\xEF\xBB\xBF"), true);
        foreach ((array)($music['tracks'] ?? []) as $track) {
            if (!is_array($track)) continue;
            $name = trim((string)($track['title'] ?? ''));
            $suffix = $name !== '' ? '《' . mb_substr($name, 0, 24, 'UTF-8') . '》' : '';
            $addField($track['file'] ?? '', 'music', '音乐' . $suffix);
            $addField($track['cover'] ?? '', 'cover', '音乐封面' . $suffix);
            $addField($track['lyrics'] ?? '', 'lyrics', '歌词' . $suffix);
        }
    }
    return $map;
}

/** 歌单曲目地图：音频/歌词 rel => [歌名, 歌手, 封面rel]，媒体库图块分辨用 */
function admin_media_track_map(): array {
    $map = [];
    $musicFile = dirname(DATA_FILE) . '/music.json';
    if (!is_file($musicFile)) return $map;
    $raw = preg_replace('/^<\?php exit;\/\//', '', (string)@file_get_contents($musicFile)) ?? '';
    $music = json_decode(ltrim($raw, "\xEF\xBB\xBF"), true);
    foreach ((array)($music['tracks'] ?? []) as $track) {
        if (!is_array($track)) continue;
        $info = [
            'title'  => trim((string)($track['title'] ?? '')),
            'artist' => trim((string)($track['artist'] ?? '')),
            'cover'  => admin_media_norm_ref((string)($track['cover'] ?? '')) ?? '',
        ];
        foreach (['file', 'lyrics'] as $k) {
            $rel = admin_media_norm_ref((string)($track[$k] ?? ''));
            if ($rel !== null && $rel !== '') $map[$rel] = $info;
        }
    }
    return $map;
}

/** 歌词预览：读文件头，剥时间轴/元信息，取前两句；顺带捞 [ti:]/[ar:] 兜底歌名歌手 */
function admin_media_lyrics_preview(string $abs): array {
    $head = (string)@file_get_contents($abs, false, null, 0, 16384);
    $head = ltrim($head, "\xEF\xBB\xBF");
    if (!mb_check_encoding($head, 'UTF-8')) {
        $conv = @mb_convert_encoding($head, 'UTF-8', 'GB18030');
        if (is_string($conv) && $conv !== '') $head = $conv;
    }
    $lines = [];
    $ti = '';
    $ar = '';
    foreach (preg_split('/\r\n|\r|\n/', $head) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (preg_match('/^\[(ti|ar):(.*)\]$/i', $line, $m)) {
            if (strtolower($m[1]) === 'ti') $ti = trim($m[2]); else $ar = trim($m[2]);
            continue;
        }
        $text = trim((string)preg_replace('/\[[0-9:.]+\]/', '', $line));
        $text = trim((string)preg_replace('/^\[[a-zA-Z#][^\]]*\]$/', '', $text));
        if ($text === '') continue;
        $lines[] = mb_substr($text, 0, 60, 'UTF-8');
        if (count($lines) >= 2) break;
    }
    return ['lines' => $lines, 'title' => $ti, 'artist' => $ar];
}

function admin_media_list(array $data): array {
    static $cacheKey = null;
    static $cacheRows = null;
    $musicFile = dirname(DATA_FILE) . '/music.json';
    $key = md5((string)json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . '|' . (is_file($musicFile) ? (int)@filemtime($musicFile) . ':' . (int)@filesize($musicFile) : '0'));
    if ($cacheKey === $key && is_array($cacheRows)) return $cacheRows;

    $root = dirname(__DIR__);
    $maxRows = 3000; // 扫描上限：文件再多也不拖慢后台

    $hay = '';
    foreach (glob(dirname(DATA_FILE) . '/*.{json,php}', GLOB_BRACE) ?: [] as $f) {
        if (in_array(basename($f), ['login-log.json', 'ratelimit.json', 'i18n.json'], true)) continue;
        $hay .= (string)@file_get_contents($f) . "\n";
    }
    $hay .= (string)json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $hayNorm = str_replace('\\/', '/', $hay);
    $hayNorm .= "\n" . urldecode(html_entity_decode($hayNorm, ENT_QUOTES, 'UTF-8'));

    $refMap = admin_media_ref_map($data);
    $trackMap = admin_media_track_map();
    $sourceLabels = admin_media_source_labels();
    $exifReady = is_file(__DIR__ . '/../inc/exif.php');
    if ($exifReady) require_once __DIR__ . '/../inc/exif.php';

    $rows = [];   // rel => row，天然去重
    $add = static function (string $rel, string $origin, bool $forceUsed = false)
        use (&$rows, $root, $hayNorm, $maxRows, $refMap, $trackMap, $sourceLabels, $exifReady): void {
        if (count($rows) >= $maxRows) return;
        $rel = ltrim(str_replace('\\', '/', $rel), '/');
        if ($rel === '' || isset($rows[$rel]) || admin_media_excluded($rel)) return;
        $abs = $root . '/' . $rel;
        if (!is_file($abs)) return;
        // realpath 复查：符号链接指到站外 / data 内的不收
        $real = realpath($abs);
        $realRoot = realpath($root);
        if ($real === false || $realRoot === false || strpos($real, $realRoot . DIRECTORY_SEPARATOR) !== 0) return;
        $realRel = str_replace('\\', '/', substr($real, strlen($realRoot) + 1));
        if (admin_media_excluded($realRel)) return;

        $name = basename($rel);
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        $kind = admin_media_kind($ext);
        $size = (int)@filesize($abs);
        $time = (int)@filemtime($abs);
        $refs = $refMap[$rel]['labels'] ?? [];
        $used = $forceUsed || $refs !== []
            || strpos($hayNorm, $rel) !== false || strpos($hayNorm, $name) !== false;
        if ($used && $refs === []) $refs = ['其他引用'];

        // 来源分类：引用来源 + 所在目录来源，筛选时任一命中即显示
        $sources = $refMap[$rel]['keys'] ?? [];
        if ($used && $sources === []) $sources[] = 'other';
        if (strpos($rel, 'uploads/music/') === 0) {
            $sources[] = $kind === 'lyrics' ? 'lyrics' : 'music';
        } elseif (strpos($rel, 'uploads/') === 0) {
            $sources[] = 'upload';
        } elseif (strpos($rel, 'files/') === 0) {
            $sources[] = 'files';
        } elseif (preg_match('#^(images|img|media|upload|assets/uploads)/#', $rel)) {
            $sources[] = 'legacy';
        } else {
            $sources[] = 'reference';
        }
        $sources = array_values(array_unique($sources));

        // 图片尺寸（SVG 读 width/height 或 viewBox）
        $width = 0;
        $height = 0;
        if ($kind === 'image' && $ext !== 'svg') {
            $sz = @getimagesize($abs);
            if (is_array($sz)) { $width = (int)($sz[0] ?? 0); $height = (int)($sz[1] ?? 0); }
        } elseif ($ext === 'svg') {
            $head = (string)@file_get_contents($abs, false, null, 0, 4096);
            if (preg_match('/\bwidth=["\']([\d.]+)/', $head, $mw)
                && preg_match('/\bheight=["\']([\d.]+)/', $head, $mh)) {
                $width = (int)round((float)$mw[1]);
                $height = (int)round((float)$mh[1]);
            } elseif (preg_match('/viewBox=["\'][\d.\-]+\s+[\d.\-]+\s+([\d.]+)\s+([\d.]+)/', $head, $mv)) {
                $width = (int)round((float)$mv[1]);
                $height = (int)round((float)$mv[2]);
            }
        }

        // EXIF 一行（只读存档/现读解析，不写盘；无 GPS）
        $exif = '';
        if ($exifReady && in_array($ext, ['jpg', 'jpeg', 'webp'], true)
            && function_exists('exif_store_read') && function_exists('exif_format_line')) {
            $info = exif_store_read($rel, $time, $size);
            if ($info === null && function_exists('exif_extract_file')) $info = exif_extract_file($abs);
            if (is_array($info) && $info !== []) $exif = exif_format_line($info);
        }

        // 图块分辨信息：曲目歌名/歌手/封面、歌词前两句（图块无背景色，统一毛玻璃）
        $track = $trackMap[$rel] ?? ['title' => '', 'artist' => '', 'cover' => ''];
        $lyricLines = [];
        if ($kind === 'lyrics') {
            $pv = admin_media_lyrics_preview($abs);
            $lyricLines = $pv['lines'];
            if ($track['title'] === '') $track['title'] = $pv['title'];
            if ($track['artist'] === '') $track['artist'] = $pv['artist'];
        }
        $coverRel = '';
        if ($kind === 'audio' && $track['cover'] !== ''
            && admin_media_kind(strtolower(pathinfo($track['cover'], PATHINFO_EXTENSION))) === 'image'
            && is_file($root . '/' . $track['cover']) && !admin_media_excluded($track['cover'])) {
            $coverRel = $track['cover'];
        }
        $rows[$rel] = [
            'track_title'   => $track['title'],
            'track_artist'  => $track['artist'],
            'cover_rel'     => $coverRel,
            'lyric_lines'   => $lyricLines,
            'rel'           => $rel,
            'name'          => $name,
            'ext'           => $ext,
            'kind'          => $kind,
            'kind_label'    => admin_media_kind_label($kind),
            'size'          => $size,
            'time'          => $time,
            'width'         => $width,
            'height'        => $height,
            'used'          => $used,
            'refs'          => $refs,
            'sources'       => $sources,
            'source_labels' => array_map(static function ($k) use ($sourceLabels) {
                return $sourceLabels[$k] ?? $k;
            }, $sources),
            'source'        => $origin,
            'exif'          => $exif,
            'deletable'     => strpos($rel, 'uploads/') === 0,
            'external'      => '',
            'missing'       => false,
        ];
    };

    // 1) 目录扫描：uploads/（含 music 子目录）+ files/ + 常见旧目录（存在才扫）
    $scanDirs = ['uploads', 'files', 'images', 'img', 'assets/uploads', 'upload', 'media'];
    foreach ($scanDirs as $scanDir) {
        $dir = $root . '/' . $scanDir;
        if (!is_dir($dir) || count($rows) >= $maxRows) continue;
        try {
            $inner = new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS);
            $filtered = new RecursiveCallbackFilterIterator($inner, static function ($cur) {
                if ($cur->isDir()) {
                    return !in_array(strtolower($cur->getFilename()),
                        ['thumbs', 'thumb', 'thumbnails', 'cache', '.cache', '_thumb', '.git'], true);
                }
                return true;
            });
            $it = new RecursiveIteratorIterator($filtered);
            foreach ($it as $f) {
                if (count($rows) >= $maxRows) break;
                if (!$f->isFile()) continue;
                $rel = $scanDir . '/' . str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1));
                $add($rel, $scanDir . '/');
            }
        } catch (Throwable $e) {
            // 某个旧目录权限异常不拖垮整个媒体库
            continue;
        }
    }

    // 2) 结构化引用补录：内容/设置/歌单里写到的本地文件，站内存在就显示
    foreach (array_keys($refMap) as $rel) {
        if (count($rows) >= $maxRows) break;
        if (isset($rows[$rel])) continue;
        $dirPart = dirname($rel);
        $add($rel, ($dirPart === '.' || $dirPart === '') ? '站根目录' : $dirPart . '/', true);
    }

    // 3) 文本兜底补录：数据文件里出现的本地文件路径（老数据/未知字段）
    foreach (admin_media_extract_refs($hayNorm) as $cand) {
        if (count($rows) >= $maxRows) break;
        if (isset($rows[$cand])) continue;
        $dirPart = dirname($cand);
        $add($cand, ($dirPart === '.' || $dirPart === '') ? '站根目录' : $dirPart . '/', true);
    }

    // 外链/缺失曲目条目：歌单里有、站内没文件的音乐/歌词/封面也要在库中可见，
    // 否则分类里连「音乐/歌词」都没有，站长以为文件丢了。只显示，不可删。
    $musicRaw = is_file($musicFile)
        ? json_decode(ltrim((string)preg_replace('/^<\?php exit;\/\//', '', (string)@file_get_contents($musicFile)), "\xEF\xBB\xBF"), true)
        : null;
    foreach ((array)($musicRaw['tracks'] ?? []) as $track) {
        if (!is_array($track)) continue;
        $tTitle = trim((string)($track['title'] ?? ''));
        $tArtist = trim((string)($track['artist'] ?? ''));
        foreach (['file' => 'audio', 'lyrics' => 'lyrics', 'cover' => 'image'] as $field => $kind) {
            $val = trim((string)($track[$field] ?? ''));
            if ($val === '') continue;
            $rel = admin_media_norm_ref($val);
            if ($rel !== null && isset($rows[$rel])) continue;
            if ($rel !== null && is_file($root . '/' . $rel) && !admin_media_excluded($rel)) continue;
            $isExt = (bool)preg_match('#^(?:https?:)?//#i', $val);
            $ext = strtolower(pathinfo((string)parse_url($val, PHP_URL_PATH), PATHINFO_EXTENSION));
            if ($ext === '') $ext = $field === 'file' ? 'mp3' : ($field === 'lyrics' ? 'lrc' : 'jpg');
            $rowKey = ($isExt ? 'ext:' : 'missing:') . $val;
            if (isset($rows[$rowKey])) continue;
            $label = ($field === 'file' ? '音乐' : ($field === 'lyrics' ? '歌词' : '音乐封面'))
                . ($tTitle !== '' ? '《' . mb_substr($tTitle, 0, 24, 'UTF-8') . '》' : '');
            $rows[$rowKey] = [
                'track_title' => $tTitle, 'track_artist' => $tArtist,
                'cover_rel' => '', 'lyric_lines' => [],
                'rel' => $isExt ? $val : ($rel ?? $val),
                'name' => $tTitle !== '' ? $tTitle : basename((string)parse_url($val, PHP_URL_PATH)),
                'ext' => $ext, 'kind' => $kind, 'kind_label' => admin_media_kind_label($kind),
                'size' => 0, 'time' => 0, 'width' => 0, 'height' => 0,
                'used' => true, 'refs' => [$label],
                /* 来源同时带用途与存放方式：筛选「外链」能找到，
                   卡片也写清是「音乐封面 · 外链」而不是只有一个「外链」 */
                'sources' => [$field === 'file' ? 'music' : ($field === 'lyrics' ? 'lyrics' : 'cover'),
                              $isExt ? 'external' : 'missing'],
                'source_labels' => [($field === 'file' ? '音乐' : ($field === 'lyrics' ? '歌词' : '音乐封面')),
                                    $isExt ? '外链' : '文件缺失'],
                'source' => $isExt ? '外链' : '站内缺失', 'exif' => '',
                'deletable' => false, 'external' => $isExt ? $val : '', 'missing' => !$isExt,
            ];
        }
    }

    $rows = array_values($rows);
    usort($rows, static function ($a, $b) { return $b['time'] <=> $a['time']; });
    $cacheKey = $key;
    $cacheRows = $rows;
    return $rows;
}

/** 删除媒体文件：只允许删 uploads/ 内、且当前未被引用的文件（服务端复查） */
function admin_media_delete(array $data, string $rel): string {
    $root = dirname(__DIR__);
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if (strpos($rel, '..') !== false) return '路径无效，未删除';
    if (strpos($rel, 'uploads/') !== 0) {
        return '该文件不在 uploads/ 内，媒体库不予删除；如需删除，请使用服务器文件管理。';
    }
    $abs = $root . '/' . $rel;
    $realDir = realpath($root . '/uploads');
    $real = realpath($abs);
    if ($real === false || $realDir === false || strpos($real, $realDir . DIRECTORY_SEPARATOR) !== 0) {
        return '文件不存在或不在 uploads/ 内，未删除';
    }
    foreach (admin_media_list($data) as $row) {
        if ($row['rel'] === $rel && $row['used']) {
            $where = !empty($row['refs']) ? '（' . implode('、', array_slice($row['refs'], 0, 4)) . '）' : '';
            return '这个文件还在被引用' . $where . '，未删除（先在对应内容里换掉它再清理）';
        }
    }
    return @unlink($real) ? '已删除未引用文件：' . basename($rel) : '删除失败：文件权限不足，请检查 uploads/ 权限';
}

function admin_fmt_size(int $b): string {
    if ($b >= 1048576) return round($b / 1048576, 2) . ' MB';
    if ($b >= 1024) return round($b / 1024, 1) . ' KB';
    return $b . ' B';
}

/* =====================================================================
 * 开站清单 + 示例内容识别（A2）
 * 示例识别（宁可少删、不可误删）：
 *   1) 新安装的示例条目带 "_sample": true 标记；站长在后台编辑保存
 *      该条目时标记会被摘掉（见 post-router save_item/copy_item），
 *      所以带标记 = 从未被站长改过的原样示例。
 *   2) 老安装没有标记：必须「id 是已知的 demo-* 且标题与示例原文
 *      完全一致」两个条件同时满足才算示例；改过标题的条目一律
 *      当作站长自己的内容，绝不删。
 * ===================================================================== */

/** 已知示例条目：类型 => [id => 示例标题原文] */
function admin_sample_known(): array {
    return [
        'works'     => ['demo-work-1' => 'DSJIE 个人主页开源项目'],
        'essays'    => ['demo-essay-1' => '示例笔记'],
        'gallery'   => ['demo-gallery-1' => '示例图片'],
        'updates'   => ['demo-update-1' => 'DSJIE 个人主页开源项目'],
        'friends'   => ['demo-friend-1' => '示例友链'],
        'downloads' => ['demo-download-1' => '示例文件.txt'],
    ];
}

/** 单条内容是不是未被改动的示例 */
function admin_is_sample_item(string $type, array $item): bool {
    if (!empty($item['_sample'])) return true;
    $known = admin_sample_known()[$type] ?? [];
    $id = (string)($item['id'] ?? '');
    if ($id === '' || !isset($known[$id])) return false;
    return admin_item_title($item) === $known[$id];
}

/** 全部示例条目：[type => [item, ...]]，无示例的类型不出现 */
function admin_sample_items(array $data): array {
    $out = [];
    foreach (array_keys(admin_sample_known()) as $type) {
        foreach ((array)($data[$type] ?? []) as $item) {
            if (is_array($item) && admin_is_sample_item($type, $item)) $out[$type][] = $item;
        }
    }
    return $out;
}

function admin_sample_count(array $data): int {
    $n = 0;
    foreach (admin_sample_items($data) as $rows) $n += count($rows);
    return $n;
}

/**
 * 站点根目录里还留着的安装向导文件（改名也算）：
 * 扫描根目录 *.php 的文件头特征，只读前 8KB，不执行。
 * @return string[] 文件名列表
 */
function admin_install_wizard_files(?string $root = null): array {
    $root = $root ?? dirname(__DIR__);
    $found = [];
    foreach ((array)@glob(rtrim($root, '/') . '/*.php') as $file) {
        if (!is_file($file)) continue;
        $head = (string)@file_get_contents($file, false, null, 0, 8192);
        if (strpos($head, 'DSJIE_INSTALL_STATE') !== false
            || strpos($head, '安装向导 install.php') !== false) {
            $found[] = basename($file);
        }
    }
    sort($found);
    return $found;
}

/**
 * 开站清单五项的完成检测（自动打勾，站长不用手动勾）
 * 返回 [['key','label','hint','href','done'], ...]
 */
function admin_setup_checklist(array $data): array {
    $site = (array)($data['site'] ?? []);
    $nickname = trim((string)($site['nickname'] ?? ''));
    $siteName = trim((string)($site['name'] ?? ''));
    // 昵称留空会用站点名，所以「站点名已改成自己的」也算完成，不强迫填昵称
    $nameIsOwn = $siteName !== '' && strpos($siteName, 'DSJIE') === false;
    $avatarImg = trim((string)($site['avatar_img'] ?? ''));
    $avatarText = trim((string)($site['avatar'] ?? ''));
    // 文字头像在前台优先于示例默认 logo（setup/avatar_markup 已对齐），可放心打勾
    $customAvatar = ($avatarImg !== '' && strpos($avatarImg, 'dsjie-logo') === false) || $avatarText !== '';

    $intro = trim(strip_tags((string)($data['about']['intro'] ?? '')));
    $introIsSample = $intro === ''
        || strpos($intro, '欢迎来到 DSJIE') !== false
        || strpos($intro, '你可以在后台「关于我」中修改') !== false;

    // 「发第一篇」只算自己发布的内容，友链不算发文
    $hasOwn = false;
    foreach (['works', 'essays', 'gallery', 'updates', 'downloads'] as $type) {
        foreach ((array)($data[$type] ?? []) as $item) {
            if (!is_array($item) || admin_is_sample_item($type, $item)) continue;
            if (admin_item_state($item) === 'live') { $hasOwn = true; break 2; }
        }
    }

    $samples = admin_sample_count($data);
    $wizardFiles = admin_install_wizard_files();
    $installGone = $wizardFiles === [];

    return [
        ['key' => 'profile', 'label' => '换上自己的头像和名字',
         'hint' => '昵称显示在头像下方，留空则用站点名；头像可使用图片链接或文字。',
         'href' => 'index.php?p=site#set-nickname',
         'done' => ($nickname !== '' || $nameIsOwn) && $customAvatar],
        ['key' => 'about', 'label' => '改「关于我」介绍',
         'hint' => '把示例介绍换成你自己的几句话',
         'href' => 'index.php?p=about',
         'done' => !$introIsSample],
        ['key' => 'first', 'label' => '发第一篇自己的内容',
         'hint' => '作品、笔记、图库、动态都可以，发布后自动打勾',
         'href' => 'index.php?p=essays&act=new',
         'done' => $hasOwn],
        ['key' => 'samples', 'label' => '删掉示例内容',
         'hint' => $samples > 0 ? '还剩 ' . $samples . ' 条示例，点右侧一键清空（进回收站，7 天内可恢复）' : '示例已经清干净了',
         'href' => '',
         'done' => $samples === 0],
        ['key' => 'install', 'label' => '删掉 install.php 安装向导',
         'hint' => $installGone
             ? '安装向导已删除'
             : '在服务器文件管理里删掉站点根目录的 ' . implode('、', $wizardFiles) . '（改名不算删除）。',
         'href' => 'index.php?p=perf',
         'done' => $installGone],
    ];
}
