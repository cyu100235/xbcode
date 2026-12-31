<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDeveloper\enum;

use plugin\xbCode\base\BaseEnum;

/**
 * 软件类型（打包来源）
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class BuildSourceEnum extends BaseEnum
{
    const LOCAL = [
        'label' => '本地项目',
        'value' => 'local',
        'style' => '<span class="label label-primary">本地项目</span>',
    ];

    const REMOTE = [
        'label' => '远程网页',
        'value' => 'remote',
        'style' => '<span class="label label-warning">远程网页</span>',
    ];
}
