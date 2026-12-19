<?php
require_once __DIR__ . '/boot.php';
/** 403 页面：无权访问 */
require_once __DIR__ . '/error.php';
error_page_entry(403, '无权访问此页面', '您没有访问此页面的权限，或该页面已停止公开。');
