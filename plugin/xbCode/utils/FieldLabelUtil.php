<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\utils;

use Throwable;
use plugin\xbCode\api\Mysql;

/**
 * 数据表字段标签工具类
 * 优先使用数据表字段备注（COLUMN_COMMENT）作为字段中文名称，未填写备注时由调用方兜底
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class FieldLabelUtil
{
    /**
     * 数据表字段备注缓存（表名 => [字段名 => 中文名称]）
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static array $tableLabels = [];

    /**
     * 按控制器类获取对应数据表的字段备注映射
     * @param string $controller 控制器类名
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function fromController(string $controller): array
    {
        $modelClass = self::resolveModelClass($controller);
        if ($modelClass === '' || !class_exists($modelClass)) {
            return [];
        }
        try {
            $table = (string) (new $modelClass)->getTable();
            return $table === '' ? [] : self::fromTable($table);
        } catch (Throwable $th) {
            return [];
        }
    }

    /**
     * 按数据表名获取字段备注映射（带进程内缓存）
     * @param string $table 完整表名（含表前缀）
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function fromTable(string $table): array
    {
        if ($table === '') {
            return [];
        }
        if (array_key_exists($table, self::$tableLabels)) {
            return self::$tableLabels[$table];
        }
        $labels = [];
        try {
            foreach (Mysql::getColumns($table) as $column) {
                $name = trim((string) ($column['name'] ?? ''));
                $comment = trim((string) ($column['comment'] ?? ''));
                if ($name === '' || $comment === '') {
                    continue;
                }
                // 备注形如「账号状态：10禁用，20正常」时仅取名称部分作为字段标签
                $parts = preg_split('/[：:]/u', $comment, 2);
                $label = trim((string) ($parts[0] ?? ''));
                $labels[$name] = $label !== '' ? $label : $comment;
            }
        } catch (Throwable $th) {
            return [];
        }
        self::$tableLabels[$table] = $labels;
        return $labels;
    }

    /**
     * 解析字段显示名称：表字段备注优先，其次兜底映射，最后使用原字段名
     * @param string $field 字段名
     * @param array $labels 表字段备注映射
     * @param array $fallback 兜底标签映射
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function label(string $field, array $labels = [], array $fallback = []): string
    {
        if (isset($labels[$field]) && $labels[$field] !== '') {
            return $labels[$field];
        }
        return $fallback[$field] ?? $field;
    }

    /**
     * 解析控制器对应的模型类
     * @param string $controller 控制器类名
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function resolveModelClass(string $controller): string
    {
        if ($controller === '' || !class_exists($controller)) {
            return '';
        }
        // 控制器显式声明的日志模型优先
        $props = (new \ReflectionClass($controller))->getDefaultProperties();
        if (!empty($props['logModel']) && is_string($props['logModel'])) {
            return $props['logModel'];
        }
        // 由 plugin\{Plugin}\app\{module}\controller\{X}Controller 推断 plugin\{Plugin}\app\model\{X}
        if (!preg_match('#^(plugin\\\\[^\\\\]+)\\\\app\\\\[^\\\\]+\\\\controller\\\\(.+)$#', $controller, $matches)) {
            return '';
        }
        $pluginNamespace = $matches[1];
        $className = str_replace(config('app.controller_suffix', 'Controller'), '', $matches[2]);
        return "{$pluginNamespace}\\app\\model\\{$className}";
    }
}
