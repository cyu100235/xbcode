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
namespace plugin\xbCode\builder\Renders\form\rows;

use plugin\xbCode\builder\Components\Form\OptionSelect;

/**
 * 图标描述下拉表单项
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
trait OptionSelectRow
{
    /**
     * 添加图标描述下拉选择组件
     *
     * 选项结构：['label' => ..., 'value' => ..., 'image' => ..., 'icon' => ..., 'description' => ...]
     * 前端展示为左侧图片/图标、右侧第一行名称、第二行描述。
     * @param string $field 字段名
     * @param string $title 标题
     * @param mixed $value 默认值
     * @param callable|array $option 扩展配置
     * @return OptionSelect
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addRowOptionSelect(string $field, string $title, mixed $value = '', callable|array $option = [])
    {
        /** @var OptionSelect */
        $component = $this->addRow(OptionSelect::class, $field, $title, $value, $option);
        return $component;
    }
}
