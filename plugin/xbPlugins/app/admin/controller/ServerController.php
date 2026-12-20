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

use support\Request;
use plugin\xbCode\XbController;
use plugin\xbPlugins\service\CloudAuth;
use plugin\xbPlugins\service\CloudConfig;

/**
 * 插件市场云端账号控制器
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class ServerController extends XbController
{
    /**
     * 无需权限校验的方法（仅要求本地后台已登录）
     * @var array
     */
    protected $noAuth = [
        'login',
        'qrcode',
        'user',
        'userinfo',
        'logout',
    ];

    /**
     * 云端账号登录视图
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function login(Request $request)
    {
        return $this->display();
    }

    /**
     * 获取登录二维码 / 检查扫码登录状态
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function qrcode(Request $request)
    {
        $code = trim((string) $request->get('code', ''));
        if ($code === '') {
            $data = CloudAuth::qrcode();
            $data['mock'] = CloudConfig::isMock();
            return $this->successRes($data);
        }
        $data = CloudAuth::checkLogin($code);
        return $this->successRes($data);
    }

    /**
     * 云端账号信息视图
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function user(Request $request)
    {
        return $this->display();
    }

    /**
     * 获取云端账号信息
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function userinfo(Request $request)
    {
        $user = CloudAuth::getUser();
        return $this->successRes($user ?: []);
    }

    /**
     * 退出云端账号登录
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function logout(Request $request)
    {
        CloudAuth::logout();
        return $this->successRes([]);
    }
}
