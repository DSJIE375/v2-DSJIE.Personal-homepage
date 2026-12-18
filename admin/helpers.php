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
    $t = preg_replace('/\s+/u', ' ', strip_tags($t)) ?? $t;
    return mb_substr(trim($t), 0, $len, 'UTF-8');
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
        $rows[] = ['ok', 'data/ 数据目录保护', '保护文件齐全（.htaccess + index.php）。Apache 下已禁止直达；Nginx 不读 .htaccess，请确认服务器配置里有：location ^~ /data/ { deny all; }，并亲手试一次访问 /data/content.json 应被拒绝。', ''];
    } else {
        $rows[] = ['bad', 'data/ 数据目录保护', '缺少保护文件（' . (!$hasHt ? '.htaccess ' : '') . (!$hasIdx ? 'index.php' : '') . '），data/ 里有账号与留言数据，可能被直接下载。点右侧按钮补齐；Nginx 还需在服务器配置加：location ^~ /data/ { deny all; }。', 'fix_data'];
    }

    // uploads/ 禁执行
    $upHt = $root . '/uploads/.htaccess';
    $upBody = is_file($upHt) ? (string)@file_get_contents($upHt) : '';
    if ($upBody !== '' && (stripos($upBody, 'php') !== false)) {
        $rows[] = ['ok', 'uploads/ 上传目录禁执行', '已配置禁止在上传目录运行 PHP。Nginx 请另加：location ^~ /uploads/ { location ~ \\.php$ { deny all; } }。', ''];
    } else {
        $rows[] = ['warn', 'uploads/ 上传目录禁执行', '未发现禁执行规则。上传的图片目录不应能运行程序，点右侧按钮生成保护文件（Nginx 需另在服务器配置加规则，见按钮旁说明）。', 'fix_uploads'];
    }

    // HTTPS
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
    $rows[] = $https
        ? ['ok', 'HTTPS 加密访问', '当前后台走 HTTPS，登录密码在传输中是加密的。', '']
        : ['warn', 'HTTPS 加密访问', '当前不是 HTTPS，登录密码可能被同网络的人截获。建议在主机面板开启免费 SSL 证书并强制跳转 HTTPS。', ''];

    // display_errors
    $de = strtolower(trim((string)ini_get('display_errors')));
    $deOn = in_array($de, ['1', 'on', 'true', 'yes'], true);
    $rows[] = $deOn
        ? ['warn', '错误信息显示（display_errors）', '当前开启：程序出错时会把服务器路径等信息显示给访客。正式站点建议在 PHP 设置里关闭 display_errors，错误改记日志。', '']
        : ['ok', '错误信息显示（display_errors）', '已关闭，访客看不到服务器内部路径。', ''];

    // install.php（改名也算还在：按向导特征扫描根目录 php 文件）
    $wizardFiles = admin_install_wizard_files($root);
    $rows[] = $wizardFiles
        ? ['warn', '安装向导 install.php', '安装向导文件还在（' . implode('、', $wizardFiles) . '，改名也算）。站点已安装完成时它不会开放重装，但删掉更干净；以后要重装再从程序包里放回即可。', '']
        : ['ok', '安装向导 install.php', '已删除，安装入口不存在。', ''];

    // robots 是否泄露后台名（robots.txt 或 inc/seo 生成逻辑不在本域，这里只查现存文件）
    $adminName = function_exists('admin_dir_name') ? admin_dir_name() : 'admin';
    $robots = is_file($root . '/robots.txt') ? (string)@file_get_contents($root . '/robots.txt') : '';
    if ($robots !== '' && $adminName !== '' && strpos($robots, $adminName) !== false) {
        $rows[] = ['bad', 'robots.txt 泄露后台地址', 'robots.txt 里写了后台目录名「' . $adminName . '」，等于把改名隐藏的后台地址公开给所有爬虫和扫描器。请删掉 robots.txt 中含该名称的行（后台不需要靠 robots 屏蔽，登录校验才是防线）。', ''];
    } elseif ($robots !== '') {
        $rows[] = ['ok', 'robots.txt', '未发现后台目录名泄露。', ''];
    } else {
        $rows[] = ['info', 'robots.txt', '站点根目录暂无 robots.txt 文件（可能由程序动态生成）。确认生成内容里不要写后台目录名。', ''];
    }

    // config 备份文件
    $rows[] = is_file($root . '/config.php.bak')
        ? ['warn', 'config.php.bak 备份文件', '根目录有配置备份文件，可能被直接下载看到配置。确认不需要后请手动删除。', '']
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
        $rows[] = ['warn', '自定义错误页（403/404/500）', '根目录缺少错误页文件（403/404/500 的 .php 或 .html），访客打开不存在的地址只能看到服务器默认报错页。请从程序包补回这六个文件。', ''];
    } elseif ($htOk) {
        $rows[] = ['ok', '自定义错误页（403/404/500）', '错误页文件齐全，根目录 .htaccess 已写 ErrorDocument（Apache 生效）。若服务器是 Nginx（如宝塔默认），.htaccess 不起作用，还需在宝塔「网站 → 设置 → 配置文件」的 server 段内加入（推荐指向静态页，状态码最正确）：' . $nginxSnippet . ' 保存后重载 Nginx；已有 error_page 行请替换掉（已指向 .php 的也能显示且状态码真实，但开了 fastcgi 错误拦截时正文可能被默认页替换，指向 .html 最稳）。加好后访问一个不存在的地址，应看到本站的 404 页。', ''];
    } else {
        $rows[] = ['warn', '自定义错误页（403/404/500）', '错误页文件齐全，但根目录 .htaccess 没有 ErrorDocument 规则，Apache 下不会显示自带错误页；Nginx 则完全不读 .htaccess。Apache：在根目录 .htaccess 加 ErrorDocument 403 /403.php、ErrorDocument 404 /404.php、ErrorDocument 500 /500.php。Nginx（宝塔）：在「网站 → 设置 → 配置文件」的 server 段内加入（推荐指向静态页）：' . $nginxSnippet . ' 保存后重载 Nginx，已有 error_page 行请替换（已指向 .php 的也能显示且状态码真实，但开了 fastcgi 错误拦截时正文可能被默认页替换，指向 .html 最稳）。', ''];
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
 * 媒体库：扫描站内图片，判断是否被内容引用
 * 扫描范围：uploads/（现行上传目录）+ files/、images/、img/、
 *   assets/uploads/、upload/、media/ 等常见旧目录（如存在），
 *   再补上数据里引用到、且站内文件真实存在的本地图片路径——
 *   素材库上线之前老版本传的图，打开媒体库就能自动补录显示。
 * 排除：程序自带素材（assets/brand、assets/pwa、files/dsjie-* 等）、
 *   缩略图/缓存目录、data/ 内部文件。
 * 删除保护：只有 uploads/ 内未引用的图可删；旧目录/引用补录的
 *   只显示 + 标引用状态，防误删程序文件或站长手动放的文件。
 * 引用判断：把 data/*.json|php 文本拼起来搜相对路径与文件名。
 * 宁可误报「已引用」也不误删：命中文件名即算引用。
 * ===================================================================== */

/** 媒体库排除判断：程序自带素材 / 缓存 / data 内部文件不进媒体库 */
function admin_media_excluded(string $rel): bool {
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    foreach (['data/', 'assets/brand/', 'assets/pwa/', 'assets/css/', 'assets/js/', 'assets/misans/'] as $pre) {
        if (strpos($rel, $pre) === 0) return true;
    }
    $parts = explode('/', $rel);
    foreach ($parts as $seg) {
        if (in_array(strtolower($seg), ['thumbs', 'thumb', 'thumbnails', 'cache', '.cache', '_thumb', '.git'], true)) return true;
    }
    $base = strtolower((string)end($parts));
    if (strpos($rel, 'files/') === 0 && strpos($base, 'dsjie-') === 0) return true;
    foreach (['dsjie-logo', 'dsjie-icon', 'dev-wechat-qr', 'dev-alipay-qr', 'gonganlogo', 'icplogo'] as $brand) {
        if (strpos($base, $brand) === 0) return true;
    }
    return false;
}

function admin_media_list(array $data): array {
    $root = dirname(__DIR__);
    $exts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif', 'bmp'];
    $maxRows = 2000; // 扫描上限：文件再多也不拖慢后台

    $hay = '';
    foreach (glob(dirname(DATA_FILE) . '/*.{json,php}', GLOB_BRACE) ?: [] as $f) {
        if (basename($f) === 'login-log.json' || basename($f) === 'ratelimit.json') continue;
        $hay .= (string)@file_get_contents($f) . "\n";
    }
    $hay .= (string)json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $rows = [];   // rel => row，天然去重
    $add = static function (string $rel, string $source, bool $forceUsed = false) use (&$rows, $root, $hay, $exts, $maxRows): void {
        if (count($rows) >= $maxRows) return;
        $rel = ltrim(str_replace('\\', '/', $rel), '/');
        if ($rel === '' || isset($rows[$rel]) || admin_media_excluded($rel)) return;
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        if (!in_array($ext, $exts, true)) return;
        $abs = $root . '/' . $rel;
        if (!is_file($abs)) return;
        // realpath 复查：符号链接指到站外 / data 内的不收
        $real = realpath($abs);
        $realRoot = realpath($root);
        if ($real === false || $realRoot === false || strpos($real, $realRoot . DIRECTORY_SEPARATOR) !== 0) return;
        $realRel = str_replace('\\', '/', substr($real, strlen($realRoot) + 1));
        if (admin_media_excluded($realRel)) return;
        $name = basename($rel);
        $rows[$rel] = [
            'rel'       => $rel,
            'name'      => $name,
            'size'      => (int)@filesize($abs),
            'time'      => (int)@filemtime($abs),
            'used'      => $forceUsed || strpos($hay, $rel) !== false || strpos($hay, $name) !== false,
            'source'    => $source,
            'deletable' => strpos($rel, 'uploads/') === 0,
        ];
    };

    // 1) 目录扫描：现行 uploads/ + 常见旧目录（存在才扫）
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

    // 2) 数据引用补录：内容/设置里写到的本地图片路径，文件在站内就显示
    //    （含老版本写死的相对路径、根相对路径、本站完整 URL 的路径部分）
    $hayNorm = str_replace('\\/', '/', $hay);
    if (preg_match_all('#(?:https?://[A-Za-z0-9.\-]+(?::\d+)?)?/?([^\s"\'<>()\[\]\\\\]+\.(?:' . implode('|', $exts) . '))(?:\?[^\s"\'<>\\\\]*)?#iu', $hayNorm, $m)) {
        foreach (array_slice(array_unique($m[1]), 0, 4000) as $cand) {
            if (count($rows) >= $maxRows) break;
            $cand = trim(urldecode((string)$cand));
            // 去掉 markdown / HTML 残留前缀，只留路径本身
            $cand = preg_replace('#^[^A-Za-z0-9_\x{4e00}-\x{9fff}./-]+#u', '', $cand) ?? $cand;
            $cand = ltrim($cand, '/');
            while (strpos($cand, './') === 0 || strpos($cand, '../') === 0) {
                $cand = substr($cand, strpos($cand, '/') + 1);
            }
            if ($cand === '' || strpos($cand, '..') !== false || strpos($cand, ':') !== false) continue;
            if (isset($rows[$cand])) continue;
            $dirPart = dirname($cand);
            $source = ($dirPart === '.' || $dirPart === '') ? '站根目录' : $dirPart . '/';
            $add($cand, $source, true);
        }
    }

    $rows = array_values($rows);
    usort($rows, static function ($a, $b) { return $b['time'] <=> $a['time']; });
    return $rows;
}

/** 删除媒体文件：只允许删 uploads/ 内、且当前未被引用的图片（服务端复查） */
function admin_media_delete(array $data, string $rel): string {
    $root = dirname(__DIR__);
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if (strpos($rel, '..') !== false) return '路径无效，未删除';
    if (strpos($rel, 'uploads/') !== 0) {
        return '这张图不在 uploads/ 内（老目录/引用补录），媒体库只显示不删除，防误删；要删请用宝塔文件管理';
    }
    $abs = $root . '/' . $rel;
    $realDir = realpath($root . '/uploads');
    $real = realpath($abs);
    if ($real === false || $realDir === false || strpos($real, $realDir . DIRECTORY_SEPARATOR) !== 0) {
        return '文件不存在或不在 uploads/ 内，未删除';
    }
    foreach (admin_media_list($data) as $row) {
        if ($row['rel'] === $rel && $row['used']) return '这张图还在被内容引用，未删除（先在内容里换掉它再清理）';
    }
    return @unlink($real) ? '已删除未引用图片：' . basename($rel) : '删除失败：文件权限不足，请检查 uploads/ 权限';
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
         'hint' => '昵称显示在头像下方（留空就用站点名，不用强填）；头像可以贴图片链接或用文字',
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
             : '在服务器文件管理里删掉站点根目录的 ' . implode('、', $wizardFiles) . '（改名不算删掉），更干净安全',
         'href' => 'index.php?p=perf',
         'done' => $installGone],
    ];
}
