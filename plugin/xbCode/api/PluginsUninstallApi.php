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
use plugin\xbCode\app\model\Plugins;
use plugin\xbCode\event\PluginEvent;
use Webman\Event\Event;

/**
 * 插件卸载接口类
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class PluginsUninstallApi extends PluginsBaseApi
{
    /**
     * 安装步骤
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected $steps = [
        [
            'title' => '卸载数据',
            'name' => 'uninstall',
            'next' => 'finish',
        ],
        [
            'title' => '卸载完成',
            'name' => 'finish',
            'next' => 'success',
        ],
    ];

    /**
     * 执行卸载数据
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function uninstall()
    {
        // 开启卸载进度记录，供控制台和后台卸载界面实时输出
        $progressKey = 'uninstall';
        try {
            $token = (string) request()->post('progress_key', '');
            if ($token !== '') {
                $progressKey = $token;
            }
        } catch (\Throwable $e) {
            // 非请求上下文（命令行卸载）使用默认标识
        }
        LogApi::progressStart($this->name, $progressKey);
        try {
            $this->script();
        } finally {
            LogApi::progressStop();
        }
        // 触发事件
        Event::dispatch('xbCode.Plugins.Uninstall.uninstall', [
            'name' => $this->name,
            'version' => $this->version
        ]);
        return $this->nextResult('卸载数据完成...');
    }

    /**
     * 卸载完成
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function finish()
    {
        // 卸载记录
        $model = Plugins::where('name', $this->name)->find();
        if ($model) {
            $adminId = (int) (request()?->uid ?? 0);
            $before = $model->toArray();
            // 删除前事件
            PluginEvent::dispatch(PluginEvent::BEFORE_DEL, [
                'admin_id' => $adminId,
                'id' => (int) $model['id'],
                'before' => $before,
            ]);
            $model->delete();
            // 删除后事件
            PluginEvent::dispatch(PluginEvent::AFTER_DEL, [
                'admin_id' => $adminId,
                'id' => (int) $model['id'],
                'before' => $before,
            ]);
        }
        // 获取插件信息
        $plugin = PluginsApi::make()->get($this->name);
        if(empty($plugin)) {
            throw new Exception('插件信息不存在');
        }
        // 触发事件
        Event::dispatch('xbCode.Plugins.Uninstall.finish', [
            'name' => $this->name,
            'version' => $this->version
        ]);
        return $this->nextResult("名称：{$plugin['title']}，标识：{$plugin['name']}，作者：{$plugin['author']} - 卸载完成...");
    }
}