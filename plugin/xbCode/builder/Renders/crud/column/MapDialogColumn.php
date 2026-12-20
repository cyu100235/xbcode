<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\builder\Renders\crud\column;

use plugin\xbCode\builder\Components\Table\TableColumn;

/**
 * 映射标签 + 弹窗入口列组件
 *
 * 在同一个单元格内左侧按映射表展示标签，右侧展示弹窗查看文字入口，
 * 用于「状态标签 + 查看详情」一类只读展示列，外层自动包裹居中横排容器。
 * 基于内联行为列（InlineColumn）封装，外部无需再拼接 mapping / dialog 配置与样式。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
trait MapDialogColumn
{
    /**
     * 添加「映射标签 + 弹窗入口」列
     * @param string $name 列字段名
     * @param string $label 列标题
     * @param array $map 映射关系（键 => 展示内容，支持 HTML）
     * @param array $option 列与弹窗配置：
     * - `url` string 弹窗内容地址（必填）
     * - `text` string 右侧入口文字，默认「查看」
     * - `title` string 弹窗标题
     * - `size` string 弹窗尺寸，默认 md
     * - `field` string 左侧映射取值字段，默认使用列字段名
     * - `cancel_actions` bool 是否隐藏弹窗底部操作按钮，默认 true
     * - `visibleOn` string 入口可见条件表达式
     * - `disabledOn` string 入口禁用条件表达式
     * - `disabledTip` string 入口禁用提示文本
     * - `style` array|string 入口文字样式
     * - `wrapper_style` array|string 覆盖外层容器样式
     * @return TableColumn
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addColumnMapDialog(string $name, string $label, array $map, array $option = [])
    {
        // 右侧弹窗入口：只读查看场景默认隐藏弹窗底部确认 / 取消按钮
        $action = [
            'type' => 'dialog',
            'text' => (string) ($option['text'] ?? '查看'),
            'url' => (string) ($option['url'] ?? ''),
            'title' => (string) ($option['title'] ?? ''),
            'cancel_actions' => (bool) ($option['cancel_actions'] ?? true),
        ];
        foreach (['size', 'visibleOn', 'disabledOn', 'disabledTip', 'style'] as $key) {
            if (isset($option[$key]) && $option[$key] !== '') {
                $action[$key] = $option[$key];
            }
        }
        // 左标签右操作入口，同格内联居中横排，避免按钮被挤到下一行
        $wrapper = [
            'style' => [
                'display' => 'flex',
                'align-items' => 'center',
                'justify-content' => 'center',
                'gap' => '6px',
                'flex-wrap' => 'nowrap',
            ],
        ];
        if (isset($option['wrapper_style']) && $option['wrapper_style'] !== '') {
            $wrapper['style'] = $option['wrapper_style'];
        }
        return $this->addColumnInline($name, $label, [
            [
                'type' => 'mapping',
                'field' => (string) ($option['field'] ?? $name),
                'map' => $map,
            ],
            $action,
        ], [], $wrapper);
    }
}
