<?php
require_once __DIR__ . '/boot.php';
/** 404 页面：走统一错误页版式（见 error.php），保留原来的猫咪彩蛋 */
require_once __DIR__ . '/error.php';
error_page_entry(404, '这页找不到了', '猫咪翻了三遍服务器，也没有找到这个地址。也许是链接写错了一个字母。');
