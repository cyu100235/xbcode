<?php
/**
 * 积木云渲染器
 *
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\enum;

use plugin\xbCode\base\BaseEnum;

/**
 * 打开方式枚举
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class OpenTargetEnum extends BaseEnum
{
    const SELF = [
        'label' => '当前页面',
        'value' => '_self',
        'style' => '<span class="label label-info">当前页面</span>',
    ];
    const BLANK = [
        'label' => '新窗口',
        'value' => '_blank',
        'style' => '<span class="label label-success">新窗口</span>',
    ];
    const DIALOG = [
        'label' => '弹窗打开',
        'value' => '_dialog',
        'style' => '<span class="label label-warning">弹窗打开</span>',
    ];
}
