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
    const BINARY_NAME = 'device-management';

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
     * 历史数据或单文件环境下录入的 `./device-management ...` 在导出时还原为标准写法，
     * 由执行阶段按当前运行环境再适配入口。
     * @param string $command 任务命令
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function canonicalCommand(string $command): string
    {
        // 只还原命令开头的单文件入口，后面的插件命令与参数保持原样
        return preg_replace_callback(
            '/^(\s*)\.\/' . preg_quote(self::BINARY_NAME, '/') . '(?=\s|$)/',
            static fn(array $matches): string => $matches[1] . 'php webman',
            $command,
            1
        ) ?? $command;
    }

    /**
     * 适配单文件二进制的 Shell 任务命令
     *
     * 单文件二进制部署下没有 webman 入口脚本，将命令开头的 php webman
     * 统一适配为当前可执行文件 ./device-management；源码环境、非 Shell 类型任务保持原样。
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
        // 只替换命令开头的入口，后面的插件命令与参数保持原样
        return preg_replace_callback(
            '/^(\s*)php\s+webman(?=\s|$)/',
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
        // 历史命令与手工录入命令可能仍是 php webman 或 ./device-management，执行前统一按当前环境适配入口
        $command = self::normalizeCommand(self::canonicalCommand($command));
        // 执行shell命令并且输出结果
        $output = shell_exec($command);
        if ($output === false) {
            throw new Exception("执行shell命令 {$command} 失败");
        }
        return trim((string) $output);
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