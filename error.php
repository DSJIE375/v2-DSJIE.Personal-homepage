<?php
require_once __DIR__ . '/boot.php';
/**
 * 统一错误页渲染器
 * ------------------------------------------------------------------
 * 404 / 403 / 500 共用同一套版式：品牌头 → 状态码 → 插画 → 说明 → 操作 → 页脚。
 * 设计变量与前台完全一致，明暗主题跟随访问者的选择。
 * 调用方式（各错误页里）：
 *   require __DIR__ . '/error.php';
 *   error_page(404, '页面走丢了', '这个地址没有内容，也许是链接写错了一个字母。');
 */

/** 读取站点名（失败时回退，绝不影响错误页本身） */
function error_site_name(): string {
    $file = __DIR__ . '/data/content.json';
    if (!is_file($file)) return 'DSJIE';
    $raw = @file_get_contents($file);
    if (!is_string($raw) || $raw === '') return 'DSJIE';
    $raw = preg_replace('/^<\?php exit;\/\//', '', $raw);
    $j = json_decode((string)$raw, true);
    $name = is_array($j) ? trim((string)($j['site']['name'] ?? '')) : '';
    return $name !== '' ? $name : 'DSJIE';
}

/** 站长默认主题（装修中心 ui_default_theme；读不到按 system） */
function error_default_theme(): string {
    $file = __DIR__ . '/data/content.json';
    if (is_file($file)) {
        $raw = preg_replace('/^<\?php exit;\/\//', '', (string)@file_get_contents($file));
        $j = json_decode((string)$raw, true);
        $v = is_array($j) ? strtolower(trim((string)($j['site']['ui_default_theme'] ?? 'system'))) : 'system';
        if (in_array($v, ['dark', 'light', 'system'], true)) return $v;
    }
    return 'system';
}

/** 站点 Logo 地址：优先站点设置 site.logo，未填用自带品牌图；都没有返回空（回退首字母） */
function error_site_logo(string $base): string {
    $file = __DIR__ . '/data/content.json';
    if (is_file($file)) {
        $raw = @file_get_contents($file);
        if (is_string($raw) && $raw !== '') {
            $raw = preg_replace('/^<\?php exit;\/\//', '', $raw);
            $j = json_decode((string)$raw, true);
            $lg = trim((string)($j['site']['logo'] ?? ''));
            if ($lg !== '' && preg_match('#^(https?:)?//|^/#i', $lg)) return $lg;
            if ($lg !== '') return $base . '/' . ltrim($lg, '/');
        }
    }
    return is_file(__DIR__ . '/assets/brand/dsjie-logo.svg') ? $base . '/assets/brand/dsjie-logo.svg' : '';
}

/** 错误插画（ASCII，按状态码切换） */
function error_art(int $code): string {
    if ($code === 403) {
        return "   .----.\n  / .--. \\\n  | |  | |\n  | '--' |\n   '----'";
    }
    if ($code >= 500) {
        return "  .--------.\n  |  !  !  |\n  |   __   |\n  |  |__|  |\n  '--------'";
    }
    return "  /\\_/\\\n ( o.o )\n  > ^ <\n (___)";
}

/** 站点根在 URL 里的前缀（'' = 域名根，'/sub' = 子目录部署） */
function error_base_path(): string {
    $docRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $here = realpath(__DIR__);
    if ($docRoot !== false && $here !== false
        && ($here === $docRoot || strpos($here, $docRoot . DIRECTORY_SEPARATOR) === 0)) {
        $rel = trim(str_replace('\\', '/', substr($here, strlen($docRoot))), '/');
        return $rel === '' ? '' : '/' . $rel;
    }
    // 兜底：SCRIPT_NAME 指向真实 .php 入口时取其目录；深路径 404 时
    // SCRIPT_NAME 可能是 /a/b/c（无 .php），那不是站点根，按域名根处理。
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (preg_match('#\.php$#i', $script)) {
        $dir = rtrim(dirname($script), '/');
        if (preg_match('#/admin$#', $dir)) $dir = rtrim(dirname($dir), '/');
        return ($dir === '.' || $dir === '/') ? '' : $dir;
    }
    return '';
}

/**
 * 错误页入口（403.php / 404.php / 500.php 专用，站内调用仍用 error_page()）。
 * 状态码一律返回真实值（403/404/500），不再用 200 换正文（软 404 伤 SEO）。
 * Nginx 下直接输出同名静态页（403.html 等，链接为绝对路径，深路径也能回首页；
 * 子目录部署时把绝对路径换成站点前缀）。若宝塔开了 fastcgi_intercept_errors
 * 且正文被 Nginx 默认页替换，请按部署说明把 error_page 指向 .html 静态页
 * （状态码由 error_page 保留）或关闭拦截。非 Nginx 走动态渲染，带站点名。
 */
