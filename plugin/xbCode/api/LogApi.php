<?php
namespace plugin\xbCode\api;

use Exception;
use support\think\Cache;

/**
 * 输出日志接口
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class LogApi
{
    /**
     * 安装进度缓存有效期（秒）
     * @var int
     */
    protected const PROGRESS_TTL = 1800;

    /**
     * 当前请求绑定的安装进度缓存键
     * @var string|null
     */
    protected static ?string $progressKey = null;

    /**
     * 当前请求的安装进度条目
     * @var array
     */
    protected static array $progressItems = [];

    /**
     * 输出日志
     * @param string $message 输出消息
     * @param string $type 输出类型：info, error, warning
     * @param array $option 输出选项
     * - bool $is_write_log 是否写入日志文件
     * - string $title 日志文件标题，默认为“温馨提示”
     * - bool $progress 是否同步到安装进度，默认开启
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function output(string $message, string $type = 'info', array $option = [])
    {
        // 类型转大写
        $type = strtoupper($type);
        // 是否在开发模式
        $isDebug = $option['is_debug'] ?? DebugApi::status();
        // 是否写入日志文件
        $isWriteLog = $option['is_write_log'] ?? true;
        // 日志文件标题
        $title = $option['title'] ?? '温馨提示';
        // 是否同步到安装进度
        $isProgress = $option['progress'] ?? true;
        // 检查日志类型
        if (!in_array($type, ['INFO', 'ERROR', 'WARNING'])) {
            throw new Exception("日志类型错误");
        }
        // 判断是否在开发模式
        if ($isDebug) {
            // 开发模式下输出至控制台
            self::console($message, $type);
        }
        // 写入日志文件
        if ($isWriteLog) {
            self::addLog($title, $message);
        }
        // 写入安装进度缓存，供后台安装界面实时展示
        if ($isProgress) {
            static::progressPush($message, $type);
        }
    }

    /**
     * 开始记录安装进度
     * @param string $task 任务标识（如插件标识）
     * @param string $scene 进度会话标识（如 install / uninstall 或前端生成的唯一令牌）
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function progressStart(string $task, string $scene = 'install'): void
    {
        static::$progressKey = static::progressCacheKey($task, $scene);
        static::$progressItems = [];
        try {
            Cache::set(static::$progressKey, [], self::PROGRESS_TTL);
        } catch (\Throwable $e) {
            // 缓存不可用时仅依赖请求返回结果
        }
    }

    /**
     * 结束当前请求的安装进度记录
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function progressStop(): void
    {
        static::$progressKey = null;
        static::$progressItems = [];
    }

    /**
     * 读取指定任务的安装进度
     * @param string $task 任务标识
     * @param string $scene 进度会话标识
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function progressGet(string $task, string $scene = 'install'): array
    {
        try {
            $items = Cache::get(static::progressCacheKey($task, $scene));
            return is_array($items) ? $items : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 追加安装进度
     * @param string $message 输出消息
     * @param string $type 日志类型（已转大写）
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function progressPush(string $message, string $type): void
    {
        if (static::$progressKey === null) {
            return;
        }
        $uiType = match ($type) {
            'ERROR' => 'error',
            'WARNING' => 'warning',
            default => 'text',
        };
        $lines = preg_split('/\r\n|\r|\n/', $message) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            static::$progressItems[] = [
                'text' => $line,
                'type' => $uiType,
            ];
        }
        try {
            Cache::set(static::$progressKey, static::$progressItems, self::PROGRESS_TTL);
        } catch (\Throwable $e) {
            // 缓存不可用时仅依赖请求返回结果
        }
    }

    /**
     * 安装进度缓存键
     * @param string $task 任务标识
     * @param string $scene 进度会话标识
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function progressCacheKey(string $task, string $scene = 'install'): string
    {
        return 'xb_code:install:progress:' . md5($scene . ':' . $task);
    }

    /**
     * 输出至控制台
     * @param string $message 输出消息
     * @param string $type 类型
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static function console(string $message, string $type = 'INFO')
    {
        $dateTime = date('Y-m-d H:i:s');
        $message = "{$dateTime} [{$type}] {$message}";
        if ($type == 'ERROR') {
            // 红色
            $message = "\033[31m{$message}\033[0m";
        }
        if ($type == 'WARNING') {
            // 黄色
            $message = "\033[33m{$message}\033[0m";
        }
        echo $message;
        echo PHP_EOL;
        // 立即刷出，保证控制台逐行流式显示
        if (ob_get_level() > 0) {
            @ob_flush();
        }
        flush();
    }

    /**
     * 记录日志
     * @param string $title 输出标题
     * @param string $content 输出内容
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static function addLog(string $title, string $content)
    {
        $date = date('Y-m-d');
        $composerLogPath = runtime_path("logs/xb_{$date}.log");
        if (!is_dir(dirname($composerLogPath))) {
            mkdir(dirname($composerLogPath), 0777, true);
        }
        $dateTime = date('Y-m-d H:i:s');
        $message = "【{$dateTime}】 {$title}\n{$content}\n";
        file_put_contents($composerLogPath, $message, FILE_APPEND);
    }
}