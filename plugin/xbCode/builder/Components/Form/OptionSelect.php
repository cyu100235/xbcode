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
namespace plugin\xbCode\builder\Components\Form;

/**
 * 图标描述下拉选择器
 *
 * 继承下拉选择器全部能力，选项在 label / value 基础上支持 image（图片地址）、icon、iconType、description，
 * 前端由 xb-option-select 渲染为「左侧图片/图标 + 右侧名称/描述」的双行结构。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class OptionSelect extends Select
{
    /**
     * 组件类型
     * @var string
     */
    public string $type = 'xb-option-select';
}
