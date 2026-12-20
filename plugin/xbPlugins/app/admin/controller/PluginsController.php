<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbPlugins\app\admin\controller;

use Exception;
use support\Request;
use plugin\xbCode\XbController;
use plugin\xbCode\api\PluginsApi;
use plugin\xbDeveloper\api\PluginsUpdate;
use plugin\xbPlugins\api\MarketInstallApi;
use plugin\xbPlugins\api\MarketUpdateApi;
use plugin\xbPlugins\service\MarketApi;
use plugin\xbPlugins\service\PackageUtil;

/**
 * 插件市场控制器
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class PluginsController extends XbController
{
    /**
     * 插件市场列表
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function index(Request $request)
    {
        if ($request->get('_act')) {
            return $this->display();
        }
        $data = MarketApi::make()->getList($request->get());
        return $this->successRes($data);
    }

    /**
     * 购买插件
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function buy(Request $request)
    {
        if ($request->method() !== 'POST') {
            return $this->display();
        }
        $name = trim((string) $request->post('name', ''));
        if ($name === '') {
            throw new Exception('插件标识参数错误', 400);
        }
        if (!PackageUtil::isValidName($name)) {
            throw new Exception('插件标识格式错误', 400);
        }
        $data = MarketApi::make()->buy($name);
        return $this->successRes($data);
    }

    /**
     * 安装插件
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function install(Request $request)
    {
        if ($request->method() !== 'POST') {
            return $this->display();
        }
        $step = trim((string) $request->post('step', ''));
        $name = trim((string) $request->post('name', ''));
        $version = trim((string) $request->post('version', ''));
        if ($step === '') {
            $step = 'preChecked';
        }
        if ($name === '' || $version === '') {
            throw new Exception('插件参数错误', 400);
        }
        if (!PackageUtil::isValidName($name)) {
            throw new Exception('插件标识格式错误', 400);
        }
        $class = new MarketInstallApi();
        $result = $class->start($name, $version, $step);
        PluginsApi::make()->getCache(true);
        return $this->successRes($result);
    }

    /**
     * 更新插件
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function update(Request $request)
    {
        if ($request->method() !== 'POST') {
            $steps = array_merge((new MarketUpdateApi())->steps(), (new PluginsUpdate())->steps());
            return $this->display([
                'steps' => $steps,
            ]);
        }
        $step = trim((string) $request->post('step', ''));
        $name = trim((string) $request->post('name', ''));
        $version = trim((string) $request->post('version', ''));
        if ($step === '') {
            $step = 'preChecked';
        }
        if ($name === '' || $version === '') {
            throw new Exception('插件参数错误', 400);
        }
        if (!PackageUtil::isValidName($name)) {
            throw new Exception('插件标识格式错误', 400);
        }
        if (in_array($step, ['preChecked', 'download', 'unzip'], true)) {
            // 市场侧准备：预检、下载更新包、备份并解压新版本
            $result = (new MarketUpdateApi())->start($name, $version, $step);
        } else {
            // 复用 xbDeveloper 的插件更新流程：执行更新脚本、更新插件记录
            try {
                $result = (new PluginsUpdate())->start($name, $version, $step);
                if ($step === 'finish') {
                    PackageUtil::clearBackup($name);
                }
            } catch (\Throwable $th) {
                PackageUtil::restoreBackup($name);
                PluginsApi::make()->getCache(true);
                throw $th;
            }
        }
        PluginsApi::make()->getCache(true);
        return $this->successRes($result);
    }
}
