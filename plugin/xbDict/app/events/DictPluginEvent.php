<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDict\app\events;

use Throwable;
use support\Log;
use plugin\xbDict\api\DictApi;

/**
 * 插件状态事件
 *
 * 监听其他插件的安装、启用与卸载：
 * - 安装 / 启用：扫描该插件 enum、app/enum 下的枚举类并写入字典数据；
 * - 卸载：清理该插件的字典数据。
 * 数据字典插件自身不在此处理（自身安装时统一扫描全部插件）。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class DictPluginEvent
{
    /**
     * 插件安装
     * @param array $data 事件数据（含 name/version）
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function install(array $data): void
    {
        $this->sync((string) ($data['name'] ?? ''));
    }

    /**
     * 插件状态变更（10 禁用、20 启用）
     * @param array $data 事件数据（含 name/value）
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function state(array $data): void
    {
        if ((string) ($data['value'] ?? '') !== '20') {
            return;
        }
        $this->sync((string) ($data['name'] ?? ''));
    }

    /**
     * 插件卸载
     * @param array $data 事件数据（含 name）
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function uninstall(array $data): void
    {
        $name = (string) ($data['name'] ?? '');
        if ($name === '' || $name === 'xbDict') {
            return;
        }
        try {
            DictApi::installAction()->uninstall($name);
        } catch (Throwable $th) {
            Log::error("清理插件 {$name} 字典数据失败：{$th->getMessage()}");
        }
    }

    /**
     * 同步指定插件的字典数据
     * @param string $name 插件标识
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function sync(string $name): void
    {
        if ($name === '' || $name === 'xbDict') {
            return;
        }
        try {
            DictApi::installAction()->install($name);
        } catch (Throwable $th) {
            Log::error("同步插件 {$name} 字典数据失败：{$th->getMessage()}");
        }
    }
}
