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

use plugin\xbCode\builder\Components\Form\AmisSwitch;
use plugin\xbCode\builder\Components\Table\TableColumn;

/**
 * 开关列
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
trait SwitchColumn
{
    /**
     * 添加开关列
     * @param string $name 字段名称
     * @param string $label 标签名称
     * @param array|string $quickEdit 保存API配置，支持直接传入枚举类名（自动调用其 switch() 方法）
     * - `onText` 开启时文本
     * - `offText` 关闭时文本
     * - `falseValue` 关闭时值
     * - `trueValue` 开启时值
     * - `mode` 显示模式，默认为`inline`
     * - `saveImmediately` 是否立即保存，默认为`true`，可以配置API地址
     * @throws \Exception
     * @return TableColumn|AmisSwitch
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addColumnSwitch(string $name, string $label, array|string $quickEdit = [])
    {
        if (empty($this->useCRUD()->quickSaveItemApi)) {
            throw new \Exception('请先设置【quickSaveItemApi】接口地址');
        }
        if (is_string($quickEdit)) {
            if (!class_exists($quickEdit) || !is_callable([$quickEdit, 'switch'])) {
                throw new \Exception('开关枚举类不存在或未定义 switch() 方法：' . $quickEdit);
            }
            $quickEdit = $quickEdit::switch();
        }
        /** @var TableColumn|AmisSwitch */
        $component = $this->useCustomColumn(AmisSwitch::class, $name, $label);
        $component->width(120);
        $component->align('center');
        $component->vAlign('middle');
        $component->quickEdit([
            'type' => 'switch',
            'mode' => 'inline',
            'saveImmediately' => true,
            ...$quickEdit,
        ]);
        return $component;
    }

    /**
     * 添加开关列
     * @param string $name
     * @param string $label
     * @param string $api
     * @param array|string $quickEdit 保存API配置，支持直接传入枚举类名（自动调用其 switch() 方法）
     * - `onText` 开启时文本
     * - `offText` 关闭时文本
     * - `falseValue` 关闭时值
     * - `trueValue` 开启时值
     * - `mode` 显示模式，默认为`inline`
     * @throws \Exception
     * @return AmisSwitch|TableColumn
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addColumnSwitchApi(string $name, string $label, string $api, array|string $quickEdit = [])
    {
        if (is_string($quickEdit)) {
            if (!class_exists($quickEdit) || !is_callable([$quickEdit, 'switch'])) {
                throw new \Exception('开关枚举类不存在或未定义 switch() 方法：' . $quickEdit);
            }
            $quickEdit = $quickEdit::switch();
        }
        /** @var TableColumn|AmisSwitch */
        $component = $this->useCustomColumn(AmisSwitch::class, $name, $label);
        $component->width(120);
        $component->align('center');
        $component->vAlign('middle');
        $component->quickEdit([
            'type' => 'switch',
            'mode' => 'inline',
            'saveImmediately' => [
                'api' => $api,
            ],
            ...$quickEdit,
        ]);
        return $component;
    }
}
