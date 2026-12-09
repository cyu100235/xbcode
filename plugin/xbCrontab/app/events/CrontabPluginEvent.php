<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCrontab\app\events;

use Throwable;
use support\Log;
use plugin\xbCode\api\Mysql;
use plugin\xbCode\api\PluginsApi;
use plugin\xbCrontab\api\CrontabApi;

/**
 * 插件定时任务事件
 *
 * 监听其他插件的安装、启用与卸载：
 * - 安装 / 启用：按该插件 config/crontab.php 写入定时任务；
 * - 卸载：清理该插件的定时任务。
 * 定时任务插件自身不在此处理（自身安装时统一补齐历史定时任务）。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class CrontabPluginEvent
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
        if ($name === '' || $name === 'xbCrontab') {
            return;
        }
        try {
            CrontabApi::make()->uninstall($name);
        } catch (Throwable $th) {
            Log::error("清理插件 {$name} 定时任务失败：{$th->getMessage()}");
        }
    }

    /**
     * 同步指定插件的定时任务
     * @param string $name 插件标识
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function sync(string $name): void
    {
        if ($name === '' || $name === 'xbCrontab') {
            return;
        }
        // 插件未声明定时任务、数据表缺失或本插件未启用时跳过
        if (!file_exists(base_path() . "/plugin/{$name}/config/crontab.php")) {
            return;
        }
        try {
            if (!Mysql::hasTable('crontab')) {
                return;
            }
            if (!PluginsApi::make()->hasEnabled('xbCrontab')) {
                return;
            }
            CrontabApi::make()->install($name);
        } catch (Throwable $th) {
            Log::error("同步插件 {$name} 定时任务失败：{$th->getMessage()}");
        }
    }
}
