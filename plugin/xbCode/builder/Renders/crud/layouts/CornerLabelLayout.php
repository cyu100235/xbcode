<?php
/**
 * 积木云渲染器
 * @package   XbCode
 * @author    楚羽幽 <958416459@qq.com>
 * @license   Apache License 2.0
 * @link      http://www.xbcode.net
 * @document  http://doc.xbcode.net
 */
namespace plugin\xbCode\builder\Renders\crud\layouts;

use Exception;
use plugin\xbCode\base\BaseEnum;

/**
 * 主题卡片列表（第五种布局）大图四角角标
 *
 * 角标支持四种背景方式：
 * 1. 文字 + 背景纯色：color（或 background）
 * 2. 文字 + 背景渐变：gradient（CSS 渐变字符串或 [起始色, 结束色]）
 * 3. 文字 + 背景图片：image（图片地址或 amis 表达式）
 * 4. 文字 + 背景图片（枚举类提供）：addCornerLabelEnum()
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
trait CornerLabelLayout
{
    // 角标位置：左上角
    public const CORNER_LABEL_LEFT_TOP = 'left-top';
    // 角标位置：右上角
    public const CORNER_LABEL_RIGHT_TOP = 'right-top';
    // 角标位置：左下角
    public const CORNER_LABEL_LEFT_BOTTOM = 'left-bottom';
    // 角标位置：右下角
    public const CORNER_LABEL_RIGHT_BOTTOM = 'right-bottom';

    // 所有合法的角标位置，用于校验传入的位置值
    protected const CORNER_LABEL_POSITIONS = [
        self::CORNER_LABEL_LEFT_TOP,
        self::CORNER_LABEL_RIGHT_TOP,
        self::CORNER_LABEL_LEFT_BOTTOM,
        self::CORNER_LABEL_RIGHT_BOTTOM,
    ];

    // 角标位置的别名对照表，兼容 top-left / lt 等写法
    protected const CORNER_LABEL_ALIASES = [
        'top-left' => self::CORNER_LABEL_LEFT_TOP,
        'top-right' => self::CORNER_LABEL_RIGHT_TOP,
        'bottom-left' => self::CORNER_LABEL_LEFT_BOTTOM,
        'bottom-right' => self::CORNER_LABEL_RIGHT_BOTTOM,
        'lt' => self::CORNER_LABEL_LEFT_TOP,
        'rt' => self::CORNER_LABEL_RIGHT_TOP,
        'lb' => self::CORNER_LABEL_LEFT_BOTTOM,
        'rb' => self::CORNER_LABEL_RIGHT_BOTTOM,
    ];

    /**
     * 常用角标预设标识
     */
    // 预设：推荐
    public const CORNER_PRESET_RECOMMEND = 'recommend';
    // 预设：热门
    public const CORNER_PRESET_HOT = 'hot';
    // 预设：新品
    public const CORNER_PRESET_NEW = 'new';
    // 预设：精品
    public const CORNER_PRESET_BOUTIQUE = 'boutique';
    // 预设：爆款
    public const CORNER_PRESET_BESTSELLER = 'bestseller';
    // 预设：限时
    public const CORNER_PRESET_LIMITED = 'limited';
    // 预设：特惠
    public const CORNER_PRESET_SALE = 'sale';
    // 预设：秒杀
    public const CORNER_PRESET_SECKILL = 'seckill';
    // 预设：独家
    public const CORNER_PRESET_EXCLUSIVE = 'exclusive';
    // 预设：热卖
    public const CORNER_PRESET_POPULAR = 'popular';
    // 预设：上新
    public const CORNER_PRESET_NEW_ARRIVAL = 'new_arrival';
    // 预设：置顶
    public const CORNER_PRESET_TOP = 'top';
    // 预设：免费
    public const CORNER_PRESET_FREE = 'free';
    // 预设：VIP
    public const CORNER_PRESET_VIP = 'vip';

    /**
     * 常用角标预设（文本 + 背景纯色 / 渐变）
     * @var array<string, array>
     */
    protected const CORNER_LABEL_PRESETS = [
        self::CORNER_PRESET_RECOMMEND => ['text' => '推荐', 'gradient' => ['#ff6b6b', '#ee5a24']],
        self::CORNER_PRESET_HOT => ['text' => '热门', 'gradient' => ['#ff8a00', '#e52e71']],
        self::CORNER_PRESET_NEW => ['text' => '新品', 'gradient' => ['#12b8a6', '#3b82f6']],
        self::CORNER_PRESET_BOUTIQUE => ['text' => '精品', 'gradient' => ['#7c3aed', '#db2777']],
        self::CORNER_PRESET_BESTSELLER => ['text' => '爆款', 'gradient' => ['#f43f5e', '#be123c']],
        self::CORNER_PRESET_LIMITED => ['text' => '限时', 'gradient' => ['#f97316', '#dc2626']],
        self::CORNER_PRESET_SALE => ['text' => '特惠', 'gradient' => ['#ec4899', '#f43f5e']],
        self::CORNER_PRESET_SECKILL => ['text' => '秒杀', 'color' => '#dc2626'],
        self::CORNER_PRESET_EXCLUSIVE => ['text' => '独家', 'gradient' => ['#6d28d9', '#4f46e5']],
        self::CORNER_PRESET_POPULAR => ['text' => '热卖', 'color' => '#f97316'],
        self::CORNER_PRESET_NEW_ARRIVAL => ['text' => '上新', 'gradient' => ['#10b981', '#0ea5e9']],
        self::CORNER_PRESET_TOP => ['text' => '置顶', 'color' => '#2563eb'],
        self::CORNER_PRESET_FREE => ['text' => '免费', 'gradient' => ['#22c55e', '#16a34a']],
        self::CORNER_PRESET_VIP => ['text' => 'VIP', 'gradient' => ['#1f2937', '#b45309'], 'text_color' => '#fde68a'],
    ];

    /**
     * 已配置的角标
     * @var array
     */
    protected array $cornerLabels = [];

    /**
     * 设置角标（覆盖已配置角标）
     * 一次配置多个角标时使用，每项可走「预设 / 枚举 / 普通文本」三种方式
     * @param array $labels 角标列表，每项支持 text、position、color、gradient、image、text_color、visibleOn、enum、field 等
     * @return $this
     * @throws Exception
     */
    public function setCornerLabels(array $labels)
    {
        $this->cornerLabels = [];
        foreach ($labels as $item) {
            if (!is_array($item)) {
                continue;
            }
            $position = (string) ($item['position'] ?? self::CORNER_LABEL_RIGHT_TOP);
            // 使用预设角标
            if (isset($item['preset']) && trim((string) $item['preset']) !== '') {
                $option = $item;
                unset($option['preset'], $option['position']);
                [$text, $merged] = $this->resolveCornerPreset((string) $item['preset'], $option);
                $this->appendCornerLabel($text, $position, $merged);
                continue;
            }
            $enumClass = trim((string) ($item['enum'] ?? ''));
            if ($enumClass !== '') {
                $field = trim((string) ($item['field'] ?? ''));
                $option = $item;
                unset($option['enum'], $option['field'], $option['position'], $option['text']);
                $this->appendEnumCornerLabel($field, $enumClass, $position, $option);
                continue;
            }
            $text = trim((string) ($item['text'] ?? ''));
            $option = $item;
            unset($option['text'], $option['position']);
            $this->appendCornerLabel($text, $position, $option);
        }
        $this->syncCornerLabels();
        return $this;
    }

    /**
     * 追加一个角标（支持纯色 / 渐变 / 背景图片）
     * 左上角 / 右上角 / 左下角 / 右下角可分多次调用叠加多个角标
     * @param string $text 角标文本，支持 amis 表达式（如 ${title}）
     * @param string $position 位置：left-top（左上）/ right-top（右上）/ left-bottom（左下）/ right-bottom（右下）
     * @param array $option 配置项：
     * - color 背景纯色（如 #f05a5a），也兼容 background
     * - gradient 背景渐变，支持 CSS 渐变字符串或 [起始色, 结束色] 数组
     * - image 背景图片地址或 amis 表达式（如 ${corner_img}）
     * - text_color 文字颜色，默认 #ffffff
     * - visibleOn 显示条件表达式
     * - className 追加自定义类名
     * @return $this
     * @throws Exception
     */
    public function addCornerLabel(string $text, string $position = self::CORNER_LABEL_RIGHT_TOP, array $option = [])
    {
        $this->appendCornerLabel($text, $position, $option);
        $this->syncCornerLabels();
        return $this;
    }

    /**
     * 使用预设追加常用角标
     * @param string $preset 预设标识（如 recommend / hot）或预设文本（如 推荐 / 热门）
     * @param string $position 角标位置
     * @param array $option 覆盖配置，同 addCornerLabel()，支持 text 覆盖预设文本
     * @return $this
     * @throws Exception
     */
    public function addCornerLabelPreset(string $preset, string $position = self::CORNER_LABEL_RIGHT_TOP, array $option = [])
    {
        [$text, $merged] = $this->resolveCornerPreset($preset, $option);
        return $this->addCornerLabel($text, $position, $merged);
    }

    /**
     * 获取全部常用角标预设
     * @return array
     */
    public function getCornerLabelPresets(): array
    {
        return self::CORNER_LABEL_PRESETS;
    }

    /**
     * 解析角标预设与调用方覆盖配置
     * 预设文本既可传英文标识，也可直接传「推荐」「热门」这类中文名
     * @param string $preset 预设标识或预设文本
     * @param array $option 覆盖配置
     * @return array{0: string, 1: array} 文本与合并后的配置
     * @throws Exception
     */
    protected function resolveCornerPreset(string $preset, array $option = []): array
    {
        $preset = trim($preset);
        $config = self::CORNER_LABEL_PRESETS[strtolower($preset)] ?? null;
        if ($config === null) {
            foreach (self::CORNER_LABEL_PRESETS as $item) {
                if ($item['text'] === $preset) {
                    $config = $item;
                    break;
                }
            }
        }
        if ($config === null) {
            throw new Exception('角标预设不存在：' . $preset . '，可选：' . implode('、', array_keys(self::CORNER_LABEL_PRESETS)));
        }
        $text = trim((string) ($option['text'] ?? $config['text']));
        unset($option['text']);
        // 调用方显式覆盖背景类型时清理预设中互斥的背景配置
        if (array_key_exists('image', $option) || array_key_exists('background_image', $option)) {
            unset($config['gradient'], $config['color'], $config['background']);
        } elseif (array_key_exists('gradient', $option)) {
            unset($config['color'], $config['background']);
        } elseif (array_key_exists('color', $option) || array_key_exists('background', $option)) {
            unset($config['gradient']);
        }
        return [$text, array_merge($config, $option)];
    }

    /**
     * 使用继承 BaseEnum 的枚举类追加角标（枚举项提供文本与背景图片）
     * @param string $field 当前卡片行数据中用于匹配枚举值的字段名
     * @param string $enumClass 枚举类名（需继承 BaseEnum）
     * @param string $position 角标位置
     * @param array $option 配置项，同 addCornerLabel()
     * @return $this
     * @throws Exception
     */
    public function addCornerLabelEnum(string $field, string $enumClass, string $position = self::CORNER_LABEL_RIGHT_TOP, array $option = [])
    {
        $this->appendEnumCornerLabel($field, $enumClass, $position, $option);
        $this->syncCornerLabels();
        return $this;
    }

    /**
     * 写入角标并清除大图徽章（角标与徽章互斥）
     * @return void
     */
    protected function syncCornerLabels(): void
    {
        $this->useCRUD()->cornerLabels($this->cornerLabels);
        if (empty($this->cornerLabels)) {
            return;
        }
        if (property_exists($this, 'cardBadges')) {
            $this->cardBadges = [];
        }
        $this->useCRUD()->cardBadges([]);
    }

    /**
     * 在左上角追加一个角标（等价于 addCornerLabel 指定 left-top）
     * @param string $text 角标文本，支持 amis 表达式
     * @param array $option 配置项，同 addCornerLabel()
     * @return $this
     * @throws Exception
     */
    public function addCornerLabelLeftTop(string $text, array $option = [])
    {
        return $this->addCornerLabel($text, self::CORNER_LABEL_LEFT_TOP, $option);
    }

    /**
     * 在右上角追加一个角标（默认位置）
     * @param string $text 角标文本，支持 amis 表达式
     * @param array $option 配置项，同 addCornerLabel()
     * @return $this
     * @throws Exception
     */
    public function addCornerLabelRightTop(string $text, array $option = [])
    {
        return $this->addCornerLabel($text, self::CORNER_LABEL_RIGHT_TOP, $option);
    }

    /**
     * 在左下角追加一个角标
     * @param string $text 角标文本，支持 amis 表达式
     * @param array $option 配置项，同 addCornerLabel()
     * @return $this
     * @throws Exception
     */
    public function addCornerLabelLeftBottom(string $text, array $option = [])
    {
        return $this->addCornerLabel($text, self::CORNER_LABEL_LEFT_BOTTOM, $option);
    }

    /**
     * 在右下角追加一个角标
     * @param string $text 角标文本，支持 amis 表达式
     * @param array $option 配置项，同 addCornerLabel()
     * @return $this
     * @throws Exception
     */
    public function addCornerLabelRightBottom(string $text, array $option = [])
    {
        return $this->addCornerLabel($text, self::CORNER_LABEL_RIGHT_BOTTOM, $option);
    }

    /**
     * 获取已配置的角标
     * @return array
     */
    public function getCornerLabels(): array
    {
        return $this->cornerLabels;
    }

    /**
     * 判断是否为可用的枚举类（继承 BaseEnum 且提供 toArray）
     * @param string $className 类名
     * @return bool
     */
    protected function isCornerLabelEnumClass(string $className): bool
    {
        $className = ltrim(trim($className), '\\');
        return $className !== ''
            && class_exists($className)
            && is_subclass_of($className, BaseEnum::class)
            && is_callable([$className, 'toArray']);
    }

    /**
     * 将枚举类转换为按行字段值匹配的角标映射并写入
     * 枚举常量可提供 corner_image / image 作为背景图片，label / corner_text 作为文本，
     * 也支持 corner_color / color、corner_gradient / gradient、text_color 覆盖
     * @param string $field 行数据字段名
     * @param string $enumClass 枚举类名
     * @param string $position 角标位置
     * @param array $option 角标配置
     * @return void
     * @throws Exception
     */
    protected function appendEnumCornerLabel(string $field, string $enumClass, string $position, array $option = []): void
    {
        $field = trim($field);
        if ($field === '') {
            throw new Exception('请设置角标枚举对应的字段名');
        }
        $enumClass = ltrim(trim($enumClass), '\\');
        if (!$this->isCornerLabelEnumClass($enumClass)) {
            throw new Exception('角标枚举类不存在或未继承 BaseEnum：' . $enumClass);
        }
        try {
            $items = $enumClass::toArray();
        } catch (\Throwable $th) {
            throw new Exception('角标枚举类解析失败：' . $th->getMessage());
        }
        $map = [];
        foreach ((array) $items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $value = trim((string) ($item['value'] ?? ''));
            if ($value === '') {
                continue;
            }
            $text = trim((string) ($item['corner_text'] ?? $item['label'] ?? ''));
            if ($text === '') {
                continue;
            }
            $entry = ['text' => $text];
            $image = trim((string) ($item['corner_image'] ?? $item['image'] ?? ''));
            if ($image !== '') {
                $entry['image'] = $image;
            }
            $gradient = $item['corner_gradient'] ?? $item['gradient'] ?? '';
            $gradient = $this->normalizeCornerGradient($gradient);
            if ($gradient !== '') {
                $entry['gradient'] = $gradient;
            }
            $color = trim((string) ($item['corner_color'] ?? $item['color'] ?? ''));
            if ($color !== '') {
                $entry['color'] = $color;
            }
            $textColor = trim((string) ($item['text_color'] ?? ''));
            if ($textColor !== '') {
                $entry['text_color'] = $textColor;
            }
            $map[$value] = $entry;
        }
        if (empty($map)) {
            throw new Exception('角标枚举类没有可用枚举项：' . $enumClass);
        }
        $option['field'] = $field;
        $option['map'] = $map;
        $this->appendCornerLabel('', $position, $option);
    }

    /**
     * 归一化背景渐变配置为 CSS 渐变
     * @param mixed $gradient 渐变字符串或颜色数组
     * @return string
     */
    protected function normalizeCornerGradient(mixed $gradient): string
    {
        if (is_array($gradient)) {
            $colors = [];
            foreach ($gradient as $color) {
                $color = trim((string) $color);
                if ($color !== '') {
                    $colors[] = $color;
                }
            }
            if (empty($colors)) {
                return '';
            }
            return 'linear-gradient(135deg, ' . implode(', ', $colors) . ')';
        }
        return trim((string) $gradient);
    }

    /**
     * 归一化并写入角标
     * @param string $text 角标文本
     * @param string $position 角标位置
     * @param array $option 配置项
     * @return void
     * @throws Exception
     */
    protected function appendCornerLabel(string $text, string $position, array $option): void
    {
        $text = trim($text);
        $field = trim((string) ($option['field'] ?? ''));
        $map = $option['map'] ?? null;
        $hasMap = $field !== '' && is_array($map) && !empty($map);
        if ($text === '' && !$hasMap) {
            throw new Exception('请设置角标文本或角标枚举映射');
        }
        $position = strtolower(trim($position));
        $position = self::CORNER_LABEL_ALIASES[$position] ?? $position;
        if (!in_array($position, self::CORNER_LABEL_POSITIONS, true)) {
            throw new Exception('角标位置错误：' . $position . '，可选：left-top、right-top、left-bottom、right-bottom');
        }
        $color = trim((string) ($option['color'] ?? $option['background'] ?? ''));
        $gradient = $this->normalizeCornerGradient($option['gradient'] ?? '');
        $image = trim((string) ($option['image'] ?? $option['background_image'] ?? ''));
        $textColor = trim((string) ($option['text_color'] ?? ''));
        $label = [
            'position' => $position,
            'text' => $text,
            'color' => $color,
            'gradient' => $gradient,
            'image' => $image,
            'text_color' => $textColor !== '' ? $textColor : '#ffffff',
            'visibleOn' => trim((string) ($option['visibleOn'] ?? '')),
            'className' => trim((string) ($option['className'] ?? '')),
        ];
        if (!empty($option['field'])) {
            $label['field'] = $field;
        }
        if (!empty($option['map']) && is_array($option['map'])) {
            $label['map'] = $option['map'];
        }
        $this->cornerLabels[] = $label;
    }
}
