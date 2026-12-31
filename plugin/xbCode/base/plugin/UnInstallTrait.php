<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\base\plugin;

use Exception;
use plugin\xbCode\api\Mysql;
use plugin\xbCode\api\Menus;
use plugin\xbCode\event\ConfigEvent;
use plugin\xbCode\app\model\Config;

/**
 * 插件卸载方法
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
trait UnInstallTrait
{
    /**
     * 卸载数据库
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function unInstallSql()
    {
        // SQL文件地址
        $file = base_path() . "/plugin/{$this->name}/install.sql";
        if (!file_exists($file)) {
            return;
        }
        //替换的表前缀
        $prefix = ['xb_', 'php_', '__PREFIX__'];
        // 获取SQL所有表名
        $tableNames = Mysql::getSqlNames($file, $prefix);
        // 批量删除表
        Mysql::dropTables($tableNames);
    }

    /**
     * 卸载菜单
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function unInstallMenus()
    {
        // 删除菜单
        Menus::uninstall($this->name);
    }

    /**
     * 卸载配置项
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function unInstallConfig()
    {
        // 获取插件所有配置文件
        $files = xb_glob(base_path() . "/plugin/{$this->name}/setting/*/*.php");
        if (empty($files)) {
            return;
        }
        // 检测表是否存在
        if (!Mysql::hasTable('config')) {
            return;
        }
        foreach ($files as $path) {
            $config = include $path;
            if (empty($config)) {
                continue;
            }
            $group = basename($path, '.php');
            $data = [];
            foreach ($config as $value) {
                if (empty($value['name'])) {
                    continue;
                }
                if (empty($value['type'])) {
                    continue;
                }
                if (!isset($value['value'])) {
                    continue;
                }
                $where = [
                    'name' => $value['name'],
                ];
                $model = Config::where($where)->find();
                if (empty($model)) {
                    continue;
                }
                $before = $model->toArray();
                $adminId = (int) (request()?->uid ?? 0);
                // 删除前事件
                ConfigEvent::dispatch(ConfigEvent::BEFORE_DEL, [
                    'admin_id' => $adminId,
                    'data' => [$before],
                ]);
                if (!$model->delete()) {
                    throw new Exception('配置项删除失败');
                }
                // 删除后事件
                ConfigEvent::dispatch(ConfigEvent::AFTER_DEL, [
                    'admin_id' => $adminId,
                    'data' => [$before],
                ]);
            }
        }
    }
}