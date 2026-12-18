<?php
/**
 * JSON / 文件存储层（安全与数据地基）
 * ------------------------------------------------------------------
 * 解决旧实现的三类问题：
 *   1. 读-改-写无跨请求锁：两个请求同时保存会互相覆盖（丢留言/丢修改）。
 *      → withLock() 用同目录的 `<file>.lock` 做 flock 排他锁，覆盖整个读改写。
 *   2. 非原子写：先截断目标再写，进程被杀/断电会留下半截 JSON。
 *      → writeAtomic() 写同目录随机临时文件 → fflush/fsync → rename 原子替换。
 *   3. JSON 损坏时静默返回空数据，下一次保存把全站内容清空。
 *      → readJson() 损坏时抛 DsjieStorageException 并留一份 .corrupt-<hash> 隔离副本，
 *        绝不把空数据写回。文件不存在才返回调用方给的默认值（首次部署）。
 *
 * 敏感 JSON 保护前缀：
 *   data/ 下的 *.json 写入时自动加 `<?php exit;//` 前缀，读取时自动剥掉，
 *   旧的纯 JSON 数据照常兼容。注意：前缀只在文件被当作 PHP 执行时才拦截，
 *   静态伺服 .json 的服务器上它只是第一行文本——主防线仍是服务器规则
 *   （Apache 的 data/.htaccess / Nginx 的 location ^~ /data/ { deny all; }，
 *   见 docs/SECURITY.md），安装与 check.php 体检会探针检测 data/ 是否暴露。
 *   注意：手工编辑 data/*.json 时不要删掉第一行前缀；程序读的时候有无前缀都行。
 *
 * 本文件是内部库：被直接 HTTP 请求时返回 403，不执行任何逻辑。
 */
