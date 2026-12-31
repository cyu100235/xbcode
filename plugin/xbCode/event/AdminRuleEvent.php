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
 * 菜单规则事件
 *
 * 统一声明并派发菜单规则（含权限规则）相关事件，供其他插件监听后同步自身业务数据。
 * 事件负载均为未经处理的原始数据。
 * @copyright 贵州积木云网络科技有限公司
 */
class AdminRuleEvent
{
    /**
     * 新增前（校验通过、写入数据库之前）
     * 负载：admin_id、data
     * @var string
     */
    public const BEFORE_ADD = 'xbCode.AdminRule.add.before';

    /**
     * 新增后（写入数据库成功之后）
     * 负载：admin_id、id、data
     * @var string
     */
    public const AFTER_ADD = 'xbCode.AdminRule.add.after';

    /**
     * 修改前（校验通过、写入数据库之前）
     * 负载：admin_id、id、before、data
     * @var string
     */
    public const BEFORE_EDIT = 'xbCode.AdminRule.edit.before';

    /**
     * 修改后（写入数据库成功之后）
     * 负载：admin_id、id、before、after
     * @var string
     */
    public const AFTER_EDIT = 'xbCode.AdminRule.edit.after';

    /**
     * 删除前（校验通过、执行删除之前）
     * 负载：admin_id、id、before
     * @var string
     */
    public const BEFORE_DEL = 'xbCode.AdminRule.del.before';

    /**
     * 删除后（删除成功之后）
     * 负载：admin_id、id、before
     * @var string
     */
    public const AFTER_DEL = 'xbCode.AdminRule.del.after';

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
