<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\builder\Renders\crud;

use plugin\xbCode\api\AdminApi;

/**
 * 表格列操作权限工具
 *
 * 列内快捷编辑、状态调整、弹窗 / 请求等操作组件渲染时按接口地址校验当前管理员权限，
 * 口径与后台鉴权中间件一致：系统管理员放行，其余按角色菜单权限判断，命令行 / 未登录不拦截。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
trait PermissionUtil
{
    /**
     * 当前管理员是否系统角色
     * @var bool|null
     */
    protected ?bool $columnPermissionIsSystem = null;

    /**
     * 当前管理员的权限地址
     * @var array
     */
    protected array $columnPermissions = [];

    /**
     * 判断当前管理员是否拥有接口地址对应的操作权限
     * @param mixed $api 接口地址
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function hasApiPermission(mixed $api): bool
    {
        $candidates = $this->apiPermissionCandidates($api);
        if (empty($candidates)) {
            return true;
        }
        $uid = $this->currentAdminId();
        if ($uid <= 0) {
            return true;
        }
        if (!$this->loadColumnPermissions($uid)) {
            return true;
        }
        if ($this->columnPermissionIsSystem) {
            return true;
        }
        foreach ($candidates as $candidate) {
            if (in_array($candidate, $this->columnPermissions, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * 获取当前请求管理员ID
     * @return int
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function currentAdminId(): int
    {
        $request = function_exists('request') ? request() : null;
        return (int) ($request?->uid ?? 0);
    }

    /**
     * 读取当前管理员权限（同请求复用）
     * @param int $uid 管理员ID
     * @return bool 读取失败时返回 false 并跳过限制
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function loadColumnPermissions(int $uid): bool
    {
        if ($this->columnPermissionIsSystem !== null) {
            return true;
        }
        try {
            $user = AdminApi::userinfo($uid);
        } catch (\Throwable $th) {
            return false;
        }
        $this->columnPermissionIsSystem = (string) ($user['role']['is_system'] ?? '') === '20';
        if (!$this->columnPermissionIsSystem) {
            $this->columnPermissions = array_map(
                static fn($path): string => trim((string) $path, '/'),
                AdminApi::getRulePaths($user['permission'] ?? [])
            );
        }
        return true;
    }

    /**
     * 解析接口地址对应的候选权限标识
     * @param mixed $api 接口地址
     * @return array 为空表示无法对应权限节点，不拦截
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function apiPermissionCandidates(mixed $api): array
    {
        $url = $this->columnApiToString($api);
        if ($url === '') {
            return [];
        }
        // 去掉请求方法前缀，如 GET:/app/...
        $url = (string) preg_replace('/^(get|post|put|patch|delete|head|options)\s*:/i', '', trim($url));
        $external = (bool) preg_match('#^https?://#i', $url);
        $path = (string) parse_url($url, PHP_URL_PATH);
        if ($path === '') {
            $path = (string) preg_replace('/[?#].*$/', '', $url);
        }
        $path = trim($path, '/');
        if ($path === '') {
            return [];
        }
        // 含模板变量的路径无法静态判断
        if (str_contains($path, '${') || str_contains($path, '{{')) {
            return [];
        }
        $segments = array_values(array_filter(explode('/', $path), static fn($segment): bool => $segment !== ''));
        if (empty($segments)) {
            return [];
        }
        $appIndex = array_search('app', $segments, true);
        $plugin = '';
        $short = '';
        if ($appIndex !== false && count($segments) >= $appIndex + 5) {
            $plugin = (string) $segments[$appIndex + 1];
            $short = implode('/', array_slice($segments, $appIndex + 2));
        } else {
            if ($external) {
                return [];
            }
            $request = function_exists('request') ? request() : null;
            $plugin = trim((string) ($request?->plugin ?? ''));
            if ($plugin === '') {
                return [];
            }
            if (count($segments) >= 3) {
                $short = implode('/', array_slice($segments, -3));
            } elseif (count($segments) === 2) {
                $module = trim((string) ($request?->app ?? ''));
                $short = ($module !== '' ? $module . '/' : '') . implode('/', $segments);
            }
        }
        if ($plugin === '' || $short === '') {
            return [];
        }
        return array_values(array_unique([
            "app/{$plugin}/{$short}",
            "{$plugin}/{$short}",
            $short,
        ]));
    }

    /**
     * 解析快捷编辑使用的保存接口地址
     * @param array $quickEdit 快捷编辑配置
     * @return mixed
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function resolveColumnEditApi(array $quickEdit): mixed
    {
        $saveImmediately = $quickEdit['saveImmediately'] ?? null;
        if (is_array($saveImmediately) && !empty($saveImmediately['api'])) {
            return $saveImmediately['api'];
        }
        if (is_string($saveImmediately) && trim($saveImmediately) !== '') {
            return $saveImmediately;
        }
        if (!empty($quickEdit['api'])) {
            return $quickEdit['api'];
        }
        if ($saveImmediately === false) {
            return $this->useCRUD()->getVariable('quickSaveApi');
        }
        return $this->useCRUD()->getVariable('quickSaveItemApi');
    }

    /**
     * 接口地址配置转字符串
     * @param mixed $api 接口地址配置
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function columnApiToString(mixed $api): string
    {
        if (is_string($api)) {
            return trim($api);
        }
        if (is_object($api)) {
            return method_exists($api, '__toString') ? trim((string) $api) : '';
        }
        if (is_array($api)) {
            foreach (['url', 'api'] as $key) {
                $value = $api[$key] ?? '';
                if (is_string($value) && trim($value) !== '') {
                    return trim($value);
                }
            }
        }
        return '';
    }

}
