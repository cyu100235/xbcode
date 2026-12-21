<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\api;

use Exception;
use Webman\Event\Event;
use plugin\xbCode\app\validate\PluginValidate;

/**
 * 插件安装接口类
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class PluginsInstallApi extends PluginsBaseApi
{
    /**
     * 安装步骤
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected $steps = [
        [
            'title' => '预检插件',
            'name' => 'preChecked',
            'next' => 'install',
        ],
        [
            'title' => '安装数据',
            'name' => 'install',
            'next' => 'finish',
        ],
        [
            'title' => '安装完成',
            'name' => 'finish',
            'next' => 'success',
        ],
    ];

    /**
     * 预检插件
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function preChecked()
    {
        // 单文件模式依赖已打入二进制，无需本机 Composer
        if (!is_phar() && !Composer::getComposerPath()) {
            throw new Exception('请先安装Composer');
        }
        // 检查插件字段
        Packages::config($this->name);
        // 检查插件依赖
        Packages::plugins($this->name);
        // 插件路径
        $pluginPath = base_path() . "/plugin/{$this->name}";
        if (is_phar()) {
            // 单文件模式插件源码已打进 phar，只需确认插件存在，不可要求目录可写
            if (!file_exists($pluginPath . '/plugins.json')) {
                throw new Exception("插件不存在或未打包进当前二进制：{$pluginPath}");
            }
        } else {
            // 检查可读权限
            if (!is_readable($pluginPath)) {
                throw new Exception("插件目录不可读，请检查权限：{$pluginPath}");
            }
            // 检查可写权限
            if (!is_writable($pluginPath)) {
                throw new Exception("插件目录不可写，请检查权限：{$pluginPath}");
            }
        }
        // 获取插件信息
        $plugin = PluginsApi::make()->get($this->name);
        // 检查插件信息
        xbValidate(PluginValidate::class, $plugin);
        // 触发事件
        Event::dispatch('xbCode.Plugins.Install.preChecked', [
            'name' => $this->name,
            'version' => $this->version
        ]);
        return $this->nextResult("预检完成，开始安装依赖...");
    }

    /**
     * 执行安装数据
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function install()
    {
        // 开启安装进度记录，供控制台和后台安装界面实时输出
        $progressKey = 'install';
        try {
            $token = (string) request()->post('progress_key', '');
            if ($token !== '') {
                $progressKey = $token;
            }
        } catch (\Throwable $e) {
            // 非请求上下文（命令行安装）使用默认标识
        }
        LogApi::progressStart($this->name, $progressKey);
        try {
            $this->script();
        } finally {
            LogApi::progressStop();
        }
        // 触发事件
        Event::dispatch('xbCode.Plugins.Install.install', [
            'name' => $this->name,
            'version' => $this->version
        ]);
        return $this->nextResult('恭喜您，安装数据完成...');
    }
    
    /**
     * 安装完成
     * @throws \Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function finish()
    {
        // 获取插件信息
        $plugin = PluginsApi::make()->get($this->name);
        if(empty($plugin)) {
            throw new Exception('插件信息不存在');
        }
        // 安装插件记录
        PluginsApi::make()->install($plugin['name'], $plugin);
        // 触发事件
        Event::dispatch('xbCode.Plugins.Install.finish', $plugin);
        return $this->nextResult("名称：{$plugin['title']}，标识：{$plugin['name']}，作者：{$plugin['author']} - 安装完成...");
    }
}