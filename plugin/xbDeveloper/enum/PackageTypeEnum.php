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
 * 安装包类型
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class PackageTypeEnum extends BaseEnum
{
    const EXE = [
        'label' => 'Windows 安装程序',
        'value' => 'exe',
        'style' => '<span class="label label-primary">Windows 安装程序</span>',
    ];
}
