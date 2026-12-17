<?php
require_once __DIR__ . '/boot.php';
/** 500 页面：服务端异常兜底（可在 Nginx / Apache 的 error_page 里指向本文件） */
require_once __DIR__ . '/error.php';
error_page_entry(500, '服务器开小差了', '刚才那一下没处理成功。稍等片刻刷新页面，通常就好了。');
