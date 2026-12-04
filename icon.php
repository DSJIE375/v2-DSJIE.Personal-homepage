<?php
/**
 * PWA / Apple 触摸图标生成器：与站点 Logo 同款（#111827 圆角底 + 白色 D）。
 * 用法：icon.php?sz=192  icon.php?sz=512&maskable=1（maskable=全幅方形，供系统裁切）
 * 无 GD 库时回退输出 files/dsjie-logo.svg（现代浏览器兼容，iOS 会忽略非 PNG）。
 */
$sz   = (int)($_GET['sz'] ?? 192);
if ($sz < 32)   $sz = 192;
if ($sz > 1024) $sz = 1024;
$mask = !empty($_GET['maskable']);

if (!function_exists('imagecreatetruecolor')) {
    header('Content-Type: image/svg+xml; charset=utf-8');
    @readfile(__DIR__ . '/files/dsjie-logo.svg');
    exit;
}

header('Content-Type: image/png');
$im = imagecreatetruecolor($sz, $sz);
imagealphablending($im, false);   // 全程直写像素，透明区精确可控
imagesavealpha($im, true);
$trans = imagecolorallocatealpha($im, 0, 0, 0, 127);
imagefilledrectangle($im, 0, 0, $sz - 1, $sz - 1, $trans);

$bg    = imagecolorallocate($im, 17, 24, 39);   // #111827 与 files/dsjie-logo.svg 一致
$white = imagecolorallocate($im, 255, 255, 255);
imagefilledrectangle($im, 0, 0, $sz - 1, $sz - 1, $bg);

// 四角圆角：maskable 全幅不切；普通图标圆角 = 尺寸 22%
$r = $mask ? 0 : (int)round($sz * 0.22);
if ($r > 0) {
    $rr = $r * $r;
    for ($y = 0; $y < $r; $y++) {
        for ($x = 0; $x < $r; $x++) {
            $dA = ($x - $r) * ($x - $r) + ($y - $r) * ($y - $r);
            $dB = ($r - $x) * ($r - $x) + ($y - $r) * ($y - $r);
            if ($dA > $rr) imagesetpixel($im, $x, $y, $trans);
            if ($dB > $rr) imagesetpixel($im, $sz - 1 - $x, $y, $trans);
            if ($dA > $rr) imagesetpixel($im, $x, $sz - 1 - $y, $trans);
            if ($dB > $rr) imagesetpixel($im, $sz - 1 - $x, $sz - 1 - $y, $trans);
        }
    }
}

// 居中大写 D：优先 TTF，找不到字体则几何拼一个 D（竖条 + 右半圆）
$fonts = [
    '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
    '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
    '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
    '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
];
$ttf = '';
foreach ($fonts as $f) { if (is_file($f)) { $ttf = $f; break; } }

if ($ttf !== '') {
    $fs  = (int)round($sz * ($mask ? 0.48 : 0.54));
    $box = imagettfbbox($fs, 0, $ttf, 'D');
    $w   = $box[2] - $box[0];
    $h   = $box[1] - $box[3];
    $x   = (int)round(($sz - $w) / 2) - $box[0];
    $y   = (int)round(($sz + $h) / 2) - $box[3];
    imagettftext($im, $fs, 0, $x, $y, $white, $ttf, 'D');
} else {
    $rad  = (int)round($sz * 0.21);
    $barW = max(2, (int)round($sz * 0.085));
    $cx   = (int)round($sz * 0.50);
    $cy   = (int)round($sz * 0.50);
    $left = $cx - (int)round($rad * 0.55);
    imagefilledrectangle($im, $left, $cy - $rad, $left + $barW, $cy + $rad, $white);
    $arcL = $left + $barW - $rad;
    imagefilledarc($im, $arcL, $cy - $rad, $rad * 2, $rad * 2, -90, 90, $white, IMG_ARC_PIE);
}

ob_clean();
imagepng($im);
imagedestroy($im);
