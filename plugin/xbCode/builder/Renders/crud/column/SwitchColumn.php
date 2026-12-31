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

use plugin\xbCode\builder\Components\Mapping;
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
        [$quickEdit, $enumClass] = $this->parseColumnSwitchConfig($quickEdit);
        $config = [
            'type' => 'switch',
            'mode' => 'inline',
            'saveImmediately' => true,
            ...$quickEdit,
        ];
        // 无快捷保存权限时降级为只读状态标签
        if (!$this->hasApiPermission($this->resolveColumnEditApi($config))) {
            return $this->readonlyColumnSwitch($name, $label, $config, $enumClass);
        }
        /** @var TableColumn|AmisSwitch */
        $component = $this->useCustomColumn(AmisSwitch::class, $name, $label);
        $component->width(120);
        $component->align('center');
        $component->vAlign('middle');
        $component->quickEdit($config);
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
        [$quickEdit, $enumClass] = $this->parseColumnSwitchConfig($quickEdit);
        $config = [
            'type' => 'switch',
            'mode' => 'inline',
            'saveImmediately' => [
                'api' => $api,
            ],
            ...$quickEdit,
        ];
        // 无快捷保存权限时降级为只读状态标签
        if (!$this->hasApiPermission($this->resolveColumnEditApi($config))) {
            return $this->readonlyColumnSwitch($name, $label, $config, $enumClass);
        }
        /** @var TableColumn|AmisSwitch */
        $component = $this->useCustomColumn(AmisSwitch::class, $name, $label);
        $component->width(120);
        $component->align('center');
        $component->vAlign('middle');
        $component->quickEdit($config);
        return $component;
    }

    /**
     * 解析开关快捷编辑配置与枚举类名
     * @param array|string $quickEdit
     * @return array
     * @throws \Exception
     */
    protected function parseColumnSwitchConfig(array|string $quickEdit): array
    {
        if (!is_string($quickEdit)) {
            return [$quickEdit, ''];
        }
        if (!class_exists($quickEdit) || !is_callable([$quickEdit, 'switch'])) {
            throw new \Exception('开关枚举类不存在或未定义 switch() 方法：' . $quickEdit);
        }
        return [$quickEdit::switch(), $quickEdit];
    }

    /**
     * 构建无权限时的只读开关列
     * @param string $name 字段名称
     * @param string $label 列标题
     * @param array $config 开关快捷编辑配置
     * @param string $enumClass 枚举类名
     * @return TableColumn|Mapping
     */
    protected function readonlyColumnSwitch(string $name, string $label, array $config, string $enumClass = '')
    {
        $map = [];
        if ($enumClass !== '' && class_exists($enumClass) && is_callable([$enumClass, 'dict'])) {
            try {
                $map = $enumClass::dict();
            } catch (\Throwable $th) {
                $map = [];
            }
        }
        if (empty($map)) {
            $trueValue = $config['trueValue'] ?? true;
            $falseValue = $config['falseValue'] ?? false;
            $onText = (string) ($config['onText'] ?? '开启');
            $offText = (string) ($config['offText'] ?? '关闭');
            $map = [];
            $trueKey = $this->switchMapKey($trueValue);
            if ($trueKey !== '') {
                $map[$trueKey] = '<span class="label label-success">' . htmlspecialchars($onText, ENT_QUOTES) . '</span>';
            }
            $falseKey = $this->switchMapKey($falseValue);
            if ($falseKey !== '') {
                $map[$falseKey] = '<span class="label label-default">' . htmlspecialchars($offText, ENT_QUOTES) . '</span>';
            }
        }
        /** @var TableColumn|Mapping */
        $component = $this->useCustomColumn(Mapping::class, $name, $label);
        $component->width(120);
        $component->align('center');
        $component->vAlign('middle');
        $component->map($map);
        return $component;
    }

    /**
     * 开关映射键规范化
     * @param mixed $value
     * @return string
     */
    protected function switchMapKey(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value) || is_float($value) || is_string($value)) {
            return (string) $value;
        }
        return '';
    }
}
