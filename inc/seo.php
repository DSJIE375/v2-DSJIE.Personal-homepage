<?php
/**
 * SEO：页面级标题/关键词/描述 + sitemap.xml / robots.txt 自动生成
 * ------------------------------------------------------------------
 * 设置存在 content.json 的 site.seo_pages 里（按页面 key 存），保存时顺手重生成地图。
 * sitemap.xml 与 robots.txt 生成在站点根目录（静态文件，任何空间都能被搜索引擎抓到，
 * 不依赖伪静态规则）。站点换域名后，后台点一次「重新生成」即可。
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/adminshell.php';

function seo_page_keys(): array {
    return [
        'home' => '首页 / 主站',
        'privacy' => '隐私说明',
        'apply' => '友链申请',
        'notes' => '笔记列表',
        'works' => '作品列表',
    ];
}

/** 站点根地址（优先取配置，其次按当前请求推断） */
function seo_base_url(): string {
    $cfg = '';
    if (defined('SITE_URL')) $cfg = trim((string)SITE_URL);
    if ($cfg === '') {
        $data = function_exists('load_data') ? load_data() : [];
        $cfg = trim((string)($data['site']['site_url'] ?? ''));
    }
    if ($cfg !== '' && preg_match('#^https?://#i', $cfg)) return rtrim($cfg, '/');

    if (PHP_SAPI === 'cli') return '';
    // 转发协议头只在可信代理后采信（inc/security.php 已加载时精确校验网段）
    $https = function_exists('sec_is_https')
        ? sec_is_https()
        : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '' || !preg_match('/^[A-Za-z0-9.:\-\[\]]+$/', $host)) return '';
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    if ($dir === '/' || $dir === '.') $dir = '';
    // 从后台目录发起的请求（保存设置时）要把后台目录这一段去掉，否则 sitemap 会写成 /admin/xxx
    $adminDir = function_exists('admin_dir_name') ? admin_dir_name() : 'admin';
    $suffix = '/' . $adminDir;
    if ($dir !== '' && substr($dir, -strlen($suffix)) === $suffix) {
        $dir = substr($dir, 0, -strlen($suffix));
    }
    return ($https ? 'https://' : 'http://') . $host . $dir;
}

/**
 * 取某个页面的 SEO 三元组
 * @param string $key  home|privacy|apply|notes|works 或 item
 * @param array  $over 覆盖项（用于内容详情页传入自有标题）
 */
function seo_meta(string $key, array $data, array $over = []): array {
    $site = (array)($data['site'] ?? []);
    $pages = (array)($site['seo_pages'] ?? []);
    $page = (array)($pages[$key] ?? []);

    $title = trim((string)($page['title'] ?? ''));
    $desc = trim((string)($page['desc'] ?? ''));
    $kw = trim((string)($page['keywords'] ?? ''));

    if ($title === '') $title = trim((string)($site['seo_title'] ?? ''));
    if ($title === '') $title = trim((string)($site['name'] ?? '我的主页'));
    if ($desc === '') $desc = trim((string)($site['seo_desc'] ?? ''));
    if ($kw === '') $kw = trim((string)($site['seo_keywords'] ?? ''));

    foreach (['title', 'desc', 'keywords'] as $k) {
        if (!empty($over[$k])) { if ($k === 'title') $title = (string)$over[$k]; elseif ($k === 'desc') $desc = (string)$over[$k]; else $kw = (string)$over[$k]; }
    }
    return ['title' => $title, 'desc' => $desc, 'keywords' => $kw];
}

/** 内容条目的 SEO 三元组（条目自带字段优先） */
function seo_item_meta(array $item, array $data, string $type): array {
    $name = (string)($data['site']['name'] ?? '');
    $title = trim((string)($item['seo_title'] ?? ''));
    if ($title === '') {
        $base = trim((string)($item['title'] ?? $item['caption'] ?? $item['name'] ?? ''));
        $title = $base !== '' ? $base . ($name !== '' ? ' · ' . $name : '') : $name;
    }
    $desc = trim((string)($item['seo_desc'] ?? ''));
    if ($desc === '') {
        $body = (string)($item['content'] ?? $item['desc'] ?? $item['excerpt'] ?? $item['text'] ?? '');
        $desc = function_exists('md_plain') ? md_plain($body, 150) : mb_substr(strip_tags($body), 0, 150, 'UTF-8');
    }
    $kw = trim((string)($item['seo_keywords'] ?? ''));
    if ($kw === '' && !empty($item['tags'])) $kw = is_array($item['tags']) ? implode(',', $item['tags']) : (string)$item['tags'];
    return seo_meta('home', $data, ['title' => $title, 'desc' => $desc, 'keywords' => $kw]);
}

/** 条目可被搜索引擎抓取的独立地址 */
function seo_item_url(array $item, string $type, string $base): string {
    $id = (string)($item['id'] ?? '');
    if ($id === '' || $base === '') return '';
    return $base . '/item.php?type=' . rawurlencode($type) . '&id=' . rawurlencode($id);
}

/**
 * 写 SEO 静态文件：优先原子写；根目录不允许 PHP 建临时文件、但已有文件可写时，
 * 直接覆盖已有文件（sitemap/robots 可随时重新生成，不涉及站点数据）。
 */