if (PHP_SAPI !== 'cli'
    && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

class DsjieStorageException extends RuntimeException {}

class DsjieStorage
{
    /** 保护前缀：与站内既有 *.php 日志文件同一约定 */
    public const PREFIX = '<?php exit;//';

    /** @var array<string,array{handle:resource,depth:int}> 本进程已持有的锁（防重入死锁） */
    private static array $heldLocks = [];

    /** 剥掉保护前缀与 UTF-8 BOM（无前缀原样返回，兼容旧数据与手工编辑） */
    public static function stripPrefix(string $raw): string
    {
        // BOM 可能在前缀前（编辑器另存）或前缀后（手工粘贴），两种都认
        if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) $raw = substr($raw, 3);
        if (strncmp($raw, self::PREFIX, strlen(self::PREFIX)) === 0) {
            $raw = substr($raw, strlen(self::PREFIX));
        }
        if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) $raw = substr($raw, 3);
        return $raw;
    }

    /**
     * 是否属于「必须加保护前缀」的 JSON：data 目录（或其子目录）下的 *.json。
     * 以 DATA_FILE 所在目录为数据目录；未定义时按目录名 data 判断。
     */
    public static function isProtectedJsonPath(string $path): bool
    {
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'json') return false;
        $dir = str_replace('\\', '/', dirname($path));
        if (defined('DATA_FILE')) {
            $dataDir = rtrim(str_replace('\\', '/', dirname((string)DATA_FILE)), '/');
            if ($dir === $dataDir || strpos($dir, $dataDir . '/') === 0) return true;
        }
        return basename($dir) === 'data' || strpos($dir, '/data/') !== false;
    }

    /** 给内容加上保护前缀（已带前缀不重复加） */
    public static function protectContent(string $path, string $content): string
    {
        if (!self::isProtectedJsonPath($path)) return $content;
        $trimmed = ltrim($content);
        if ($trimmed === '' || ($trimmed[0] !== '{' && $trimmed[0] !== '[')) return $content;
        if (strncmp($content, self::PREFIX, strlen(self::PREFIX)) === 0) return $content;
        return self::PREFIX . $content;
    }

    private static function lockKey(string $path): string
    {
        $dir = realpath(dirname($path));
        return ($dir !== false ? $dir : dirname($path)) . DIRECTORY_SEPARATOR . basename($path);
    }

    /**
     * 在排他锁内执行回调（跨请求互斥，覆盖读-改-写全过程）。
     * 同一进程内嵌套调用同一文件不会死锁（引用计数）。
     * 锁文件为 `<path>.lock`，内容为空，不含任何数据。
     */
    public static function withLock(string $path, callable $fn)
    {
        $key = self::lockKey($path);
        if (isset(self::$heldLocks[$key])) {
            self::$heldLocks[$key]['depth']++;
            try {
                return $fn();
            } finally {
                self::$heldLocks[$key]['depth']--;
            }
        }
        $dir = dirname($path);
        if (!is_dir($dir)) @mkdir($dir, 0770, true);
        $handle = @fopen($path . '.lock', 'c');
        if ($handle === false) {
            // 锁失败绝不退化为无锁执行：无锁读-改-写会互相覆盖丢数据。
            // 明确抛错，调用方按保存失败提示站长查 data/ 权限。
            throw new DsjieStorageException(
                '无法创建锁文件 ' . basename($path) . '.lock（data/ 目录不可写？），已中止操作以免覆盖数据。');
        }
        @chmod($path . '.lock', 0640);
        if (!@flock($handle, LOCK_EX)) {
            fclose($handle);
            throw new DsjieStorageException(
                '无法锁定数据文件 ' . basename($path) . '，已中止操作以免覆盖数据，请稍后重试。');
        }
        self::$heldLocks[$key] = ['handle' => $handle, 'depth' => 1];
        try {
            return $fn();
        } finally {
            unset(self::$heldLocks[$key]);
            @flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** 已有文件是不是损坏的 JSON（不存在/为空文件不算损坏，空文件由 readJson 报错） */
    public static function existingJsonCorrupt(string $path): bool
    {
        if (!is_file($path)) return false;
        $raw = @file_get_contents($path);
        if ($raw === false) return true;
        $json = trim(self::stripPrefix($raw));
        if ($json === '') return true;
        return !is_array(json_decode($json, true));
    }

    /** 是否给这个文件留「上一版」备份（data/ 下的正式数据；缓存/限流等临时文件不留） */
    private static function wantsPrevBackup(string $path): bool
    {
        $dir = str_replace('\\', '/', dirname($path));
        $inData = basename($dir) === 'data' || strpos($dir, '/data/') !== false;
        if (!$inData && defined('DATA_FILE')) {
            $dataDir = rtrim(str_replace('\\', '/', dirname((string)DATA_FILE)), '/');
            $inData = $dir === $dataDir || strpos($dir, $dataDir . '/') === 0;
        }
        if (!$inData) return false;
        $transient = ['ratelimit.json', 'geo_cache.json', 'smtp-last.json',
                      'heatmap_cache.json', 'insight_cache.json', 'upgrade_progress.json',
                      'privacy_state.json', 'login-log.json'];
        return !in_array(basename($path), $transient, true)
            && strpos(basename($path), 'cache_') !== 0
            && substr($path, -5) !== '.prev'
            && strpos(basename($path), '.corrupt-') === false;
    }

    /**
     * 原子写入：同目录随机临时文件 → 写满 → fsync → rename 替换。
     * 任一步失败都清理临时文件并返回 false，原文件保持完好。
     * - data/*.json 已损坏时默认拒绝覆盖（返回 false 并留隔离副本），
     *   避免「读成空 → 保存清空」；备份恢复等明确替换场景传 $force=true。
     * - data/ 下正式数据写入前把上一版留为 `<file>.prev`，误保存还能退回。
     */
    public static function writeAtomic(string $path, string $content, ?int $mode = null, bool $force = false): bool
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) return false;
        if ($mode === null) {
            $mode = self::isProtectedJsonPath($path) || basename($dir) === 'data' ? 0640 : 0644;
        }
        if (!$force && self::isProtectedJsonPath($path) && self::existingJsonCorrupt($path)) {
            $raw = (string)@file_get_contents($path);
            self::quarantine($path, $raw);
            error_log('[dsjie] refuse to overwrite corrupt json: ' . $path);
            return false;
        }
        $content = self::protectContent($path, $content);
        // 内容没变就不写：避免无操作保存把 .prev 上一版冲成当前版
        if (is_file($path) && @file_get_contents($path) === $content) return true;
        $tmp = $dir . '/.tmp-' . bin2hex(random_bytes(8)) . '-' . getmypid();
        $fh = @fopen($tmp, 'xb');
        if ($fh === false) return false;
        $ok = true;
        $len = strlen($content);
        $written = 0;
        while ($written < $len) {
            $n = @fwrite($fh, substr($content, $written));
            if ($n === false || $n === 0) { $ok = false; break; }
            $written += $n;
        }
        if ($ok && !@fflush($fh)) $ok = false;
        if ($ok && function_exists('fsync')) @fsync($fh);
        fclose($fh);
        if (!$ok) { @unlink($tmp); return false; }
        @chmod($tmp, $mode);
        // 上一版备份：替换前把当前文件留为 <file>.prev（同目录临时名再 rename，
        // 避免半截 .prev）。留不住上一版就不覆盖，宁可保存失败也不丢退路。
        if (is_file($path) && self::wantsPrevBackup($path)) {
            $prevTmp = $path . '.prev-tmp-' . bin2hex(random_bytes(4));
            if (!@copy($path, $prevTmp)) { @unlink($tmp); return false; }
            @chmod($prevTmp, $mode === 0644 ? 0640 : $mode);
            if (!@rename($prevTmp, $path . '.prev')) {
                if (!@copy($prevTmp, $path . '.prev')) {
                    @unlink($prevTmp);
                    @unlink($tmp);
                    return false;
                }
                @unlink($prevTmp);
            }
        }
        if (!@rename($tmp, $path)) {
            // 个别 Windows/共享目录 rename 不能覆盖：退化为 copy+删临时（非原子，最后手段）
            if (!@copy($tmp, $path)) { @unlink($tmp); return false; }
            @unlink($tmp);
        }
        @chmod($path, $mode);
        return true;
    }

    /**
     * 读取 JSON。
     * - 文件不存在 → 返回 $default（首次部署/可选数据）。
     * - 文件存在但为空或解析失败 → 抛 DsjieStorageException，并留隔离副本；
     *   调用方不得把默认值写回覆盖（那会清空数据）。
     * - 自动剥保护前缀，旧纯 JSON 兼容。
     */
    public static function readJson(string $path, $default = null)
    {
        if (!is_file($path)) return $default;
        $raw = @file_get_contents($path);
        if ($raw === false) {
            throw new DsjieStorageException('数据文件无法读取：' . basename($path));
        }
        $json = trim(self::stripPrefix($raw));
        if ($json === '') {
            self::quarantine($path, $raw);
            throw new DsjieStorageException('数据文件为空（可能写入中断）：' . basename($path) . '，已保留原文件，请从备份恢复。');
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            self::quarantine($path, $raw);
            throw new DsjieStorageException('数据文件已损坏：' . basename($path) . '（' . json_last_error_msg() . '），已保留原文件与隔离副本，请从备份恢复，不要直接保存覆盖。');
        }
        return $data;
    }

    /** 损坏文件隔离副本（同内容只留一份，避免刷屏） */
    private static function quarantine(string $path, string $raw): void
    {
        $copy = $path . '.corrupt-' . substr(sha1($raw), 0, 8);
        if (!is_file($copy)) {
            @file_put_contents($copy, $raw, LOCK_EX);
            @chmod($copy, 0640);
        }
        error_log('[dsjie] corrupt data file quarantined: ' . $path);
    }

    /**
     * 写 JSON（加锁 + 原子替换 + 敏感文件自动保护前缀）。
     * 已有文件损坏时返回 false 拒绝覆盖（$force=true 仅供缓存等可丢弃文件）。
     */
    public static function writeJson(string $path, $data, int $flags = 0, bool $force = false): bool
    {
        if ($flags === 0) {
            $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;
        }
        $json = json_encode($data, $flags);
        if (!is_string($json)) return false;
        return self::withLock($path, static function () use ($path, $json, $force) {
            return self::writeAtomic($path, $json, null, $force);
        });
    }

    /**
     * 锁内读-改-写：$mutator 收到当前数据（文件不存在时为 $default），
     * 返回新数据则写回；返回 null 表示不写。返回最终数据。
     * 这是并发留言/点赞/限流等场景的正确入口，替代「load 后再 save」。
     */
    public static function updateJson(string $path, callable $mutator, $default = [], int $flags = 0)
    {
        return self::withLock($path, static function () use ($path, $mutator, $default, $flags) {
            $current = self::readJson($path, $default);
            $next = $mutator($current);
            if ($next === null) return $current;
            if (!self::writeJson($path, $next, $flags)) {
                throw new DsjieStorageException('数据文件写入失败：' . basename($path));
            }
            return $next;
        });
    }
}
