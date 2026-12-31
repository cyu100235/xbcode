<?php
/**
 * 贵州积木云网络科技有限公司
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\api;

use Exception;
use support\think\Db;
use support\think\Cache;
use plugin\xbCode\event\AdminRuleEvent;
use plugin\xbCode\app\model\Plugins;
use plugin\xbCode\app\model\AdminRule;

/**
 * 菜单安装/卸载接口
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class Menus
{
    /**
     * 获取所有菜单
     * @throws Exception
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function get()
    {
        // 获取全部菜单数据，不按角色过滤
        $where = [
            ['state', '=', '20'],
        ];
        // 获取菜单数据
        $data = AdminRule::where($where)
            ->order('sort asc,id asc')
            ->select()
            ->toArray();
        // 解析数据格式
        $data = MenuChecked::parseMenu($data);
        // 返回数据
        return $data;
    }

    /**
     * 获取菜单文件数据
     * @param string $path
     * @throws Exception
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getMenusPath(string $path)
    {
        if (!file_exists($path)) {
            throw new Exception('菜单文件不存在');
        }
        $data = include $path;
        // 验证菜单数据
        MenuData::validateMenus($data);
        // 解析数据格式
        $menus = MenuChecked::parseMenu($data, true);
        // 返回数据
        return $menus;
    }

    /**
     * 获取模块菜单文件数据
     * @param array $menuPaths 菜单文件路径，示例：['plugin/xbCode/app/user/config/menu.php']
     * @throws Exception
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getModuleMenusPaths(array $menuPaths)
    {
        if (empty($menuPaths)) {
            throw new Exception('菜单文件路径不能为空');
        }
        $pluginsApi = PluginsApi::make();
        $menus = [];
        foreach ($menuPaths as $path) {
            if (!file_exists($path)) {
                continue;
            }
            $content = file_get_contents($path);
            if (empty($content)) {
                continue;
            }
            // 解析菜单归属插件
            $plugin = basename(dirname($path, 4));
            // 仅加载已安装且已启用插件的菜单
            if (!$pluginsApi->installed($plugin) || !$pluginsApi->hasEnabled($plugin)) {
                continue;
            }
            $list = include $path;
            if (!empty($list)) {
                $list = MenuChecked::resetField($list, 'plugin', $plugin);
            }
            $menus = array_merge($menus, $list);
        }
        // 重设菜单关系
        $menus = MenuChecked::menusNo($menus);
        // 将菜单转为二维数组
        $menus = MenuChecked::menuTreeTo2D($menus);
        // 重新排序
        $menus = list_sort_by($menus, 'sort', 'asc');
        // 将菜单转为树状
        $menus = MenuChecked::menu2DToTree($menus);
        // 重新解析菜单数据
        $menus = MenuChecked::parseMenu($menus, true);
        // 返回数据
        return $menus;
    }

    /**
     * 获取插件模块菜单数据
     * @param string $plugin
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getMenusModule(string $plugin = '')
    {
        $module = request()->app ?: '';
        if (empty($plugin)) {
            throw new Exception('获取菜单时，插件标识参数错误');
        }
        if (empty($module)) {
            throw new Exception('获取菜单时，插件模块参数错误');
        }
        $menuPath = base_path() . "/plugin/{$plugin}/app/{$module}/menus.php";
        if (!file_exists($menuPath)) {
            throw new Exception('插件菜单模块菜单文件不存在');
        }
        $data = include $menuPath;
        // 验证菜单数据
        MenuData::validateMenus($data);
        // 解析菜单数据
        $data = MenuChecked::parseMenu($data, true);
        // 返回数据
        return $data;
    }

    /**
     * 处理顶级菜单归属权
     * @param array $menus
     * @param string $name
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function checkTopMenus(array $menus, string $name = 'xbCode')
    {
        // 处理顶级菜单归属权
        return array_map(function ($item) use ($name) {
            if (empty($item['plugin'])) {
                $item['plugin'] = $name;
            }
            return $item;
        }, $menus);
    }

    /**
     * 安装菜单
     * @param array $data 菜单数据
     * @param string $name 插件标识
     * @param int $level 当前层级
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function install(array $data, string $name, int $level = 0)
    {
        // 检测是否已安装saas插件
        if (PluginsApi::make()->installed('xbSaas')) {
            return;
        }
        if ($level === 0) {
            // 处理顶级菜单归属权
            $data = static::checkTopMenus($data);
        }
        foreach ($data as $value) {
            if (empty($value['title'])) {
                throw new Exception('缺少菜单标题');
            }
            if (empty($value['path'])) {
                throw new Exception('缺少地址路径');
            }
            if (empty($value['is_show'])) {
                throw new Exception('缺少是否显示值');
            }
            if (!in_array($value['is_show'], ['10', '20'])) {
                throw new Exception('是否显示值错误');
            }
            if (empty($value['type'])) {
                throw new Exception('缺少菜单类型');
            }
            if (!in_array($value['type'], ['10', '20', '30'])) {
                throw new Exception('菜单类型错误');
            }
            // 默认值
            if (empty($value['pid'])) {
                $value['pid'] = 0;
            }
            if (empty($value['sort'])) {
                $value['sort'] = 0;
            }
            if (empty($value['icon'])) {
                $value['icon'] = '';
            }
            // 处理请求参数
            if (empty($value['params'])) {
                $value['params'] = '';
            }
            if (is_array($value['params'])) {
                $value['params'] = json_encode($value['params'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            if (empty($value['plugin'])) {
                $value['plugin'] = $name;
            }
            if (empty($value['is_system'])) {
                $value['is_system'] = '10';
            }
            if (empty($value['is_default'])) {
                $value['is_default'] = '10';
            }
            if (empty($value['is_show'])) {
                $value['is_show'] = '20';
            }
            if (empty($value['state'])) {
                $value['state'] = '10';
            }
            if (empty($value['method'])) {
                $value['method'] = 'GET';
            }
            if (is_array($value['method'])) {
                $value['method'] = current($value['method']);
            }
            if (!in_array($value['is_default'], ['10', '20'])) {
                throw new Exception('是否默认值错误');
            }
            if (!in_array($value['is_system'], ['10', '20'])) {
                throw new Exception('是否系统菜单值错误');
            }
            if (!in_array($value['is_show'], ['10', '20'])) {
                throw new Exception('是否显示值错误');
            }
            if (!in_array($value['state'], ['10', '20'])) {
                throw new Exception('状态值错误');
            }
            // 检测是否菜单是否存在
            $where = [
                'plugin' => $value['plugin'],
                'path' => $value['path'],
            ];
            $model = AdminRule::where($where)->find();
            // 顶级菜单可能被多个插件共用（如「通用管理」），归属其他插件时保留其原有属性，
            // 仅复用该节点挂载当前插件的子菜单，避免安装时把共用顶级菜单覆盖成禁用状态
            if ($model && $level === 0 && $model['plugin'] !== $name) {
                if (!empty($value['children'])) {
                    $children = array_map(function ($item) use ($model) {
                        $item['pid'] = $model->id;
                        return $item;
                    }, $value['children']);
                    static::install($children, $name, $level + 1);
                }
                continue;
            }
            if ($model && empty($value['children'])) {
                $adminId = (int) (request()?->uid ?? 0);
                $before = $model->toArray();
                // 修改前事件
                AdminRuleEvent::dispatch(AdminRuleEvent::BEFORE_EDIT, [
                    'admin_id' => $adminId,
                    'id' => (int) $model['id'],
                    'before' => $before,
                    'data' => $value,
                ]);
                $model->save($value);
                // 修改后事件
                AdminRuleEvent::dispatch(AdminRuleEvent::AFTER_EDIT, [
                    'admin_id' => $adminId,
                    'id' => (int) $model['id'],
                    'before' => $before,
                    'after' => $model->toArray(),
                ]);
                continue;
            }
            // 添加菜单
            $isNew = !$model;
            if (!$model) {
                $model = new AdminRule;
            }
            $adminId = (int) (request()?->uid ?? 0);
            $before = $isNew ? [] : $model->toArray();
            if ($isNew) {
                // 新增前事件
                AdminRuleEvent::dispatch(AdminRuleEvent::BEFORE_ADD, [
                    'admin_id' => $adminId,
                    'data' => $value,
                ]);
            } else {
                // 修改前事件
                AdminRuleEvent::dispatch(AdminRuleEvent::BEFORE_EDIT, [
                    'admin_id' => $adminId,
                    'id' => (int) $model['id'],
                    'before' => $before,
                    'data' => $value,
                ]);
            }
            if (!$model->save($value)) {
                throw new Exception('菜单保存失败');
            }
            if ($isNew) {
                // 新增后事件
                AdminRuleEvent::dispatch(AdminRuleEvent::AFTER_ADD, [
                    'admin_id' => $adminId,
                    'id' => (int) $model['id'],
                    'data' => $model->toArray(),
                ]);
            } else {
                // 修改后事件
                AdminRuleEvent::dispatch(AdminRuleEvent::AFTER_EDIT, [
                    'admin_id' => $adminId,
                    'id' => (int) $model['id'],
                    'before' => $before,
                    'after' => $model->toArray(),
                ]);
            }
            // 是否递归添加
            if (!empty($value['children'])) {
                // 获取父级菜单ID
                $menuId = $model->id;
                // 添加父级菜单ID
                $children = array_map(function ($item) use ($menuId) {
                    $item['pid'] = $menuId;
                    return $item;
                }, $value['children']);
                // 递归添加子级菜单
                static::install($children, $name, $level + 1);
            }
        }
    }

    /**
     * 卸载菜单
     * @param string $name 插件标识
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function uninstall(string $name = '')
    {
        if (empty($name)) {
            throw new Exception('插件标识不能为空');
        }
        // 获取菜单列表
        $menus = config("plugin.{$name}.menu", []);
        if (empty($menus)) {
            return;
        }
        // 处理顶级菜单归属权
        $menus = static::checkTopMenus($menus);
        // 多维菜单转二维菜单格式
        $menus = MenuChecked::menuTreeTo2D($menus);
        // 查询所有顶级菜单
        $topMenus = array_values(array_filter($menus, function ($value) {
            return empty($value['pid']);
        }));
        // 查询所有子级菜单
        $children = array_values(array_filter($menus, function ($value) {
            return !empty($value['pid']);
        }));
        // 删除所有子级菜单
        foreach ($children as $value) {
            $plugin = $value['plugin'] ?? $name;
            $where = [
                'plugin' => $plugin,
                'path' => $value['path'],
            ];
            $model = AdminRule::where($where)->find();
            if (empty($model)) {
                continue;
            }
            // 删除所有子菜单
            $adminId = (int) (request()?->uid ?? 0);
            $before = $model->toArray();
            // 删除前事件
            AdminRuleEvent::dispatch(AdminRuleEvent::BEFORE_DEL, [
                'admin_id' => $adminId,
                'id' => (int) $model['id'],
                'before' => $before,
            ]);
            $model->delete();
            // 删除后事件
            AdminRuleEvent::dispatch(AdminRuleEvent::AFTER_DEL, [
                'admin_id' => $adminId,
                'id' => (int) $model['id'],
                'before' => $before,
            ]);
        }
        // 删除父级菜单
        foreach ($topMenus as $value) {
            $plugin = $value['plugin'] ?? $name;
            $where = [
                'plugin' => $plugin,
                'path' => $value['path'],
            ];
            $model = AdminRule::where($where)->find();
            if (empty($model)) {
                continue;
            }
            // 检测是否有子菜单
            $children = AdminRule::where('pid', $model->id)->count();
            if ($children) {
                continue;
            }
            $adminId = (int) (request()?->uid ?? 0);
            $before = $model->toArray();
            // 删除前事件
            AdminRuleEvent::dispatch(AdminRuleEvent::BEFORE_DEL, [
                'admin_id' => $adminId,
                'id' => (int) $model['id'],
                'before' => $before,
            ]);
            $model->delete();
            // 删除后事件
            AdminRuleEvent::dispatch(AdminRuleEvent::AFTER_DEL, [
                'admin_id' => $adminId,
                'id' => (int) $model['id'],
                'before' => $before,
            ]);
        }
    }

    /**
     * 重建菜单数据
     * 清空菜单表并重置自增ID，然后仅重新导入已安装且已启用插件的菜单
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function recreate()
    {
        // 已安装且已启用的插件：xb_plugins 有记录即已安装，state=20 为已启用
        $allowPlugins = Plugins::where('state', '20')->column('name') ?: [];
        if (empty($allowPlugins)) {
            throw new Exception('没有已安装且已启用的插件，无法重建菜单');
        }
        // 获取菜单表名（含表前缀）
        $table = (new AdminRule)->getTable();
        // 清空前先取出全部菜单，用于派发删除事件
        $adminId = (int) (request()?->uid ?? 0);
        $rows = AdminRule::select()->toArray();
        foreach ($rows as $row) {
            // 删除前事件
            AdminRuleEvent::dispatch(AdminRuleEvent::BEFORE_DEL, [
                'admin_id' => $adminId,
                'id' => (int) $row['id'],
                'before' => $row,
            ]);
        }
        // 清空菜单表，自增ID从1开始
        if (Mysql::isSqlite()) {
            // SQLite 不支持 TRUNCATE，改为删除数据并重置自增序列
            Db::execute("DELETE FROM `{$table}`");
            try {
                Db::execute("DELETE FROM `sqlite_sequence` WHERE `name` = '" . str_replace("'", "''", $table) . "'");
            } catch (\Throwable $th) {
                // 无自增序列时忽略
            }
        } else {
            Db::execute("TRUNCATE TABLE `{$table}`");
        }
        foreach ($rows as $row) {
            // 删除后事件
            AdminRuleEvent::dispatch(AdminRuleEvent::AFTER_DEL, [
                'admin_id' => $adminId,
                'id' => (int) $row['id'],
                'before' => $row,
            ]);
        }
        // 清除菜单字典缓存
        Cache::delete('menu_title_dict');
        // 获取所有插件菜单文件
        $files = xb_glob(base_path() . '/plugin/*/config/menu.php') ?: [];
        foreach ($files as $file) {
            // 解析菜单归属插件
            $plugin = basename(dirname($file, 2));
            if (!in_array($plugin, $allowPlugins, true)) {
                continue;
            }
            $data = include $file;
            if (empty($data)) {
                continue;
            }
            // 处理菜单数据
            $data = MenuChecked::resetField($data, 'state', '20');
            // 导入菜单
            static::install($data, $plugin);
        }
    }
}