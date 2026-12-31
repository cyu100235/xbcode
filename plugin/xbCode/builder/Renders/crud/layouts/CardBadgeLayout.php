<?php
/**
 * 积木云渲染器 - 主题大图布局大图四角徽章
 * @package XbCode
 * @author 楚羽幽
 */
namespace plugin\xbCode\builder\Renders\crud\layouts;

use Exception;

/**
 * 大图四角徽章（与角标互斥，只能使用其中一种）
 * 徽章悬浮在大图上左 / 上右 / 下左 / 下右四个方向，可配置多个
 */
trait CardBadgeLayout
{
    // 徽章位置：大图上左
    public const CARD_BADGE_LEFT_TOP = 'left-top';
    // 徽章位置：大图上右
    public const CARD_BADGE_RIGHT_TOP = 'right-top';
    // 徽章位置：大图下左
    public const CARD_BADGE_LEFT_BOTTOM = 'left-bottom';
    // 徽章位置：大图下右
    public const CARD_BADGE_RIGHT_BOTTOM = 'right-bottom';

    // 所有合法的徽章位置，用于校验传入的位置值
    protected const CARD_BADGE_POSITIONS = [
        self::CARD_BADGE_LEFT_TOP,
        self::CARD_BADGE_RIGHT_TOP,
        self::CARD_BADGE_LEFT_BOTTOM,
        self::CARD_BADGE_RIGHT_BOTTOM,
    ];

    // 徽章位置的别名对照表，兼容 top-left / lt 等写法
    protected const CARD_BADGE_ALIASES = [
        'top-left' => self::CARD_BADGE_LEFT_TOP,
        'top-right' => self::CARD_BADGE_RIGHT_TOP,
        'bottom-left' => self::CARD_BADGE_LEFT_BOTTOM,
        'bottom-right' => self::CARD_BADGE_RIGHT_BOTTOM,
        'lt' => self::CARD_BADGE_LEFT_TOP,
        'rt' => self::CARD_BADGE_RIGHT_TOP,
        'lb' => self::CARD_BADGE_LEFT_BOTTOM,
        'rb' => self::CARD_BADGE_RIGHT_BOTTOM,
    ];

    /**
     * 已配置的徽章列表（每项含 position 与 amis schema）
     * @var array
     */
    protected array $cardBadges = [];

    /**
     * 批量设置徽章（覆盖已配置徽章）
     * 每项可传 ['position' => 'left-top', 'type' => 'tag', 'label' => '推荐', ...]
     * 也可传 ['position' => 'left-top', 'schema' => [...]]
     * @param array $badges 徽章配置列表，每项支持 position（位置，默认 right-top）与 schema（amis 组件 Schema），或直接内联 amis 组件配置
     * @return $this
     * @throws Exception 未设置组件类型（type）或位置非法时抛出异常
     */
    public function setCardBadges(array $badges)
    {
        $list = [];
        foreach ($badges as $item) {
            if (!is_array($item)) {
                continue;
            }
            $position = $this->normalizeCardBadgePosition(
                (string) ($item['position'] ?? self::CARD_BADGE_RIGHT_TOP)
            );
            $schema = $item;
            if (isset($item['schema']) && is_array($item['schema'])) {
                $schema = $item['schema'];
            }
            unset($schema['position']);
            if (empty($schema['type'])) {
                throw new Exception('请设置徽章展示类型，例如 tag、button');
            }
            $list[] = [
                'position' => $position,
                'schema' => $schema,
            ];
        }
        $this->cardBadges = $list;
        $this->syncCardBadges();
        return $this;
    }

    /**
     * 追加一个徽章（amis 组件 Schema，可配置多个）
     * @param array $schema amis 组件 Schema，如 ['type' => 'tag', 'label' => '推荐']，type 必填
     * @param string $position 位置：left-top / right-top / left-bottom / right-bottom（兼容 top-left / lt 等别名）
     * @return $this
     * @throws Exception 未设置组件类型（type）或位置非法时抛出异常
     */
    public function addCardBadge(array $schema, string $position = self::CARD_BADGE_RIGHT_TOP)
    {
        unset($schema['position']);
        if (empty($schema['type'])) {
            throw new Exception('请设置徽章展示类型，例如 tag、button');
        }
        $this->cardBadges[] = [
            'position' => $this->normalizeCardBadgePosition($position),
            'schema' => $schema,
        ];
        $this->syncCardBadges();
        return $this;
    }

