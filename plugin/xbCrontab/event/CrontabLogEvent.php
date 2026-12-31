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
 * 定时任务执行日志事件
 *
 * 统一声明并派发定时任务执行日志相关事件，供其他插件监听后同步自身业务数据。
 * 事件负载均为未经处理的原始数据。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class CrontabLogEvent
{
    /**
     * 记录日志前（写入数据库之前）
     * 负载：admin_id、crontab_id、data
     * @var string
     */
    public const BEFORE_LOG = 'xbCrontab.CrontabLog.log.before';

    /**
     * 记录日志后（写入数据库成功之后）
     * 负载：admin_id、id、crontab_id、data
     * @var string
     */
    public const AFTER_LOG = 'xbCrontab.CrontabLog.log.after';

    /**
     * 删除日志前（执行删除之前）
     * 负载：admin_id、id、crontab_id、before
     * @var string
     */
    public const BEFORE_DEL = 'xbCrontab.CrontabLog.del.before';

    /**
     * 删除日志后（删除成功之后）
     * 负载：admin_id、id、crontab_id、before
     * @var string
     */
    public const AFTER_DEL = 'xbCrontab.CrontabLog.del.after';

    /**
     * 清除日志前（执行清除前，逐条派发）
     * 负载：admin_id、id、crontab_id、before
     * @var string
     */
    public const BEFORE_CLEAR = 'xbCrontab.CrontabLog.clear.before';

    /**
     * 清除日志后（清除成功后，逐条派发）
     * 负载：admin_id、id、crontab_id、before
     * @var string
     */
    public const AFTER_CLEAR = 'xbCrontab.CrontabLog.clear.after';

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
