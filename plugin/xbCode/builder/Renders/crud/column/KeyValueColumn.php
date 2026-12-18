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
namespace plugin\xbCode\builder\Renders\crud\column;

use plugin\xbCode\builder\Components\Tpl;
use plugin\xbCode\builder\Components\Button;
use plugin\xbCode\builder\Components\Table\TableColumn;
use plugin\xbCode\builder\Components\Table\KeyValueLinkColumn;

/**
 * 键值列组件
 *
 * 把单元格内的多个字段组合成若干行「标签：值」，
 * 适用于「昵称/账号」「IP/编号」「今日值/累计值」这类同格多行展示。
 * 某一行配置了 `onEvent` / `link` 时，该行单独渲染为可点击行（点击只在该行生效），
 * 其余行保持纯展示，单元格本身不挂点击事件。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
trait KeyValueColumn
{
    /**
     * 添加键值列
     * @param string $name 列键名
     * @param string $label 列标题
     * @param array $items 行配置，每项渲染为一行
     * - `label` 行标签
     * - `field` 取值字段名（amis 变量名）
     * - `placeholder` 字段为空时的占位文本，默认 `-`
     * - `color` 整行文字颜色
     * - `style` 整行样式，数组或 CSS 字符串
     * - `valueStyle` 值文本样式，数组或 CSS 字符串
     * - `valueClass` 值文本类名
     * - `suffix` 值后面的附加内容，原样输出 HTML，可含 amis 表达式
     * - `tpl` 直接指定该行 HTML，设置后忽略上面几项
     * - `filter` 点击该行时回填筛选表单并提交查询，值形如 `['字段' => '取值']`，
     *   自动带上筛选表单ID，执行条件默认取本行 `field` 非空
     * - `link` 点击该行单页跳转
     * - `expression` 行级动作的执行条件表达式，留空时按 `field` 非空
     * - `onEvent` 该行的自定义 amis 事件（上面的便捷写法不满足时使用）
     * @param callable|array $option 列配置
     * @param array $tpl 容器配置
     * - `separator` 标签与值之间的分隔符，默认 `：`
     * - `className` 容器类名
     * - `style` 容器样式，数组或 CSS 字符串
     * @return KeyValueLinkColumn|TableColumn
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addColumnKeyValue(string $name, string $label, array $items, callable|array $option = [], array $tpl = [])
    {
        // 含行级动作时改由逐行组件拼装：动作只能挂在对应行上，
        // 整格不再生成点击事件，避免点空白处误触发跳转或筛选
        if ($this->hasKeyValueRowEvent($items)) {
            /** @var TableColumn */
            $component = $this->useCustomColumn(TableColumn::class, $name, $label, $option);
            $component->type('wrapper');
            $component->textOverflow('default');
            // 纵向排列，各行按单元格宽度铺满，行内动作的热区才能覆盖整行；
            // wrapper 默认带 cxd-Wrapper--md 的 padding（var(--gap-md)），表格单元格内需内联清零
            $wrapperStyle = [
                'display' => 'flex',
                'flex-direction' => 'column',
                'align-items' => 'stretch',
                'padding' => '0',
            ];
            if (isset($tpl['style']) && is_array($tpl['style'])) {
                $wrapperStyle = array_merge($wrapperStyle, $tpl['style']);
            }
            $component->style($wrapperStyle);
            $component->body($this->buildKeyValueRows($items, $tpl));
            return $component;
        }
        /** @var KeyValueLinkColumn|TableColumn */
        $component = $this->useCustomColumn(new KeyValueLinkColumn($this->getUrl()), $name, $label, $option);
        $component->tpl($this->buildKeyValueTpl($items, $tpl));
        return $component;
    }

    /**
     * 是否存在行级动作配置
     * @param array $items 行配置
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function hasKeyValueRowEvent(array $items): bool
    {
        foreach ($items as $item) {
            if ($this->buildKeyValueRowEvent((array) $item) !== null) {
                return true;
            }
        }
        return false;
    }

    /**
     * 构建逐行组件
     *
     * 普通行渲染为模板组件；配置了行级动作的行渲染为链接样式的按钮，
     * 按钮撑满整行宽度，使该行的空白处同样可点击。
     * @param array $items 行配置
     * @param array $tpl 容器配置
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function buildKeyValueRows(array $items, array $tpl = []): array
    {
        $separator = (string) ($tpl['separator'] ?? '：');
        $rows = [];
        foreach ($items as $item) {
            $item = (array) $item;
            $html = $this->buildKeyValueLine($item, $separator);
            $event = $this->buildKeyValueRowEvent($item);
            if ($event === null) {
                $rows[] = Tpl::make()->tpl($html);
                continue;
            }
            $button = new Button();
            $button->level('link');
            $button->block(true);
            $button->style([
                'padding' => '0',
                'text-align' => 'left',
            ]);
            $button->body([Tpl::make()->tpl($html)]);
            $button->onEvent($event);
            $rows[] = $button;
        }
        return $rows;
    }

    /**
     * 取行的点击事件配置
     *
     * 支持三种写法，优先级从高到低：
     * 1. `filter` 点击该行回填筛选表单并提交查询（最常用，只需写字段与取值）；
     * 2. `link` 点击该行单页跳转；
     * 3. `onEvent` 直接传 amis 事件，适合自定义动作。
     * @param array $item 行配置
     * @return array|null 无事件时返回 null
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function buildKeyValueRowEvent(array $item): ?array
    {
        if (!empty($item['filter']) && is_array($item['filter'])) {
            return $this->buildKeyValueFilterEvent($item);
        }
        $link = trim((string) ($item['link'] ?? ''));
        if ($link !== '') {
            return [
                'click' => [
                    'actions' => [
                        [
                            'actionType' => 'link',
                            'args' => ['link' => $link],
                        ],
                    ],
                ],
            ];
        }
        if (!empty($item['onEvent']) && is_array($item['onEvent'])) {
            return $item['onEvent'];
        }
        return null;
    }

    /**
     * 构建「回填筛选表单并提交查询」的点击事件
     *
     * 效果与手动填写筛选条件后点「查询」一致：
     * 先把 `filter` 的字段写进顶部筛选表单，再提交该表单刷新列表。
     * 执行条件默认取本行的 `field`（该字段为空时不执行），可用 `expression` 覆盖。
     * @param array $item 行配置
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function buildKeyValueFilterEvent(array $item): array
    {
        $filterId = $this->getFilterId();
        $expression = trim((string) ($item['expression'] ?? ''));
        if ($expression === '') {
            $field = trim((string) ($item['field'] ?? ''));
            $expression = $field === '' ? '' : '${' . $field . '}';
        }
        $setValue = [
            'actionType' => 'setValue',
            'componentId' => $filterId,
            'args' => [
                'value' => (array) $item['filter'],
            ],
        ];
        $submit = [
            'actionType' => 'submit',
            'componentId' => $filterId,
        ];
        if ($expression !== '') {
            $setValue['expression'] = $expression;
            $submit['expression'] = $expression;
        }
        return [
            'click' => [
                'actions' => [$setValue, $submit],
            ],
        ];
    }

    /**
     * 构建键值列模板
     * @param array $items 行配置
     * @param array $tpl 容器配置
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function buildKeyValueTpl(array $items, array $tpl = []): string
    {
        $separator = (string) ($tpl['separator'] ?? '：');
        $className = trim((string) ($tpl['className'] ?? ''));
        $attrs = ($className === '' ? '' : ' class="' . htmlspecialchars($className, ENT_QUOTES) . '"')
            . $this->buildKeyValueStyleAttr($tpl['style'] ?? '');
        $lines = '';
        foreach ($items as $item) {
            $lines .= $this->buildKeyValueLine((array) $item, $separator);
        }
        return '<div' . $attrs . '>' . $lines . '</div>';
    }

    /**
     * 构建单行「标签：值」
     * @param array $item 行配置
     * @param string $separator 标签与值之间的分隔符
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function buildKeyValueLine(array $item, string $separator): string
    {
        $rowStyle = $item['style'] ?? '';
        if (!empty($item['color'])) {
            $rowStyle = $this->mergeKeyValueCss($rowStyle, ['color' => (string) $item['color']]);
        }
        $rowAttrs = $this->buildKeyValueStyleAttr($rowStyle);
        // 直接指定 HTML 时原样输出，便于单行做特殊排版
        if (!empty($item['tpl'])) {
            return '<div' . $rowAttrs . '>' . (string) $item['tpl'] . '</div>';
        }
        $field = trim((string) ($item['field'] ?? ''));
        $placeholder = (string) ($item['placeholder'] ?? '-');
        $text = '';
        if ((string) ($item['label'] ?? '') !== '') {
            $text = htmlspecialchars((string) $item['label'] . $separator, ENT_QUOTES);
        }
        // 字段为空时展示占位文本，避免出现空白行
        $value = $field === ''
            ? htmlspecialchars($placeholder, ENT_QUOTES)
            : '${' . $field . ' ? ' . $field . ' : \'' . $this->escapeKeyValueText($placeholder) . '\'}';
        $valueClass = trim((string) ($item['valueClass'] ?? ''));
        $valueAttrs = ($valueClass === '' ? '' : ' class="' . htmlspecialchars($valueClass, ENT_QUOTES) . '"')
            . $this->buildKeyValueStyleAttr($item['valueStyle'] ?? '');
        // suffix 为原样输出的 HTML（可含 amis 表达式），用于在值后面追加补充信息
        $suffix = (string) ($item['suffix'] ?? '');
        return '<div' . $rowAttrs . '>' . $text . '<span' . $valueAttrs . '>' . $value . '</span>' . $suffix . '</div>';
    }

    /**
     * 构建 style 属性
     * @param mixed $style 样式数组或 CSS 字符串
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function buildKeyValueStyleAttr(mixed $style): string
    {
        $css = $this->toKeyValueCss($style);
        return $css === '' ? '' : ' style="' . htmlspecialchars($css, ENT_QUOTES) . '"';
    }

    /**
     * 追加样式到已有样式
     * @param mixed $style 原有样式，数组或 CSS 字符串
     * @param array $extra 追加样式
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function mergeKeyValueCss(mixed $style, array $extra): string
    {
        return $this->toKeyValueCss($style) . $this->toKeyValueCss($extra);
    }

    /**
     * 样式转 CSS 字符串
     * @param mixed $style 样式数组或 CSS 字符串
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function toKeyValueCss(mixed $style): string
    {
        if (is_string($style)) {
            $style = trim($style);
            return $style === '' ? '' : rtrim($style, ';') . ';';
        }
        if (!is_array($style)) {
            return '';
        }
        $css = '';
        foreach ($style as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $css .= $key . ': ' . $value . ';';
        }
        return $css;
    }

    /**
     * 转义 amis 表达式里的字符串字面量
     * @param string $text 原始文本
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function escapeKeyValueText(string $text): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $text);
    }
}
