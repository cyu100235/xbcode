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
 * 多图预览列组件
 *
 * 在同一个单元格内展示多个图片字段的缩略图（每张图片仅渲染 40×40 图片本身，
 * 无内外边距），点击任意图片可放大并切换查看全部图片；
 * 实际渲染由前端 amis 组件 xb-photo-preview 完成。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
trait PhotoPreviewColumn
{
    /**
     * 添加多图预览列
     * @param string $name 列字段名
     * @param string $label 列标题
     * @param array $fields 图片字段与图片标题映射：
     * - 关联数组：`字段名 => 图片标题`，如 `['id_card_front' => '正面']`
     * - 索引数组：仅字段名
     * @param callable|array $option 列配置：
     * - 数组：按列属性批量设置，如 `['width' => 100, 'align' => 'center']`
     * - 回调：`function (TableColumn $column) {}`
     * @return TableColumn
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addColumnPhotoPreview(string $name, string $label, array $fields = [], callable|array $option = [])
    {
        $images = [];
        foreach ($fields as $field => $caption) {
            // 支持纯字段名数组写法
            if (is_int($field)) {
                $field = (string) $caption;
                $caption = '';
            }
            $field = trim((string) $field);
            if ($field === '') {
                continue;
            }
            $images[] = [
                'field' => $field,
                'label' => trim((string) $caption),
            ];
        }
        // 未传入字段映射时，按列字段名展示单张图片
        if (!$images) {
            $field = trim($name);
            if ($field !== '') {
                $images[] = ['field' => $field, 'label' => ''];
            }
        }
        /** @var TableColumn $component */
        $component = $this->useCustomColumn(TableColumn::class, $name, $label, $option);
        // 单元格由前端自定义组件统一渲染多张图片并支持图片集预览
        $component->type('xb-photo-preview');
        $component->textOverflow('default');
        $component->setVariable('fields', $images);
        if (!$component->getVariable('align')) {
            $component->align('center');
        }
        if (!$component->getVariable('vAlign')) {
            $component->vAlign('middle');
        }
        return $component;
    }
}
