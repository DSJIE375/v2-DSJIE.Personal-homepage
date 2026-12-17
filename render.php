<?php
/**
 * 兼容包装（薄）：板块渲染已搬到 templates/home/sections/{about,works,essays,gallery}.php，
 * 公共助手在 templates/home/helpers.php。保留本文件与函数名，setup.php 及域外引用不变。
 */
require_once __DIR__ . '/templates/home/helpers.php';
foreach (['about', 'works', 'essays', 'gallery'] as $homeSection) {
    require_once home_template_path('sections/' . $homeSection);
}
