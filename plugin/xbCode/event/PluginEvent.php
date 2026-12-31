<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\event;

use Webman\Event\Event;

/**
 * 插件记录事件
 *
 * 统一声明并派发插件记录（安装、启用状态变更、卸载）相关事件，
 * 供其他插件监听后同步自身业务数据。事件负载均为未经处理的原始数据。
 * @copyright 贵州积木云网络科技有限公司
 */
class PluginEvent
{
    /**
     * 新增前（安装写入数据库之前）
     * 负载：admin_id、data
     * @var string
     */
    public const BEFORE_ADD = 'xbCode.Plugins.add.before';

    /**
     * 新增后（安装写入数据库成功之后）
     * 负载：admin_id、id、data
     * @var string
     */
    public const AFTER_ADD = 'xbCode.Plugins.add.after';

    /**
     * 修改前（状态变更 / 重新安装写入之前）
     * 负载：admin_id、id、before、data
     * @var string
     */
    public const BEFORE_EDIT = 'xbCode.Plugins.edit.before';

    /**
     * 修改后（状态变更 / 重新安装写入成功之后）
     * 负载：admin_id、id、before、after
     * @var string
     */
    public const AFTER_EDIT = 'xbCode.Plugins.edit.after';

    /**
     * 删除前（卸载删除记录之前）
     * 负载：admin_id、id、before
     * @var string
     */
    public const BEFORE_DEL = 'xbCode.Plugins.del.before';

    /**
     * 删除后（卸载删除记录成功之后）
     * 负载：admin_id、id、before
     * @var string
     */
    public const AFTER_DEL = 'xbCode.Plugins.del.after';

    /**
     * 插件状态变更前（写入数据库之前）
     * 负载：admin_id、id、before、data（state）
     * @var string
     */
    public const BEFORE_STATE = 'xbCode.Plugins.state.before';

    /**
     * 插件状态变更后（写入数据库成功之后）
     * 负载：admin_id、id、before、after
     * @var string
     */
    public const AFTER_STATE = 'xbCode.Plugins.state.after';

    /**
     * 派发事件
     * @param string $event 事件名称，取本类常量
     * @param array $payload 事件负载
     * @return void
     */
    public static function dispatch(string $event, array $payload): void
    {
        Event::dispatch($event, $payload);
    }
}
