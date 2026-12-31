<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\slot;

use plugin\xbCode\builder\Renders\XbForm;

/**
 * 表单行插槽上下文
 *
 * 供任意表单页面开放扩展能力：宿主用 Slot::dispatch($slot, new FormContext($builder, $data)) 派发，
 * 其他插件通过 Slot::listen($slot, $target, [Handler::class, 'method'], $after) 注册监听器，
 * 回调内用 addRowGrid() / addRow() 向表单追加自己的行。
 *
 * 支持按位置插入：$target 传表单已有行的字段名（可以是注册在后的其他插件追加行的字段名），
 * $after 为 true 插到该行之后、false 插到该行之前；$target 传空字符串时追加到末尾。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class FormContext
{
    /**
     * 表单构建器
     * @var XbForm
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected XbForm $builder;

    /**
     * 组件构建器（仅用于创建组件实例，避免组件提前写入正式表单行）
     * @var XbForm
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected XbForm $componentBuilder;

    /**
     * 随上下文传递的业务数据（由宿主传入，供监听器读取）
     * @var mixed
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected mixed $data;

    /**
     * 待渲染的行集合
     *
     * 每行结构：id（行唯一标识）、type（grid / component）、components 或 component、anchors（字段名列表）
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected array $rows = [];

    /**
     * 待重定位的插槽行批次
     *
     * 目标行可能由注册在后的监听器创建（跨插件前向引用），此时先暂存该批次，
     * 待所有监听器执行完毕后由 flushSlotColumns() 统一重定位。
     * @var array<int, array{rows:array, target:string, after:bool}>
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected array $pendingSlotRows = [];

    /**
     * 各目标行上已插入的插槽行锚点（目标字段 => 前/后方向最后插入的行ID）
     * @var array<string, array{after: int|null, before: int|null}>
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected array $slotAnchors = [];

    /**
     * 行自增编号
     * @var int
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected int $rowIncrement = 0;

    /**
     * 构造函数
     * @param XbForm $builder 表单构建器
     * @param mixed $data 随上下文传递的业务数据
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function __construct(XbForm $builder, mixed $data = null)
    {
        $this->builder = $builder;
        $this->componentBuilder = new XbForm();
        $this->data = $data;
    }

    /**
     * 获取表单构建器
     * @return XbForm
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function builder(): XbForm
    {
        return $this->builder;
    }

    /**
     * 获取随上下文传递的业务数据
     * @return mixed
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function data(): mixed
    {
        return $this->data;
    }

    /**
     * 创建静态文本组件（需配合 addRowGrid / addRow 使用）
     * @param string $field 字段名
     * @param string $title 标题
     * @param mixed $value 展示值
     * @return mixed
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addRowStatic(string $field, string $title, mixed $value = ''): mixed
    {
        return $this->componentBuilder->addRowStatic($field, $title, $value);
    }

    /**
     * 创建图片组件（需配合 addRowGrid / addRow 使用）
     * @param string $field 字段名
     * @param string $title 标题
     * @param mixed $value 图片地址
     * @return mixed
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addRowImage(string $field, string $title, mixed $value = ''): mixed
    {
        return $this->componentBuilder->addRowImage($field, $title, $value);
    }

    /**
     * 追加一行栅格组件（多个字段并排展示）
     * @param array $components 行内组件列表
     * @return static
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addRowGrid(array $components): static
    {
        $components = array_values($components);
        $this->appendRow([
            'type' => 'grid',
            'components' => $components,
        ], $this->collectAnchors($components));
        return $this;
    }

    /**
     * 追加一行单个组件（独占一行展示）
     * @param mixed $component 表单组件
     * @return static
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function addRow(mixed $component): static
    {
        $this->appendRow([
            'type' => 'component',
            'component' => $component,
        ], $this->collectAnchors([$component]));
        return $this;
    }

    /**
     * 获取当前行数量（供插槽定位使用）
     * @return int
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function getSlotColumnCount(): int
    {
        return count($this->rows);
    }

    /**
     * 将插槽回调追加的行移动到目标行前/后
     *
     * 目标行若尚未创建（可能由注册在后的监听器创建），则暂存本批次，
     * 待所有监听器执行完毕后由 flushSlotColumns() 统一重定位。
     * @param int $addedFrom 插槽回调执行前的行数量
     * @param string $target 目标行字段名，找不到对应行时追加到末尾
     * @param bool $after 是否插入到目标行之后
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function applySlotColumn(int $addedFrom, string $target, bool $after): void
    {
        if ($addedFrom >= count($this->rows)) {
            return;
        }
        // 取出本次回调追加的行
        $added = array_splice($this->rows, $addedFrom);
        // 定位目标行
        $index = $this->findRowIndex($target);
        if ($index === null) {
            // 目标行暂不存在，先暂存批次等待后续监听器补齐目标行
            $this->pendingSlotRows[] = [
                'rows' => $added,
                'target' => $target,
                'after' => $after,
            ];
            // 暂存期间先按追加顺序放在末尾，避免丢失行
            $this->rows = array_merge($this->rows, $added);
            return;
        }
        $position = $this->resolveSlotPosition($target, $after, $index);
        array_splice($this->rows, $position, 0, $added);
        $this->rememberSlotAnchor($target, $after, $added);
    }

    /**
     * 落定所有暂存的插槽行批次
     *
     * 在所有插槽监听器执行完毕后调用：此时其他插件注册的行均已创建，
     * 暂存批次可正确重定位到目标行前/后；目标行仍不存在则保留在末尾。
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function flushSlotColumns(): void
    {
        if (empty($this->pendingSlotRows)) {
            return;
        }
        $pending = array_values($this->pendingSlotRows);
        $this->pendingSlotRows = [];
        // 按行标识摘除所有暂存行，再按注册顺序依次重定位到目标行前/后
        $stashedIds = [];
        foreach ($pending as $item) {
            foreach ($item['rows'] as $row) {
                $stashedIds[] = $row['id'];
            }
        }
        $this->rows = array_values(array_filter($this->rows, function ($row) use ($stashedIds) {
            return !in_array($row['id'], $stashedIds, true);
        }));
        foreach ($pending as $item) {
            $index = $this->findRowIndex($item['target']);
            if ($index === null) {
                $this->rows = array_merge($this->rows, $item['rows']);
                continue;
            }
            $position = $this->resolveSlotPosition($item['target'], $item['after'], $index);
            array_splice($this->rows, $position, 0, $item['rows']);
            $this->rememberSlotAnchor($item['target'], $item['after'], $item['rows']);
        }
    }

    /**
     * 将排好顺序的行渲染到表单构建器
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function render(): void
    {
        foreach ($this->rows as $row) {
            if (($row['type'] ?? '') === 'grid') {
                $this->builder->addRowGrid($row['components']);
            } else {
                $this->builder->addRowRenderComponent($row['component']);
            }
        }
        $this->rows = [];
    }

    /**
     * 追加一行到待渲染集合
     * @param array $row 行结构
     * @param array $anchors 字段名列表
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function appendRow(array $row, array $anchors): void
    {
        $row['id'] = ++$this->rowIncrement;
        $row['anchors'] = array_values(array_unique($anchors));
        $this->rows[] = $row;
    }

    /**
     * 提取行内组件的字段名作为定位锚点
     * @param array $components 组件列表
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function collectAnchors(array $components): array
    {
        $anchors = [];
        foreach ($components as $component) {
            if (is_object($component) && method_exists($component, 'getVariable')) {
                $name = (string) $component->getVariable('name');
                if ($name !== '') {
                    $anchors[] = $name;
                }
            } elseif (is_array($component)) {
                $name = (string) ($component['name'] ?? '');
                if ($name !== '') {
                    $anchors[] = $name;
                }
            }
        }
        return $anchors;
    }

    /**
     * 查找指定字段名所在行的下标
     * @param string $field 字段名
     * @return int|null 未找到返回 null
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function findRowIndex(string $field): ?int
    {
        foreach ($this->rows as $i => $row) {
            if (in_array($field, $row['anchors'] ?? [], true)) {
                return $i;
            }
        }
        return null;
    }

    /**
     * 计算插槽批次应插入的位置
     *
     * 同一目标行已有先注册的插槽批次时，接在其末行之后插入，
     * 从而保持监听器的注册顺序（无论目标行前还是目标行后）。
     * @param string $target 目标行字段名
     * @param bool $after 是否插入到目标行之后
     * @param int $index 目标行下标
     * @return int 插入位置
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function resolveSlotPosition(string $target, bool $after, int $index): int
    {
        $anchorId = $this->slotAnchors[$target][$after ? 'after' : 'before'] ?? null;
        if ($anchorId !== null) {
            foreach ($this->rows as $i => $row) {
                if (($row['id'] ?? 0) === $anchorId) {
                    return $i + 1;
                }
            }
        }
        return $after ? $index + 1 : $index;
    }

    /**
     * 记录目标行上最后插入的插槽行锚点
     * @param string $target 目标行字段名
     * @param bool $after 是否插入到目标行之后
     * @param array $rows 本次插入的行
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function rememberSlotAnchor(string $target, bool $after, array $rows): void
    {
        if (!$rows) {
            return;
        }
        $last = end($rows);
        $this->slotAnchors[$target][$after ? 'after' : 'before'] = $last['id'] ?? null;
    }
}
