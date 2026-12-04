#!/bin/sh
# DSJIE V2.7.8-Personal-homepage 权限修复（不使用 777）
set -eu
cd "$(dirname "$0")"

# 程序目录：目录 755、普通文件 644
find . -type d -exec chmod 755 {} +
find . -type f -exec chmod 644 {} +

# 私有数据目录：不向其他系统用户开放读取权限
[ -d data ] || mkdir -p data
find data -type d -exec chmod 770 {} +
find data -type f -exec chmod 660 {} +

# 上传与下载目录：站点运行用户/组可读写，访客可读取静态文件
for dir in uploads files; do
  [ -d "$dir" ] || mkdir -p "$dir"
  find "$dir" -type d -exec chmod 775 {} +
  find "$dir" -type f -exec chmod 664 {} +
done

# 宝塔常见 PHP-FPM 用户为 www；仅 root 执行且系统存在 www 用户时自动修正属主。
if [ "$(id -u)" = "0" ] && id www >/dev/null 2>&1; then
  chown -R www:www data uploads files
fi

echo "权限已设置：程序目录 755/644；data 770/660；uploads、files 775/664。"
echo "如 PHP-FPM 用户不是 www，请在面板中把上述三个目录属主改为实际 PHP 运行用户。"
echo "安全提示：本脚本不会使用 chmod 777。"
