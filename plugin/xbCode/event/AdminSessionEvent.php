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
 * 后台登录会话事件
 *
 * 统一声明并派发后台登录会话相关事件，供其他插件监听后同步自身业务数据。
 * 事件负载均为未经处理的原始数据。
 * @copyright 贵州积木云网络科技有限公司
 */
class AdminSessionEvent
{
    /**
     * 新增前（登记登录会话之前）
     * 负载：session、uid、data
     * @var string
     */
    public const BEFORE_ADD = 'xbCode.AdminSession.add.before';

    /**
     * 新增后（登记登录会话成功之后）
     * 负载：session、uid、data
     * @var string
     */
    public const AFTER_ADD = 'xbCode.AdminSession.add.after';

    /**
     * 修改前（会话数据更新之前，如活跃时间刷新）
     * 负载：session、uid、before、data
     * @var string
     */
    public const BEFORE_EDIT = 'xbCode.AdminSession.edit.before';

    /**
     * 修改后（会话数据更新成功之后）
     * 负载：session、uid、before、after
     * @var string
     */
    public const AFTER_EDIT = 'xbCode.AdminSession.edit.after';

    /**
     * 删除前（踢出登录 / 移除会话之前）
     * 负载：admin_id、data（被移除的会话列表，键为会话标识）
     * @var string
     */
    public const BEFORE_DEL = 'xbCode.AdminSession.del.before';

    /**
     * 删除后（踢出登录 / 移除会话成功之后）
     * 负载：admin_id、data（已移除的会话列表，键为会话标识）
     * @var string
     */
    public const AFTER_DEL = 'xbCode.AdminSession.del.after';

    /**
     * 踢出登录前（移除指定会话之前）
     * 负载：admin_id、data（被踢出的会话列表，键为会话标识）
     * @var string
     */
    public const BEFORE_KICK = 'xbCode.AdminSession.kick.before';

    /**
     * 踢出登录后（移除指定会话成功之后）
     * 负载：admin_id、data（已踢出的会话列表，键为会话标识）
     * @var string
     */
    public const AFTER_KICK = 'xbCode.AdminSession.kick.after';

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
