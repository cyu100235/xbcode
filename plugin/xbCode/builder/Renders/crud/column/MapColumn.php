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
use plugin\xbCode\builder\Components\Table\TableColumn;

/**
 * 映射列组件
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
trait MapColumn
{
    /**
     * 添加映射列
     * @param string $name 字段名称
     * @param string $label 列标签
     * @param array|string $mapping 映射关系，支持直接传入枚举类名（自动调用其 dict() 方法）
     * - `key` 映射键名
     * - `value` 映射数据（支持HTML）
     * @param callable|array $option
     * @throws \Exception
     * @return TableColumn|Mapping
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addColumnMap(string $name, string $label, array|string $mapping, callable|array $option = [])
    {
        if (is_string($mapping)) {
            if (!class_exists($mapping) || !is_callable([$mapping, 'dict'])) {
                throw new \Exception('映射枚举类不存在或未定义 dict() 方法：' . $mapping);
            }
            $mapping = $mapping::dict();
        }
        /** @var TableColumn|Mapping */
        $component = $this->useCustomColumn(Mapping::class, $name, $label, $option);
        $component->map($mapping);
        $component->align('center');
        $component->vAlign('middle');
        return $component;
    }
}
