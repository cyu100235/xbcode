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

use Exception;
use plugin\xbDeveloper\event\BuildPackageEvent;
use plugin\xbCode\api\ConfigApi;
use plugin\xbCode\app\model\Config;

/**
 * 构建管理：将 xbcode.exe 与桌面运行时打包为单文件 Windows 安装程序
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class BuildPackageApi
{
    /**
     * 支持的构建类型
     * @var array
     */
    public const TYPES = [
        'exe' => 'Windows 安装程序',
    ];

    /**
     * 安装载荷尾部标识
     * @var string
     */
    protected const FOOTER_MAGIC = 'XBSETUP1';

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
     * 构建管理运行时目录
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function workRoot(): string
    {
        $dir = runtime_path('build-package');
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        return $dir;
    }

    /**
     * 安装包发布目录（public/attachment/package）
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function packageDir(): string
    {
        $dir = xb_public_path('attachment/package');
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        return $dir;
    }

    /**
     * 历史记录文件
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function historyFile(): string
    {
        return $this->workRoot() . '/history.json';
    }

    /**
     * 读取构建历史
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function readHistory(): array
    {
        $file = $this->historyFile();
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($file), true);
        $items = is_array($data) ? ($data['items'] ?? []) : [];
        return is_array($items) ? array_values($items) : [];
    }

    /**
     * 写入构建历史
     * @param array $items
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function writeHistory(array $items): void
    {
        $file = $this->historyFile();
        file_put_contents(
            $file,
            json_encode(['items' => array_values($items)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    /**
     * 获取构建历史（分页）
     * @param int $page 页码
     * @param int $perPage 每页条数
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function getHistory(int $page = 1, int $perPage = 10): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $packageDir = $this->packageDir();
        $items = $this->readHistory();
        foreach ($items as &$item) {
            $filename = (string) ($item['filename'] ?? '');
            $item['download_url'] = ($filename !== '' && is_file($packageDir . '/' . $filename)) ? '/attachment/package/' . rawurlencode($filename) : '';
            if (empty($item['type_label'])) {
                $item['type_label'] = self::TYPES[$item['type'] ?? ''] ?? '安装包';
            }
            if (empty($item['source_label'])) {
                $item['source_label'] = ($item['source'] ?? 'local') === 'remote' ? '远程 URL' : '本地当前项目';
            }
            // 构建类型枚举值：远程 URL 打包为网页应用，本地项目打包为 Windows 安装程序
            if (empty($item['build_type'])) {
                $item['build_type'] = ($item['source'] ?? 'local') === 'remote' ? 'web' : 'installer';
            }
            // 复用构建表单字段名为 url，历史记录存的是 source_url，补充映射便于弹窗直接回填
            $item['url'] = (string) ($item['source_url'] ?? '');
        }
        unset($item);
        $total = count($items);
        $list = array_slice($items, ($page - 1) * $perPage, $perPage);
        return [
            'items' => $list,
            'total' => $total,
            'current_page' => $page,
        ];
    }

    /**
     * 构建 Windows 安装程序（EXE）
     * @param array $data 表单数据（type、icon）
     * @param int $adminId 操作管理员ID
     * @throws Exception
     * @return array 构建记录
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function buildExe(array $data, int $adminId = 0): array
    {
        $type = strtolower(trim((string) ($data['type'] ?? 'exe')));
        if ($type !== 'exe') {
            throw new Exception('当前仅支持构建 EXE 安装程序');
        }
        $lockFile = $this->workRoot() . '/build.lock';
        $lock = fopen($lockFile, 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock) {
                fclose($lock);
            }
            throw new Exception('已有构建任务正在进行，请稍候再试');
        }
        $workDir = $this->workRoot() . '/work-' . getmypid() . '-' . bin2hex(random_bytes(4));
        $tmpOut = '';
        try {
            BuildPackageEvent::dispatch(BuildPackageEvent::BUILD_BEFORE, [
                'admin_id' => $adminId,
                'data' => $data,
            ]);
            $result = $this->doBuildExe($data, $adminId, $workDir, $tmpOut);
            BuildPackageEvent::dispatch(BuildPackageEvent::BUILD_AFTER, [
                'admin_id' => $adminId,
                'data' => $data,
                'result' => $result,
                'after' => $result,
            ]);
            return $result;
        } catch (\Throwable $th) {
            if ($tmpOut !== '' && is_file($tmpOut)) {
                @unlink($tmpOut);
            }
            throw $th;
        } finally {
            if (is_dir($workDir)) {
                $this->deleteDir($workDir);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * 执行 EXE 构建
     * @param array $data
     * @param int $adminId
     * @param string $workDir
     * @param string $tmpOut
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function doBuildExe(array $data, int $adminId, string $workDir, string &$tmpOut): array
    {
        $source = strtolower(trim((string) ($data['source'] ?? 'local')));
        if (!in_array($source, ['local', 'remote'], true)) {
            throw new Exception('不支持的打包来源');
        }
        $sourceUrl = trim((string) ($data['url'] ?? ''));
        $installerDir = $this->installerDir();
        $srcDir = $installerDir . '/src';
        $loaderDll = $installerDir . '/lib/WebView2Loader.dll';
        if (!is_dir($srcDir)) {
            throw new Exception('缺少 Rust 桌面运行时源码目录：data/exe-installer/src');
        }
        if (!is_file($loaderDll)) {
            throw new Exception('缺少 WebView2Loader.dll：data/exe-installer/lib/WebView2Loader.dll');
        }
        if (!mkdir($workDir, 0777, true) && !is_dir($workDir)) {
            throw new Exception('创建构建临时目录失败');
        }
        $version = $this->appVersion();
        // 应用名称：优先使用表单输入；本地回退系统设置「网站名称」，远程回退目标域名，最终回退 xbCode
        $appName = $this->normalizeAppName((string) ($data['app_name'] ?? ''));
        if ($appName !== '') {
            $appNameLen = function_exists('mb_strlen') ? mb_strlen($appName, 'UTF-8') : strlen($appName);
            if ($appNameLen < 2 || $appNameLen > 20) {
                throw new Exception('应用名称长度需在 2-20 位之间');
            }
        }
        if ($appName === '') {
            if ($source === 'remote') {
                $appName = (string) (parse_url($sourceUrl, PHP_URL_HOST) ?? '');
            } else {
                $appName = $this->configuredWebName();
            }
        }
        if ($appName === '') {
            $appName = 'xbCode';
        }
        // 应用包名：作为已安装检测与覆盖更新的唯一标识（为空时沿用应用名称）
        $packageName = $this->normalizePackageName((string) ($data['package_name'] ?? ''));
        // 在线更新服务地址：可选，填写后由启动器对接 xbAppVersion 插件检查并下载新版本
        $updateBaseUrl = $this->normalizeUpdateBaseUrl((string) ($data['update_base_url'] ?? ''));
        // 版权信息（组织名称、组织链接）：打包时固化当时站点的 webicp 配置，安装后不读取软件内配置
        $webIcp = ConfigApi::make('webicp')->get('', []);
        $aboutName = $this->sanitizeMetaLine((string) ($webIcp['about_name'] ?? ''));
        $aboutUrl = $this->sanitizeMetaLine((string) ($webIcp['about_url'] ?? ''));

        // 1. 处理图标（安装程序与网页应用共用）
        $iconPng = $workDir . '/app.png';
        $iconIco = $workDir . '/app.ico';
        $iconInput = trim((string) ($data['icon'] ?? ''));
        if ($iconInput !== '') {
            $iconSource = $this->resolveUploadedFile($iconInput);
            if ($iconSource === '') {
                throw new Exception('上传的图标文件不存在或无法访问，请重新上传');
            }
            BuildIconApi::make()->convert($iconSource, $iconPng, $iconIco);
        } else {
            $defaultPng = $installerDir . '/default.png';
            $defaultIco = $installerDir . '/default.ico';
            if (!is_file($defaultPng) || !is_file($defaultIco)) {
                throw new Exception('缺少默认图标文件，请上传安装图标');
            }
            copy($defaultPng, $iconPng);
            copy($defaultIco, $iconIco);
        }

        // 2. 编译 Rust 组件（带缓存）并注入图标资源
        $iconpatch = $this->compileRust('iconpatch', $srcDir, $workDir);
        $launcher = $this->compileRust('launcher', $srcDir, $workDir);
        $launcherCopy = $workDir . '/launcher.exe';
        copy($launcher, $launcherCopy);
        $this->patchIcon($iconpatch, $launcherCopy, $iconIco, $appName, $version);

        // 安装器与卸载器（本地项目与网页应用共用）
        $stub = $this->compileRust('installer', $srcDir, $workDir);
        $uninstaller = $this->compileRust('uninstaller', $srcDir, $workDir);
        $stubCopy = $workDir . '/installer.exe';
        $uninstallerCopy = $workDir . '/uninstaller.exe';
        copy($stub, $stubCopy);
        copy($uninstaller, $uninstallerCopy);
        $this->patchIcon($iconpatch, $stubCopy, $iconIco, $appName, $version);
        $this->patchIcon($iconpatch, $uninstallerCopy, $iconIco, $appName, $version);

        $id = date('YmdHis') . substr(md5(uniqid((string) mt_rand(), true)), 0, 6);
        $packageDir = $this->packageDir();
        if (!is_writable($packageDir)) {
            throw new Exception('安装包发布目录不可写：' . $packageDir);
        }

        // 远程 URL：将网页地址打包为桌面应用安装程序（同样走安装流程，但跳过数据配置）
        if ($source === 'remote') {
            return $this->buildWebAppPackage(
                $sourceUrl,
                $appName,
                $id,
                $version,
                $iconPng,
                $iconIco,
                $launcherCopy,
                $loaderDll,
                $stubCopy,
                $uninstallerCopy,
                $packageDir,
                $adminId,
                $workDir,
                $tmpOut,
                $updateBaseUrl,
                $aboutName,
                $aboutUrl,
                $packageName
            );
        }

        // 本地当前项目：打包为完整安装程序
        $sourceExe = $this->resolveSourceExe();

        $filename = "xbcode-{$version}-win-x64-setup-" . date('YmdHis') . '.exe';
        if (is_file($packageDir . '/' . $filename)) {
            $filename = "xbcode-{$version}-win-x64-setup-" . date('YmdHis') . '-' . substr(md5($id), 0, 4) . '.exe';
        }
        $tmpOut = $packageDir . '/.' . $filename . '.tmp';
        $meta = json_encode([
            'name' => $appName,
            'package_name' => $packageName,
            'version' => $version,
            'update_base_url' => $updateBaseUrl,
            'about_name' => $aboutName,
            'about_url' => $aboutUrl,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $this->packSetup($tmpOut, $stubCopy, [
            ['path' => $sourceExe, 'crc' => true],
            ['path' => $launcherCopy, 'crc' => true],
            ['path' => $loaderDll, 'crc' => true],
            ['path' => $iconIco, 'crc' => false],
            ['path' => $iconPng, 'crc' => false],
            ['path' => $uninstallerCopy, 'crc' => true],
        ], (string) $meta);
        return $this->finishBuild($tmpOut, $packageDir, $filename, $id, $iconPng, $iconIco, [
            'title' => $appName,
            'type_label' => self::TYPES['exe'],
            'build_type' => 'installer',
            'source' => 'local',
            'source_label' => '本地当前项目',
            'source_url' => '',
            'app_name' => $appName,
            'package_name' => $packageName,
            'version' => $version,
            'update_base_url' => $updateBaseUrl,
            'about_name' => $aboutName,
            'about_url' => $aboutUrl,
        ], $adminId, $tmpOut);
    }

    /**
     * 规范化应用名称（去除换行、限制长度）
     * @param string $name
     * @return string
     */
    protected function normalizeAppName(string $name): string
    {
        $name = trim(preg_replace('/[

	]+/', ' ', $name));
        if ($name === '') {
            return '';
        }
        return function_exists('mb_substr') ? mb_substr($name, 0, 50, 'UTF-8') : substr($name, 0, 50);
    }

    /**
     * 规范化应用包名（用于检测已安装程序与覆盖更新）
     * @param string $name
     * @throws Exception
     * @return string
     */
    protected function normalizePackageName(string $name): string
    {
        $name = strtolower(trim(preg_replace('/\s+/', '', $name)));
        if ($name === '') {
            return '';
        }
        if (!preg_match('/^[a-z][a-z0-9.-]{4,49}$/', $name)) {
            throw new Exception('应用包名必须以字母开头，仅支持 5-50 位字母、数字、点号和横线');
        }
        return $name;
    }

    /**
     * 默认应用名称：系统设置中的「网站名称」(web_name)
     * @return string
     */
    public function defaultAppName(): string
    {
        $name = $this->configuredWebName();
        return $name !== '' ? $name : 'xbCode';
    }

    /**
     * 读取系统设置中的「网站名称」(web_name)
     * @return string
     */
    protected function configuredWebName(): string
    {
        try {
            $value = Config::where('group', 'system')
                ->where('name', 'system')
                ->value('value');
            if (is_string($value) && $value !== '') {
                $systemConfig = json_decode($value, true);
                if (is_array($systemConfig)) {
                    return $this->normalizeAppName((string) ($systemConfig['web_name'] ?? ''));
                }
            }
        } catch (\Throwable $th) {
        }
        return '';
    }

    /**
     * 将远程 URL 网页打包为桌面应用安装程序
     *
     * 与本地安装包一样走安装程序流程（选择安装目录、创建快捷方式、可立即运行、提供 uninstall.exe），
     * 但跳过数据库 / 站点等数据安装步骤。
     *
     * @param string $url 网页地址
     * @param string $appName 应用名称
     * @param string $id 构建记录ID
     * @param string $version 版本
     * @param string $iconPng 图标 PNG
     * @param string $iconIco 图标 ICO
     * @param string $launcherCopy 已注入图标的启动器
     * @param string $loaderDll WebView2Loader.dll
     * @param string $stubCopy 已注入图标的安装器
     * @param string $uninstallerCopy 已注入图标的卸载器
     * @param string $packageDir 发布目录
     * @param int $adminId 操作管理员ID
     * @param string $workDir 构建工作目录
     * @param string $tmpOut 临时输出路径
     * @param string $updateBaseUrl 在线更新 BASE_URL 地址
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function buildWebAppPackage(
        string $url,
        string $appName,
        string $id,
        string $version,
        string $iconPng,
        string $iconIco,
        string $launcherCopy,
        string $loaderDll,
        string $stubCopy,
        string $uninstallerCopy,
        string $packageDir,
        int $adminId,
        string $workDir,
        string &$tmpOut,
        string $updateBaseUrl = '',
        string $aboutName = '',
        string $aboutUrl = '',
        string $packageName = ''
    ): array {
        $url = $this->validateRemoteUrl($url);
        $appName = trim(preg_replace('/[\r\n\t]+/', ' ', $appName));
        if ($appName === '') {
            $appName = (string) (parse_url($url, PHP_URL_HOST) ?? 'xbCode');
        }
        if ($appName === '') {
            $appName = 'xbCode';
        }
        $appName = function_exists('mb_substr') ? mb_substr($appName, 0, 50, 'UTF-8') : substr($appName, 0, 50);

        $filename = 'xbcode-web-' . date('YmdHis') . '.exe';
        if (is_file($packageDir . '/' . $filename)) {
            $filename = 'xbcode-web-' . date('YmdHis') . '-' . substr(md5($id), 0, 4) . '.exe';
        }
        $tmpOut = $packageDir . '/.' . $filename . '.tmp';

        // 1. 生成带网页应用元信息的启动器（安装后释放为安装目录下的 launcher.exe）
        // 元信息按行保存：网页地址、应用名称、版本号、在线更新 BASE_URL、组织名称、组织链接
        // （其中组织名称与组织链接为打包时的站点版权配置，安装后系统版本页直接展示，不再读取软件内配置）
        $linkMeta = $url . "\n" . $appName . "\n" . $version . "\n" . $updateBaseUrl . "\n" . $aboutName . "\n" . $aboutUrl;
        $linkData = file_get_contents($launcherCopy);
        $loaderData = file_get_contents($loaderDll);
        if ($linkData === false || $loaderData === false) {
            throw new Exception('读取网页应用运行时文件失败');
        }
        // 文件结构：[启动器][url\n应用名称\n版本号\n更新地址 元信息][WebView2Loader.dll][meta长度 u32][loader长度 u32][XBLINK01]
        $trailer = pack('VV', strlen($linkMeta), strlen($loaderData)) . 'XBLINK01';
        $webLauncher = $workDir . '/web-launcher.exe';
        $fp = @fopen($webLauncher, 'wb');
        if (!$fp) {
            throw new Exception('无法创建网页应用启动器文件');
        }
        $ok = fwrite($fp, $linkData) !== false
            && fwrite($fp, $linkMeta) !== false
            && fwrite($fp, $loaderData) !== false
            && fwrite($fp, $trailer) !== false;
        fflush($fp);
        fclose($fp);
        if (!$ok) {
            @unlink($webLauncher);
            throw new Exception('写入网页应用启动器失败');
        }

        // 2. 打包安装程序：网页应用无需本地服务端主程序，第 2 个载荷位置放空文件
        $emptyFile = $workDir . '/empty.bin';
        file_put_contents($emptyFile, '');
        $meta = json_encode([
            'name' => $appName,
            'package_name' => $packageName,
            'version' => $version,
            'mode' => 'web',
            'url' => $url,
            'update_base_url' => $updateBaseUrl,
            'about_name' => $aboutName,
            'about_url' => $aboutUrl,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $this->packSetup($tmpOut, $stubCopy, [
            ['path' => $webLauncher, 'crc' => true],
            ['path' => $emptyFile, 'crc' => true],
            ['path' => $loaderDll, 'crc' => true],
            ['path' => $iconIco, 'crc' => false],
            ['path' => $iconPng, 'crc' => false],
            ['path' => $uninstallerCopy, 'crc' => true],
        ], (string) $meta);
        return $this->finishBuild($tmpOut, $packageDir, $filename, $id, $iconPng, $iconIco, [
            'title' => $appName,
            'type_label' => '网页应用（EXE）',
            'build_type' => 'web',
            'source' => 'remote',
            'source_label' => '远程 URL',
            'source_url' => $url,
            'app_name' => $appName,
            'package_name' => $packageName,
            'version' => $version,
            'update_base_url' => $updateBaseUrl,
            'about_name' => $aboutName,
            'about_url' => $aboutUrl,
        ], $adminId, $tmpOut);
    }

    /**
     * 规范化在线更新 BASE_URL 地址（留空表示不启用在线更新）
     * @param string $url
     * @throws Exception
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function normalizeUpdateBaseUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new Exception('在线更新 BASE_URL 地址格式不正确');
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new Exception('在线更新 BASE_URL 地址仅支持 http / https 协议');
        }
        if ((string) parse_url($url, PHP_URL_HOST) === '') {
            throw new Exception('在线更新 BASE_URL 地址缺少主机地址');
        }
        $url = rtrim($url, '/');
        if (strlen($url) > 255) {
            throw new Exception('在线更新 BASE_URL 地址长度不能超过 255 个字符');
        }
        return $url;
    }

    /**
     * 规范化写入安装包元信息的单行文本（去除换行与首尾空白、限制长度）
     * @param string $value
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function sanitizeMetaLine(string $value): string
    {
        $value = trim((string) preg_replace('/[\r\n\t]+/', ' ', $value));
        return function_exists('mb_substr') ? mb_substr($value, 0, 255, 'UTF-8') : substr($value, 0, 255);
    }

    /**
     * 发布构建产物并写入历史记录
     * @param string $tmpOut 临时文件路径
     * @param string $packageDir 发布目录
     * @param string $filename 文件名
     * @param string $id 记录ID
     * @param string $iconPng 图标 PNG
     * @param string $iconIco 图标 ICO
     * @param array $extra 记录扩展字段
     * @param int $adminId 操作管理员ID
     * @param string $tmpOutRef 临时文件引用（成功后置空）
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function finishBuild(
        string $tmpOut,
        string $packageDir,
        string $filename,
        string $id,
        string $iconPng,
        string $iconIco,
        array $extra,
        int $adminId,
        string &$tmpOutRef
    ): array {
        $finalFile = $packageDir . '/' . $filename;
        if (!@rename($tmpOut, $finalFile)) {
            @unlink($tmpOut);
            throw new Exception('发布构建产物失败，请检查目录写入权限');
        }
        $iconsDir = $packageDir . '/icons';
        if (!is_dir($iconsDir)) {
            @mkdir($iconsDir, 0777, true);
        }
        copy($iconPng, $iconsDir . '/' . $id . '.png');
        copy($iconIco, $iconsDir . '/' . $id . '.ico');
        $size = (int) filesize($finalFile);
        $entry = array_merge([
            'id' => $id,
            'type' => 'exe',
            'filename' => $filename,
            'download_url' => '/attachment/package/' . rawurlencode($filename),
            'icon_url' => '/attachment/package/icons/' . $id . '.png',
            'size' => $size,
            'size_format' => $this->formatBytes($size),
            'sha256' => (string) hash_file('sha256', $finalFile),
            'admin_id' => $adminId,
            'create_at' => date('Y-m-d H:i:s'),
        ], $extra);
        $items = $this->readHistory();
        array_unshift($items, $entry);
        $this->writeHistory($items);
        $tmpOutRef = '';
        return $entry;
    }

    /**
     * 校验远程 URL 合法性（网页应用打包目标地址）
     * @param string $url
     * @throws Exception
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function validateRemoteUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            throw new Exception('请填写网页 URL');
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new Exception('网页 URL 格式不正确');
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new Exception('网页 URL 仅支持 http / https 协议');
        }
        if ((string) parse_url($url, PHP_URL_HOST) === '') {
            throw new Exception('网页 URL 缺少主机地址');
        }
        return $url;
    }

    /**
     * 解析本地打包使用的服务端可执行文件
     *
     * 源码模式下每次本地打包前都执行一次 plugin/xbCode/package.json 的 build:windows-x64 命令，
     * 重新构建 build/xbcode.exe，确保打入安装包的是当前最新代码。
     *
     * @throws Exception
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function resolveSourceExe(): string
    {
        if (!\Phar::running()
            && is_file(base_path('webman'))
            && is_file(base_path('plugin/xbCode/package.json'))
            && class_exists(ServerExeApi::class)
        ) {
            $result = ServerExeApi::make()->rebuildFromSource();
            if (!empty($result['exe']) && is_file($result['exe'])) {
                return $result['exe'];
            }
        }
        return $this->findSourceExe();
    }

    /**
     * 查找服务端可执行文件 build/xbcode.exe
     * @throws Exception
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function findSourceExe(): string
    {
        $candidates = [
            base_path('build/xbcode.exe'),
            base_path(false) . '/build/xbcode.exe',
        ];
        foreach ($candidates as $file) {
            if (is_file($file) && filesize($file) > 1024 * 1024) {
                return $file;
            }
        }
        throw new Exception('未找到服务端可执行文件 build/xbcode.exe，请先构建服务端程序');
    }

    /**
     * 获取控制器安装器目录
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function installerDir(): string
    {
        $dirs = [
            base_path('plugin/xbDeveloper/data/exe-installer'),
            dirname(__DIR__) . '/data/exe-installer',
        ];
        foreach ($dirs as $dir) {
            if (is_dir($dir)) {
                return rtrim(str_replace('\\', '/', $dir), '/');
            }
        }
        return rtrim(str_replace('\\', '/', $dirs[0]), '/');
    }

    /**
     * 读取应用版本号
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function appVersion(): string
    {
        $file = base_path('composer.json');
        if (!is_file($file)) {
            $file = base_path(false) . '/composer.json';
        }
        if (is_file($file)) {
            $data = json_decode((string) file_get_contents($file), true);
            $version = trim((string) ($data['version'] ?? ''));
            if ($version !== '') {
                return $version;
            }
        }
        return '1.0.0';
    }

    /**
     * 查找 Rust 编译器
     * @throws Exception
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function findRustc(): string
    {
        $candidates = [];
        $envRustc = getenv('XB_RUSTC');
        if ($envRustc) {
            $candidates[] = $envRustc;
        }
        foreach (['USERPROFILE', 'HOME'] as $key) {
            $home = getenv($key);
            if ($home) {
                $candidates[] = rtrim($home, '\\/') . '/.cargo/bin/rustc.exe';
            }
        }
        $candidates[] = 'C:/Users/Administrator/.cargo/bin/rustc.exe';
        foreach ($candidates as $file) {
            if ($file && is_file($file)) {
                return str_replace('\\', '/', $file);
            }
        }
        $output = [];
        @exec('where rustc 2>NUL', $output, $code);
        foreach ($output as $line) {
            $line = trim($line);
            if ($line !== '' && is_file($line)) {
                return $line;
            }
        }
        throw new Exception('未找到 Rust 编译器（rustc），请安装 Rust 工具链或配置 XB_RUSTC 环境变量');
    }

    /**
     * 编译 Rust 组件（按源码指纹缓存）
     * @param string $name 组件名（installer / launcher / iconpatch）
     * @param string $srcDir 源码目录
     * @param string $workDir 工作目录
     * @throws Exception
     * @return string 编译产物路径
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function compileRust(string $name, string $srcDir, string $workDir): string
    {
        $cacheDir = $this->workRoot() . '/cache';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0777, true);
        }
        $hash = $this->sourceFingerprint($srcDir);
        $cached = $cacheDir . '/' . $name . '-' . $hash . '.exe';
        if (is_file($cached) && filesize($cached) > 1024) {
            return $cached;
        }
        $rustc = $this->findRustc();
        $srcFile = $srcDir . '/' . $name . '.rs';
        $outTmp = $workDir . '/' . $name . '.build.exe';
        $cmd = escapeshellarg($rustc)
            . ' --edition 2021 -C opt-level=z -C lto=true -C codegen-units=1 -C panic=abort -C strip=symbols '
            . escapeshellarg($srcFile) . ' -o ' . escapeshellarg($outTmp) . ' 2>&1';
        $output = [];
        @exec($cmd, $output, $code);
        if ($code !== 0 || !is_file($outTmp)) {
            $msg = trim(implode("\n", $output));
            throw new Exception("编译 Rust 组件 {$name} 失败：" . ($msg !== '' ? $msg : '未知错误'));
        }
        @rename($outTmp, $cached);
        if (!is_file($cached)) {
            copy($outTmp, $cached);
        }
        return $cached;
    }

    /**
     * 计算 Rust 源码指纹
     * @param string $srcDir
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function sourceFingerprint(string $srcDir): string
    {
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($srcDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile()) {
                $files[] = str_replace('\\', '/', $file->getPathname());
            }
        }
        sort($files);
        $ctx = hash_init('md5');
        hash_update($ctx, 'v1');
        foreach ($files as $file) {
            hash_update($ctx, $file . "\n");
            hash_update_file($ctx, $file);
        }
        return substr(hash_final($ctx), 0, 12);
    }

    /**
     * 向可执行文件写入图标资源，并写入应用名称 + 版本号的版本信息
     * @param string $iconpatch iconpatch.exe 路径
     * @param string $exe 目标可执行文件
     * @param string $ico 图标文件
     * @param string $appName 应用名称（非空时写入版本信息）
     * @param string $version 版本号
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function patchIcon(string $iconpatch, string $exe, string $ico, string $appName = '', string $version = ''): void
    {
        $cmd = escapeshellarg($iconpatch) . ' ' . escapeshellarg($exe) . ' ' . escapeshellarg($ico);
        if ($appName !== '') {
            $cmd .= ' ' . escapeshellarg($appName) . ' ' . escapeshellarg($version);
        }
        $cmd .= ' 2>&1';
        $output = [];
        @exec($cmd, $output, $code);
        if ($code !== 0) {
            throw new Exception('写入可执行文件图标失败：' . trim(implode(' ', $output)));
        }
    }

    /**
     * 打包单文件安装程序
     * @param string $outFile 输出文件
     * @param string $stub 安装器模板（已注入图标）
     * @param array $files 载荷文件列表（按顺序）
     * @param string $meta 元信息 JSON
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function packSetup(string $outFile, string $stub, array $files, string $meta): void
    {
        $fp = fopen($outFile, 'wb');
        if (!$fp) {
            throw new Exception('无法创建安装包输出文件');
        }
        $stubData = file_get_contents($stub);
        if ($stubData === false) {
            fclose($fp);
            throw new Exception('读取安装器模板失败');
        }
        fwrite($fp, $stubData);
        $offsets = [];
        foreach ($files as $item) {
            $path = $item['path'];
            $needCrc = !empty($item['crc']);
            $in = fopen($path, 'rb');
            if (!$in) {
                fclose($fp);
                throw new Exception('读取载荷文件失败：' . $path);
            }
            $off = ftell($fp);
            $len = 0;
            $ctx = $needCrc ? hash_init('crc32b') : null;
            while (!feof($in)) {
                $chunk = fread($in, 1024 * 1024);
                if ($chunk === false || $chunk === '') {
                    if (feof($in)) {
                        break;
                    }
                    continue;
                }
                if ($ctx) {
                    hash_update($ctx, $chunk);
                }
                fwrite($fp, $chunk);
                $len += strlen($chunk);
            }
            fclose($in);
            $crc = $ctx ? (int) hexdec(hash_final($ctx)) : 0;
            $offsets[] = [$off, $len, $crc];
        }
        $metaOff = ftell($fp);
        fwrite($fp, $meta);
        $metaLen = strlen($meta);
        $footerOff = ftell($fp);
        // 载荷顺序：xbcode.exe、launcher.exe、WebView2Loader.dll、logo.ico、logo.png、uninstaller.exe
        $footer = pack('a8', self::FOOTER_MAGIC);
        $footer .= pack('P', $offsets[0][0]) . pack('P', $offsets[0][1]) . pack('V', $offsets[0][2]);
        $footer .= pack('P', $offsets[1][0]) . pack('P', $offsets[1][1]) . pack('V', $offsets[1][2]);
        $footer .= pack('P', $offsets[2][0]) . pack('P', $offsets[2][1]) . pack('V', $offsets[2][2]);
        $footer .= pack('P', $offsets[3][0]) . pack('P', $offsets[3][1]);
        $footer .= pack('P', $offsets[4][0]) . pack('P', $offsets[4][1]);
        $footer .= pack('P', $metaOff) . pack('P', $metaLen);
        $footer .= pack('P', $footerOff);
        $footer .= pack('P', $offsets[5][0]) . pack('P', $offsets[5][1]) . pack('V', $offsets[5][2]);
        if (strlen($footer) !== 144) {
            fclose($fp);
            throw new Exception('安装包尾部结构长度异常');
        }
        fwrite($fp, $footer);
        fwrite($fp, pack('P', $footerOff) . self::FOOTER_MAGIC);
        fflush($fp);
        fclose($fp);
    }

    /**
     * 解析上传图标地址为本地文件路径
     * @param string $value 上传组件返回值
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function resolveUploadedFile(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $candidates = [];
        if (is_file($value)) {
            $candidates[] = $value;
        }
        $path = parse_url($value, PHP_URL_PATH);
        if (is_string($path) && $path !== '') {
            $path = ltrim(urldecode($path), '/');
            $candidates[] = xb_public_path($path);
            $candidates[] = base_path($path);
            $candidates[] = base_path('public/' . $path);
        }
        $publicRoot = realpath(xb_public_path());
        foreach ($candidates as $candidate) {
            if (!is_file($candidate)) {
                continue;
            }
            $real = realpath($candidate);
            if ($real === false) {
                continue;
            }
            if ($publicRoot !== false && str_starts_with(str_replace('\\', '/', $real), str_replace('\\', '/', $publicRoot) . '/')) {
                return $real;
            }
        }
        return '';
    }

    /**
     * 格式化文件大小
     * @param int $bytes
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024 * 1024) {
            return round($bytes / 1024 / 1024 / 1024, 2) . ' GB';
        }
        if ($bytes >= 1024 * 1024) {
            return round($bytes / 1024 / 1024, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 2) . ' KB';
        }
        return $bytes . ' B';
    }

    /**
     * 删除构建记录
     * @param array $ids 记录ID列表
     * @param int $adminId 操作管理员ID
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function delete(array $ids, int $adminId = 0): void
    {
        $ids = array_values(array_filter(array_map('strval', $ids), fn($v) => $v !== ''));
        if (empty($ids)) {
            throw new Exception('请选择要删除的构建记录');
        }
        $items = $this->readHistory();
        $packageDir = $this->packageDir();
        $deleted = 0;
        foreach ($ids as $id) {
            foreach ($items as $index => $item) {
                if ((string) ($item['id'] ?? '') !== $id) {
                    continue;
                }
                $before = $item;
                BuildPackageEvent::dispatch(BuildPackageEvent::DELETE_BEFORE, [
                    'admin_id' => $adminId,
                    'id' => $id,
                    'before' => $before,
                ]);
                $filename = (string) ($item['filename'] ?? '');
                if ($filename !== '') {
                    $file = $packageDir . '/' . $filename;
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
                $iconFile = $packageDir . '/icons/' . $id . '.png';
                $icoFile = $packageDir . '/icons/' . $id . '.ico';
                if (is_file($iconFile)) {
                    @unlink($iconFile);
                }
                if (is_file($icoFile)) {
                    @unlink($icoFile);
                }
                unset($items[$index]);
                $deleted++;
                BuildPackageEvent::dispatch(BuildPackageEvent::DELETE_AFTER, [
                    'admin_id' => $adminId,
                    'id' => $id,
                    'before' => $before,
                ]);
                break;
            }
        }
        if ($deleted === 0) {
            throw new Exception('构建记录不存在');
        }
        $this->writeHistory(array_values($items));
    }

    /**
     * 递归删除目录
     * @param string $dir
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function deleteDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->deleteDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
