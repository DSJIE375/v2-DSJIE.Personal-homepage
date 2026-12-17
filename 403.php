<?php
require_once __DIR__ . '/boot.php';
/** 403 页面：无权访问 */
require_once __DIR__ . '/error.php';
error_page_entry(403, '没有权限访问这里', '这个页面或文件需要更高的访问权限，或者它已不再对外开放。');
