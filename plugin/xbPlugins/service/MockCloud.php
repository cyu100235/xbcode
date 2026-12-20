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
use support\think\Cache;
use plugin\xbPlugins\exception\CloudAuthException;

/**
 * 插件市场云端模拟服务
 * 服务端接口开发完成前，使用本地模拟数据走通列表、登录、购买、下载等流程，
 * 返回结构与 README.md 中定义的云端接口规范保持一致。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class MockCloud
{
    /**
     * 模拟购买记录缓存键
     */
    protected const PURCHASED_KEY = 'xbplugins-mock-purchased';

    /**
     * 模拟扫码登录票据缓存键前缀
     */
    protected const LOGIN_CODE_PREFIX = 'xbplugins-mock-qr-';

    /**
     * 模拟登录票据有效期（秒）
     */
    protected const LOGIN_CODE_TTL = 300;

    /**
     * 模拟登录用户信息
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function user(): array
    {
        return [
            'id' => 10001,
            'username' => 'xbcode_demo',
            'nickname' => '积木云演示账号',
            'avatar' => '',
        ];
    }

    /**
     * 模拟插件市场数据
     * 字段与 plugins.json 保持一致，并补充市场所需的 type、price、preview 等字段
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function catalog(): array
    {
        return [
            [
                'name' => 'xbDict',
                'title' => '数据字典',
                'desc' => '数据字典插件，管理各插件枚举类为可修改的字典数据',
                'version' => '1.0.8',
                'author' => '积木云',
                'home_url' => '',
                'type' => 'plugin',
                'price' => 0,
                'preview' => '/app/xbDict/preview.svg',
                'composer' => [],
                'plugins' => [],
                'update_at' => '2025-06-18',
                'changelog' => '优化字典数据同步逻辑',
            ],
            [
                'name' => 'xbCrontab',
                'title' => '定时任务',
                'desc' => '定时任务调度插件，提供可视化任务管理与日志查看',
                'version' => '1.0.5',
                'author' => '积木云',
                'home_url' => '',
                'type' => 'plugin',
                'price' => 0,
                'preview' => '/app/xbCrontab/preview.svg',
                'composer' => [],
                'plugins' => [],
                'update_at' => '2025-05-22',
                'changelog' => '修复任务并发执行问题',
            ],
            [
                'name' => 'xbUpload',
                'title' => '储存引擎',
                'desc' => '文件储存引擎插件，支持本地与第三方云储存接入',
                'version' => '1.0.4',
                'author' => '积木云',
                'home_url' => '',
                'type' => 'plugin',
                'price' => 0,
                'preview' => '/app/xbUpload/preview.svg',
                'composer' => [],
                'plugins' => [],
                'update_at' => '2025-05-10',
                'changelog' => '优化上传临时目录处理',
            ],
            [
                'name' => 'xbNotice',
                'title' => '消息通知',
                'desc' => '消息通知通用插件，为应用插件提供站内信、短信与邮件通知能力',
                'version' => '1.0.2',
                'author' => '积木云',
                'home_url' => '',
                'type' => 'plugin',
                'price' => 29,
                'preview' => '/app/xbPlugins/preview.svg',
                'composer' => [],
                'plugins' => [],
                'update_at' => '2025-07-08',
                'changelog' => '新增邮件模板配置',
            ],
            [
                'name' => 'xbMember',
                'title' => '会员中心',
                'desc' => '会员中心通用插件，提供用户注册登录、会员等级与积分体系',
                'version' => '1.1.0',
                'author' => '积木云',
                'home_url' => '',
                'type' => 'plugin',
                'price' => 0,
                'preview' => '/app/xbPlugins/preview.svg',
                'composer' => [],
                'plugins' => [],
                'update_at' => '2025-07-15',
                'changelog' => '新增会员积分明细',
            ],
            [
                'name' => 'xbPay',
                'title' => '支付中心',
                'desc' => '聚合支付通用插件，支持微信支付、支付宝等主流支付通道',
                'version' => '1.0.3',
                'author' => '积木云',
                'home_url' => '',
                'type' => 'plugin',
                'price' => 59,
                'preview' => '/app/xbPlugins/preview.svg',
                'composer' => [],
                'plugins' => [],
                'update_at' => '2025-07-20',
                'changelog' => '优化支付回调验签',
            ],
            [
                'name' => 'xbBlog',
                'title' => '博客应用',
                'desc' => '开箱即用的博客应用，包含文章发布、分类归档与前台展示',
                'version' => '2.0.1',
                'author' => '积木云',
                'home_url' => '',
                'type' => 'app',
                'price' => 199,
                'preview' => '/app/xbPlugins/preview.svg',
                'composer' => [],
                'plugins' => [
                    'xbNotice' => '>=1.0.0',
                    'xbMember' => '>=1.0.0',
                ],
                'update_at' => '2025-08-01',
                'changelog' => '全新博客前台主题',
            ],
            [
                'name' => 'xbMall',
                'title' => '商城应用',
                'desc' => '直接可用的商城应用，包含商品、订单与营销页面，依赖通用插件运行',
                'version' => '1.2.0',
                'author' => '积木云',
                'home_url' => '',
                'type' => 'app',
                'price' => 299,
                'preview' => '/app/xbPlugins/preview.svg',
                'composer' => [],
                'plugins' => [
                    'xbPay' => '>=1.0.0',
                    'xbMember' => '>=1.0.0',
                ],
                'update_at' => '2025-08-05',
                'changelog' => '新增订单售后流程',
            ],
        ];
    }

    /**
     * 获取模拟购买记录
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function purchasedNames(): array
    {
        try {
            $data = Cache::get(self::PURCHASED_KEY);
        } catch (\Throwable $th) {
            $data = [];
        }
        return is_array($data) ? array_values(array_unique(array_map('strval', $data))) : [];
    }

    /**
     * 重置模拟购买记录
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function reset(): void
    {
        try {
            Cache::delete(self::PURCHASED_KEY);
        } catch (\Throwable $th) {
        }
    }

    /**
     * 校验模拟访问令牌
     * @param string|null $token
     * @throws CloudAuthException
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function checkToken(?string $token): void
    {
        if (empty($token)) {
            throw new CloudAuthException('请先登录云端账号后再操作');
        }
        if (!str_starts_with($token, 'mock-token-')) {
            throw new CloudAuthException('云端账号登录已失效，请重新登录');
        }
    }

    /**
     * 按插件标识查找模拟数据
     * @param string $name
     * @return array|null
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function findItem(string $name): ?array
    {
        foreach (static::catalog() as $item) {
            if ($item['name'] === $name) {
                return $item;
            }
        }
        return null;
    }

    /**
     * 是否已购买（免费插件视为已购买）
     * @param array $item
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function isPurchased(array $item): bool
    {
        if ((float) ($item['price'] ?? 0) <= 0) {
            return true;
        }
        return in_array((string) $item['name'], static::purchasedNames(), true);
    }

    /**
     * 获取登录二维码
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function loginQrcode(): array
    {
        $code = 'mock_' . bin2hex(random_bytes(12));
        try {
            Cache::set(self::LOGIN_CODE_PREFIX . $code, time(), self::LOGIN_CODE_TTL);
        } catch (\Throwable $th) {
            throw new Exception('模拟登录票据保存失败：' . $th->getMessage());
        }
        return [
            'code' => $code,
            'url' => static::qrcodeDataUri($code),
            'expire' => self::LOGIN_CODE_TTL,
        ];
    }

    /**
     * 检查扫码登录状态
     * 模拟模式下扫码即确认登录
     * @param string $code
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function checkLogin(string $code): array
    {
        if ($code === '') {
            return ['state' => 2];
        }
        $key = self::LOGIN_CODE_PREFIX . $code;
        try {
            $exists = Cache::get($key);
            if (empty($exists)) {
                return ['state' => 2];
            }
            Cache::delete($key);
        } catch (\Throwable $th) {
            return ['state' => 2];
        }
        return [
            'state' => 1,
            'token' => [
                'access_token' => 'mock-token-' . bin2hex(random_bytes(12)),
                'expires_in' => 604800,
            ],
            'user' => static::user(),
        ];
    }

    /**
     * 退出登录
     * @param string|null $token
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function logout(?string $token): void
    {
        // 模拟服务无需额外处理
    }

    /**
     * 获取云端用户信息
     * @param string|null $token
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function userinfo(?string $token): array
    {
        static::checkToken($token);
        return static::user();
    }

    /**
     * 获取插件市场列表
     * @param string|null $token 可选，携带后可返回当前账号的购买状态
     * @param array $query 查询参数
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function pluginList(?string $token, array $query = []): array
    {
        if (!empty($token)) {
            static::checkToken($token);
        }
        $type = trim((string) ($query['type'] ?? ''));
        if ($type === 'all') {
            $type = '';
        }
        $keyword = trim((string) ($query['keyword'] ?? ''));
        $items = [];
        foreach (static::catalog() as $item) {
            if ($type !== '' && $item['type'] !== $type) {
                continue;
            }
            if ($keyword !== '') {
                $haystack = $item['title'] . ' ' . $item['name'] . ' ' . $item['desc'];
                $matched = function_exists('mb_stripos')
                    ? mb_stripos($haystack, $keyword) !== false
                    : stripos($haystack, $keyword) !== false;
                if (!$matched) {
                    continue;
                }
            }
            $item['purchased'] = static::isPurchased($item);
            $items[] = $item;
        }
        return [
            'items' => $items,
            'total' => count($items),
        ];
    }

    /**
     * 购买插件
     * @param string|null $token
     * @param string $name
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function buyPlugin(?string $token, string $name): array
    {
        static::checkToken($token);
        $item = static::findItem($name);
        if (empty($item)) {
            throw new Exception("插件「{$name}」不存在");
        }
        if (static::isPurchased($item)) {
            return [
                'name' => $name,
                'paid' => true,
                'order_no' => 'MOCKFREE' . date('YmdHis'),
                'msg' => (float) ($item['price'] ?? 0) <= 0 ? '免费插件无需购买' : '该插件已购买，无需重复购买',
            ];
        }
        $purchased = static::purchasedNames();
        $purchased[] = $name;
        try {
            Cache::set(self::PURCHASED_KEY, array_values(array_unique($purchased)), 0);
        } catch (\Throwable $th) {
            throw new Exception('模拟购买状态保存失败：' . $th->getMessage());
        }
        return [
            'name' => $name,
            'paid' => true,
            'order_no' => 'MOCK' . date('YmdHis') . random_int(1000, 9999),
            'msg' => "购买「{$item['title']}」成功",
        ];
    }

    /**
     * 获取插件包下载信息
     * @param string|null $token
     * @param string $name
     * @param string $version
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function downloadInfo(?string $token, string $name, string $version): array
    {
        static::checkToken($token);
        $item = static::findItem($name);
        if (empty($item)) {
            throw new Exception("插件「{$name}」不存在");
        }
        if (!static::isPurchased($item)) {
            throw new Exception("请先购买插件「{$item['title']}」后再下载");
        }
        return [
            'name' => $name,
            'version' => $version ?: $item['version'],
            'url' => "mock://package/{$name}/{$version}",
            'filename' => "{$name}-{$version}.zip",
            'size' => 0,
            'md5' => '',
        ];
    }

    /**
     * 下载模拟插件包（生成最小可安装插件骨架）
     * @param string|null $token
     * @param string $name
     * @param string $version
     * @param string $savePath
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function downloadPackage(?string $token, string $name, string $version, string $savePath): void
    {
        static::downloadInfo($token, $name, $version);
        $item = static::findItem($name);
        $item['version'] = $version ?: $item['version'];
        PackageUtil::buildMockPackage($item, $savePath);
    }

    /**
     * 生成模拟二维码图片（Data URI）
     * @param string $seed 票据标识
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function qrcodeDataUri(string $seed): string
    {
        $hash = md5($seed);
        $size = 25;
        $cell = 8;
        $offset = 24;
        $rects = '';
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                // 三个定位角保持空白，其余按哈希生成伪随机码点
                $inFinder = ($x < 7 && $y < 7) || ($x >= $size - 7 && $y < 7) || ($x < 7 && $y >= $size - 7);
                if ($inFinder) {
                    continue;
                }
                $pos = ($y * $size + $x) % 32;
                $byte = hexdec($hash[intdiv($pos, 4)]) >> (($pos % 4) * 2) & 3;
                if ($byte > 1) {
                    $rx = $offset + $x * $cell;
                    $ry = $offset + $y * $cell;
                    $rects .= "<rect x=\"{$rx}\" y=\"{$ry}\" width=\"{$cell}\" height=\"{$cell}\" fill=\"#1f2937\"/>";
                }
            }
        }
        $finder = '';
        foreach ([[0, 0], [$size - 7, 0], [0, $size - 7]] as $pos) {
            $fx = $offset + $pos[0] * $cell;
            $fy = $offset + $pos[1] * $cell;
            $finder .= "<rect x=\"{$fx}\" y=\"{$fy}\" width=\"" . (7 * $cell) . '" height="' . (7 * $cell) . '" fill="#1f2937"/>';
            $finder .= "<rect x=\"" . ($fx + $cell) . '" y="' . ($fy + $cell) . '" width="' . (5 * $cell) . '" height="' . (5 * $cell) . '" fill="#ffffff"/>';
            $finder .= "<rect x=\"" . ($fx + 2 * $cell) . '" y="' . ($fy + 2 * $cell) . '" width="' . (3 * $cell) . '" height="' . (3 * $cell) . '" fill="#1f2937"/>';
        }
        $width = $offset * 2 + $size * $cell;
        $height = $width + 44;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '" viewBox="0 0 ' . $width . ' ' . $height . '">'
            . '<rect width="100%" height="100%" rx="16" fill="#ffffff"/>'
            . $finder . $rects
            . '<text x="50%" y="' . ($width + 24) . '" text-anchor="middle" font-size="16" fill="#6b7280">模拟二维码 · 扫码自动确认登录</text>'
            . '</svg>';
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}
