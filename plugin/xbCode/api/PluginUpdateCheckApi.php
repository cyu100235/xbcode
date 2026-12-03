<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\api;

use Throwable;
use support\Log;
use plugin\xbCode\utils\FrameUtil;

/**
 * 核心插件仓库更新检测
 *
 * 框架启动后把本地核心插件（plugin/xbCode、xbCrontab、xbDeveloper、xbUpload）
 * 与 Gitee 上的同名插件仓库比对，发现差异时写启动日志并输出到控制台，
 * 提示先拉取更新。
 *
 * 实现说明：
 * - 本地插件目录是普通目录（非 git 仓库、非子模块），无法直接比 commit；
 * - Gitee 的 REST API 对匿名请求限流严重（403 Rate Limit Exceeded），不可依赖；
 * - 因此用 git 协议做浅克隆（--depth 1）到 runtime 下的缓存目录，
 *   再用远端 HEAD 的文件树与本地文件逐文件比对 git blob 哈希；
 * - 缓存命中时只做 fetch + reset，增量拉取，避免每次全量下载；
 * - 文本文件按 LF 归一化，避免 Windows 的 CRLF 造成误报。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class PluginUpdateCheckApi
{
    /**
     * 检测并输出提示
     * @return array 存在差异的插件列表，空数组表示全部为最新
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function notice(): array
    {
        if (!static::enabled()) {
            return [];
        }
        $list = static::checkAll();
        if (empty($list)) {
            return [];
        }
        $message = static::message($list);
        // 启动日志：既写入日志文件，也输出到控制台，便于部署时即时发现
        try {
            Log::warning($message);
        } catch (Throwable $th) {
            // 日志通道不可用时不影响启动
        }
        static::console($message . PHP_EOL);
        return $list;
    }

    /**
     * 检测全部核心插件
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function checkAll(): array
    {
        $config = static::config();
        // 核心插件清单以 PluginsApi 登记的系统插件为准，避免多处维护
        $plugins = array_keys(PluginsApi::$systemPlugins);
        $list = [];
        foreach ($plugins as $name) {
            try {
                $item = static::check($name, $config);
            } catch (Throwable $th) {
                // 单个插件检测失败不影响其他插件
                $item = null;
            }
            if (!empty($item)) {
                $list[] = $item;
            }
        }
        return $list;
    }

    /**
     * 检测单个插件
     * @param string $name 插件标识
     * @param array $config 检测配置
     * @return array|null 无差异或检测失败时返回 null
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function check(string $name, array $config = []): ?array
    {
        $dir = base_path() . "/plugin/{$name}";
        $manifest = $dir . '/plugins.json';
        if (!is_file($manifest)) {
            return null;
        }
        if (!static::gitAvailable()) {
            return null;
        }
        $config = $config ?: static::config();
        // 同步远端仓库到缓存目录，失败说明网络不可用，直接跳过
        $repo = static::syncRepo($name, $config);
        if ($repo === null) {
            return null;
        }
        // 远端文件树（HEAD）
        $remote = static::remoteBlobs($repo, $config['timeout']);
        if (empty($remote)) {
            return null;
        }
        $files = static::compare($dir, $remote);
        if (empty($files['changed']) && empty($files['missing'])) {
            return null;
        }
        // 版本号用于提示：远端版本取自缓存仓库里的 plugins.json
        $local = json_decode((string) @file_get_contents($manifest), true);
        $local = is_array($local) ? $local : [];
        $remoteManifest = $repo . '/plugins.json';
        $remoteData = is_file($remoteManifest) ? json_decode((string) @file_get_contents($remoteManifest), true) : [];
        $remoteData = is_array($remoteData) ? $remoteData : [];
        return [
            'name' => $name,
            'title' => (string) ($local['title'] ?? $name),
            'local_version' => (string) ($local['version'] ?? ''),
            'remote_version' => (string) ($remoteData['version'] ?? ''),
            'changed' => $files['changed'],
            'missing' => $files['missing'],
        ];
    }

    /**
     * 同步远端仓库到缓存目录
     * @param string $name 插件标识
     * @param array $config 检测配置
     * @return string|null 缓存目录路径，失败返回 null
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function syncRepo(string $name, array $config): ?string
    {
        $cache = static::cacheDir($name);
        $url = sprintf((string) $config['repo'], $name);
        $branch = (string) $config['branch'];
        $git = static::gitBinary();
        $timeout = (int) $config['timeout'];
        // 首次：浅克隆，只取最新一次提交
        if (!is_dir($cache . '/.git')) {
            $dir = dirname($cache);
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            $result = static::exec(
                [$git, 'clone', '--depth', '1', '--branch', $branch, '--quiet', '--', $url, $cache],
                $timeout
            );
            if ($result['ok']) {
                return $cache;
            }
            // 克隆失败（网络中断、超时等）会留下半成品目录，清理后下次重试
            static::removeDir($cache);
            return null;
        }
        // 已有缓存：增量拉取并强制对齐远端。
        // 上次异常退出可能残留 git 锁文件（shallow.lock / index.lock），
        // 会让后续 fetch 一直失败，这里先清理。
        static::clearGitLocks($cache);
        $result = static::exec(
            [$git, '-C', $cache, 'fetch', '--depth', '1', '--quiet', 'origin', $branch],
            $timeout
        );
        if (!$result['ok']) {
            // fetch 失败多为缓存仓库损坏或网络不可用，删掉缓存下次重建
            static::removeDir($cache);
            return null;
        }
        $result = static::exec(
            [$git, '-C', $cache, 'reset', '--hard', '--quiet', 'FETCH_HEAD'],
            $timeout
        );
        return $result['ok'] ? $cache : null;
    }

    /**
     * 清理 git 锁文件
     * @param string $cache 缓存目录
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function clearGitLocks(string $cache): void
    {
        foreach (['shallow.lock', 'index.lock', 'HEAD.lock', 'config.lock'] as $name) {
            $lock = $cache . '/.git/' . $name;
            if (is_file($lock)) {
                @unlink($lock);
            }
        }
    }

    /**
     * 递归删除目录
     * @param string $dir 目录
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = @scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                static::removeDir($path);
                continue;
            }
            // Windows 下 git 可能残留只读文件，去掉只读属性再删除
            @chmod($path, 0777);
            @unlink($path);
        }
        @rmdir($dir);
    }

    /**
     * 获取远端 HEAD 的文件树（路径 => blob sha）
     * @param string $repo 仓库缓存目录
     * @param int $timeout 超时时间（秒）
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function remoteBlobs(string $repo, int $timeout): array
    {
        // core.quotepath=false 避免中文等路径被转义
        $result = static::exec(
            [static::gitBinary(), '-C', $repo, '-c', 'core.quotepath=false', 'ls-tree', '-r', '--full-tree', 'HEAD'],
            $timeout
        );
        if (!$result['ok']) {
            return [];
        }
        $blobs = [];
        foreach (explode("\n", $result['output']) as $line) {
            if (!preg_match('/^\d+ blob ([0-9a-f]{40})\t(.+)$/', $line, $matches)) {
                continue;
            }
            $blobs[$matches[2]] = $matches[1];
        }
        return $blobs;
    }

    /**
     * 比对本地文件与远端文件树
     * @param string $dir 本地插件目录
     * @param array $blobs 路径 => blob sha
     * @return array{changed: array, missing: array}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function compare(string $dir, array $blobs): array
    {
        $changed = [];
        $missing = [];
        foreach ($blobs as $path => $sha) {
            $file = $dir . '/' . $path;
            if (!is_file($file)) {
                $missing[] = $path;
                continue;
            }
            $content = @file_get_contents($file);
            if ($content === false) {
                $missing[] = $path;
                continue;
            }
            if (static::blobSha($content) !== $sha) {
                $changed[] = $path;
            }
        }
        return ['changed' => $changed, 'missing' => $missing];
    }

    /**
     * 计算内容的 git blob sha1
     * @param string $content 文件内容
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function blobSha(string $content): string
    {
        // 二进制文件按原样计算；文本文件统一为 LF，避免 Windows 换行差异误报
        if (!str_contains(substr($content, 0, 8000), "\0")) {
            $content = str_replace("\r\n", "\n", $content);
        }
        return sha1('blob ' . strlen($content) . "\0" . $content);
    }

    /**
     * 生成提示文本
     * @param array $list 存在差异的插件列表
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function message(array $list): string
    {
        $lines = ['检测到核心插件与 Gitee 仓库存在差异，请先拉取更新后再继续使用：'];
        foreach ($list as $item) {
            $count = count($item['changed']) + count($item['missing']);
            $version = '';
            if ($item['remote_version'] !== '' && $item['remote_version'] !== $item['local_version']) {
                $version = "，本地 {$item['local_version']} / 仓库 {$item['remote_version']}";
            }
            $lines[] = "  - {$item['title']}（{$item['name']}）{$count} 个文件不一致{$version}";
            $files = array_slice(array_merge($item['changed'], $item['missing']), 0, 5);
            if (!empty($files)) {
                $lines[] = '    差异文件：' . implode('、', $files) . ($count > 5 ? ' 等' : '');
            }
        }
        return implode(PHP_EOL, $lines);
    }

    /**
     * 输出到控制台
     *
     * 检测在独立进程中执行时没有可写终端：Windows 下子进程的 STDOUT 已被关闭，
     * 而 Workerman\Worker::$stdoutFile 默认为 /dev/null（写入等于丢弃）。
     * 因此统一追加到 server.stdout_file（即 runtime/logs/stdout.log），
     * 该文件正是 webman 控制台输出的落点；不可写时最后退回 echo。
     * @param string $text 输出文本
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function console(string $text): void
    {
        try {
            $file = (string) config('server.stdout_file', '');
        } catch (Throwable $th) {
            $file = '';
        }
        if ($file !== '') {
            $dir = dirname($file);
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            if (@file_put_contents($file, $text, FILE_APPEND | LOCK_EX) !== false) {
                return;
            }
        }
        echo $text;
    }

    /**
     * 获取检测配置
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function config(): array
    {
        $config = config('plugin.xbCode.plugin-update', []);
        $config = is_array($config) ? $config : [];
        return [
            'enable' => (bool) ($config['enable'] ?? true),
            'repo' => (string) ($config['repo'] ?? 'https://gitee.com/xbcode-plugin/%s.git'),
            'branch' => (string) ($config['branch'] ?? 'main'),
            'timeout' => max(1, (int) ($config['timeout'] ?? 30)),
        ];
    }

    /**
     * 是否启用检测
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function enabled(): bool
    {
        // 框架未安装（.env 为空）时不做检测，避免安装前刷无用日志
        if (!FrameUtil::checked()) {
            return false;
        }
        return (bool) static::config()['enable'];
    }

    /**
     * 缓存目录
     * @param string $name 插件标识
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function cacheDir(string $name): string
    {
        return runtime_path() . '/plugin-update/' . $name;
    }

    /**
     * git 可执行文件路径
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function gitBinary(): string
    {
        return (string) config('plugin.xbCode.plugin-update.git', 'git');
    }

    /**
     * git 是否可用
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function gitAvailable(): bool
    {
        static $available = null;
        if ($available !== null) {
            return $available;
        }
        if (!function_exists('proc_open')) {
            return $available = false;
        }
        $result = static::exec([static::gitBinary(), '--version'], 10);
        return $available = $result['ok'];
    }

    /**
     * 执行命令（带超时）
     *
     * 不用 shell_exec/exec：它们无法超时，网络异常时会长时间挂起，
     * 阻塞运行检测的工作进程。这里用 proc_open 轮询并强制结束。
     * @param array $args 命令与参数
     * @param int $timeout 超时时间（秒）
     * @return array{ok: bool, output: string}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function exec(array $args, int $timeout): array
    {
        $command = implode(' ', array_map('escapeshellarg', $args));
        $descriptors = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        // 环境变量：禁止 git 弹出认证交互，避免无终端环境下永久等待；
        // 必须继承当前进程环境（Windows 下缺少 SystemRoot 等变量会导致 DNS 解析失败）
        $env = [];
        foreach (getenv() as $key => $value) {
            $env[$key] = $value;
        }
        $env['GIT_TERMINAL_PROMPT'] = '0';
        $env['GIT_SSH_COMMAND'] = (string) ($env['GIT_SSH_COMMAND'] ?? 'ssh -o BatchMode=yes -o StrictHostKeyChecking=accept-new');
        $process = @proc_open($command, $descriptors, $pipes, base_path(), $env);
        if (!is_resource($process)) {
            return ['ok' => false, 'output' => ''];
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $output = '';
        $deadline = microtime(true) + $timeout;
        $timedOut = false;
        while (true) {
            $status = proc_get_status($process);
            $output .= (string) stream_get_contents($pipes[1]);
            $output .= (string) stream_get_contents($pipes[2]);
            if (!$status['running']) {
                break;
            }
            if (microtime(true) >= $deadline) {
                $timedOut = true;
                @proc_terminate($process, 9);
                break;
            }
            // 短暂休眠，避免忙等占满 CPU
            usleep(50000);
        }
        $output .= (string) stream_get_contents($pipes[1]);
        $output .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if ($timedOut) {
            return ['ok' => false, 'output' => $output];
        }
        // Windows 下 proc_close 返回 -1 时用 proc_get_status 的退出码兜底
        if ($exitCode === -1) {
            $exitCode = (int) ($status['exitcode'] ?? -1);
        }
        return ['ok' => $exitCode === 0, 'output' => $output];
    }
}
