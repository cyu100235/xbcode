<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbUpload\event;

use Webman\Event\Event;

/**
 * 储存引擎事件
 *
 * 统一声明并派发储存引擎相关事件，供其他插件监听后同步自身业务数据。
 * 事件负载均为未经处理的原始数据。
 * @copyright 贵州积木云网络科技有限公司
 */
class EngineEvent
{
    /**
     * 新增前（校验通过、写入数据库之前）
     * 负载：admin_id、data
     * @var string
     */
    public const BEFORE_ADD = 'xbUpload.Engine.add.before';

    /**
     * 新增后（写入数据库成功之后）
     * 负载：admin_id、id、data
     * @var string
     */
    public const AFTER_ADD = 'xbUpload.Engine.add.after';

    /**
     * 修改前（校验通过、写入数据库之前）
     * 负载：admin_id、id、before、data
     * @var string
     */
    public const BEFORE_EDIT = 'xbUpload.Engine.edit.before';

    /**
     * 修改后（写入数据库成功之后）
     * 负载：admin_id、id、before、after
     * @var string
     */
    public const AFTER_EDIT = 'xbUpload.Engine.edit.after';

    /**
     * 删除前（校验通过、执行删除之前）
     * 负载：admin_id、id、before
     * @var string
     */
    public const BEFORE_DEL = 'xbUpload.Engine.del.before';

    /**
     * 删除后（删除成功之后）
     * 负载：admin_id、id、before
     * @var string
     */
    public const AFTER_DEL = 'xbUpload.Engine.del.after';

    /**
     * 切换默认引擎前（写入引擎配置之前）
     * 负载：admin_id、id、name、before（原默认引擎）、data（active）
     * @var string
     */
    public const BEFORE_STATE = 'xbUpload.Engine.state.before';

    /**
     * 切换默认引擎后（写入引擎配置成功之后）
     * 负载：admin_id、id、name、before（原默认引擎）、after（active）
     * @var string
     */
    public const AFTER_STATE = 'xbUpload.Engine.state.after';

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
