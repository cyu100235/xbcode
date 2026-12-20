<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbPlugins\exception;

use Exception;

/**
 * 云端账号未登录异常
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class CloudAuthException extends Exception
{
    /**
     * @param string $message 异常消息
     */
    public function __construct(string $message = '请先登录云端账号后再操作')
    {
        parent::__construct($message, 403);
    }
}
