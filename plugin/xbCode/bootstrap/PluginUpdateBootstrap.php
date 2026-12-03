<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\bootstrap;

use Throwable;
use Webman\Bootstrap;
use Workerman\Timer;
use Workerman\Worker;

/**
 * 核心插件更新检测
 *
 * support/bootstrap.php 会在每个工作进程里各执行一次，这里在启动后拉起
 * 一个独立的后台进程做检测，避免网络与克隆耗时阻塞 HTTP 工作进程：
 * - 延迟执行，不干扰启动；
 * - 文件锁 + 去重标记保证每次启动只检测一次；
 * - 检测逻辑放在 script/plugin-update-check.php，可单独手动执行。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class PluginUpdateBootstrap implements Bootstrap
{
    /**
     * 检测启动延迟（秒），避免与进程启动争抢资源
     * @var float
     */
    protected const DELAY = 3.0;

    /**
     * 入口
     * @param Worker|null $worker
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function start(?Worker $worker)
    {
        try {
            // 定时器依赖事件循环；控制台命令等无事件循环场景直接跳过
            if (!class_exists(Timer::class) || Worker::getEventLoop() === null) {
                return;
            }
            Timer::add(static::DELAY, static function () {
                static::run();
            }, [], false);
        } catch (Throwable $th) {
            // 检测属于启动增强，任何异常都不阻断进程
        }
    }

    /**
     * 拉起后台检测进程（带文件锁与去重标记）
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function run()
    {
        if (!function_exists('proc_open')) {
            return;
        }
        $file = runtime_path() . '/plugin-update.lock';
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $handle = @fopen($file, 'c+');
        if ($handle === false) {
            return;
        }
        try {
            // 抢不到锁说明已有进程在处理，直接跳过
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                return;
            }
            $mark = static::readMark($handle);
            if (static::checked($mark)) {
                return;
            }
            // 先写标记再拉起进程，避免多进程在同一瞬间重复拉起
            static::writeMark($handle);
            static::spawn();
        } catch (Throwable $th) {
            // 检测失败不阻断进程
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * 以独立进程执行检测脚本
     *
     * 注意不能 proc_close：它会阻塞等待子进程退出，检测首次要浅克隆
     * 二十多 MB 的仓库，会把拉起进程的工作进程卡住数秒。
     * 只丢弃父进程侧的句柄引用，让子进程自行跑完。
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function spawn()
    {
        $script = base_path() . '/plugin/xbCode/script/plugin-update-check.php';
        if (!is_file($script)) {
            return;
        }
        $devNull = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        $descriptors = [
            0 => ['file', $devNull, 'r'],
            1 => ['file', $devNull, 'a'],
            2 => ['file', $devNull, 'a'],
        ];
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script);
        $process = @proc_open($command, $descriptors, $pipes, base_path(), null);
        if (!is_resource($process)) {
            return;
        }
        // 关闭父进程侧句柄；不调用 proc_close，避免同步等待
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                @fclose($pipe);
            }
        }
    }

    /**
     * 读取去重标记：格式「主进程PID:检测时间」
     * @param resource $handle 文件句柄
     * @return array{pid: int, time: int}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function readMark($handle): array
    {
        rewind($handle);
        $content = trim((string) stream_get_contents($handle));
        if ($content === '') {
            return ['pid' => 0, 'time' => 0];
        }
        $parts = explode(':', $content);
        return [
            'pid' => (int) ($parts[0] ?? 0),
            'time' => (int) ($parts[1] ?? 0),
        ];
    }

    /**
     * 写去重标记
     * @param resource $handle 文件句柄
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function writeMark($handle): void
    {
        $content = static::masterPid() . ':' . time();
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, $content);
        fflush($handle);
    }

    /**
     * 是否本轮启动已检测过
     * @param array $mark 去重标记
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function checked(array $mark): bool
    {
        if ($mark['time'] <= 0) {
            return false;
        }
        // 同一主进程（如代码热重载触发的 worker 重启）不再重复检测
        $pid = static::masterPid();
        if ($mark['pid'] > 0 && $pid > 0 && $mark['pid'] === $pid) {
            return true;
        }
        // Windows 下 workerman 不写主进程 PID，用时间窗口兜底：
        // 多进程几乎同时启动时只让最先抢到锁的进程拉起重启
        $window = max(0, (int) config('plugin.xbCode.plugin-update.interval', 15));
        return $window > 0 && time() - $mark['time'] < $window;
    }

    /**
     * 获取主进程 PID
     * @return int 无法获取时返回 0
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function masterPid(): int
    {
        $file = (string) Worker::$pidFile;
        if ($file === '' || !is_file($file)) {
            return 0;
        }
        return (int) trim((string) file_get_contents($file));
    }
}