function seo_write_file(string $path, string $content): bool {
    try {
        if (write_auto($path, $content)) return true;
    } catch (Throwable $e) {
        // 锁文件建不了时走下面的已有文件直写兜底
    }
    if (!is_file($path) || !is_writable($path)) return false;
    if (@file_get_contents($path) === $content) return true;
    return @file_put_contents($path, $content, LOCK_EX) === strlen($content);
}

/**
 * 生成 sitemap.xml + robots.txt
 * @return array{sitemap:bool,robots:bool,urls:int,error:string}
 */
function seo_generate(array $data, string $base = ''): array {
    $root = defined('DSJIE_ROOT') ? DSJIE_ROOT : dirname(__DIR__);
    if ($base === '') $base = seo_base_url();
    $result = ['sitemap' => false, 'robots' => false, 'urls' => 0, 'error' => ''];
    if ($base === '') {
        $result['error'] = '还判断不出站点地址，请先在「SEO 管理」里填写站点网址。';
        return $result;
    }

    $urls = [];
    $today = date('c');
    $urls[] = ['loc' => $base . '/', 'lastmod' => $today, 'priority' => '1.0', 'changefreq' => 'daily'];
    $urls[] = ['loc' => $base . '/privacy.php', 'lastmod' => $today, 'priority' => '0.3', 'changefreq' => 'monthly'];
    $urls[] = ['loc' => $base . '/friend-apply.php', 'lastmod' => $today, 'priority' => '0.4', 'changefreq' => 'monthly'];
    $urls[] = ['loc' => $base . '/feed.php', 'lastmod' => $today, 'priority' => '0.4', 'changefreq' => 'weekly'];
    foreach (['works' => '0.8', 'essays' => '0.8', 'gallery' => '0.6', 'updates' => '0.5', 'downloads' => '0.5'] as $type => $prio) {
        foreach ((array)($data[$type] ?? []) as $item) {
            if (!is_array($item)) continue;
            if (function_exists('sched_is_future') && sched_is_future($item)) continue;
            $u = seo_item_url($item, $type, $base);
            if ($u === '') continue;
            $ts = function_exists('content_item_timestamp') ? content_item_timestamp($item) : 0;
            $urls[] = ['loc' => $u, 'lastmod' => date('c', $ts > 0 ? $ts : time()), 'priority' => $prio, 'changefreq' => 'weekly'];
        }
    }


    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($urls as $u) {
        $xml .= "  <url><loc>" . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>'
            . '<lastmod>' . $u['lastmod'] . '</lastmod>'
            . '<changefreq>' . $u['changefreq'] . '</changefreq>'
            . '<priority>' . $u['priority'] . '</priority></url>' . "\n";
    }
    $xml .= '</urlset>' . "\n";
    $result['sitemap'] = seo_write_file($root . '/sitemap.xml', $xml);
    $result['urls'] = count($urls);

    // robots 里绝不写后台目录名（改名隐藏会被抵消）；后台靠登录页 noindex 防收录
    $robots = "# robots.txt · 由后台「SEO 管理」自动生成\n"
        . "User-agent: *\n"
        . "Allow: /\n"
        . "Disallow: /data/\n"
        . "Disallow: /install.php\n"
        . "Disallow: /setup.php\n"
        . "Disallow: /*?preview=\n"
        . "Disallow: /api.php\n"
        . "\nSitemap: " . $base . "/sitemap.xml\n";
    $result['robots'] = seo_write_file($root . '/robots.txt', $robots);

    if (!$result['sitemap'] || !$result['robots']) {
        $failed = [];
        if (!$result['sitemap']) $failed[] = 'sitemap.xml';
        if (!$result['robots']) $failed[] = 'robots.txt';
        $result['error'] = implode('、', $failed)
            . ' 写入失败。站点根目录需要允许 PHP 写入，请将根目录所有者改为网站运行用户（如 www），或授予写权限。';
    }
    return $result;
}

/** 第三方统计代码（百度/谷歌）：站长填 ID，前台自动注入，不需要改模板 */
function seo_analytics_snippet(array $site): string {
    $out = '';
    $baidu = trim((string)($site['stat_baidu'] ?? ''));
    $google = trim((string)($site['stat_google'] ?? ''));
    $cf = trim((string)($site['stat_cf_analytics'] ?? ''));

    if ($baidu !== '' && preg_match('/^[A-Za-z0-9]{6,40}$/', $baidu)) {
        $out .= '<script>var _hmt=_hmt||[];(function(){var hm=document.createElement("script");hm.src="https://hm.baidu.com/hm.js?' . e($baidu) . '";var s=document.getElementsByTagName("script")[0];s.parentNode.insertBefore(hm,s);})();</script>';
    }
    if ($google !== '' && preg_match('/^(G-[A-Z0-9]{4,20}|UA-\d{4,12}-\d{1,4})$/i', $google)) {
        $id = e($google);
        $out .= '<script async src="https://www.googletagmanager.com/gtag/js?id=' . $id . '"></script>'
            . '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());gtag("config","' . $id . '");</script>';
    }
    if ($cf !== '' && preg_match('/^[a-f0-9]{16,40}$/i', $cf)) {
        $out .= '<script defer src="https://static.cloudflareinsights.com/beacon.min.js" data-cf-beacon=\'{"token":"' . e($cf) . '"}\'></script>';
    }
    return $out;
}
