<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCrontab\event;

use Webman\Event\Event;

/**
 * 定时任务事件
 *
 * 统一声明并派发定时任务相关事件，供其他插件监听后同步自身业务数据。
 * 事件负载均为未经处理的原始数据。
 * @copyright 贵州积木云网络科技有限公司
 */
class CrontabEvent
{
    /**
     * 新增前（校验通过、写入数据库之前）
     * 负载：admin_id、data
     * @var string
     */
    public const BEFORE_ADD = 'xbCrontab.Crontab.add.before';

    /**
     * 新增后（写入数据库成功之后）
     * 负载：admin_id、id、data
     * @var string
     */
    public const AFTER_ADD = 'xbCrontab.Crontab.add.after';

    /**
     * 修改前（校验通过、写入数据库之前）
     * 负载：admin_id、id、before、data
     * @var string
     */
    public const BEFORE_EDIT = 'xbCrontab.Crontab.edit.before';

    /**
     * 修改后（写入数据库成功之后）
     * 负载：admin_id、id、before、after
     * @var string
     */
    public const AFTER_EDIT = 'xbCrontab.Crontab.edit.after';

    /**
     * 删除前（校验通过、执行删除之前）
     * 负载：admin_id、id、before
     * @var string
     */
    public const BEFORE_DEL = 'xbCrontab.Crontab.del.before';

    /**
     * 删除后（删除成功之后）
     * 负载：admin_id、id、before
     * @var string
     */
    public const AFTER_DEL = 'xbCrontab.Crontab.del.after';

    /**
     * 任务执行结果写入前（写入 last_time、state、error 之前）
     * 负载：admin_id、id、before、data
     * @var string
     */
    public const BEFORE_RUN = 'xbCrontab.Crontab.run.before';

    /**
     * 任务执行结果写入后（写入 last_time、state、error 成功之后）
     * 负载：admin_id、id、before、after
     * @var string
     */
    public const AFTER_RUN = 'xbCrontab.Crontab.run.after';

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
