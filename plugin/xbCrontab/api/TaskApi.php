<?php
namespace plugin\xbCrontab\api;

use Exception;

/**
 * 任务执行接口类
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class TaskApi
{
    /**
     * 单文件二进制入口文件名
     * @var string
     */
    const BINARY_NAME = 'xbcode';

    /**
     * 历史单文件二进制入口文件名
     *
     * 二进制改名后，数据库中的历史任务命令或后台手工录入的命令可能仍使用旧入口名，
     * 统一纳入入口识别范围，避免改名后命令找不到文件。
     * @var array<int,string>
     */
    const LEGACY_BINARY_NAMES = ['device-management'];

    /**
     * 获取需要识别的全部单文件入口名
     * @return array<int,string>
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function entryNames(): array
    {
        return array_merge([self::BINARY_NAME], self::LEGACY_BINARY_NAMES);
    }

    /**
     * 生成匹配单文件入口名的正则片段
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function entryPattern(): string
    {
        return implode('|', array_map(
            static fn(string $name): string => preg_quote($name, '/'),
            self::entryNames()
        ));
    }

    /**
     * 创建任务执行类实例
     * @return TaskApi
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function make()
    {
        $class = new static;
        return $class;
    }

    /**
     * 将 Shell 任务命令还原为与环境无关的标准写法
     *
     * 任务配置与数据库统一保存 `php webman ...`，不写入单文件部署专用路径；
     * 历史数据或单文件环境下录入的 `./xbcode ...` / `./device-management ...` 在导出时还原为标准写法，
     * 由执行阶段按当前运行环境再适配入口。
     * @param string $command 任务命令
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function canonicalCommand(string $command): string
    {
        // 只还原命令开头的单文件入口（兼容历史入口名），后面的插件命令与参数保持原样
        return preg_replace_callback(
            '/^(\s*)\.\/(?:' . self::entryPattern() . ')(?=\s|$)/',
            static fn(array $matches): string => $matches[1] . 'php webman',
            $command,
            1
        ) ?? $command;
    }

    /**
     * 适配单文件二进制的 Shell 任务命令
     *
     * 单文件二进制部署下没有 webman 入口脚本，将命令开头的 php webman
     * 以及历史单文件入口统一适配为当前可执行文件 ./xbcode；源码环境、非 Shell 类型任务保持原样。
     * @param string $command 任务命令
     * @param string $type 任务类型
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function normalizeCommand(string $command, string $type = '10'): string
    {
        if ((string) $type !== '10' || (!is_phar() && !is_file(base_path(false) . '/' . self::BINARY_NAME))) {
            return $command;
        }
        // 只替换命令开头的入口（含改名前的历史入口），后面的插件命令与参数保持原样
        return preg_replace_callback(
            '/^(\s*)(?:php\s+webman|\.\/(?:' . self::entryPattern() . '))(?=\s|$)/',
            static fn(array $matches): string => $matches[1] . './' . self::BINARY_NAME,
            $command,
            1
        ) ?? $command;
    }

    /**
     * 获取任务执行类方法列表
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function getMethods()
    {
        return [
            '10' => 'shell',
            '20' => 'url',
            '30' => 'php',
        ];
    }

    /**
     * 执行shell命令
     * @param string $command
     * @return string 命令输出内容
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function shell(string $command)
    {
        // 设置工作目录
        $workDir = base_path(false);
        chdir($workDir);
        // 历史命令与手工录入命令可能仍是 php webman、./xbcode 或 ./device-management，执行前统一按当前环境适配入口
        $command = self::normalizeCommand(self::canonicalCommand($command));
        // 合并标准错误输出并校验退出码：命令不存在、PHP 致命错误等不再被静默当成执行成功
        $output = [];
        $exitCode = 0;
        exec($command . ' 2>&1', $output, $exitCode);
        $text = trim(implode(PHP_EOL, $output));
        if ($exitCode !== 0) {
            $detail = $text !== '' ? '：' . mb_substr($text, 0, 1000) : '';
            throw new Exception("执行shell命令 {$command} 失败（退出码 {$exitCode}）{$detail}");
        }
        return $text;
    }

    /**
     * 执行url请求
     * @param string $url
     * @return string 请求响应内容
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function url(string $url)
    {
        $response = file_get_contents($url);
        if ($response === false) {
            throw new Exception("请求URL {$url} 失败");
        }
        return trim((string) $response);
    }

    /**
     * 执行php代码
     * @param string $code
     * @return string 代码输出或返回值
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function php(string $code)
    {
        // 开启输出缓冲，捕获代码内 echo 的内容
        ob_start();
        try {
            // 执行php代码
            $result = eval($code);
        } catch (\Throwable $th) {
            // 出错时丢弃缓冲内容
            ob_end_clean();
            throw new Exception($th->getMessage());
        }
        $output = ob_get_clean();
        // 优先返回输出内容
        if ($output !== false && trim((string) $output) !== '') {
            return trim((string) $output);
        }
        // 其次返回代码返回值
        if (is_string($result) || is_numeric($result)) {
            return trim((string) $result);
        }
        if (is_array($result) || is_object($result)) {
            return trim((string) json_encode($result, JSON_UNESCAPED_UNICODE));
        }
        return '';
    }
}