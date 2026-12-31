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
 * 附件事件
 *
 * 统一声明并派发附件上传、修改、删除事件，供其他插件监听后同步自身业务数据。
 * 事件负载均为未经处理的原始数据。
 * @copyright 贵州积木云网络科技有限公司
 */
class UploadEvent
{
    /**
     * 上传前（文件落盘、写入附件记录之前）
     * 负载：admin_id、user_id、id（已有附件时）、before（已有附件时）、data
     * @var string
     */
    public const BEFORE_UPLOAD = 'xbUpload.Upload.upload.before';

    /**
     * 上传后（文件上传、附件记录写入成功之后）
     * 负载：admin_id、user_id、id、before（已有附件时）、after（保存后的附件记录）
     * @var string
     */
    public const AFTER_UPLOAD = 'xbUpload.Upload.upload.after';

    /**
     * 修改前（校验通过、写入数据库之前）
     * 负载：admin_id、user_id、id、before、data
     * @var string
     */
    public const BEFORE_EDIT = 'xbUpload.Upload.edit.before';

    /**
     * 修改后（写入数据库成功之后）
     * 负载：admin_id、user_id、id、before、after
     * @var string
     */
    public const AFTER_EDIT = 'xbUpload.Upload.edit.after';

    /**
     * 删除前（执行删除之前）
     * 负载：admin_id、user_id、id、before
     * @var string
     */
    public const BEFORE_DEL = 'xbUpload.Upload.del.before';

    /**
     * 删除后（删除成功之后）
     * 负载：admin_id、user_id、id、before
     * @var string
     */
    public const AFTER_DEL = 'xbUpload.Upload.del.after';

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
