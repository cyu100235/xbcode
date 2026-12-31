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
 * 管理员操作日志事件
 *
 * 统一声明并派发管理员操作日志相关事件，供其他插件监听后同步自身业务数据。
 * 事件负载均为未经处理的原始数据。
 * @copyright 贵州积木云网络科技有限公司
 */
class AdminLogEvent
{
    /**
     * 新增前（写入数据库之前）
     * 负载：admin_id、data
     * @var string
     */
    public const BEFORE_ADD = 'xbCode.AdminLog.add.before';

    /**
     * 新增后（写入数据库成功之后）
     * 负载：admin_id、id、data
     * @var string
     */
    public const AFTER_ADD = 'xbCode.AdminLog.add.after';

    /**
     * 修改前（日志不做修改，保留定义保持统一）
     * 负载：admin_id、id、before、data
     * @var string
     */
    public const BEFORE_EDIT = 'xbCode.AdminLog.edit.before';

    /**
     * 修改后（日志不做修改，保留定义保持统一）
     * 负载：admin_id、id、before、after
     * @var string
     */
    public const AFTER_EDIT = 'xbCode.AdminLog.edit.after';

    /**
     * 删除前（执行删除之前）
     * 负载：admin_id、id、before
     * @var string
     */
    public const BEFORE_DEL = 'xbCode.AdminLog.del.before';

    /**
     * 删除后（删除成功之后）
     * 负载：admin_id、id、before
     * @var string
     */
    public const AFTER_DEL = 'xbCode.AdminLog.del.after';

    /**
     * 清空日志前（执行清空前，逐条派发）
     * 负载：admin_id、id、before
     * @var string
     */
    public const BEFORE_CLEAR = 'xbCode.AdminLog.clear.before';

    /**
     * 清空日志后（清空成功后，逐条派发）
     * 负载：admin_id、id、before
     * @var string
     */
    public const AFTER_CLEAR = 'xbCode.AdminLog.clear.after';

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
