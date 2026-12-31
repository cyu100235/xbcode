<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\builder\Renders\crud\layouts;

use Exception;

/**
 * 表格布局模式
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
trait LayoutModeLayout
{
    /**
     * 布局模式：表格
     */
    public const LAYOUT_TABLE = 'table';

    /**
     * 布局模式：卡片横向
     */
    public const LAYOUT_CARD_HORIZONTAL = 'card-horizontal';

    /**
     * 布局模式：卡片纵向
     */
    public const LAYOUT_CARD_VERTICAL = 'card-vertical';

    /**
     * 布局模式：主题卡片
     */
    public const LAYOUT_CARD_THEME = 'card-theme';

    /**
     * 布局模式：主题大图
     */
    public const LAYOUT_CARD_THEME_LIST = 'card-theme-list';

    /**
     * 全部可用布局模式（按展示顺序）
     */
    protected const LAYOUT_MODES = [
        self::LAYOUT_TABLE,
        self::LAYOUT_CARD_HORIZONTAL,
        self::LAYOUT_CARD_VERTICAL,
        self::LAYOUT_CARD_THEME,
        self::LAYOUT_CARD_THEME_LIST,
    ];

    /**
     * 表格支持的布局模式
     * 默认仅支持表格模式
     * @var array
     */
    protected array $layoutModes = [self::LAYOUT_TABLE];

    /**
     * 默认选中的布局模式
     * @var string
     */
    protected string $defaultLayoutMode = self::LAYOUT_TABLE;

    /**
     * 设置表格支持的布局模式
     * 默认仅支持表格模式；按固定顺序归一化，至少保留一种布局
     * @param array $modes 布局模式列表，可选：table、card-horizontal、card-vertical、card-theme、card-theme-list
     * @return $this
     */
    public function setLayoutModes(array $modes)
    {
        $selected = array_values(array_intersect(self::LAYOUT_MODES, $modes));
        if (empty($selected)) {
            $selected = [self::LAYOUT_TABLE];
        }
        $this->layoutModes = $selected;
        if (!in_array($this->defaultLayoutMode, $this->layoutModes, true)) {
            $this->defaultLayoutMode = $this->layoutModes[0];
        }
        $this->useCRUD()->layoutModes($this->layoutModes);
        $this->useCRUD()->defaultLayoutMode($this->defaultLayoutMode);
        return $this;
    }

    /**
     * 设置默认选中的布局模式
     * 若该模式未在已启用布局中，会自动加入已启用布局
     * @param string $mode 布局模式
     * - table：表格布局
     * - card-horizontal：卡片横向布局
     * - card-vertical：卡片纵向布局
     * - card-theme：主题卡片布局
     * - card-theme-list：主题大图布局
     * @return $this
     * @throws Exception
     */
    public function setDefaultLayoutMode(string $mode)
    {
        $mode = strtolower(trim($mode));
        if (!in_array($mode, self::LAYOUT_MODES, true)) {
            throw new Exception('布局模式错误：' . $mode . '，可选：' . implode('、', self::LAYOUT_MODES));
        }
        $this->defaultLayoutMode = $mode;
        if (!in_array($mode, $this->layoutModes, true)) {
            $this->layoutModes = array_values(array_intersect(self::LAYOUT_MODES, [...$this->layoutModes, $mode]));
        }
        $this->useCRUD()->layoutModes($this->layoutModes);
        $this->useCRUD()->defaultLayoutMode($this->defaultLayoutMode);
        return $this;
    }

    /**
     * 获取默认选中的布局模式
     * @return string
     */
    public function getDefaultLayoutMode(): string
    {
        return $this->defaultLayoutMode;
    }

    /**
     * 追加一个表格布局模式
     * @param string $mode 布局模式：table、card-horizontal、card-vertical、card-theme、card-theme-list
     * @return $this
     */
    public function addLayoutMode(string $mode)
    {
        return $this->setLayoutModes([...$this->layoutModes, $mode]);
    }

    /**
     * 获取表格支持的布局模式
     * @return array
     */
    public function getLayoutModes(): array
    {
        return $this->layoutModes;
    }

    /**
     * 启用卡片布局模式（同时支持表格模式）
     * 支持两种调用方式：
     * 1. 布尔参数：supportCardLayout(true, true, true, true) 按开关启停各布局
     * 2. 数组模式：supportCardLayout(['card-horizontal', 'card-theme-list']) 直接传入布局模式列表
     * - table：表格布局
     * - card-horizontal：卡片横向布局
     * - card-vertical：卡片纵向布局
     * - card-theme：主题卡片布局
     * - card-theme-list：主题大图布局
     * @param bool|array $horizontal 是否支持卡片横向布局；传入数组时视为布局模式列表，其余参数忽略
     * @param bool $vertical 是否支持卡片纵向布局
     * @param bool $theme 是否支持主题卡片布局
     * @param bool $themeList 是否支持主题大图布局
     * @return $this
     */
    public function supportCardLayout(
        bool|array $horizontal = true,
        bool $vertical = true,
        bool $theme = true,
        bool $themeList = true
    ) {
        // 数组模式：直接按传入的布局模式列表启用（始终保留表格模式）
        if (is_array($horizontal)) {
            return $this->setLayoutModes(array_merge([self::LAYOUT_TABLE], array_values($horizontal)));
        }
        $modes = [self::LAYOUT_TABLE];
        if ($horizontal) {
            $modes[] = self::LAYOUT_CARD_HORIZONTAL;
        }
        if ($vertical) {
            $modes[] = self::LAYOUT_CARD_VERTICAL;
        }
        if ($theme) {
            $modes[] = self::LAYOUT_CARD_THEME;
        }
        if ($themeList) {
            $modes[] = self::LAYOUT_CARD_THEME_LIST;
        }
        return $this->setLayoutModes($modes);
    }
}
