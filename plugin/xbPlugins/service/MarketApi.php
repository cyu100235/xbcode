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
use plugin\xbCode\api\PluginsApi;
use plugin\xbCode\app\model\Plugins;
use plugin\xbPlugins\exception\CloudAuthException;

/**
 * 插件市场业务接口
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class MarketApi
{
    /**
     * 获取实例
     * @return static
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function make(): static
    {
        return new static();
    }

    /**
     * 获取插件市场列表
     * 列表接口不要求登录云端账号，携带云端令牌时会返回当前账号的购买状态
     * @param array $query 查询参数：type、keyword
     * @return array{items:array, total:int}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function getList(array $query = []): array
    {
        $params = [];
        $type = trim((string) ($query['type'] ?? ''));
        if (in_array($type, ['plugin', 'app'], true)) {
            $params['type'] = $type;
        }
        $keyword = trim((string) ($query['keyword'] ?? ''));
        if ($keyword !== '') {
            $params['keyword'] = $keyword;
        }
        $token = CloudAuth::getToken();
        try {
            $cloud = CloudClient::pluginList($token !== '' ? $token : null, $params);
        } catch (CloudAuthException $th) {
            // 云端登录态失效时清空本地令牌，仍允许以未登录状态浏览插件列表
            CloudAuth::clear();
            $token = '';
            $cloud = CloudClient::pluginList(null, $params);
        }
        $merged = [];
        foreach (($cloud['items'] ?? []) as $raw) {
            if (!is_array($raw) || empty($raw['name'])) {
                continue;
            }
            $item = $this->normalizeItem($raw);
            $merged[$item['name']] = $this->mergeLocal($item);
        }
        $items = [];
        foreach ($merged as $item) {
            // 兼容服务端未按查询条件过滤的情况，本地再筛选一次
            if ($type !== '' && $item['type'] !== $type) {
                continue;
            }
            if ($keyword !== '') {
                $haystack = "{$item['title']} {$item['name']} {$item['desc']}";
                $matched = function_exists('mb_stripos')
                    ? mb_stripos($haystack, $keyword) !== false
                    : stripos($haystack, $keyword) !== false;
                if (!$matched) {
                    continue;
                }
            }
            $dependencies = [];
            if ($item['type'] === 'app') {
                foreach ($item['plugins'] as $depName => $constraint) {
                    $depName = (string) $depName;
                    $dep = $merged[$depName] ?? null;
                    if ($dep) {
                        $dependencies[] = [
                            'name' => $depName,
                            'title' => $dep['title'],
                            'version' => $dep['version'],
                            'version_constraint' => (string) $constraint,
                            'price' => $dep['price'],
                            'is_free' => $dep['is_free'],
                            'purchased' => $dep['purchased'] || $dep['is_free'],
                            'installed' => $dep['install'] === '20',
                            'type' => $dep['type'],
                        ];
                    } else {
                        $dependencies[] = [
                            'name' => $depName,
                            'title' => $depName,
                            'version' => '',
                            'version_constraint' => (string) $constraint,
                            'price' => 0,
                            'is_free' => false,
                            'purchased' => false,
                            'installed' => PluginsApi::make()->installed($depName),
                            'type' => 'plugin',
                        ];
                    }
                }
            }
            $item['dependencies'] = $dependencies;
            $item['deps_purchased'] = true;
            $item['deps_installed'] = true;
            foreach ($dependencies as $dep) {
                if (!$dep['purchased']) {
                    $item['deps_purchased'] = false;
                }
                if (!$dep['installed']) {
                    $item['deps_installed'] = false;
                }
            }
            $items[] = $item;
        }
        return [
            'items' => array_values($items),
            'total' => count($items),
        ];
    }

    /**
     * 获取云端单个插件信息
     * @param string $name 插件标识
     * @param bool $requirePurchase 是否要求已购买
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function getCloudItem(string $name, bool $requirePurchase = false): array
    {
        $token = CloudAuth::requireToken();
        $cloud = CloudClient::pluginList($token, []);
        $item = null;
        foreach (($cloud['items'] ?? []) as $raw) {
            if (is_array($raw) && (string) ($raw['name'] ?? '') === $name) {
                $item = $this->normalizeItem($raw);
                break;
            }
        }
        if (empty($item)) {
            throw new Exception("云端插件市场不存在插件「{$name}」");
        }
        if ($requirePurchase && !$item['purchased'] && !$item['is_free']) {
            throw new Exception("请先购买插件「{$item['title']}」");
        }
        return $item;
    }

    /**
     * 购买插件
     * @param string $name 插件标识
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function buy(string $name): array
    {
        if (!PackageUtil::isValidName($name)) {
            throw new Exception('插件标识格式错误');
        }
        $token = CloudAuth::requireToken();
        $result = CloudClient::buyPlugin($token, $name);
        $result['paid'] = (bool) ($result['paid'] ?? false);
        if (!$result['paid'] && empty($result['msg'])) {
            $result['msg'] = '订单已创建，请完成支付后重试';
        }
        return $result;
    }

    /**
     * 下载并校验插件包
     * @param string $name 插件标识
     * @param string $version 版本号
     * @throws Exception
     * @return string 插件包路径
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function fetchPackage(string $name, string $version): string
    {
        if (!PackageUtil::isValidName($name) || $version === '') {
            throw new Exception('插件参数错误');
        }
        $token = CloudAuth::requireToken();
        $dir = runtime_path('plugin');
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $path = "{$dir}/{$name}-{$version}.zip";
        if (file_exists($path)) {
            @unlink($path);
        }
        try {
            CloudClient::downloadPackage($token, $name, $version, $path);
            // 校验插件包完整性与版本信息，校验失败时清理残留文件
            PackageUtil::verifyPackage($path, $name, $version);
        } catch (\Throwable $th) {
            if (file_exists($path)) {
                @unlink($path);
            }
            throw $th;
        }
        return $path;
    }

    /**
     * 规范化云端插件数据
     * @param array $raw
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function normalizeItem(array $raw): array
    {
        $type = strtolower(trim((string) ($raw['type'] ?? 'plugin')));
        if (!in_array($type, ['plugin', 'app'], true)) {
            $type = 'plugin';
        }
        $price = $raw['price'] ?? 0;
        if (!is_numeric($price)) {
            $price = preg_replace('/[^\d.]/', '', (string) $price);
            $price = is_numeric($price) ? (float) $price : 0.0;
        } else {
            $price = (float) $price;
        }
        $price = round(max(0, $price), 2);
        $isFree = $price <= 0;
        $plugins = $raw['plugins'] ?? [];
        if (!is_array($plugins)) {
            $plugins = [];
        }
        $composer = $raw['composer'] ?? [];
        if (!is_array($composer)) {
            $composer = [];
        }
        return [
            'name' => (string) $raw['name'],
            'title' => (string) ($raw['title'] ?? $raw['name']),
            'desc' => (string) ($raw['desc'] ?? ''),
            'version' => (string) ($raw['version'] ?? '1.0.0'),
            'author' => (string) ($raw['author'] ?? ''),
            'home_url' => (string) ($raw['home_url'] ?? ''),
            'type' => $type,
            'type_text' => $type === 'app' ? '应用插件' : '通用插件',
            'price' => $price,
            'is_free' => $isFree,
            'purchased' => $isFree ? true : (bool) ($raw['purchased'] ?? false),
            'preview' => (string) ($raw['preview'] ?? ''),
            'composer' => $composer,
            'plugins' => $plugins,
            'changelog' => (string) ($raw['changelog'] ?? ''),
            'update_at' => (string) ($raw['update_at'] ?? ''),
        ];
    }

    /**
     * 合并本地安装信息
     * @param array $item
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function mergeLocal(array $item): array
    {
        $name = $item['name'];
        $local = PluginsApi::make()->get($name);
        $exists = !empty($local);
        $installed = $exists && PluginsApi::make()->installed($name);
        $localVersion = $exists ? (string) ($local['version'] ?? '') : '';
        $state = '10';
        if ($installed) {
            try {
                $state = (string) (Plugins::where('name', $name)->value('state') ?: '10');
            } catch (\Throwable $th) {
                $state = '10';
            }
        }
        $updateAvailable = $installed && $localVersion !== '' && version_compare($item['version'], $localVersion, '>');
        $item['install'] = $installed ? '20' : '10';
        $item['installed'] = $installed;
        $item['local_version'] = $localVersion;
        $item['state'] = $state;
        $item['is_system'] = in_array($name, PluginsApi::make()->getSystemPluginNames(), true) ? '20' : '10';
        $item['update'] = $updateAvailable ? '20' : '10';
        $item['update_available'] = $updateAvailable;
        return $item;
    }
}
