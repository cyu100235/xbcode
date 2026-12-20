<?php
/**
 * 积木云渲染器
 * @package  XbCode.0
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\api;

use plugin\xbCode\base\BasePlugin;

/**
 * 安装类
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class Install extends BasePlugin
{
    /**
     * 安装
     * @param string $version
     * @param mixed $context
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function install(string $version, mixed $context = null)
    {
        parent::install($version, $context);
        // 安装时覆盖 StaticPHP 单文件打包配置为 xbCode 核心插件适配版本
        $this->installStaticphpConfig();
    }

    /**
     * 覆盖 StaticPHP 打包插件配置
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function installStaticphpConfig(): void
    {
        // 单文件 phar 已将适配配置打入包内，无需再写外部项目 config 目录
        if (is_phar()) {
            return;
        }
        $source = base_path('plugin/xbCode/data/config/staticphp.php');
        $target = base_path(false) . '/config/plugin/tinywan/staticphp/app.php';
        if (!is_file($source)) {
            throw new \RuntimeException("StaticPHP 配置模板不存在：{$source}");
        }
        $dir = dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException("创建 StaticPHP 配置目录失败：{$dir}");
        }
        if (!copy($source, $target)) {
            throw new \RuntimeException("写入 StaticPHP 配置失败：{$target}");
        }
    }

    /**
     * 更新
     * @param mixed $version
     * @param mixed $context
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function update(string $version, mixed $context = null)
    {
        parent::update($version, $context);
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
    }
}