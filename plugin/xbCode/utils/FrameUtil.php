<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\utils;

use Exception;
use support\Log;
use Workerman\Timer;
use Workerman\Worker;
use app\process\Monitor;
use plugin\xbCode\api\PluginsApi;

/**
 * 框架工具类
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class FrameUtil
{
    /**
     * 检测框架是否已安装
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function checked()
    {
        $path = base_path(false) . '/.env';
        if (!is_file($path)) {
            return false;
        }
        return filesize($path) > 0;
    }

    /**
     * 检查端口是否被占用
     * @param int $port 端口号
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function checkedPort(int $port): bool
    {
        try {
            $socket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
            if ($socket === false) {
                return false;
            }
            $result = @socket_bind($socket, '0.0.0.0', $port);
            socket_close($socket);
        } catch (\Throwable $th) {
            if (str_contains($th->getMessage(), 'Address already in use')) {
                return false;
            }
            throw $th;
        }
        // 返回结果
        return $result !== false;
    }

    /**
     * 延迟重启
     * @param int $second 延迟秒数
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function delayReload(int $second)
    {
        self::pcntlAlarm($second, function () {
            self::reload();
        });
    }

    /**
     * 异步延迟执行代码
     * @param int $second 延迟秒数
     * @param callable $callback 回调函数
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function pcntlAlarm(int $second, callable $callback)
    {
        if (!function_exists('pcntl_signal')) {
            return;
        }
        if (!function_exists('pcntl_alarm')) {
            return;
        }
        if (!defined('SIGALRM')) {
            return;
        }
        // 设置延迟执行回调
        pcntl_signal(SIGALRM, $callback);
        // 设置延迟执行时间
        pcntl_alarm($second);
    }

    /**
     * 平滑启动
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function reload()
    {
        if (function_exists('posix_kill') && function_exists('posix_getppid') && defined('SIGUSR1')) {
            // 所有子进程重启
            try {
                posix_kill(posix_getppid(), SIGUSR1);
                return true;
            } catch (\Throwable $e) {
                Log::error("平滑启动失败：" . $e->getMessage());
                return false;
            }
        } else {
            // 重启当前子进程
            Timer::add(1, function () {
                Worker::stopAll();
            });
        }
        return false;
    }

    /**
     * 停止服务
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function stop()
    {
        Worker::stopAll();
    }

    /**
     * 暂停文件监控
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function pauseFileMonitor()
    {
        if (method_exists(Monitor::class, 'pause')) {
            Monitor::pause();
        }
    }

    /**
     * 恢复文件监控
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function resumeFileMonitor()
    {
        if (method_exists(Monitor::class, 'resume')) {
            Monitor::resume();
        }
    }

    /**
     * 解析nginx配置文件
     * @param string $file
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function xbGetNginxConf(string $file)
    {
        // 读取文件内容
        $content = file_get_contents($file);
        if (empty($content)) {
            return null;
        }
        // 解析nginx配置文件
        preg_match('/proxy_pass\s+http:\/\/\d+\.\d+\.\d+\.\d+:(\d+)/', $content, $matches);
        // 获取端口号
        $port = $matches[1] ?? null;
        return $port;
    }

    /**
     * 当前实例的缓存命名空间
     *
     * 同一台机器上可能同时运行多个环境（如测试与生产），它们共用同一个 Redis 库；
     * 各环境根目录 nginx.conf 中的服务端口是该实例独占的 webman 监听端口，
     * 以它作为命名空间即可把各环境的键隔开，避免互相读写、覆盖或清空。
     * 返回形如 xb_39200:，由 CacheIsolation 注入到 redis / think-cache / redis-queue / session 的前缀。
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function cacheNamespace(): string
    {
        return (string) env('REDIS_PREFIX', 'xb_') . static::xbServerPort() . ':';
    }

    /**
     * 获取服务端口号
     * @param int $default
     * @return int
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function xbServerPort(int $default = 39000)
    {
        $file = base_path(false) . '/nginx.conf';
        // 根目录伪静态文件已存在时，其端口即框架权威端口，直接采用
        if (file_exists($file)) {
            $port = static::xbGetNginxConf($file);
            if ($port) {
                return (int) $port;
            }
        }
        // 文件不存在时，以插件模板伪静态文件的端口作为基准端口
        $template = base_path() . '/plugin/xbCode/nginx.conf';
        $port = (int) (static::xbGetNginxConf($template) ?: $default);
        // 端口被占用时，每次累加100，直到找到可用端口
        $attempts = 0;
        while (
            function_exists('socket_create')
            && $attempts < 100
            && !static::checkedPort($port)
        ) {
            $port += 100;
            $attempts++;
        }
        // 回写根目录伪静态文件，使本次启动即生效
        static::updateServerPort($port);
        // 返回端口号
        return $port;
    }

    /**
     * 更新服务端口号
     * @param int $port
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function updateServerPort(int $port)
    {
        $file = base_path(false) . '/nginx.conf';
        $created = false;
        // 文件不存在时从插件模板创建
        if (!file_exists($file)) {
            $template = base_path() . '/plugin/xbCode/nginx.conf';
            if (!file_exists($template)) {
                throw new Exception('nginx配置文件不存在');
            }
            copy($template, $file);
            $created = true;
        }
        $content = file_get_contents($file);
        if (empty($content)) {
            throw new Exception('nginx配置文件内容为空');
        }
        // 替换端口号
        $newContent = preg_replace('/proxy_pass\s+http:\/\/\d+\.\d+\.\d+\.\d+:\d+/', "proxy_pass http://127.0.0.1:{$port}", $content);
        // 写入文件
        file_put_contents($file, $newContent, LOCK_EX);
        // 新建或端口变更后立即重载 Nginx，否则运行中的 Nginx 仍按旧端口反代到其它实例
        if ($created || $newContent !== $content) {
            static::reloadNginx();
        }
    }

    /**
     * 重载 Nginx 配置（尽力而为，未安装 Nginx 或非 Linux 环境时跳过）
     * @return bool 是否成功重载
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function reloadNginx(): bool
    {
        if (PHP_OS_FAMILY === 'Windows' || !function_exists('exec')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        if (in_array('exec', $disabled, true)) {
            return false;
        }
        $binary = '';
        foreach (['/www/server/nginx/sbin/nginx', '/usr/sbin/nginx', '/usr/local/nginx/sbin/nginx'] as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                $binary = $candidate;
                break;
            }
        }
        if ($binary === '') {
            $output = [];
            $code = 1;
            @exec('command -v nginx 2>/dev/null', $output, $code);
            if ($code === 0 && !empty($output[0])) {
                $candidate = trim((string) $output[0]);
                if (is_file($candidate) && is_executable($candidate)) {
                    $binary = $candidate;
                }
            }
        }
        if ($binary === '') {
            return false;
        }
        $output = [];
        $code = 1;
        @exec(escapeshellarg($binary) . ' -t 2>&1', $output, $code);
        if ($code !== 0) {
            Log::warning('Nginx 配置检测失败，跳过重载：' . implode(' ', $output));
            return false;
        }
        $output = [];
        @exec(escapeshellarg($binary) . ' -s reload 2>&1', $output, $code);
        if ($code !== 0) {
            Log::warning('Nginx 重载失败：' . implode(' ', $output));
            return false;
        }
        return true;
    }

    /**
     * 获取默认首页路由
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 cy958416459@qq.com
     */
    public static function getHomeRoute()
    {
        // 默认首页路由
        $homeRoute = [
            \plugin\xbCode\app\index\controller\IndexController::class,
            'index',
        ];
        // 检测框架是否已安装
        if (!FrameUtil::checked()) {
            return [
                'home' => $homeRoute,
                'middlewares' => [],
            ];
        }
        // 获取核心插件
        $pluginNames = PluginsApi::make()->getSystemPluginNames();
        // 获取所有插件的xbcode.php配置文件
        $xbCodeConfig = xb_glob(base_path() . '/plugin/*/config/xbcode.php');
        // 占位符
        $temp = [];
        // 中间件
        $homeMiddleware = [];
        foreach ($xbCodeConfig as $configPath) {
            // 获取插件标识
            $pluginName = basename(dirname($configPath, 2));
            // 检测是否核心插件
            if (in_array($pluginName, $pluginNames)) {
                continue;
            }
            $route = include $configPath;
            if (empty($route)) {
                continue;
            }
            // 验证插件是否安装
            if (!PluginsApi::make()->hasEnabled($pluginName)) {
                continue;
            }
            if (empty($route['home'])) {
                continue;
            }
            $temp = $route['home'];
            $homeRoute = $route['home'];
            $homeMiddleware = $route['middlewares'] ?? [];
        }
        return [
            'home' => $homeRoute,
            'middlewares' => $homeMiddleware,
        ];
    }

    /**
     * 获取后台地址
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 cy958416459@qq.com
     */
    public static function getBackendUrl()
    {
        $adminModule = self::getBackend();
        $url = "/{$adminModule}";
        return $url;
    }

    /**
     * 获取后台地址模块
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 cy958416459@qq.com
     */
    public static function getBackend()
    {
        return env('ADMIN_URL', 'backend');
    }

    /**
     * 获取重定向地址
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 cy958416459@qq.com
     */
    public static function getRedirectUrl()
    {
        $files = xb_glob(base_path() . '/plugin/*/config/xbcode.php');
        $redirect = '';
        foreach ($files as $path) {
            $pluginName = basename(dirname($path, 2));
            $config = include $path;
            if (empty($config['redirect'])) {
                continue;
            }
            if (!empty($redirect)) {
                continue;
            }
            // 检测插件是否安装
            if (!PluginsApi::make()->hasEnabled($pluginName)) {
                continue;
            }
            $redirect = $config['redirect'];
            return $redirect;
        }
        return self::getBackendUrl();
    }
}
