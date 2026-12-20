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
use plugin\xbPlugins\service\MarketApi;
use plugin\xbPlugins\service\PackageUtil;

/**
 * 插件市场更新准备接口
 * 市场侧流程：预检插件 → 下载更新包 → 解压更新包，
 * 准备完成后复用 xbDeveloper 的 PluginsUpdate 流程（update → finish）完成更新
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class MarketUpdateApi extends PluginsBaseApi
{
    /**
     * 更新准备步骤
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected $steps = [
        [
            'title' => '预检插件',
            'name' => 'preChecked',
            'next' => 'download',
        ],
        [
            'title' => '下载更新包',
            'name' => 'download',
            'next' => 'unzip',
        ],
        [
            'title' => '解压更新包',
            'name' => 'unzip',
            'next' => 'update',
        ],
    ];

    /**
     * 预检更新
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
            throw new Exception("请先购买插件「{$item['title']}」后再更新");
        }
        if (!PluginsApi::make()->installed($this->name)) {
            throw new Exception("插件「{$item['title']}」尚未安装，请先安装");
        }
        if (!is_dir($this->pluginPath)) {
            throw new Exception("插件目录不存在：plugin/{$this->name}");
        }
        $local = PluginsApi::make()->get($this->name);
        $localVersion = (string) ($local['version'] ?? '');
        if ($localVersion !== '' && !version_compare($item['version'], $localVersion, '>')) {
            throw new Exception("插件「{$item['title']}」已是最新版本（{$localVersion}）");
        }
        return $this->nextResult("预检完成：{$item['title']} {$localVersion} → {$item['version']}");
    }

    /**
     * 下载更新包
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function download()
    {
        MarketApi::make()->fetchPackage($this->name, $this->version);
        return $this->nextResult("更新包 {$this->name}-{$this->version}.zip 下载完成");
    }

    /**
     * 解压更新包（覆盖原插件目录，失败时自动回滚）
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function unzip()
    {
        try {
            PackageUtil::deployPackage($this->packagePath, $this->pluginPath, $this->name, $this->version, true);
        } catch (\Throwable $th) {
            PackageUtil::restoreBackup($this->name);
            throw new Exception('解压更新包失败：' . $th->getMessage());
        }
        return $this->nextResult('更新包解压完成，准备进入更新流程');
    }
}
