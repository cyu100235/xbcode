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
 * 构建类型
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class BuildTypeEnum extends BaseEnum
{
    const INSTALLER = [
        'label' => 'Windows程序',
        'value' => 'installer',
        'style' => '<span class="label label-primary">Windows程序</span>',
    ];

    const WEB_APP = [
        'label' => '网页应用程序',
        'value' => 'web',
        'style' => '<span class="label label-success">网页应用程序</span>',
    ];
}