function error_page_entry(int $code, string $title, string $desc = ''): void {
    $software = strtolower((string)($_SERVER['SERVER_SOFTWARE'] ?? ''));
    $static = __DIR__ . '/' . $code . '.html';
    if (!headers_sent()
        && strpos($software, 'nginx') !== false
        && is_file($static)) {
        http_response_code($code);
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        $base = error_base_path();
        // 静态页也跟站长默认主题：把默认主题注入进去再输出
        $html = (string)@file_get_contents($static);
        $html = str_replace('<script>(function(){var m=null;',
            '<script>window.__DSJIE_DEFAULT_THEME=' . json_encode(error_default_theme()) . ';</script><script>(function(){var m=null;',
            $html);
        if ($base === '') {
            echo $html;
        } else {
            echo str_replace(
                ['href="/"', 'href="/privacy.php"', 'src="/assets/'],
                ['href="' . $base . '/"', 'href="' . $base . '/privacy.php"', 'src="' . $base . '/assets/'],
                $html
            );
        }
        return;
    }
    error_page($code, $title, $desc);
}

/**
 * @param array<int,array{href:string,label:string,primary?:bool}> $actions
 */
function error_page(int $code, string $title, string $desc = '', array $actions = []): void {
    if (!headers_sent()) {
        http_response_code($code);
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
    }
    // 回首页用绝对路径（深路径 /a/b/c 下相对路径会解析错）；子目录部署带前缀
    $base = error_base_path();
    $site = error_site_name();
    $logo = error_site_logo($base);
    $siteInitial = function_exists('mb_substr') ? mb_substr($site, 0, 1, 'UTF-8') : (preg_match('/^./us', $site, $im) ? $im[0] : 'D');
    if (!$actions) {
        $actions = [
            ['href' => $base . '/', 'label' => '回首页', 'primary' => true],
            ['href' => 'javascript:history.back()', 'label' => '返回上一页'],
        ];
    }
    $btns = '';
    foreach ($actions as $a) {
        $cls = !empty($a['primary']) ? 'btn primary' : 'btn';
        $btns .= '<a class="' . $cls . '" href="' . htmlspecialchars((string)$a['href'], ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars((string)$a['label'], ENT_QUOTES, 'UTF-8') . '</a>';
    }
    $kicker = $code === 404 ? 'Page Not Found' : ($code === 403 ? 'Access Denied' : 'Server Error');
    ?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="robots" content="noindex">
<title><?= $code ?> · <?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
<meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#0a0a0a" media="(prefers-color-scheme: dark)">
<script>window.__DSJIE_DEFAULT_THEME=<?= json_encode(error_default_theme()) ?>;</script><script>(function(){var m=null;try{m=localStorage.getItem("dsjie_theme")}catch(e){}var mode=(m==="dark"||m==="light")?m:(window.__DSJIE_DEFAULT_THEME||"system");var d=mode==="dark"||(mode==="system"&&window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches);document.documentElement.setAttribute("data-theme",d?"dark":"light");var meta=document.querySelector('meta[name="theme-color"]');if(meta){meta.removeAttribute("media");meta.setAttribute("content",d?"#0a0a0a":"#ffffff");}})();</script>
<style>
:root{--bg:#ffffff;--tint:#f3f4f6;--card:#ffffff;--t1:#111827;--t2:#4b5563;--t3:#5f6b7a;--border:#e5e7eb;--btnbg:#111827;--btntx:#ffffff;color-scheme:light;}
html[data-theme="dark"]{--bg:#0a0a0a;--tint:#171717;--card:#171717;--t1:#f5f5f5;--t2:#b8b8b8;--t3:#949494;--border:#2a2a2a;--btnbg:#f5f5f5;--btntx:#111827;color-scheme:dark;}
*{box-sizing:border-box;}
body{
  margin:0;min-height:100vh;min-height:100svh;display:flex;flex-direction:column;align-items:center;justify-content:center;
  background:var(--bg);color:var(--t1);
  font-family:"MiSans Global","PingFang SC","Microsoft YaHei",system-ui,-apple-system,sans-serif;
  padding:calc(24px + env(safe-area-inset-top,0px)) calc(24px + env(safe-area-inset-right,0px)) calc(24px + env(safe-area-inset-bottom,0px)) calc(24px + env(safe-area-inset-left,0px));text-align:center;-webkit-font-smoothing:antialiased;
  transition:background .25s ease,color .25s ease;
}
.card{
  width:min(460px,100%);padding:36px 30px 30px;
  background:var(--card);border:1px solid var(--border);border-radius:26px;
  box-shadow:0 8px 26px rgba(0,0,0,.08);
  animation:ep-in .42s ease both;
}
@keyframes ep-in{from{opacity:0;transform:translateY(14px);}to{opacity:1;transform:none;}}
.brand{display:flex;align-items:center;justify-content:center;gap:9px;margin-bottom:20px;}
.brand i{
  position:relative;overflow:hidden;
  width:32px;height:32px;border-radius:9px;display:flex;align-items:center;justify-content:center;
  background:var(--btnbg);color:var(--btntx);font-style:normal;font-weight:800;font-size:15px;
}
.brand i img{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;background:var(--btnbg);}
.brand-initial[hidden]{display:none;}
.brand span{font-size:12.5px;font-weight:700;letter-spacing:2px;color:var(--t2);}
.kicker{font-size:10.5px;letter-spacing:4px;color:var(--t3);text-transform:uppercase;}
h1{font-size:70px;font-weight:800;letter-spacing:4px;margin:6px 0 0;line-height:1;}
.art{
  font:700 13px/1.5 ui-monospace,SFMono-Regular,Consolas,monospace;color:var(--t3);
  white-space:pre;margin:16px 0 6px;user-select:none;
}
.say{color:var(--t2);font-size:14px;line-height:1.85;margin:10px auto 0;max-width:22em;}
.acts{display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-top:22px;}
.btn{
  display:inline-flex;align-items:center;justify-content:center;
  min-height:42px;padding:0 26px;border:1px solid var(--border);border-radius:980px;
  color:var(--t1);font-size:13.5px;font-weight:600;letter-spacing:.5px;
  text-decoration:none;transition:.18s;background:transparent;
}
.btn:hover{background:var(--tint);border-color:var(--t1);}
.btn:active{transform:scale(.97);}
.btn.primary{background:var(--btnbg);border-color:transparent;color:var(--btntx);}
.btn.primary:hover{opacity:.86;}
.tiny{margin-top:26px;font-size:11.5px;color:var(--t3);letter-spacing:.5px;}
.tiny a{color:var(--t3);text-decoration:none;}
.tiny a:hover{color:var(--t1);}
:where(a,button):focus-visible{outline:2px solid var(--t1);outline-offset:3px;}
@media (max-width:520px){
  .card{padding:28px 20px 24px;border-radius:20px;}
  h1{font-size:56px;}
  .art{font-size:11.5px;}
}
@media (prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important;}}
</style>
<link rel="stylesheet" href="<?= htmlspecialchars($base, ENT_QUOTES, 'UTF-8') ?>/<?= asset_url('assets/css/tokens.css') ?>"><link rel="stylesheet" href="<?= htmlspecialchars($base, ENT_QUOTES, 'UTF-8') ?>/<?= asset_url('assets/css/components.css') ?>">
</head>
<body>
<main class="card" role="main">
  <div class="brand"><i><span class="brand-initial"<?= $logo !== '' ? ' hidden' : '' ?>><?= htmlspecialchars($siteInitial, ENT_QUOTES, 'UTF-8') ?></span><?php if ($logo !== ''): ?><img src="<?= htmlspecialchars($logo, ENT_QUOTES, 'UTF-8') ?>" alt="" onerror="var s=this.previousElementSibling;this.remove();if(s)s.hidden=false;"><?php endif; ?></i><span><?= htmlspecialchars($site, ENT_QUOTES, 'UTF-8') ?></span></div>
  <span class="kicker"><?= htmlspecialchars($kicker, ENT_QUOTES, 'UTF-8') ?></span>
  <h1><?= $code ?></h1>
  <div class="art" aria-hidden="true"><?= htmlspecialchars(error_art($code), ENT_QUOTES, 'UTF-8') ?></div>
  <p class="say"><b><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></b><?= $desc !== '' ? '<br>' . htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') : '' ?></p>
  <div class="acts"><?= $btns ?></div>
  <p class="tiny"><span data-lang-mount></span><a href="<?= htmlspecialchars($base, ENT_QUOTES, 'UTF-8') ?>/privacy.php">隐私说明</a> · <?= htmlspecialchars($site, ENT_QUOTES, 'UTF-8') ?></p>
</main>
<?php
if (is_file(__DIR__ . '/inc/i18n.php')) {
    require_once __DIR__ . '/inc/i18n.php';
    echo '<script>window.__I18N=' . json_encode(i18n_config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script src="' . htmlspecialchars($base, ENT_QUOTES, 'UTF-8') . '/' . asset_url('assets/js/i18n.js') . '"></script>';
}
?>
</body>
</html><?php
}
