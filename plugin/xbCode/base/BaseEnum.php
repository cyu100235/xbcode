<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\base;

use Exception;
use plugin\xbCode\api\PluginsApi;

/**
 * 枚举基类
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class BaseEnum
{
    /**
     * 字典插件状态检测标记（防止读取插件列表缓存时递归）
     * @var bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static bool $dictPluginChecking = false;

    /**
     * 获取开关枚举
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function switch()
    {
        $data = [
            'onText' => static::getFieldValue('20', null,'label'),
            'offText' => static::getFieldValue('10', null,'label'),
            'trueValue' => static::getFieldValue('20', null,'value'),
            'falseValue' => static::getFieldValue('10', null,'value'),
        ];
        return $data;
    }

    /**
     * 获取样式枚举
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function style()
    {
        $data = static::toArray();
        $list = [];
        foreach ($data as $value) {
            $list[$value['value']] = [
                'type' => $value['label'],
            ];
        }
        return $list;
    }
    
    /**
     * 获取枚举字段值
     * @param string $field
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function dict(string $field = 'style')
    {
        $list = static::toArray();
        if (empty($list)) {
            throw new Exception('枚举类 ' . static::class . ' 没有定义枚举');
        }
        foreach($list as $value){
            if (empty($value[$field])) {
                throw new Exception('枚举类 ' . static::class . ' 没有定义样式');
            }
        }
        $data = [];
        foreach ($list as $value) {
            $data[$value['value']] = $value[$field] ?? '';
        }
        return $data;
    }

    /**
     * 获取状态枚举
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function status()
    {
        $data = static::toArray();
        if (empty($data)) {
            throw new Exception('枚举类 ' . static::class . ' 没有定义枚举');
        }
        foreach($data as $value){
            if (empty($value['icon'])) {
                throw new Exception('枚举类 ' . static::class . ' 没有状态图标');
            }
            if (empty($value['label'])) {
                throw new Exception('枚举类 ' . static::class . ' 没有状态标签');
            }
        }
        $data = array_column($data, null, 'value');
        return $data;
    }

    /**
     * 获取选项枚举
     * @param callable|null $callback
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function options(?callable $callback = null)
    {
        $data = static::toArray();
        if ($callback && is_callable($callback)) {
            $data = array_map($callback, $data);
        }
        return $data;
    }
    
    /**
     * 获取枚举字段列
     * @param string $name
     * @param string $value
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getColumn(string $name, ?string $value = null)
    {
        $data = static::toArray();
        $data = array_column($data, $name, $value);
        return $data;
    }
    
    /**
     * 获取枚举字段值
     * @param string $value
     * @param mixed $default
     * @param string $field
     * @copyright 贵州积木云网络有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getFieldValue(string $value, mixed $default = '', string $field = 'label')
    {
        $data = static::toArray();
        $dict = array_column($data, null, 'value');
        return isset($dict[$value][$field]) ? $dict[$value][$field] : $default;
    }

    /**
     * 转换为数组
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function toArray()
    {
        $className = basename(str_replace("\\", '/', get_called_class()));
        $data = static::getEnumData();
        $list = [];
        foreach ($data as $name => $value) {
            if (!isset($value['label'])) {
                throw new Exception("{$className} 枚举错误，缺少label字段");
            }
            if (!isset($value['value'])) {
                throw new Exception("{$className} 枚举错误，缺少value字段");
            }
            // 追加键名
            $value['key'] = $name;
            // 添加到列表
            $list[] = $value;
        }
        return $list;
    }

    /**
     * 获取枚举数据
     *
     * 优先使用数据字典（xbDict 插件）中该枚举类对应的字典数据覆盖标签，
     * 字典未安装、未启用或无对应数据时使用枚举常量作为兜底。
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static function getEnumData()
    {
        // 反射当前类
        $reflect = new \ReflectionClass(static::class);
        // 获取常量
        $data = $reflect->getConstants();
        // 获取字典数据（键为枚举值，值为显示名称）
        $dict = static::getDictData();
        if (empty($dict)) {
            return $data;
        }
        foreach ($data as &$value) {
            // 仅处理标量 value 的枚举项，复杂结构保持枚举原值
            if (!is_array($value) || !array_key_exists('value', $value) || !is_scalar($value['value'])) {
                continue;
            }
            $key = trim((string) $value['value']);
            if ($key === '' || !array_key_exists($key, $dict)) {
                continue;
            }
            $label = trim((string) $dict[$key]);
            if ($label === '' || (string) $value['label'] === $label) {
                continue;
            }
            // 字典中的显示名称优先，样式内的旧名称一并替换
            if (isset($value['style']) && is_string($value['style']) && (string) $value['label'] !== '') {
                $value['style'] = str_replace((string) $value['label'], $label, $value['style']);
            }
            $value['label'] = $label;
        }
        unset($value);
        return $data;
    }

    /**
     * 获取当前枚举类的字典数据
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function getDictData(): array
    {
        // 数据字典插件未安装或未启用时直接使用枚举兜底
        if (!static::dictPluginEnabled()) {
            return [];
        }
        try {
            return \plugin\xbDict\api\DictApi::data(static::class);
        } catch (\Throwable $th) {
            return [];
        }
    }

    /**
     * 检测数据字典插件是否已安装并启用
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static function dictPluginEnabled(): bool
    {
        // 插件代码不存在时视为未安装
        if (!class_exists('plugin\\xbDict\\api\\DictApi')) {
            return false;
        }
        // 构建插件列表时会载入各插件配置面板，面板中的枚举会再次走到这里，
        // 此时直接返回 false 使用枚举兜底，避免读取插件列表缓存造成递归
        if (self::$dictPluginChecking) {
            return false;
        }
        self::$dictPluginChecking = true;
        try {
            $api = PluginsApi::make();
            return $api->installed('xbDict') && $api->hasEnabled('xbDict');
        } catch (\Throwable $th) {
            return false;
        } finally {
            self::$dictPluginChecking = false;
        }
    }
}