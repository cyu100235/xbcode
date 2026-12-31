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
use plugin\xbCode\builder\Components\Mapping;
use plugin\xbCode\builder\Components\Action\UrlAction;
use plugin\xbCode\builder\Components\Action\LinkAction;
use plugin\xbCode\builder\Components\Action\AjaxAction;
use plugin\xbCode\builder\Components\Action\CopyAction;
use plugin\xbCode\builder\Components\Table\TableColumn;
use plugin\xbCode\builder\Components\Action\DialogAction;

/**
 * 内联行为列组件
 *
 * 在一个单元格内并排展示若干「值 / 操作入口」，例如「余额（跳转明细）+ 调整（弹窗）」。
 * 单元格统一渲染为 wrapper，内部按注册顺序横排，可自定义布局样式。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
trait InlineColumn
{
    /**
     * 添加内联行为列
     * @param string $name 列键名
     * @param string $label 列标题
     * @param array $items 单元格内容，按顺序横向排列，每项为数组：
     * - `type` 内容类型：`link` 单页跳转、`dialog` 弹窗、`copy` 复制、`ajax` 请求、`url` 新页跳转、`tpl` 模板、`mapping` 映射标签、`component` 组件实例
     * - `field` 取值字段名（amis 变量名），`text` 未设置时展示该字段值
     * - `text` 展示文本，支持 amis 表达式，默认 `${field}`
     * - `content` 复制内容（`type=copy` 时使用，支持 `${field}` 表达式，未设置时取 `field` 字段值）
     * - `prefix` / `suffix` 展示文本前后缀
     * - `placeholder` 字段为空时的展示文本
     * - `url` 跳转 / 弹窗 / 请求地址
     * - `back` 单页跳转时是否追加返回地址，默认 false
     * - `title` 弹窗标题
     * - `size` 弹窗尺寸，默认 md
     * - `cancel_actions` 弹窗时是否隐藏底部操作按钮，默认 false
     * - `confirm` 请求前确认文案，设置后点击需二次确认
     * - `blank` 新页跳转是否新开标签页
     * - `class` 文本类名，默认按类型取（跳转/请求为 text-primary，弹窗为 text-info）
     * - `style` 文本样式，数组或 CSS 字符串
     * - `visibleOn` 可见条件表达式
     * - `disabledOn` 禁用条件表达式
     * - `disabledTip` 禁用提示文本
     * - `tpl` 类型为 `tpl` / `component` 时的内容
     * - `map` 类型为 `mapping` 时的映射表（键 => 展示内容，支持 HTML）
     * - `component` 直接指定渲染器实例
     * @param callable|array $option 列配置
     * @param array $wrapper 单元格容器配置
     * - `className` 容器类名
     * - `style` 容器样式，数组或 CSS 字符串
     * @return TableColumn
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addColumnInline(string $name, string $label, array $items, callable|array $option = [], array $wrapper = [])
    {
        /** @var TableColumn $component */
        $component = $this->useCustomColumn(TableColumn::class, $name, $label, $option);
        $component->textOverflow('default');
        $body = [];
        foreach ($items as $item) {
            $built = $this->buildInlineItem((array) $item);
            if ($built !== null) {
                $body[] = $built;
            }
        }
        $component->type('wrapper')->body($body);
        $className = trim((string) ($wrapper['className'] ?? ''));
        if ($className !== '') {
            $component->className($className);
        }
        // 容器样式沿用 amis 的 style 配置，数组与 CSS 字符串均可
        if (isset($wrapper['style']) && $wrapper['style'] !== '') {
            $component->style($wrapper['style']);
        }
        return $component;
    }

    /**
     * 添加模板内联列（单 type=tpl 组件，外部最少只需传 name / label / tpl）
     * @param string $name 列键名
     * @param string $label 列标题
     * @param string $tpl 模板内容
     * @param callable|array $option 列配置
     * @param array $wrapper 单元格容器配置
     * @return TableColumn
     */
    public function addColumnInlineTpl(string $name, string $label, string $tpl, callable|array $option = [], array $wrapper = []): TableColumn
    {
        return $this->addColumnInline($name, $label, [$this->inlineTpl($tpl)], $option, $wrapper);
    }

    /**
     * 添加「字段文本 + 复制按钮」内联列
     * 外部最少只需传 name / label，默认展示字段值并提供复制按钮，复制内容默认同字段值
     * @param string $name 列键名（同时作为展示字段）
     * @param string $label 列标题
     * @param string $content 复制内容，支持 ${field} 表达式，为空时复制当前字段值
     * @param string $text 复制按钮文字，默认「复制」
     * @param callable|array $option 列配置
     * @param array $wrapper 单元格容器配置
     * @return TableColumn
     */
    public function addColumnInlineCopy(string $name, string $label, string $content = '', string $text = '复制', callable|array $option = [], array $wrapper = []): TableColumn
    {
        $content = trim($content) !== '' ? $content : '${' . $name . '}';
        $wrapper = $wrapper ?: [
            'style' => [
                'display' => 'flex',
                'align-items' => 'center',
                'justify-content' => 'center',
                'gap' => '8px',
                'flex-wrap' => 'nowrap',
            ],
        ];
        $column = $this->addColumnInline($name, $label, [
            $this->inlineTpl('<span style="font-size:12px;white-space:nowrap;font-family:monospace;">${' . $name . '}</span>'),
            $this->inlineCopy($content, [
                'text' => $text,
                'class' => 'text-primary',
                'style' => [
                    'font-size' => '12px',
                    'white-space' => 'nowrap',
                    'margin-left' => '8px',
                ],
            ]),
        ], $option, $wrapper);
        return $column->align('center')->textOverflow('default');
    }

    /**
     * 添加映射标签内联列（单 type=mapping 组件）
     * @param string $name 列键名
     * @param string $label 列标题
     * @param array $map 映射表
     * @param callable|array $option 列配置
     * @param array $wrapper 单元格容器配置
     * @return TableColumn
     */
    public function addColumnInlineMapping(string $name, string $label, array $map, callable|array $option = [], array $wrapper = []): TableColumn
    {
        return $this->addColumnInline($name, $label, [$this->inlineMapping($name, $map)], $option, $wrapper);
    }

    /**
     * 添加弹窗内联列（单 type=dialog 组件）
     * 默认只读弹窗（隐藏底部按钮、标题取列标题、大尺寸），外部最少只需传 name / label / url
     * @param string $name 列键名
     * @param string $label 列标题
     * @param string $url 弹窗接口地址
     * @param string $text 入口文字，默认「查看」
     * @param array $dialog 弹窗配置（title / size / cancel_actions 等）
     * @param callable|array $option 列配置
     * @param array $wrapper 单元格容器配置
     * @return TableColumn
     */
    public function addColumnInlineDialog(string $name, string $label, string $url, string $text = '查看', array $dialog = [], callable|array $option = [], array $wrapper = []): TableColumn
    {
        $wrapper = $wrapper ?: [
            'style' => [
                'display' => 'flex',
                'align-items' => 'center',
                'justify-content' => 'center',
                'flex-wrap' => 'nowrap',
            ],
        ];
        $dialogOption = array_merge([
            'field' => $name,
            'text' => $text,
            'title' => $label,
            'size' => 'lg',
            'cancel_actions' => true,
        ], $dialog);
        return $this->addColumnInline($name, $label, [
            $this->inlineDialog($url, $dialogOption),
        ], $option, $wrapper)->align('center');
    }

    /**
     * 添加单页跳转内联列（单 type=link 组件）
     * @param string $name 列键名
     * @param string $label 列标题
     * @param string $url 跳转地址，为空时取当前字段值
     * @param callable|array $option 列配置
     * @param array $wrapper 单元格容器配置
     * @return TableColumn
     */
    public function addColumnInlineLink(string $name, string $label, string $url = '', callable|array $option = [], array $wrapper = []): TableColumn
    {
        $url = trim($url) !== '' ? $url : '${' . $name . '}';
        $wrapper = $wrapper ?: [
            'style' => [
                'display' => 'flex',
                'align-items' => 'center',
                'justify-content' => 'center',
                'flex-wrap' => 'nowrap',
            ],
        ];
        return $this->addColumnInline($name, $label, [$this->inlineLink($url)], $option, $wrapper)->align('center');
    }

    /**
     * 添加请求内联列（单 type=ajax 组件）
     * @param string $name 列键名
     * @param string $label 列标题
     * @param string $url 接口地址
     * @param string $text 入口文字，默认「操作」
     * @param callable|array $option 列配置
     * @param array $wrapper 单元格容器配置
     * @return TableColumn
     */
    public function addColumnInlineAjax(string $name, string $label, string $url, string $text = '操作', callable|array $option = [], array $wrapper = []): TableColumn
    {
        $wrapper = $wrapper ?: [
            'style' => [
                'display' => 'flex',
                'align-items' => 'center',
                'justify-content' => 'center',
                'flex-wrap' => 'nowrap',
            ],
        ];
        return $this->addColumnInline($name, $label, [$this->inlineAjax($url, ['text' => $text])], $option, $wrapper)->align('center');
    }

    /**
     * 添加新页跳转内联列（单 type=url 组件）
     * @param string $name 列键名
     * @param string $label 列标题
     * @param string $url 跳转地址
     * @param string $text 入口文字，默认「打开」
     * @param callable|array $option 列配置
     * @param array $wrapper 单元格容器配置
     * @return TableColumn
     */
    public function addColumnInlineUrl(string $name, string $label, string $url, string $text = '打开', callable|array $option = [], array $wrapper = []): TableColumn
    {
        $wrapper = $wrapper ?: [
            'style' => [
                'display' => 'flex',
                'align-items' => 'center',
                'justify-content' => 'center',
                'flex-wrap' => 'nowrap',
            ],
        ];
        return $this->addColumnInline($name, $label, [$this->inlineUrl($url, ['text' => $text])], $option, $wrapper)->align('center');
    }

    /**
     * 添加自定义组件内联列（单 type=component 组件）
     * @param string $name 列键名
     * @param string $label 列标题
     * @param mixed $component 渲染器组件实例
     * @param callable|array $option 列配置
     * @param array $wrapper 单元格容器配置
     * @return TableColumn
     */
    public function addColumnInlineComponent(string $name, string $label, mixed $component, callable|array $option = [], array $wrapper = []): TableColumn
    {
        return $this->addColumnInline($name, $label, [$this->inlineComponent($component)], $option, $wrapper);
    }

    /**
     * 构造模板内联项（type=tpl）
     * @param string $tpl 模板内容，支持 ${field} 表达式
     * @param array $option 其它项配置（如 style / class）
     * @return array
     */
    public function inlineTpl(string $tpl, array $option = []): array
    {
        return array_merge($option, [
            'type' => 'tpl',
            'tpl' => $tpl,
        ]);
    }

    /**
     * 构造映射标签内联项（type=mapping）
     * @param string $field 映射取值字段
     * @param array $map 映射表（键 => 展示内容）
     * @param array $option 其它项配置
     * @return array
     */
    public function inlineMapping(string $field, array $map, array $option = []): array
    {
        return array_merge($option, [
            'type' => 'mapping',
            'field' => $field,
            'map' => $map,
        ]);
    }

    /**
     * 构造复制内联项（type=copy）
     * @param string $content 复制内容，支持 ${field} 表达式
     * @param array $option 其它项配置（如 text / class / style）
     * @return array
     */
    public function inlineCopy(string $content, array $option = []): array
    {
        return array_merge($option, [
            'type' => 'copy',
            'content' => $content,
        ]);
    }

    /**
     * 构造单页跳转内联项（type=link）
     * @param string $url 跳转地址，支持 ${field} 表达式
     * @param array $option 其它项配置（如 field / text / back / style）
     * @return array
     */
    public function inlineLink(string $url = '', array $option = []): array
    {
        return array_merge($option, [
            'type' => 'link',
            'url' => $url,
        ]);
    }

    /**
     * 构造弹窗内联项（type=dialog）
     * @param string $url 弹窗接口地址，支持 ${field} 表达式
     * @param array $option 其它项配置（如 text / title / size / cancel_actions / style）
     * @return array
     */
    public function inlineDialog(string $url, array $option = []): array
    {
        return array_merge($option, [
            'type' => 'dialog',
            'url' => $url,
        ]);
    }

    /**
     * 构造请求内联项（type=ajax）
     * @param string $url 接口地址
     * @param array $option 其它项配置（如 text / confirm / title / style）
     * @return array
     */
    public function inlineAjax(string $url, array $option = []): array
    {
        return array_merge($option, [
            'type' => 'ajax',
            'url' => $url,
        ]);
    }

    /**
     * 构造新页跳转内联项（type=url）
     * @param string $url 跳转地址
     * @param array $option 其它项配置（如 text / blank / style）
     * @return array
     */
    public function inlineUrl(string $url, array $option = []): array
    {
        return array_merge($option, [
            'type' => 'url',
            'url' => $url,
        ]);
    }

    /**
     * 构造自定义组件内联项（type=component）
     * @param mixed $component 渲染器组件实例
     * @return array
     */
    public function inlineComponent(mixed $component): array
    {
        return [
            'type' => 'component',
            'component' => $component,
        ];
    }

    /**
     * 构建单元格内的单个内容
     * @param array $item 内容配置
     * @return mixed
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function buildInlineItem(array $item)
    {
        $type = (string) ($item['type'] ?? 'link');
        if ($type === 'component') {
            return $item['component'] ?? null;
        }
        if ($type === 'tpl') {
            return Tpl::make()->tpl((string) ($item['tpl'] ?? ''));
        }
        // 映射标签：按字段值渲染对应 HTML 标签，可与操作入口并排展示
        if ($type === 'mapping') {
            $field = trim((string) ($item['field'] ?? ''));
            $mapping = Mapping::make()->map((array) ($item['map'] ?? []));
            if ($field !== '') {
                $mapping->name($field)->value('${' . $field . '}');
            }
            return $mapping;
        }
        // 弹窗 / 请求 / 跳转操作需具备对应接口权限，无权限时不渲染该入口
        if (in_array($type, ['dialog', 'ajax', 'url'], true)) {
            $url = (string) ($item['url'] ?? '');
            if ($url !== '' && !$this->hasApiPermission($url)) {
                return null;
            }
        }
        $body = [$this->inlineTextTpl($item, $type)];
        switch ($type) {
            case 'dialog':
                $action = new DialogAction();
                // 未指定标题/尺寸时沿用弹窗组件的默认值
                $dialogOption = array_filter([
                    'title' => (string) ($item['title'] ?? ''),
                    'size' => (string) ($item['size'] ?? ''),
                ]);
                // 按钮文本优先取 label，未设置时用展示文本
                $label = (string) ($item['label'] ?? $item['text'] ?? '');
                $action->dialogModel('GET:' . (string) ($item['url'] ?? ''), $label, $dialogOption);
                // 覆盖 dialogModel 内的主按钮样式，保持与列表内其它入口一致的链接样式
                $action->level('link')->actionType('dialog');
                // 只读查看弹窗可隐藏底部确认 / 取消操作按钮
                if (!empty($item['cancel_actions'])) {
                    $action->cancelActions();
                }
                $action->body($body);
                return $this->applyInlineActionOption($action, $item);
            case 'copy':
                $action = new CopyAction();
                $action->level('link');
                $content = trim((string) ($item['content'] ?? ''));
                if ($content === '') {
                    $copyField = trim((string) ($item['field'] ?? ''));
                    $content = $copyField !== '' ? '${' . $copyField . '}' : '';
                }
                $action->content($content);
                $action->body($body);
                return $this->applyInlineActionOption($action, $item);
            case 'ajax':
                $action = new AjaxAction();
                $action->level('link');
                $action->api((string) ($item['url'] ?? ''));
                if (!empty($item['confirm'])) {
                    $action->confirmTitle((string) ($item['title'] ?? '温馨提示'));
                    $action->confirmText((string) $item['confirm']);
                }
                $action->body($body);
                return $this->applyInlineActionOption($action, $item);
            case 'url':
                $action = new UrlAction();
                $action->level('link');
                $action->url((string) ($item['url'] ?? ''));
                if (!empty($item['blank'])) {
                    $action->blank(true);
                }
                $action->body($body);
                return $this->applyInlineActionOption($action, $item);
            case 'link':
            default:
                $action = new LinkAction($this->getUrl());
                $action->level('link');
                $action->body($body);
                $action->link((string) ($item['url'] ?? '${' . (string) ($item['field'] ?? '') . '}'));
                // 单页跳转按需追加返回当前列表的地址
                if (!empty($item['back'])) {
                    $action->isBack();
                }
                return $this->applyInlineActionOption($action, $item);
        }
    }

    /**
     * 应用内联操作的通用显隐 / 禁用配置
     * @param mixed $action 操作组件
     * @param array $item 内容配置
     * @return mixed
     * @copyright 贵州云铺网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function applyInlineActionOption(mixed $action, array $item): mixed
    {
        if (!empty($item['visibleOn'])) {
            $action->visibleOn((string) $item['visibleOn']);
        }
        if (!empty($item['disabledOn'])) {
            $action->disabledOn((string) $item['disabledOn']);
        }
        if (!empty($item['disabledTip'])) {
            $action->disabledTip((string) $item['disabledTip']);
        }
        return $action;
    }

    /**
     * 构建单元格内的文本模板
     * @param array $item 内容配置
     * @param string $type 内容类型
     * @return Tpl
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function inlineTextTpl(array $item, string $type): Tpl
    {
        $field = trim((string) ($item['field'] ?? ''));
        $text = (string) ($item['text'] ?? '');
        if ($text === '') {
            $text = $field === '' ? '' : '${' . $field . '}';
            // 配置了占位文本时，字段为空展示占位文本
            if ($field !== '' && isset($item['placeholder'])) {
                $text = '${' . $field . ' ? ' . $field . ' : \'' . $this->escapeInlineText((string) $item['placeholder']) . '\'}';
            }
        }
        $text = $this->inlineTextHtml((string) ($item['prefix'] ?? ''))
            . $text
            . $this->inlineTextHtml((string) ($item['suffix'] ?? ''));
        $className = trim((string) ($item['class'] ?? ($type === 'dialog' ? 'text-info' : 'text-primary')));
        $attrs = ($className === '' ? '' : ' class="' . $className . ' cursor-pointer"')
            . $this->inlineStyleAttr($item['style'] ?? ['font-size' => '12px']);
        return Tpl::make()->tpl('<span' . $attrs . '>' . $text . '</span>');
    }

    /**
     * 构建 style 属性
     * @param mixed $style 样式数组或 CSS 字符串
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function inlineStyleAttr(mixed $style): string
    {
        $css = $this->inlineCss($style);
        return $css === '' ? '' : ' style="' . htmlspecialchars($css, ENT_QUOTES) . '"';
    }

    /**
     * 样式转 CSS 字符串
     * @param mixed $style 样式数组或 CSS 字符串
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function inlineCss(mixed $style): string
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
     * 转义展示文本
     * @param string $text 原始文本
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function inlineTextHtml(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES);
    }

    /**
     * 转义 amis 表达式里的字符串字面量
     * @param string $text 原始文本
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function escapeInlineText(string $text): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $text);
    }
}
