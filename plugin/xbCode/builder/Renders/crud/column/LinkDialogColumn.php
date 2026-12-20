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
 * 取值跳转 + 弹窗操作列组件
 *
 * 在同一个单元格内左侧展示字段值并跳转明细页，右侧展示弹窗入口（如「调整」），
 * 用于「余额（跳转明细）+ 调整」「积分（跳转明细）+ 调整」一类内联操作列。
 * 基于内联行为列（InlineColumn）封装，外部无需再拼接 link / dialog 配置与样式。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
trait LinkDialogColumn
{
    /**
     * 添加取值跳转 + 弹窗操作列
     * @param string $name 列字段名
     * @param string $label 列标题
     * @param array $config 左侧跳转与右侧弹窗配置：
     * - `url` string 左侧取值跳转地址（必填）
     * - `field` string 左侧取值字段，默认使用列字段名
     * - `text` string 左侧展示文本，默认 `${field}`
     * - `back` bool 左侧跳转是否追加返回地址，默认 true
     * - `dialog_url` string 右侧弹窗地址（必填）
     * - `dialog_text` string 右侧入口文字，默认「调整」
     * - `dialog_title` string 弹窗标题
     * - `dialog_style` array|string 右侧入口文字样式，默认 `['font-size' => '12px', 'margin-left' => '8px']`
     * @param callable|array $option 列配置
     * @return TableColumn
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addColumnLinkDialog(string $name, string $label, array $config = [], callable|array $option = [])
    {
        $field = trim((string) ($config['field'] ?? ''));
        if ($field === '') {
            $field = $name;
        }
        $link = [
            'type' => 'link',
            'field' => $field,
            'url' => (string) ($config['url'] ?? ''),
            'back' => (bool) ($config['back'] ?? true),
        ];
        $text = trim((string) ($config['text'] ?? ''));
        if ($text !== '') {
            $link['text'] = $text;
        }
        $dialog = [
            'type' => 'dialog',
            'text' => (string) ($config['dialog_text'] ?? '调整'),
            'url' => (string) ($config['dialog_url'] ?? ''),
            'title' => (string) ($config['dialog_title'] ?? ''),
            'style' => $config['dialog_style'] ?? ['font-size' => '12px', 'margin-left' => '8px'],
        ];
        return $this->addColumnInline($name, $label, [$link, $dialog], $option);
    }
}
