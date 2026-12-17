<?php
require_once __DIR__ . '/../boot.php';
/**
 * DSJIE 个人主页 - 后台入口
 * 内部拆分：model.php 模型 / post-router.php POST路由 / views-content.php 列表与表单 / views-settings.php 设置与留言 / layout.php 7组导航布局 / view-*.php 各模块视图
 * 直接访问本文件即可进入后台登录页
 *
 * 输出缓冲在这里统一包一层：给所有 POST 表单注入 CSRF 令牌，
 * 新增页面不必逐个手写隐藏域。
 *
 * 用回调方式开启缓冲，而不是先 ob_get_clean 再 echo：
 * 登录页、导出、下载等分支会在渲染后直接 exit，回调在脚本结束冲刷缓冲时
 * 同样会执行，令牌就不会丢（令牌丢了提交会被判定为「页面已过期」）。
 */
ob_start(function ($html) {
    return (is_string($html) && $html !== '' && function_exists('sec_inject_csrf'))
        ? sec_inject_csrf($html)
        : $html;
});
require __DIR__ . '/model.php';
require __DIR__ . '/views-content.php';
require __DIR__ . '/views-settings.php';
