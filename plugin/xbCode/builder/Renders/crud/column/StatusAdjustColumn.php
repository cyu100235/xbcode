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

use plugin\xbCode\builder\Components\Mapping;
use plugin\xbCode\builder\Components\DropdownButton;
use plugin\xbCode\builder\Components\Action\AjaxAction;
use plugin\xbCode\builder\Components\Table\TableColumn;

/**
 * 状态映射 + 快捷调整列
 *
 * 单元格内左侧按映射渲染状态标签，右侧紧贴一个下拉按钮，选择后立即提交保存并刷新表格。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
trait StatusAdjustColumn
{
    /**
     * 添加状态映射 + 快捷调整列
     * @param string $name 字段名
     * @param string $label 列标题
     * @param array $maps 状态映射，键为字段值，值为展示内容（支持 HTML）
     * @param array $options 快捷调整选项，amis 选项格式 `[['label' => '', 'value' => ''], ...]`
     * @param string $api 保存接口地址，留空时使用列表的 quickSaveItemApi
     * @param callable|array $option 列配置
     * @param array $config 扩展配置
     * - `buttonLabel` 下拉按钮文案，默认「调整」
     * - `gap` 标签与按钮间距，默认 4px
     * - `width` 列宽，默认不设置
     * - `reload` 保存成功后刷新的组件名，默认 crud
     * @return TableColumn
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addColumnStatusAdjust(
        string $name,
        string $label,
        array $maps,
        array $options,
        string $api = '',
        callable|array $option = [],
        array $config = []
    ) {
        // 未指定接口时沿用列表的快速保存接口
        if ($api === '') {
            $api = (string) $this->useCRUD()->getVariable('quickSaveItemApi');
        }
        /** @var TableColumn $component */
        $component = $this->useCustomColumn(TableColumn::class, $name, $label, $option);
        $component->textOverflow('default');
        $component->type('wrapper');
        // 单元格内部布局必须用 innerStyle：amis 会把 innerStyle 作为内部渲染器的 style
        $component->innerStyle([
            'display' => 'inline-flex',
            'flexDirection' => 'row',
            'flexWrap' => 'nowrap',
            'alignItems' => 'center',
            'justifyContent' => 'flex-start',
            'gap' => (string) ($config['gap'] ?? '0px'),
        ]);
        // 状态在左，调整按钮紧随其右（标签自带左右内边距，按钮再补 2px 即贴合）
        $body = [
            Mapping::make()
                ->name($name)
                ->map($maps)
                ->get(),
        ];
        // 无保存接口权限时只展示状态标签，不渲染调整入口
        if ($this->hasApiPermission($api)) {
            $body[] = $this->statusAdjustButton($name, $options, $api, $config);
        }
        $component->body($body);
        $component->width(150);
        return $component;
    }

    /**
     * 构建快捷调整下拉按钮
     * @param string $name 字段名
     * @param array $options 选项列表
     * @param string $api 保存接口
     * @param array $config 扩展配置
     * @return DropdownButton
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function statusAdjustButton(string $name, array $options, string $api, array $config = []): DropdownButton
    {
        $button = new DropdownButton;
        $button->label((string) ($config['buttonLabel'] ?? '调整'))
            ->level('link')
            ->size('sm')
            ->closeOnClick(true);
        // 收紧按钮自身左右留白，避免与状态标签之间出现过大空隙
        $button->style([
            'marginLeft' => '0',
            'paddingLeft' => '2px',
            'paddingRight' => '0',
        ]);
        $reload = (string) ($config['reload'] ?? 'crud');
        $buttons = [];
        foreach ($options as $item) {
            if (!is_array($item) || !isset($item['value'])) {
                continue;
            }
            $action = new AjaxAction;
            // 目标值放在 GET 参数中，避免被列表行数据里的旧值覆盖
            $action->label((string) ($item['label'] ?? $item['value']))
                ->level('link')
                ->api($api . '?id=${id}&' . $name . '=' . (string) $item['value'])
                ->reload($reload);
            $buttons[] = $action->get();
        }
        $button->buttons($buttons);
        return $button;
    }
}
