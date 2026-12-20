<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbPlugins\api;

use Exception;
use plugin\xbCode\api\PluginsApi;
use plugin\xbCode\api\PluginsBaseApi;
use plugin\xbCode\api\PluginsInstallApi;
use plugin\xbPlugins\service\MarketApi;
use plugin\xbPlugins\service\PackageUtil;

/**
 * 插件市场安装准备接口
 * 市场侧流程：预检插件 → 安装依赖通用插件 → 下载插件包 → 解压插件包，
 * 准备完成后交由 xbCode 的 PluginsInstallApi 安装流程（preChecked → install → finish）完成安装
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class MarketInstallApi extends PluginsBaseApi
{
    /**
     * 安装准备步骤
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected $steps = [
        [
            'title' => '预检插件',
            'name' => 'preChecked',
            'next' => 'deps',
        ],
        [
            'title' => '安装依赖插件',
            'name' => 'deps',
            'next' => 'download',
        ],
        [
            'title' => '下载插件包',
            'name' => 'download',
            'next' => 'unzip',
        ],
        [
            'title' => '解压插件包',
            'name' => 'unzip',
            'next' => 'prepared',
        ],
    ];

    /**
     * 预检插件：校验云端登录、购买状态、应用插件依赖与本地环境
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function preChecked()
    {
        $item = MarketApi::make()->getCloudItem($this->name);
        if ($item['version'] !== $this->version) {
            throw new Exception('插件版本已更新，请刷新插件列表后重试');
        }
        if (!$item['purchased'] && !$item['is_free']) {
            throw new Exception("请先购买插件「{$item['title']}」后再安装");
        }
        if (PluginsApi::make()->installed($this->name)) {
            throw new Exception("插件「{$item['title']}」已安装，请使用更新功能");
        }
        if (is_dir($this->pluginPath)) {
            throw new Exception("插件目录已存在：plugin/{$this->name}，请先清理后再安装");
        }
        // 应用插件需先购买其依赖的全部通用插件
        if ($item['type'] === 'app') {
            foreach ($item['plugins'] as $depName => $constraint) {
                $depName = (string) $depName;
                if ($depName === $this->name) {
                    throw new Exception('应用插件的依赖配置错误，不能依赖自身');
                }
                $dep = MarketApi::make()->getCloudItem($depName);
                if ($dep['type'] !== 'plugin') {
                    throw new Exception("应用插件依赖项「{$dep['title']}」不是通用插件");
                }
                if (!$dep['purchased'] && !$dep['is_free']) {
                    throw new Exception("安装应用插件前请先购买通用插件：「{$dep['title']}」（{$depName}）");
                }
            }
        }
        $typeText = $item['type'] === 'app' ? '应用插件' : '通用插件';
        return $this->nextResult("预检完成：{$item['title']}（{$typeText}），版本 {$item['version']}", [
            'next' => 'deps',
        ]);
    }

    /**
     * 安装依赖插件：应用插件会将其依赖且已购买的通用插件全部安装
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function deps()
    {
        $item = MarketApi::make()->getCloudItem($this->name);
        if ($item['type'] !== 'app' || empty($item['plugins'])) {
            return $this->nextResult('该插件无依赖的通用插件', ['next' => 'download']);
        }
        $handled = [];
        foreach ($item['plugins'] as $depName => $constraint) {
            $depName = (string) $depName;
            $dep = MarketApi::make()->getCloudItem($depName);
            if (!$dep['purchased'] && !$dep['is_free']) {
                throw new Exception("请先购买通用插件：「{$dep['title']}」（{$depName}）");
            }
            if (PluginsApi::make()->installed($depName)) {
                $handled[] = "{$dep['title']}（已安装）";
                continue;
            }
            $depPath = base_path() . "/plugin/{$depName}";
            if (is_dir($depPath)) {
                throw new Exception("依赖插件目录已存在：plugin/{$depName}，请先清理后再安装");
            }
            // 下载并部署依赖插件包，随后复用 xbCode 的插件安装流程
            $packagePath = MarketApi::make()->fetchPackage($depName, $dep['version']);
            try {
                PackageUtil::deployPackage($packagePath, $depPath, $depName, $dep['version'], false);
                $installer = new PluginsInstallApi();
                $installer->start($depName, $dep['version'], 'preChecked');
                $installer->start($depName, $dep['version'], 'install');
                $installer->start($depName, $dep['version'], 'finish');
            } catch (\Throwable $th) {
                if (!PluginsApi::make()->installed($depName)) {
                    PackageUtil::removeDir($depPath);
                }
                PluginsApi::make()->getCache(true);
                throw new Exception("安装依赖插件「{$dep['title']}」失败：{$th->getMessage()}");
            }
            PluginsApi::make()->getCache(true);
            $handled[] = "{$dep['title']}（{$dep['version']}）";
        }
        $text = $handled ? '依赖插件处理完成：' . implode('、', $handled) : '依赖插件已全部安装';
        return $this->nextResult($text, ['next' => 'download']);
    }

    /**
     * 下载插件包
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function download()
    {
        $item = MarketApi::make()->getCloudItem($this->name);
        if ($item['version'] !== $this->version) {
            throw new Exception('插件版本已更新，请刷新插件列表后重试');
        }
        MarketApi::make()->fetchPackage($this->name, $this->version);
        return $this->nextResult("插件包 {$this->name}-{$this->version}.zip 下载完成", [
            'next' => 'unzip',
        ]);
    }

    /**
     * 解压插件包
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function unzip()
    {
        try {
            PackageUtil::deployPackage($this->packagePath, $this->pluginPath, $this->name, $this->version, false);
        } catch (\Throwable $th) {
            PackageUtil::removeDir($this->pluginPath);
            throw new Exception('解压插件包失败：' . $th->getMessage());
        }
        return $this->nextResult('插件包解压完成，准备进入安装流程', ['next' => 'prepared']);
    }
}
