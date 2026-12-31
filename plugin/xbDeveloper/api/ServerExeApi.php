<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDeveloper\api;

use CallbackFilterIterator;
use Exception;
use FilesystemIterator;
use Phar;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Process\Process;

/**
 * 服务端单文件程序（build/xbcode.exe）构建辅助
 *
 * webman 自带的 build:phar 使用 Phar::buildFromDirectory，会先完整遍历 node_modules / .git /
 * runtime 等被排除的大目录再过滤，Windows 下远超 staticphp 的 300 秒超时限制；
 * 这里按同一套排除规则剪枝遍历文件，再用 buildFromIterator 批量写入 phar，供 staticphp:package 合并。
 *
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class ServerExeApi
{
    /**
     * 打包时排除的命令文件（与 webman/console 的 build:phar 保持一致）
     * @var string[]
     */
    protected const COMMAND_FILES = [
        'AppPluginCreateCommand.php',
        'BuildBinCommand.php',
        'BuildPharCommand.php',
        'MakeBootstrapCommand.php',
        'MakeCommandCommand.php',
        'MakeControllerCommand.php',
        'MakeMiddlewareCommand.php',
        'MakeModelCommand.php',
        'PluginCreateCommand.php',
        'PluginDisableCommand.php',
        'PluginEnableCommand.php',
        'PluginExportCommand.php',
        'PluginInstallCommand.php',
        'PluginUninstallCommand.php',
    ];

    /**
     * 需要清空的代理环境变量（避免 staticphp 下载时误用代理）
     * @var array<string, string>
     */
    protected const CLEAR_PROXY_ENV = [
        'http_proxy' => '',
        'HTTP_PROXY' => '',
        'https_proxy' => '',
        'HTTPS_PROXY' => '',
        'SPC_PROXY' => '',
    ];

    /**
     * 创建实例
     * @return static
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function make()
    {
        return new static();
    }

    /**
     * 读取控制台打包配置（含本插件的 console-exclude 覆盖）
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function consoleConfig(): array
    {
        $override = dirname(__DIR__) . '/data/console-exclude/app.php';
        if (is_file($override)) {
            $config = require $override;
            if (is_array($config) && $config !== []) {
                return $config;
            }
        }
        $config = config('plugin.webman.console.app', []);
        return is_array($config) ? $config : [];
    }

    /**
     * 服务端可执行文件路径
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function exePath(): string
    {
        $buildDir = rtrim(str_replace('\\', '/', base_path('build')), '/');
        return $buildDir . '/xbcode.exe';
    }

    /**
     * phar 产物路径
     * @param array|null $config 打包配置
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function pharPath(?array $config = null): string
    {
        $config = $config ?? $this->consoleConfig();
        $filename = trim((string) ($config['phar_filename'] ?? 'xbcode.phar'));
        if ($filename === '') {
            $filename = 'xbcode.phar';
        }
        $buildDir = rtrim(str_replace('\\', '/', base_path('build')), '/');
        return $buildDir . '/' . $filename;
    }

    /**
     * 按排除规则构建待打包文件迭代器
     * @param array $config 打包配置
     * @return array{0: \Iterator, 1: string, 2: int, 3: string} [文件迭代器, 根目录, 根目录长度, 排除正则]
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function collectFiles(array $config): array
    {
        $pattern = (string) ($config['exclude_pattern'] ?? '');
        $excludeFiles = [];
        foreach ((array) ($config['exclude_files'] ?? []) as $file) {
            $file = ltrim(str_replace('\\', '/', trim((string) $file)), '/');
            if ($file !== '') {
                $excludeFiles[$file] = true;
            }
        }
        foreach (self::COMMAND_FILES as $file) {
            $excludeFiles['vendor/webman/console/src/Commands/' . $file] = true;
        }
        $base = rtrim(str_replace('\\', '/', base_path()), '/');
        $baseLen = strlen($base);
        $dirIterator = new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS);
        $dirFilter = new RecursiveCallbackFilterIterator(
            $dirIterator,
            static function (SplFileInfo $current) use ($pattern): bool {
                if (!$current->isDir() || $pattern === '') {
                    return true;
                }
                // 以「目录路径 + 分隔符」匹配排除规则，命中时直接剪枝不进入目录
                return (bool) preg_match($pattern, $current->getPathname() . DIRECTORY_SEPARATOR);
            }
        );
        $leaves = new RecursiveIteratorIterator($dirFilter, RecursiveIteratorIterator::LEAVES_ONLY);
        $files = new CallbackFilterIterator(
            $leaves,
            static function (SplFileInfo $file) use ($pattern, $excludeFiles, $baseLen): bool {
                if (!$file->isFile()) {
                    return false;
                }
                $path = $file->getPathname();
                if ($pattern !== '' && !preg_match($pattern, $path)) {
                    return false;
                }
                $local = str_replace('\\', '/', substr($path, $baseLen + 1));
                return !isset($excludeFiles[$local]);
            }
        );
        return [$files, $base, $baseLen, $pattern];
    }

    /**
     * 生成 phar（按排除规则剪枝遍历后批量写入）
     * @param callable|null $log 日志回调
     * @throws Exception
     * @return string phar 文件路径
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function buildPhar(?callable $log = null): string
    {
        $log = $log ?? static function (string $message): void {
        };
        if (!class_exists(Phar::class)) {
            throw new Exception('当前 PHP 未启用 phar 扩展，无法构建 phar');
        }
        if (ini_get('phar.readonly')) {
            throw new Exception('PHP 配置 phar.readonly 已开启，请使用 php -d phar.readonly=0 执行');
        }
        $config = $this->consoleConfig();
        $signature = $config['signature_algorithm'] ?? Phar::SHA256;
        if (!in_array($signature, [Phar::MD5, Phar::SHA1, Phar::SHA256, Phar::SHA512], true)) {
            throw new Exception('不支持的 phar 签名算法设置');
        }
        if ((int) ($config['phar_compression'] ?? Phar::NONE) !== Phar::NONE) {
            throw new Exception('当前构建流程未启用 phar 压缩');
        }
        $pharFile = $this->pharPath($config);
        $buildDir = dirname($pharFile);
        if (!is_dir($buildDir) && !@mkdir($buildDir, 0777, true) && !is_dir($buildDir)) {
            throw new Exception('创建构建目录失败：' . $buildDir);
        }
        if (is_file($pharFile)) {
            @unlink($pharFile);
        }

        [$files, $base] = $this->collectFiles($config);
        $phar = new Phar($pharFile, 0, 'webman');
        $phar->startBuffering();
        $phar->setSignatureAlgorithm($signature);
        // buildFromIterator 由扩展内部批量写入 manifest，远快于逐文件 addFile
        $added = $phar->buildFromIterator($files, $base);
        $count = is_array($added) ? count($added) : 0;
        $phar->setStub("#!/usr/bin/env php\n<?php\ndefine('IN_PHAR', true);\nPhar::mapPhar('webman');\nrequire 'phar://webman/webman';\n__HALT_COMPILER();\n");
        $phar->stopBuffering();
        unset($phar);

        if (!is_file($pharFile) || filesize($pharFile) <= 0) {
            throw new Exception('phar 构建失败：未生成有效产物 ' . $pharFile);
        }
        $log('已生成 phar：' . str_replace('\\', '/', $pharFile) . "（{$count} 个文件）");
        return $pharFile;
    }

    /**
     * 重新构建服务端可执行文件
     *
     * 在 plugin/xbCode 目录下执行 package.json 的 build:windows-x64 命令，
     * 确保 build/xbcode.exe 始终由当前最新源码生成。
     *
     * @param callable|null $log 日志回调
     * @throws Exception
     * @return array{exe: string, size: int}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function rebuildFromSource(?callable $log = null): array
    {
        $log = $log ?? static function (string $message): void {
        };
        $packageDir = rtrim(str_replace('\\', '/', base_path('plugin/xbCode')), '/');
        if (!is_file($packageDir . '/package.json')) {
            throw new Exception('未找到构建脚本：plugin/xbCode/package.json');
        }
        $php = PHP_BINARY;
        if ($php === '' || !is_file($php)) {
            throw new Exception('未找到当前 PHP 可执行文件，无法重新构建服务端程序');
        }
        // 与 plugin/xbCode/package.json 的 build:windows-x64 脚本保持一致
        $script = "@unlink('../../build/xbcode.exe'); putenv('SPC_PROXY'); putenv('HTTPS_PROXY'); putenv('https_proxy'); putenv('HTTP_PROXY'); putenv('http_proxy'); require '../../webman';";
        $command = [
            $php,
            '-d', 'memory_limit=512M',
            '-r', $script,
            '--',
            'staticphp:package',
            '--target=windows-x64',
            '--prebuilt=spc-max',
        ];
        $process = new Process($command, $packageDir, self::CLEAR_PROXY_ENV, null, 600);
        $output = '';
        $process->run(static function (string $type, string $buffer) use (&$output, $log): void {
            $output .= $buffer;
            $line = trim(str_replace('\\', '/', $buffer));
            if ($line !== '') {
                $log($line);
            }
        });
        if (!$process->isSuccessful()) {
            $error = trim($process->getErrorOutput() ?: $output);
            if ($error === '') {
                $error = '未知错误';
            } elseif (function_exists('mb_substr')) {
                $error = mb_substr($error, -500, null, 'UTF-8');
            } elseif (strlen($error) > 500) {
                $error = substr($error, -500);
            }
            throw new Exception('重新构建服务端可执行文件失败：' . $error);
        }
        $exe = $this->exePath();
        if (!is_file($exe) || filesize($exe) <= 1024 * 1024) {
            throw new Exception('服务端可执行文件构建完成但未找到有效产物：' . $exe);
        }
        $log('已重新构建服务端可执行文件：' . $exe);
        return [
            'exe' => $exe,
            'size' => (int) filesize($exe),
        ];
    }
}
