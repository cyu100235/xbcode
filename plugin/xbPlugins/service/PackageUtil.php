<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbPlugins\service;

use Exception;
use ZipArchive;
use plugin\xbCode\utils\DirUtil;
use plugin\xbCode\utils\ZipUtil;

/**
 * 插件包处理工具
 * 负责插件包校验、解压部署、更新备份与模拟插件包生成。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class PackageUtil
{
    /**
     * 校验插件标识格式
     * @param string $name
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function isValidName(string $name): bool
    {
        return (bool) preg_match('/^[a-zA-Z][a-zA-Z0-9_]{1,19}$/', $name);
    }

    /**
     * 校验插件包完整性
     * @param string $zipPath 插件包路径
     * @param string $expectName 期望插件标识
     * @param string|null $expectVersion 期望版本号
     * @throws Exception
     * @return array 插件信息
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function verifyPackage(string $zipPath, string $expectName, ?string $expectVersion = null): array
    {
        if (!static::isValidName($expectName)) {
            throw new Exception('插件标识格式错误');
        }
        if (!file_exists($zipPath) || filesize($zipPath) <= 0) {
            throw new Exception('插件包文件不存在或为空');
        }
        if (!class_exists('ZipArchive')) {
            throw new Exception('未安装 ZipArchive 扩展，无法处理插件包');
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CHECKCONS) !== true) {
            throw new Exception('插件包打开失败');
        }
        try {
            $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                if ($entry === '') {
                    continue;
                }
                // 禁止绝对路径与目录穿越
                if (str_starts_with($entry, '/') || preg_match('#(^|/)\.\.(/|$)#', $entry) || preg_match('#^[a-zA-Z]:#', $entry)) {
                    throw new Exception('插件包包含非法文件路径');
                }
                $names[] = $entry;
            }
            // 查找插件信息文件（根目录或唯一一级目录下）
            $pluginJsonEntry = '';
            foreach ($names as $entry) {
                if ($entry === 'plugins.json') {
                    $pluginJsonEntry = $entry;
                    break;
                }
                if (preg_match('#^[^/]+/plugins\.json$#', $entry)) {
                    $pluginJsonEntry = $entry;
                    break;
                }
            }
            if ($pluginJsonEntry === '') {
                throw new Exception('插件包不完整，缺少 plugins.json 信息文件');
            }
            $prefix = str_contains($pluginJsonEntry, '/') ? dirname($pluginJsonEntry) . '/' : '';
            if ($prefix !== '') {
                foreach ($names as $entry) {
                    if (!str_starts_with($entry, $prefix)) {
                        throw new Exception('插件包目录结构错误');
                    }
                }
            }
            if (!in_array($prefix . 'preview.svg', $names, true)) {
                throw new Exception('插件包不完整，缺少 preview.svg 预览图');
            }
            $content = $zip->getFromName($pluginJsonEntry);
        } finally {
            $zip->close();
        }
        if (empty($content)) {
            throw new Exception('插件包 plugins.json 内容为空');
        }
        $plugin = json_decode($content, true);
        if (!is_array($plugin)) {
            throw new Exception('插件包 plugins.json 解析失败');
        }
        foreach (['title', 'version', 'author', 'desc'] as $field) {
            if (!isset($plugin[$field]) || trim((string) $plugin[$field]) === '') {
                throw new Exception("插件包 plugins.json 缺少 {$field} 字段");
            }
        }
        if (!empty($plugin['name']) && (string) $plugin['name'] !== $expectName) {
            throw new Exception('插件包标识与目标插件不一致');
        }
        if ($expectVersion !== null && $expectVersion !== '' && (string) $plugin['version'] !== $expectVersion) {
            throw new Exception("插件包版本（{$plugin['version']}）与云端版本（{$expectVersion}）不一致");
        }
        $plugin['name'] = $expectName;
        return $plugin;
    }

    /**
     * 部署插件包到插件目录
     * @param string $zipPath 插件包路径
     * @param string $pluginPath 插件目录
     * @param string $name 插件标识
     * @param string $version 版本号
     * @param bool $replace 是否覆盖已有插件目录（更新模式）
     * @throws Exception
     * @return array 部署后的插件信息
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function deployPackage(string $zipPath, string $pluginPath, string $name, string $version, bool $replace = false): array
    {
        $plugin = static::verifyPackage($zipPath, $name, $version);
        if (!$replace && is_dir($pluginPath)) {
            throw new Exception("插件目录已存在：plugin/{$name}");
        }
        $stage = runtime_path('plugin/stage-' . $name . '-' . bin2hex(random_bytes(4)));
        try {
            ZipUtil::unzip($zipPath, $stage);
            $source = $stage;
            if (!file_exists($source . '/plugins.json')) {
                $entries = array_values(array_diff(scandir($stage) ?: [], ['.', '..']));
                if (count($entries) !== 1 || !is_dir($stage . '/' . $entries[0]) || !file_exists($stage . '/' . $entries[0] . '/plugins.json')) {
                    throw new Exception('插件包目录结构错误');
                }
                $source = $stage . '/' . $entries[0];
            }
            // 再次核对实际解压出的插件信息
            $content = file_get_contents($source . '/plugins.json');
            $actual = json_decode((string) $content, true);
            if (!is_array($actual)
                || (!empty($actual['name']) && (string) $actual['name'] !== $name)
                || (string) ($actual['version'] ?? '') !== $version
                || !file_exists($source . '/preview.svg')
            ) {
                throw new Exception('插件包内容与云端插件信息不一致');
            }
            // 更新模式先备份旧目录，失败时可回滚
            if ($replace && is_dir($pluginPath)) {
                $backup = static::backupPath($name);
                if (is_dir($backup)) {
                    DirUtil::delDir($backup);
                }
                $parent = dirname($backup);
                if (!is_dir($parent)) {
                    mkdir($parent, 0777, true);
                }
                if (!@rename($pluginPath, $backup)) {
                    DirUtil::copyDir($pluginPath, $backup);
                    DirUtil::delDir($pluginPath);
                }
            }
            try {
                DirUtil::copyDir($source, $pluginPath);
            } catch (\Throwable $th) {
                if ($replace) {
                    static::restoreBackup($name);
                } else {
                    static::removeDir($pluginPath);
                }
                throw $th;
            }
            // 更新模式保留备份，待更新脚本执行成功后由 finish 步骤清理，失败时用于回滚
            return $plugin;
        } finally {
            if (is_dir($stage)) {
                try {
                    DirUtil::delDir($stage);
                } catch (\Throwable $th) {
                }
            }
            if (file_exists($zipPath)) {
                @unlink($zipPath);
            }
        }
    }

    /**
     * 更新失败时恢复备份目录
     * @param string $name 插件标识
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function restoreBackup(string $name): bool
    {
        $pluginPath = base_path() . "/plugin/{$name}";
        $backup = static::backupPath($name);
        if (!is_dir($backup)) {
            return false;
        }
        try {
            if (is_dir($pluginPath)) {
                DirUtil::delDir($pluginPath);
            }
            if (!@rename($backup, $pluginPath)) {
                DirUtil::copyDir($backup, $pluginPath);
                DirUtil::delDir($backup);
            }
            return true;
        } catch (\Throwable $th) {
            return false;
        }
    }

    /**
     * 清理更新备份目录
     * @param string $name 插件标识
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function clearBackup(string $name): void
    {
        $backup = static::backupPath($name);
        if (is_dir($backup)) {
            try {
                DirUtil::delDir($backup);
            } catch (\Throwable $th) {
            }
        }
    }

    /**
     * 获取更新备份目录
     * @param string $name 插件标识
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function backupPath(string $name): string
    {
        return runtime_path("plugin/backup-{$name}");
    }

    /**
     * 删除插件目录（忽略不存在的异常）
     * @param string $pluginPath
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function removeDir(string $pluginPath): void
    {
        if (!is_dir($pluginPath)) {
            return;
        }
        try {
            DirUtil::delDir($pluginPath);
        } catch (\Throwable $th) {
        }
    }

    /**
     * 生成模拟插件包（最小可安装插件骨架）
     * @param array $item 插件信息
     * @param string $savePath 保存路径
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function buildMockPackage(array $item, string $savePath): void
    {
        $name = (string) ($item['name'] ?? '');
        $version = (string) ($item['version'] ?? '');
        if (!static::isValidName($name) || $version === '') {
            throw new Exception('模拟插件包参数错误');
        }
        if (!class_exists('ZipArchive')) {
            throw new Exception('未安装 ZipArchive 扩展');
        }
        $dir = runtime_path('temp/xbplugins-mock-' . $name . '-' . bin2hex(random_bytes(4)));
        $saveDir = dirname($savePath);
        if (!is_dir($saveDir)) {
            mkdir($saveDir, 0777, true);
        }
        try {
            $files = [
                'plugins.json' => json_encode([
                    'name' => $name,
                    'title' => (string) ($item['title'] ?? $name),
                    'desc' => (string) ($item['desc'] ?? '模拟插件'),
                    'version' => $version,
                    'author' => (string) ($item['author'] ?? '积木云'),
                    'home_url' => (string) ($item['home_url'] ?? ''),
                    'type' => (string) ($item['type'] ?? 'plugin'),
                    'composer' => empty($item['composer']) ? new \stdClass() : $item['composer'],
                    'plugins' => empty($item['plugins']) ? new \stdClass() : $item['plugins'],
                ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'install.sql' => "-- 模拟插件包，无数据库变更\n",
                'api/Install.php' => static::mockInstallPhp($name),
                'config/app.php' => "<?php\n\nreturn [\n    'debug' => false,\n    'controller_suffix' => 'Controller',\n    'controller_reuse' => false,\n];\n",
                'config/autoload.php' => "<?php\n\nreturn [\n    'files' => [],\n];\n",
                'config/container.php' => "<?php\n\nreturn new Webman\\Container;\n",
                'config/exception.php' => "<?php\n\nreturn [\n    '' => \\plugin\\xbCode\\exception\\Handler::class,\n];\n",
                'config/middleware.php' => "<?php\n\nreturn [];\n",
                'config/route.php' => "<?php\n\nuse Webman\\Route;\n",
                'config/redis.php' => "<?php\n\nuse plugin\\xbCode\\utils\\FrameUtil;\n\nreturn [\n    'default' => [\n        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',\n        'password' => getenv('REDIS_PASSWORD') ?: null,\n        'port' => getenv('REDIS_PORT') ?: 6379,\n        'database' => getenv('REDIS_DB') ?: 0,\n        'prefix' => FrameUtil::cacheNamespace(),\n    ],\n];\n",
            ];
            $preview = base_path('plugin/xbPlugins/preview.svg');
            if (is_file($preview)) {
                $files['preview.svg'] = (string) file_get_contents($preview);
            }
            if (empty($files['preview.svg'])) {
                $files['preview.svg'] = '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="300"><rect width="300" height="300" fill="#409eff"/><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" fill="#fff" font-size="24">' . htmlspecialchars($name, ENT_QUOTES) . '</text></svg>';
            }
            foreach ($files as $relative => $content) {
                $path = $dir . '/' . $relative;
                $parent = dirname($path);
                if (!is_dir($parent)) {
                    mkdir($parent, 0777, true);
                }
                file_put_contents($path, $content);
            }
            if (file_exists($savePath)) {
                @unlink($savePath);
            }
            $zip = new ZipArchive();
            if ($zip->open($savePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new Exception('模拟插件包创建失败');
            }
            foreach (array_keys($files) as $relative) {
                $zip->addFile($dir . '/' . $relative, $relative);
            }
            $zip->close();
            if (!is_file($savePath) || filesize($savePath) <= 0) {
                throw new Exception('模拟插件包生成失败');
            }
        } finally {
            static::removeDir($dir);
        }
    }

    /**
     * 生成模拟插件安装脚本内容
     * @param string $name 插件标识
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function mockInstallPhp(string $name): string
    {
        return <<<PHP
<?php
namespace plugin\\{$name}\\api;

use plugin\\xbCode\\base\\BasePlugin;

/**
 * 模拟插件包安装脚本
 */
class Install extends BasePlugin
{
    public function install(string \$version, mixed \$context = null)
    {
        parent::install(\$version, \$context);
    }

    public function update(string \$version, mixed \$context = null)
    {
        parent::update(\$version, \$context);
    }

    public function uninstall(string \$version, mixed \$context = null)
    {
        parent::uninstall(\$version, \$context);
    }

    public function config()
    {
        return \$this->getPanelConfig(\$this->name);
    }
}
PHP;
    }
}
