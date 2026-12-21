<?php
require_once __DIR__ . '/boot.php';
/**
 * DSJIE 个人主页 - 入口
 * 一套响应式 DOM：组装 templates/home/layout.php（侧栏/导航/板块模板在 templates/home/）。
 * 结构覆盖：custom/overrides/layout.php 存在时优先（升级不覆盖 custom/）。
 */

// 致命错误兜底：白屏换成统一的 500 页面（不暴露任何内部信息）
register_shutdown_function(function () {
    $err = error_get_last();
    if (!$err) return;
    $fatal = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
    if (!in_array((int)$err['type'], $fatal, true)) return;
    if (headers_sent()) return;
    http_response_code(500);
    require_once __DIR__ . '/error.php';
    error_page(500, '服务器出错', '请求处理失败，请稍后刷新重试。');
});

/* B1 首页缓存：公开访客短缓存60s+ETag校验（内容文件变了ETag即变，及时失效）；
   带预览参数或已登录后台（有后台session cookie）不缓存，避免看到旧版/串号 */
$__preview = !empty($_GET['preview']);
$__logged = false;
foreach (array_keys($_COOKIE ?? []) as $__ck) { if (stripos($__ck,'sess')!==false || stripos($__ck,'admin')!==false) { $__logged=true; break; } }
if ($__preview || $__logged) {
  header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
  header('Pragma: no-cache');
} else {
  $__etagSrc = '';
  foreach (['data/content.json','data/i18n.json','version.txt','data/visit_geo.php'] as $__f) { $__p=__DIR__.'/'.$__f; $__etagSrc .= $__f.':'.(is_file($__p)?filemtime($__p).':'.filesize($__p):'0').';'; }
  $__etag = '"'.md5($__etagSrc).'"';
  header('ETag: '.$__etag);
  header('Cache-Control: public, max-age=60, must-revalidate');
  if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $__etag) { http_response_code(304); exit; }
}
/* 未部署（缺管理员账号或站点身份）→ 自动进入安装向导；已部署正常访问，不触碰向导 */
if (!is_file(__DIR__ . '/data/identity.php') || !is_file(__DIR__ . '/data/admin.json')) {
  header('Location: install.php');
  exit;
}
$homeLayout = __DIR__ . '/custom/overrides/layout.php';
require is_file($homeLayout) ? $homeLayout : __DIR__ . '/templates/home/layout.php';
