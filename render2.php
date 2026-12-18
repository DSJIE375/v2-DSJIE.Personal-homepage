<?php
/**
 * 兼容包装（薄）：板块渲染已搬到 templates/home/sections/{downloads,app,guestbook,updates,friends,year,copyright}.php。
 * 保留本文件与函数名（build_sections 等），setup.php 及域外引用不变。
 */
require_once __DIR__ . '/templates/home/helpers.php';
foreach (['downloads', 'app', 'guestbook', 'updates', 'friends', 'year', 'copyright'] as $homeSection) {
    require_once home_template_path('sections/' . $homeSection);
}
