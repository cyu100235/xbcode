<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDict\api;

use Throwable;
use support\Log;
use plugin\xbCode\base\BasePlugin;

/**
 * 插件安装类
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class Install extends BasePlugin
{
    /**
     * 安装
     *
     * 安装完成后立即扫描 plugin 目录下所有插件的 enum、app/enum 枚举类并写入字典，
     * 后续插件的安装、启用与卸载由事件监听同步（见 app/events/DictPluginEvent）。
     * @param string $version
     * @param mixed $context
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function install(string $version, mixed $context = null)
    {
        // 执行安装
        parent::install($version, $context);
        // 扫描全部插件的枚举类入库
        $this->syncAll();
    }

    /**
     * 更新
     * @param string $version
     * @param mixed $context
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function update(string $version, mixed $context = null)
    {
        parent::update($version, $context);
        // 版本升级后补齐字典数据（表结构由 update/<版本号>.sql 创建）
        $this->syncAll();
    }

    /**
     * 扫描全部插件的枚举类
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function syncAll(): void
    {
        try {
            DictApi::installAction()->syncAll();
        } catch (Throwable $th) {
            // 字典同步失败不影响插件安装与升级
            Log::error('扫描枚举类写入字典失败：' . $th->getMessage());
        }
    }

    /**
     * 卸载
     * @param string $version
     * @param mixed $context
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function uninstall(string $version, mixed $context = null)
    {
        parent::uninstall($version, $context);
        // 可以继续编写你自己卸载流程...
    }
}