<?php
/**
 * 积木云渲染器
 *
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\api;

use Exception;

/**
 * Composer接口
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class Composer
{
    /**
     * 已安装的 Composer 包信息缓存
     * @var array|null
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static ?array $installedPackages = null;

    /**
     * 获取Composer路径
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getComposerPath()
    {
        // 根据操作系统选择查找命令
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            // Windows系统使用where命令
            $composerPath = trim(shell_exec('where composer') ?: '');
        } else {
            // Linux/Unix系统使用which命令
            $composerPath = trim(shell_exec('which composer') ?: '');
        }
        if ($composerPath && str_contains($composerPath, "\n")) {
            $composerPath = explode("\n", $composerPath);
        }
        if ($composerPath && is_array($composerPath)) {
            $composerPath = current($composerPath);
        }
        if (empty($composerPath)) {
            return '';
        }
        return $composerPath;
    }

    /**
     * 安装composer依赖
     * 安装前先检测包是否已安装及版本是否一致，已安装且版本一致直接跳过；
     * 安装失败时直接把 Composer 输出原因打印到控制台
     * @param string $name 插件标识
     * @param callable|null $tick 等待过程中的刷新回调
     * @return bool 是否有依赖被实际安装或更新
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function install(string $name = '', ?callable $tick = null): bool
    {
        // 单文件模式已把全部 Composer 依赖打入 phar，跳过在线安装
        if (is_phar()) {
            LogApi::output('单文件模式已内置 Composer 依赖，跳过在线安装', 'info');
            return false;
        }
        $changed = false;
        // 获取composer依赖
        $data = static::getComposerPackages($name);
        foreach ($data as $class => $packageSpec) {
            if ($tick) {
                $tick();
            }
            $packageSpec = (string) $packageSpec;
            [$packageName, $specConstraint] = static::parsePackageSpec($packageSpec);
            $installed = static::getInstalledPackage($packageName);
            $installedVersion = (string) ($installed['version'] ?? $installed['pretty_version'] ?? '');
            $constraint = static::resolveConstraint($packageName, $specConstraint);
            // 已安装：校验版本是否满足插件或项目声明的要求
            if ($installed !== null) {
                if ($constraint === '' || static::versionSatisfies($installedVersion, $constraint)) {
                    LogApi::output("{$packageSpec} 已安装且版本一致（{$installedVersion}），跳过安装", 'info');
                    continue;
                }
                LogApi::output("{$packageSpec} 已安装版本 {$installedVersion} 与要求 {$constraint} 不一致，重新安装", 'warning');
            }
            $installSpec = $packageSpec;
            if ($specConstraint === '' && $constraint !== '' && $constraint !== '*') {
                $installSpec = "{$packageName}:{$constraint}";
            }
            try {
                // 执行composer包安装
                $result = static::installComposerPackage($installSpec, $tick);
            } catch (\Throwable $th) {
                LogApi::output("{$packageSpec} 依赖安装失败，{$th->getMessage()}", 'error', [
                    'title' => 'Composer 安装错误'
                ]);
                continue;
            }
            // 记录安装日志
            if ($result['state']) {
                LogApi::output("{$packageSpec} 依赖安装成功", 'info');
                static::$installedPackages = null;
                // 仅在实际安装版本发生变化时视为依赖已更新
                $after = static::getInstalledPackage($packageName);
                $versionAfter = (string) ($after['version'] ?? $after['pretty_version'] ?? '');
                if ($versionAfter !== $installedVersion) {
                    $changed = true;
                }
            } else {
                // 逐行输出已在安装过程中实时打印，这里补充汇总与日志文件记录
                $output = trim((string) ($result['output'] ?? ''));
                if ($output !== '') {
                    LogApi::output("{$packageSpec} 依赖安装失败，Composer 输出：\n{$output}", 'error', [
                        'title' => "Composer 安装失败: {$packageSpec}",
                        'is_debug' => false,
                        'progress' => false,
                    ]);
                }
                LogApi::output("{$packageSpec} 依赖安装失败（退出码：{$result['code']}）", 'error', [
                    'title' => "Composer 安装失败: {$packageSpec}"
                ]);
            }
        }
        return $changed;
    }

    /**
     * 卸载插件声明的 Composer 依赖
     * 仅当没有其他插件共同使用该依赖时执行卸载
     * @param string $name 插件标识
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function uninstall(string $name = '')
    {
        // 单文件模式已把全部 Composer 依赖打入 phar，跳过在线卸载
        if (is_phar()) {
            LogApi::output('单文件模式已内置 Composer 依赖，跳过在线卸载', 'info');
            return;
        }
        if ($name === '') {
            return;
        }
        $data = static::getComposerPackages($name);
        foreach ($data as $packageSpec) {
            $packageSpec = trim((string) $packageSpec);
            if ($packageSpec === '') {
                continue;
            }
            [$packageName] = static::parsePackageSpec($packageSpec);
            if ($packageName === '') {
                continue;
            }
            // 有其他插件共同声明该依赖时保留
            $otherPlugins = static::otherPluginsUsingPackage($packageName, $name);
            if (!empty($otherPlugins)) {
                LogApi::output("{$packageName} 仍被插件 " . implode('、', $otherPlugins) . ' 使用，跳过卸载', 'info');
                continue;
            }
            if (static::getInstalledPackage($packageName) === null) {
                LogApi::output("{$packageName} 未安装，跳过卸载", 'info');
                continue;
            }
            try {
                $result = static::runComposerAction('remove', $packageName);
            } catch (\Throwable $th) {
                LogApi::output("{$packageName} 依赖卸载失败，{$th->getMessage()}", 'error', [
                    'title' => 'Composer 卸载错误',
                ]);
                continue;
            }
            if ($result['state']) {
                LogApi::output("{$packageName} 依赖卸载成功", 'info');
                static::$installedPackages = null;
            } else {
                $output = trim((string) ($result['output'] ?? ''));
                if ($output !== '') {
                    LogApi::output("{$packageName} 依赖卸载失败，Composer 输出：\n{$output}", 'error', [
                        'title' => "Composer 卸载失败: {$packageName}",
                        'is_debug' => false,
                        'progress' => false,
                    ]);
                }
                LogApi::output("{$packageName} 依赖卸载失败（退出码：{$result['code']}）", 'error', [
                    'title' => "Composer 卸载失败: {$packageName}",
                ]);
            }
        }
    }

    /**
     * 获取共同声明指定包的其他插件
     * @param string $packageName 包名
     * @param string $excludePlugin 当前卸载的插件标识
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function otherPluginsUsingPackage(string $packageName, string $excludePlugin): array
    {
        $users = [];
        $files = xb_glob(base_path() . '/plugin/*/plugins.json') ?: [];
        foreach ($files as $path) {
            $pluginName = basename(dirname($path));
            if ($pluginName === $excludePlugin) {
                continue;
            }
            $content = @file_get_contents($path);
            if (empty($content)) {
                continue;
            }
            $data = json_decode($content, true);
            if (!is_array($data) || empty($data['composer']) || !is_array($data['composer'])) {
                continue;
            }
            foreach ($data['composer'] as $spec) {
                [$name] = static::parsePackageSpec((string) $spec);
                if ($name !== '' && strcasecmp($name, $packageName) === 0) {
                    $users[] = $pluginName;
                    break;
                }
            }
        }
        return $users;
    }

    /**
     * 解析包声明（支持 package 或 package:constraint）
     * @param string $spec 依赖声明
     * @return array{0: string, 1: string}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function parsePackageSpec(string $spec): array
    {
        $spec = trim($spec);
        $pos = strpos($spec, ':');
        if ($pos === false) {
            return [$spec, ''];
        }
        return [trim(substr($spec, 0, $pos)), trim(substr($spec, $pos + 1))];
    }

    /**
     * 获取项目已安装的 Composer 包信息
     * @param string $packageName 包名
     * @return array|null
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function getInstalledPackage(string $packageName): ?array
    {
        if (static::$installedPackages === null) {
            static::$installedPackages = [];
            $path = base_path() . '/vendor/composer/installed.json';
            if (is_file($path)) {
                $data = json_decode((string) file_get_contents($path), true);
                $list = $data['packages'] ?? (is_array($data) ? $data : []);
                foreach ($list as $item) {
                    $name = strtolower((string) ($item['name'] ?? ''));
                    if ($name !== '' && !isset(static::$installedPackages[$name])) {
                        static::$installedPackages[$name] = $item;
                    }
                }
            }
        }
        return static::$installedPackages[strtolower($packageName)] ?? null;
    }

    /**
     * 获取版本约束：优先取插件声明，其次取项目根 composer.json 的 require
     * @param string $packageName 包名
     * @param string $specConstraint 插件声明中的版本约束
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function resolveConstraint(string $packageName, string $specConstraint): string
    {
        if ($specConstraint !== '') {
            return $specConstraint;
        }
        $path = base_path() . '/composer.json';
        if (!is_file($path)) {
            return '';
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            return '';
        }
        $require = array_merge($data['require'] ?? [], $data['require-dev'] ?? []);
        return (string) ($require[$packageName] ?? '');
    }

    /**
     * 判断已安装版本是否满足版本约束
     * @param string $version 已安装版本
     * @param string $constraint 版本约束
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function versionSatisfies(string $version, string $constraint): bool
    {
        $constraint = trim($constraint);
        if ($constraint === '' || $constraint === '*') {
            return true;
        }
        foreach (explode('|', str_replace('||', '|', $constraint)) as $group) {
            $group = trim($group);
            if ($group === '') {
                continue;
            }
            if (static::matchConstraintGroup($version, $group)) {
                return true;
            }
        }
        return false;
    }

    /**
     * 匹配单个版本约束组（空格或逗号分隔为同时满足）
     * @param string $version 已安装版本
     * @param string $group 约束组
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function matchConstraintGroup(string $version, string $group): bool
    {
        $tokens = preg_split('/[\s,]+/', trim($group)) ?: [];
        foreach ($tokens as $token) {
            $token = trim($token);
            if ($token === '' || $token === '*') {
                continue;
            }
            // 通配符约束，如 3.0.*
            if (preg_match('/[xX*]/', $token)) {
                if (!static::matchWildcard($version, $token)) {
                    return false;
                }
                continue;
            }
            $first = $token[0];
            if ($first === '^') {
                $base = substr($token, 1);
                $nums = static::numericVersion($base);
                if (static::compareVersions($version, $base) < 0) {
                    return false;
                }
                if ($nums[0] > 0) {
                    $upper = ($nums[0] + 1) . '.0.0';
                } elseif ($nums[1] > 0) {
                    $upper = '0.' . ($nums[1] + 1) . '.0';
                } else {
                    $upper = '0.0.' . ($nums[2] + 1);
                }
                if (static::compareVersions($version, $upper) >= 0) {
                    return false;
                }
                continue;
            }
            if ($first === '~') {
                $base = substr($token, 1);
                if (static::compareVersions($version, $base) < 0) {
                    return false;
                }
                $clean = ltrim($base, 'vV');
                $fixedSegments = count(explode('.', preg_replace('/[-+].*$/', '', $clean)));
                $nums = static::numericVersion($base);
                if ($fixedSegments >= 3) {
                    $upper = $nums[0] . '.' . ($nums[1] + 1) . '.0';
                } else {
                    $upper = ($nums[0] + 1) . '.0.0';
                }
                if (static::compareVersions($version, $upper) >= 0) {
                    return false;
                }
                continue;
            }
            if (preg_match('/^(>=|<=|>|<|==|=|!=)(.+)$/', $token, $matches)) {
                $cmp = static::compareVersions($version, trim($matches[2]));
                $ok = match ($matches[1]) {
                    '>=' => $cmp >= 0,
                    '<=' => $cmp <= 0,
                    '>' => $cmp > 0,
                    '<' => $cmp < 0,
                    '!=', '<>' => $cmp !== 0,
                    default => $cmp === 0,
                };
                if (!$ok) {
                    return false;
                }
                continue;
            }
            // 纯版本号按精确匹配
            if (static::compareVersions($version, $token) !== 0) {
                return false;
            }
        }
        return true;
    }

    /**
     * 匹配通配符版本约束
     * @param string $version 已安装版本
     * @param string $token 通配符约束
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function matchWildcard(string $version, string $token): bool
    {
        $parts = explode('.', preg_replace('/[-+].*$/', '', ltrim($token, 'vV')));
        $prefix = [];
        foreach ($parts as $part) {
            if ($part === '*' || strtolower($part) === 'x') {
                break;
            }
            $prefix[] = (int) $part;
        }
        $vParts = static::numericVersion($version);
        foreach ($prefix as $index => $value) {
            if (($vParts[$index] ?? 0) !== $value) {
                return false;
            }
        }
        return true;
    }

    /**
     * 版本规范化比较（忽略前缀 v、构建元数据与非数字段）
     * @param string $a 版本 A
     * @param string $b 版本 B
     * @return int
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function compareVersions(string $a, string $b): int
    {
        $va = static::numericVersion($a);
        $vb = static::numericVersion($b);
        foreach ([0, 1, 2] as $index) {
            if ($va[$index] !== $vb[$index]) {
                return $va[$index] <=> $vb[$index];
            }
        }
        return 0;
    }

    /**
     * 提取主次修订数字段
     * @param string $version 版本号
     * @return array{0: int, 1: int, 2: int}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function numericVersion(string $version): array
    {
        $version = ltrim(trim($version), 'vV');
        $version = preg_replace('/[-+].*$/', '', $version);
        $parts = explode('.', (string) $version);
        $nums = [];
        for ($i = 0; $i < 3; $i++) {
            $part = $parts[$i] ?? '0';
            $nums[] = is_numeric($part) ? (int) $part : 0;
        }
        return $nums;
    }

    /**
     * 获取composer依赖
     * @param string $name
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static function getComposerPackages(string $name = '')
    {
        $data = [];
        if (empty($name)) {
            // 获取全部插件composer
            $plugins = xb_glob(base_path() . '/plugin/*/plugins.json');
            $data = [];
            foreach ($plugins as $path) {
                $plugin = file_get_contents($path);
                if (empty($plugin)) {
                    continue;
                }
                $plugin = json_decode($plugin, true);
                if (empty($plugin['composer'])) {
                    continue;
                }
                $data = array_merge($data, $plugin['composer']);
            }
        } else {
            $plugin = base_path() . "/plugin/{$name}/plugins.json";
            if (!file_exists($plugin)) {
                return $data;
            }
            $plugin = file_get_contents($plugin);
            if (empty($plugin)) {
                return $data;
            }
            $plugin = json_decode($plugin, true);
            if (empty($plugin['composer'])) {
                return $data;
            }
            $data = $plugin['composer'] ?? [];
        }
        return $data;
    }

    /**
     * 执行composer包安装
     * @param string $package
     * @param callable|null $tick 等待过程中的刷新回调
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static function installComposerPackage(string $package, ?callable $tick = null)
    {
        return static::runComposerAction('require', $package, $tick);
    }

    /**
     * 执行 Composer 操作（require / remove）
     * @param string $action 操作
     * @param string $package 包声明
     * @param callable|null $tick 等待过程中的刷新回调
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function runComposerAction(string $action, string $package, ?callable $tick = null): array
    {
        // 确保composer命令存在
        $composerPath = static::getComposerPath();
        if (empty($composerPath)) {
            throw new Exception('请先安装 Composer');
        }
        // 确保shell_exec命令存在
        if (!function_exists('shell_exec')) {
            throw new Exception('请先解除 shell_exec 函数禁用');
        }
        // 确保exec命令存在
        if (!function_exists('exec')) {
            throw new Exception('请先解除 exec 函数禁用');
        }
        // 构建composer命令
        $command = "{$composerPath} {$action} {$package} -n --no-ansi";
        $lines = [];
        if (function_exists('proc_open')) {
            // 将标准输出/错误重定向到临时文件：Windows 下 proc_open 管道不支持非阻塞读取，
            // 轮询普通文件既不阻塞等待，也能实时取得输出并触发加载动画
            $outFile = tempnam(sys_get_temp_dir(), 'xb_composer_out_');
            $errFile = tempnam(sys_get_temp_dir(), 'xb_composer_err_');
            if ($outFile === false || $errFile === false) {
                throw new Exception('创建 Composer 输出临时文件失败');
            }
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['file', $outFile, 'w'],
                2 => ['file', $errFile, 'w'],
            ];
            $process = @proc_open($command, $descriptors, $pipes);
            if (!is_resource($process)) {
                @unlink($outFile);
                @unlink($errFile);
                throw new Exception('启动 Composer 进程失败');
            }
            fclose($pipes[0]);
            $files = [1 => $outFile, 2 => $errFile];
            $offsets = [1 => 0, 2 => 0];
            $buffers = [1 => '', 2 => ''];
            $exitCode = -1;
            // 轮询进程状态并读取已产生的输出，保证进度实时展示且不阻塞加载动画
            try {
                while (true) {
                    $status = proc_get_status($process);
                    foreach ([1, 2] as $index) {
                        $file = $files[$index];
                        clearstatcache(true, $file);
                        $size = @filesize($file);
                        if ($size !== false && $size > $offsets[$index]) {
                            $chunk = file_get_contents($file, false, null, $offsets[$index], $size - $offsets[$index]);
                            if ($chunk !== false && $chunk !== '') {
                                $offsets[$index] += strlen($chunk);
                                static::consumeComposerChunk($chunk, $buffers[$index], $lines, $tick);
                            }
                        }
                    }
                    if (!$status['running']) {
                        $exitCode = (int) $status['exitcode'];
                        break;
                    }
                    if ($tick) {
                        $tick();
                    }
                    usleep(100000);
                }
                // 读取收尾剩余输出
                foreach ([1, 2] as $index) {
                    $file = $files[$index];
                    clearstatcache(true, $file);
                    $size = @filesize($file);
                    if ($size !== false && $size > $offsets[$index]) {
                        $chunk = file_get_contents($file, false, null, $offsets[$index], $size - $offsets[$index]);
                        if ($chunk !== false && $chunk !== '') {
                            $offsets[$index] += strlen($chunk);
                            static::consumeComposerChunk($chunk, $buffers[$index], $lines, $tick);
                        }
                    }
                    if ($buffers[$index] !== '') {
                        static::emitComposerLine($buffers[$index], $lines, $tick);
                        $buffers[$index] = '';
                    }
                }
            } finally {
                @unlink($outFile);
                @unlink($errFile);
            }
            $returnVar = proc_close($process);
            // Windows 下 proc_close 可能返回 -1，使用进程状态中的退出码兜底
            if ($returnVar === -1 && $exitCode !== -1) {
                $returnVar = $exitCode;
            }
        } else {
            // 未启用 proc_open 时退化为执行完毕后统一输出
            $output = [];
            $returnVar = 0;
            exec($command . ' 2>&1', $output, $returnVar);
            foreach ($output as $line) {
                static::emitComposerLine($line, $lines, $tick);
            }
        }

        // 返回执行结果
        return [
            'state' => $returnVar === 0,
            'output' => implode("\n", $lines),
            'code' => $returnVar,
            'command' => $command,
        ];
    }

    /**
     * 消费 Composer 输出流并按行实时输出
     * @param string $chunk 本次读取的数据块
     * @param string $buffer 当前行缓冲
     * @param array $lines 汇总输出行
     * @param callable|null $tick 等待过程中的刷新回调
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function consumeComposerChunk(string $chunk, string &$buffer, array &$lines, ?callable $tick = null): void
    {
        $buffer .= $chunk;
        $parts = preg_split('/\r\n|\r|\n/', $buffer) ?: [];
        $buffer = (string) array_pop($parts);
        foreach ($parts as $part) {
            static::emitComposerLine($part, $lines, $tick);
        }
    }

    /**
     * 输出 Composer 单行进度
     * @param string $line 输出行
     * @param array $lines 汇总输出行
     * @param callable|null $tick 等待过程中的刷新回调
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function emitComposerLine(string $line, array &$lines, ?callable $tick = null): void
    {
        $line = trim($line);
        if ($line === '') {
            return;
        }
        $lines[] = $line;
        LogApi::output($line, 'info', [
            'is_write_log' => false,
        ]);
        // 每条 Composer 输出间隔 200ms，确保控制台与后台安装界面逐条流式展示，
        // 间隔期间持续触发刷新回调，保证加载动画不会因输出等待而停滞
        for ($i = 0; $i < 2; $i++) {
            if ($tick) {
                $tick();
            }
            usleep(100000);
        }
        if ($tick) {
            $tick();
        }
    }
}
