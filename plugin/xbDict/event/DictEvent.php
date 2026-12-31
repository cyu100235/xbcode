<?php
/**
 * 积木云渲染器
 * @package  xbDict
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDict\event;

use Webman\Event\Event;

/**
 * 数据字典事件
 *
 * 统一声明并派发数据字典相关事件（字典保存、枚举类同步、插件卸载清理），
 * 供其他插件监听后同步自身业务数据。事件负载均为未经处理的原始数据。
 * @copyright 贵州积木云网络科技有限公司
 */
class DictEvent
{
    /**
     * 字典数据保存前（后台修改显示名称，写入数据库之前）
     * 负载：admin_id、id、before、data（提交的字典数据行）
     * @var string
     */
    public const BEFORE_SAVE = 'xbDict.Dict.save.before';

    /**
     * 字典数据保存后（写入数据库成功之后）
     * 负载：admin_id、id、before、after
     * @var string
     */
    public const AFTER_SAVE = 'xbDict.Dict.save.after';

    /**
     * 字典同步前（枚举类扫描结果写入数据库之前）
     * 负载：admin_id、plugin、id（单条同步时为目标记录ID）、before、data（待写入的枚举类数据）、removed（待清理的枚举类命名空间）
     * @var string
     */
    public const BEFORE_SYNC = 'xbDict.Dict.sync.before';

    /**
     * 字典同步后（写入数据库成功之后）
     * 负载：admin_id、plugin、id、before、after、data（已写入的字典记录列表）、removed、synced、skipped
     * @var string
     */
    public const AFTER_SYNC = 'xbDict.Dict.sync.after';

    /**
     * 字典清理前（插件卸载 / 停用时删除该插件字典数据之前）
     * 负载：admin_id、plugin、data（待删除的字典记录列表）
     * @var string
     */
    public const BEFORE_UNINSTALL = 'xbDict.Dict.uninstall.before';

    /**
     * 字典清理后（删除成功之后）
     * 负载：admin_id、plugin、data（已删除的字典记录列表）
     * @var string
     */
    public const AFTER_UNINSTALL = 'xbDict.Dict.uninstall.after';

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
