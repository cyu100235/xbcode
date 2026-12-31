<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDeveloper\event;

use Webman\Event\Event;

/**
 * 构建管理事件
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class BuildPackageEvent
{
    /**
     * 构建安装包前
     * @var string
     */
    public const BUILD_BEFORE = 'xbDeveloper.BuildPackage.build.before';

    /**
     * 构建安装包后
     * @var string
     */
    public const BUILD_AFTER = 'xbDeveloper.BuildPackage.build.after';

    /**
     * 删除构建记录前
     * @var string
     */
    public const DELETE_BEFORE = 'xbDeveloper.BuildPackage.del.before';

    /**
     * 删除构建记录后
     * @var string
     */
    public const DELETE_AFTER = 'xbDeveloper.BuildPackage.del.after';

    /**
     * 派发事件
     * @param string $event 事件名
     * @param array $payload 负载数据
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function dispatch(string $event, array $payload = []): void
    {
        Event::dispatch($event, $payload);
    }
}
