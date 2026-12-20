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
 * 多行信息列组件
 *
 * 将「所属 / 抽成」「IP / 编号」「今日 / 总共」这类同格多行信息用更简短的方式声明：
 * 第三参数支持字符串模板、`标签 => 字段` 简写以及普通行配置，减少逐行嵌套数组传参。
 * 底层复用键值列（KeyValueColumn），支持行级筛选 / 跳转与整格跳转。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
trait InfoColumn
{
    /**
     * 添加多行信息列
     * @param string $name 列键名
     * @param string $label 列标题
     * @param array|string $lines 行内容：
     * - 字符串：直接作为 HTML 模板展示（效果同 addColumnTpl）
     * - 字符串键：`标签 => 字段名` 简写为一行「标签：值」，值为数组时按行配置处理并自动补标签
     * - 整数键：字符串按 HTML 模板行处理，数组按完整行配置（见 addColumnKeyValue）处理
     * @param callable|array $option 列配置
     * @param array $config 容器与整列配置：
     * - `separator` string 标签与值分隔符，默认 `：`
     * - `placeholder` string 未单独配置 placeholder 的字段行统一占位文本
     * - `className` string 容器类名
     * - `style` array|string 容器样式
     * - `link` string 整格点击单页跳转地址（存在行级动作时不生效）
     * - `back` bool 整格跳转是否追加返回地址，默认 false
     * @return TableColumn
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addColumnInfo(string $name, string $label, array|string $lines = [], callable|array $option = [], array $config = [])
    {
        $items = $this->normalizeInfoLines($lines, $config);
        $tpl = [];
        foreach (['separator', 'className', 'style'] as $key) {
            if (array_key_exists($key, $config)) {
                $tpl[$key] = $config[$key];
            }
        }
        $link = trim((string) ($config['link'] ?? ''));
        if ($link !== '') {
            $tpl['style'] = $this->withInfoCursorStyle($tpl['style'] ?? '');
        }
        $component = $this->addColumnKeyValue($name, $label, $items, $option, $tpl);
        // 存在行级动作时底层返回普通列容器，整格跳转不适用
        if ($link !== '' && method_exists($component, 'link')) {
            $component->link($link);
            if (!empty($config['back'])) {
                $component->isBack();
            }
        }
        return $component;
    }

    /**
     * 将简写行内容规范为键值列的行配置
     * @param array|string $lines 行内容
     * @param array $config 容器与整列配置
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function normalizeInfoLines(array|string $lines, array $config = []): array
    {
        if (is_string($lines)) {
            return [['tpl' => $lines]];
        }
        $items = [];
        foreach ($lines as $key => $value) {
            if (is_int($key)) {
                if (is_string($value)) {
                    if (trim($value) !== '') {
                        $items[] = ['tpl' => $value];
                    }
                    continue;
                }
                if (is_array($value)) {
                    $items[] = $value;
                }
                continue;
            }
            $itemLabel = trim((string) $key);
            if (is_string($value)) {
                $items[] = [
                    'label' => $itemLabel,
                    'field' => trim($value),
                ];
                continue;
            }
            if (is_array($value)) {
                if ($itemLabel !== '' && !isset($value['label'])) {
                    $value['label'] = $itemLabel;
                }
                $items[] = $value;
            }
        }
        // 统一占位文本：仅作用于未单独配置且非模板的字段行
        if (array_key_exists('placeholder', $config)) {
            $placeholder = (string) $config['placeholder'];
            foreach ($items as &$item) {
                if (empty($item['tpl']) && trim((string) ($item['field'] ?? '')) !== '' && !array_key_exists('placeholder', $item)) {
                    $item['placeholder'] = $placeholder;
                }
            }
            unset($item);
        }
        return $items;
    }

    /**
     * 为整格跳转追加手型指针样式
     * @param mixed $style 原有样式，数组或 CSS 字符串
     * @return mixed
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function withInfoCursorStyle(mixed $style): mixed
    {
        if (is_array($style)) {
            if (!isset($style['cursor'])) {
                $style['cursor'] = 'pointer';
            }
            return $style;
        }
        if (is_string($style)) {
            $style = trim($style);
            if (stripos($style, 'cursor') === false) {
                $style = rtrim($style, ';');
                return ($style === '' ? '' : $style . ';') . 'cursor: pointer;';
            }
            return $style;
        }
        return ['cursor' => 'pointer'];
    }
}