    /**
     * 追加 amis 标签徽章
     * @param string $label 标签内容，支持 amis 表达式（如 ${sn}）
     * @param string $position 位置：left-top / right-top / left-bottom / right-bottom（兼容 top-left / lt 等别名）
     * @param array $option 其他 Tag 配置，支持：
     * - color 标签颜色，如 active / success / warning / error 或 #f05a5a 等自定义色值
     * - displayMode 显示模式：normal 面性标签 / rounded 线性标签 / status 带图标标签
     * - icon 图标（status 模式下的前置图标，支持 amis 图标名或表达式）
     * - closable 是否展示关闭按钮（布尔）
     * - closeIcon 关闭图标（支持 amis 图标名或表达式）
     * - checkable 是否可选标签（布尔）
     * - checked 是否选中（布尔）
     * - disabled 是否禁用（布尔）
     * - className 外层 CSS 类名
     * - style 内联样式（CSS 样式数组）
     * - visible / hidden / visibleOn / static / id / name 等 amis 通用配置
     * - label 会被 $label 覆盖，无需重复传入
     * @return $this
     * @throws Exception 徽章文本为空或位置非法时抛出异常
     */
    public function addCardBadgeTag(string $label, string $position = self::CARD_BADGE_RIGHT_TOP, array $option = [])
    {
        $label = trim($label);
        if ($label === '') {
            throw new Exception('请设置徽章文本');
        }
        return $this->addCardBadge(array_merge($option, [
            'type' => 'tag',
            'label' => $label,
        ]), $position);
    }

    /**
     * 追加 amis 按钮徽章
     * @param string $label 按钮文本，支持 amis 表达式
     * @param string $position 位置：left-top / right-top / left-bottom / right-bottom（兼容 top-left / lt 等别名）
     * @param array $option 其他 Button 配置，支持：
     * - level 按钮样式：info / success / warning / danger / link / primary / dark / light / secondary
     * - size 按钮大小：xs / sm / md / lg
     * - icon 按钮图标（amis 图标名或表达式）
     * - rightIcon 右侧按钮图标（amis 图标名或表达式）
     * - iconClassName / rightIconClassName / loadingClassName 图标与加载状态类名
     * - block 是否块状展示（布尔）
     * - disabled 是否禁用（布尔）
     * - disabledTip 禁用时的文案提示
     * - tooltip 提示内容 / tooltipPlacement 提示位置：top / right / bottom / left
     * - confirmText 操作前确认提示文字
     * - actionType 动作类型：link / url / dialog / drawer / ajax / download / reload / toast / copy / email 等
     * - link actionType=link 时的跳转地址（支持相对路径与表达式）
     * - url / blank actionType=url 时的跳转地址与是否新窗口打开（布尔）
     * - dialog / drawer actionType=dialog / drawer 时的弹窗配置
     * - api / feedback / reload / redirect actionType=ajax 时的接口与后续动作
     * - countDown 点击后禁用倒计时（秒） / countDownTpl 倒计时文字模板
     * - className 外层 CSS 类名 / style 内联样式（CSS 样式数组）
     * - visible / hidden / visibleOn / static / id / name 等 amis 通用配置
     * - label 会被 $label 覆盖，无需重复传入
     * @return $this
     * @throws Exception 徽章文本为空或位置非法时抛出异常
     */
    public function addCardBadgeButton(string $label, string $position = self::CARD_BADGE_RIGHT_TOP, array $option = [])
    {
        $label = trim($label);
        if ($label === '') {
            throw new Exception('请设置徽章文本');
        }
        return $this->addCardBadge(array_merge($option, [
            'type' => 'button',
            'label' => $label,
        ]), $position);
    }

    /**
     * 获取已配置的徽章列表
     * @return array 每项为 ['position' => string, 'schema' => array]
     */
    public function getCardBadges(): array
    {
        return $this->cardBadges;
    }

    /**
     * 同步徽章到 CRUD，并清空角标（二者互斥）
     * @return void
     */
    protected function syncCardBadges(): void
    {
        $this->useCRUD()->cardBadges($this->cardBadges);
        if (empty($this->cardBadges)) {
            return;
        }
        if (property_exists($this, 'cornerLabels')) {
            $this->cornerLabels = [];
        }
        $this->useCRUD()->cornerLabels([]);
    }

    /**
     * 归一化徽章位置
     * @param string $position 位置标识，支持 left-top / right-top / left-bottom / right-bottom 及 top-left / lt 等别名
     * @return string 标准化后的位置标识
     * @throws Exception 位置不在可选范围内时抛出异常
     */
    protected function normalizeCardBadgePosition(string $position): string
    {
        $position = strtolower(trim($position));
        $position = self::CARD_BADGE_ALIASES[$position] ?? $position;
        if (!in_array($position, self::CARD_BADGE_POSITIONS, true)) {
            throw new Exception('徽章位置错误：' . $position . '，可选：left-top、right-top、left-bottom、right-bottom');
        }
        return $position;
    }
}
