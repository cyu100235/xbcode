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
 * 管理员事件
 *
 * 统一声明并派发管理员相关事件，供其他插件监听后同步自身业务数据
 * （如权限、日志、消息通知等）。事件负载均为未经处理的原始数据。
 * @copyright 贵州积木云网络科技有限公司
 */
class AdminEvent
{
    /**
     * 新增前（校验通过、写入数据库之前）
     * 负载：admin_id、data
     * @var string
     */
    public const BEFORE_ADD = 'xbCode.Admin.add.before';

    /**
     * 新增后（写入数据库成功之后）
     * 负载：admin_id、id、data
     * @var string
     */
    public const AFTER_ADD = 'xbCode.Admin.add.after';

    /**
     * 修改前（校验通过、写入数据库之前）
     * 负载：admin_id、id、before、data
     * @var string
     */
    public const BEFORE_EDIT = 'xbCode.Admin.edit.before';

    /**
     * 修改后（写入数据库成功之后）
     * 负载：admin_id、id、before、after
     * @var string
     */
    public const AFTER_EDIT = 'xbCode.Admin.edit.after';

    /**
     * 删除前（校验通过、执行删除之前）
     * 负载：admin_id、id、before
     * @var string
     */
    public const BEFORE_DEL = 'xbCode.Admin.del.before';

    /**
     * 删除后（删除成功之后）
     * 负载：admin_id、id、before
     * @var string
     */
    public const AFTER_DEL = 'xbCode.Admin.del.after';

    /**
     * 登录前（账号密码校验通过、更新登录信息之前）
     * 负载：admin_id、id、before、data（login_ip、login_time）
     * @var string
     */
    public const BEFORE_LOGIN = 'xbCode.Admin.login.before';

    /**
     * 登录后（登录信息更新、会话登记成功之后）
     * 负载：admin_id、id、before、after
     * @var string
     */
    public const AFTER_LOGIN = 'xbCode.Admin.login.after';

    /**
     * 修改个人资料前（写入数据库之前）
     * 负载：admin_id、id、before、data
     * @var string
     */
    public const BEFORE_PROFILE = 'xbCode.Admin.profile.before';

    /**
     * 修改个人资料后（写入数据库成功之后）
     * 负载：admin_id、id、before、after
     * @var string
     */
    public const AFTER_PROFILE = 'xbCode.Admin.profile.after';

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
