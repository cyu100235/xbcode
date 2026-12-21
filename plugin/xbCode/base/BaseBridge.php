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

use Throwable;
use plugin\xbCode\api\PluginsApi;

/**
 * 业务插件桥接基类
 *
 * 业务插件调用其他插件的能力时，由本插件内的桥接类继承本类，并声明目标插件标识与目标类名，
 * 由本类统一判断目标插件是否已安装、是否已启用以及目标类是否存在，避免直接引用未安装插件
 * 的类或重复编写状态判断。
 *
 * 使用示例：
 * class XxxBridge extends BaseBridge
 * {
 *     protected static function pluginName(): string
 *     {
 *         return 'xbXxx';
 *     }
 *
 *     protected static function targetClass(): string
 *     {
 *         return \plugin\xbXxx\api\Xxx::class;
 *     }
 *
 *     public static function state(int $userId): string
 *     {
 *         return (string) static::callTarget('state', [$userId], '');
 *     }
 * }
 *
 * 目标类名使用 ::class 声明以保留 IDE 类名补全；目标插件可能未安装时，
 * 在子类目标类方法的 PHPDoc 中声明 @disregard 抑制 IDE 未定义类告警。
 * ::class 不会触发自动加载，调用目标类时由基类统一判断插件与目标类状态。
 *
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
abstract class BaseBridge
{
    /**
     * 目标插件标识
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    abstract protected static function pluginName(): string;

    /**
     * 目标类名（完整命名空间，可带或不带前导反斜杠）
     *
     * 建议使用 ::class 声明以保留 IDE 类名补全；目标插件可能未安装时，
     * 在子类该方法的 PHPDoc 中添加 @disregard 抑制 IDE 未定义类告警。
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    abstract protected static function targetClass(): string;

    /**
     * 目标插件是否已安装
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function pluginInstalled(): bool
    {
        $plugin = trim(static::pluginName());
        if ($plugin === '') {
            return false;
        }
        try {
            return PluginsApi::make()->installed($plugin);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * 目标插件是否已启用
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function pluginEnabled(): bool
    {
        $plugin = trim(static::pluginName());
        if ($plugin === '') {
            return false;
        }
        try {
            return PluginsApi::make()->hasEnabled($plugin);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * 调用的目标类是否存在
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function targetClassExists(): bool
    {
        $class = static::resolveTargetClass();
        if ($class === '') {
            return false;
        }
        try {
            return class_exists($class);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * 目标插件是否可用
     *
     * 需同时满足：目标插件已安装、已启用、目标类存在。
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function available(): bool
    {
        return static::pluginInstalled()
            && static::pluginEnabled()
            && static::targetClassExists();
    }

    /**
     * 调用目标类的静态方法
     *
     * 调用前由基类统一判断目标插件已安装、已启用、目标类存在且目标方法可调用；
     * 不满足时不调用目标方法并返回默认值，子类无需自行编写可用性判断。
     * @param string $method 目标方法名
     * @param array $arguments 目标方法参数列表
     * @param mixed $default 不可用时返回的默认值
     * @return mixed
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function callTarget(string $method, array $arguments = [], mixed $default = null): mixed
    {
        $method = trim($method);
        if ($method === '' || !static::available()) {
            return $default;
        }
        $class = static::resolveTargetClass();
        if (!is_callable([$class, $method])) {
            return $default;
        }
        return call_user_func_array([$class, $method], $arguments);
    }

    /**
     * 解析目标类名，统一补齐前导反斜杠
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function resolveTargetClass(): string
    {
        $class = trim(static::targetClass());
        if ($class === '') {
            return '';
        }
        return '\\' . ltrim($class, '\\');
    }
}
