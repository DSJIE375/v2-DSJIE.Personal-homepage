<?php
require_once __DIR__ . '/boot.php';
/** 404 页面：走统一错误页版式（见 error.php），保留原来的猫咪彩蛋 */
require_once __DIR__ . '/error.php';
error_page_entry(404, '页面不存在', '未找到该地址，请确认链接无误后重试。');
