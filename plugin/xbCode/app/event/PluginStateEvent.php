<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\app\event;

use plugin\xbCode\event\AdminRuleEvent;
use plugin\xbCode\api\MenuChecked;
use plugin\xbCode\app\model\AdminRule;

/**
 * 菜单事件
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class PluginStateEvent
{
    /**
     * 修改插件状态
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function state(array $data)
    {
        $name = $data['name'] ?? '';
        $value = $data['value'] ?? '';
        if (empty($name) || !in_array($value, ['10', '20'], true)) {
            return;
        }
        // 获取该插件菜单
        $menus = static::getPluginMenus($name);
        $menus = MenuChecked::menuTreeTo2D($menus);
        foreach ($menus as $item) {
            $path = $item['path'] ?? '';
            if (empty($path)) {
                continue;
            }
            // 子级菜单直接同步本插件
            if (($item['pid'] ?? 0) !== 0) {
                $rows = AdminRule::where([
                    'path' => $path,
                    'plugin' => $name,
                ])->select();
                foreach ($rows as $model) {
                    $this->syncRuleState($model, $value);
                }
                continue;
            }
            // 顶级菜单：安装时未声明归属的顶级菜单统一挂在 xbCode 下，
            // 需按路径查找实际记录
            $plugin = $item['plugin'] ?? 'xbCode';
            $model = AdminRule::where(['path' => $path, 'plugin' => $plugin])->find();
            if (!$model && $plugin !== $name) {
                $model = AdminRule::where(['path' => $path, 'plugin' => $name])->find();
            }
            if (!$model) {
                continue;
            }
            // 顶级菜单可能被多个插件复用（如「系统配置」由 xbCode 创建，
            // 其他插件在其下追加子菜单）：
            // 启用时确保顶级菜单可见，避免子菜单挂在隐藏的父级下无法显示；
            // 禁用时仅当该顶级菜单只被当前插件使用时才同步隐藏
            if ($model['plugin'] !== $name) {
                if ($value === '20') {
                    $this->syncRuleState($model, '20');
                    continue;
                }
                if (!static::exclusiveMenu((int) $model['id'], $name)) {
                    continue;
                }
            }
            $this->syncRuleState($model, $value);
        }
    }

    /**
     * 同步菜单状态并派发修改事件
     * @param AdminRule $model 菜单模型
     * @param string $value 状态值
     * @return void
     */
    protected function syncRuleState(AdminRule $model, string $value)
    {
        $adminId = (int) (request()?->uid ?? 0);
        $before = $model->toArray();
        // 修改前事件
        AdminRuleEvent::dispatch(AdminRuleEvent::BEFORE_EDIT, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'before' => $before,
            'data' => ['state' => $value],
        ]);
        $model->save(['state' => $value]);
        // 修改后事件
        AdminRuleEvent::dispatch(AdminRuleEvent::AFTER_EDIT, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'before' => $before,
            'after' => $model->toArray(),
        ]);
    }

    /**
     * 获取插件菜单数据
     *
     * 菜单配置在进程启动时载入内存；插件目录晚于进程启动落盘（如安装后未重启）
     * 时内存中取不到菜单，需回退读取插件磁盘上的菜单文件，
     * 否则启用插件时找不到菜单，状态无法同步。
     * @param string $name 插件标识
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function getPluginMenus(string $name)
    {
        $menus = config("plugin.{$name}.menu", []);
        if (!empty($menus)) {
            return $menus;
        }
        $file = base_path() . "/plugin/{$name}/config/menu.php";
        if (!is_file($file)) {
            return [];
        }
        $menus = include $file;
        return is_array($menus) ? $menus : [];
    }

    /**
     * 检测顶级菜单是否只被指定插件使用
     * @param int $id 顶级菜单ID
     * @param string $name 插件标识
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function exclusiveMenu(int $id, string $name)
    {
        $plugins = [];
        static::collectChildrenPlugins($id, $plugins);
        if (empty($plugins)) {
            return false;
        }
        foreach ($plugins as $plugin) {
            if ($plugin !== $name) {
                return false;
            }
        }
        return true;
    }

    /**
     * 递归收集子级菜单的归属插件
     * @param int $id 父级菜单ID
     * @param array $plugins 归属插件集合
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function collectChildrenPlugins(int $id, array &$plugins)
    {
        $rows = AdminRule::where('pid', $id)->column('plugin', 'id');
        foreach ($rows as $childId => $plugin) {
            $plugins[] = (string) $plugin;
            static::collectChildrenPlugins((int) $childId, $plugins);
        }
    }
}
