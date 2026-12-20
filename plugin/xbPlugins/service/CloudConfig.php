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

use plugin\xbCode\api\ConfigApi;

/**
 * 插件市场云端配置
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class CloudConfig
{
    /**
     * 默认云端接口地址
     */
    public const DEFAULT_CLOUD_URL = 'https://www.xbcode.net/api/';

    /**
     * 读取插件市场配置
     * @return array{cloud_url:string, mock_mode:bool}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function all(): array
    {
        $data = [];
        try {
            $config = ConfigApi::make('xbPlugins/xbPlugins')->get('', []);
            if (is_array($config)) {
                $data = $config;
            }
        } catch (\Throwable $th) {
            $data = [];
        }
        $cloudUrl = trim((string) ($data['cloud_url'] ?? ''));
        if ($cloudUrl === '') {
            $cloudUrl = self::DEFAULT_CLOUD_URL;
        }
        if (!str_ends_with($cloudUrl, '/')) {
            $cloudUrl .= '/';
        }
        // 默认开启模拟数据模式，服务端接口就绪后将配置切换为 10 即可连接真实云端
        $mockMode = (string) ($data['mock_mode'] ?? '20');
        return [
            'cloud_url' => $cloudUrl,
            'mock_mode' => $mockMode !== '10',
        ];
    }

    /**
     * 获取云端接口基地址
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function cloudUrl(): string
    {
        return static::all()['cloud_url'];
    }

    /**
     * 是否启用模拟数据模式
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function isMock(): bool
    {
        return static::all()['mock_mode'];
    }
}
