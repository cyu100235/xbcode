<?php
/**
 * 自动登录验证码辅助
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDeveloper\app\admin\controller;

use support\Request;
use support\think\Cache;
use plugin\xbCode\XbController;
use plugin\xbCode\app\model\Admin;
use plugin\xbCode\utils\PasswdUtil;

/**
 * 桌面端自动登录验证码辅助
 *
 * 仅在账号密码校验通过后，返回「当前会话」缓存中的验证码文本，
 * 供桌面启动器自动填写登录页验证码；不会创建登录令牌，也不影响验证码一次有效规则。
 *
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class AutoLoginController extends XbController
{
    /**
     * 无需登录的方法
     * @var array
     */
    protected $noLogin = [
        'captcha',
    ];

    /**
     * 凭据校验通过后返回当前会话的验证码文本
     *
     * 安全与并发说明：
     * - 必须同时通过管理员账号与密码校验，鉴权失败不区分「账号不存在 / 密码错误」；
     * - 仅返回当前请求会话自己的验证码，不读取其它会话数据，不创建登录令牌；
     * - 校验失败按 IP + 账号计数（5 分钟最多 10 次），超过后拒绝，防止接口被用于暴力尝试；
     * - 验证码仍由正常登录流程一次性校验并销毁。
     *
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function captcha(Request $request)
    {
        try {
            $username = trim((string) $request->post('username', ''));
            $password = (string) $request->post('password', '');
            if ($username === '' || $password === '') {
                return $this->fail('请填写自动登录账号密码');
            }
            if (mb_strlen($username) > 64 || \strlen($password) > 128) {
                return $this->fail('账号或密码格式错误');
            }
            $ip = (string) request()->getRealIp();
            $failHash = md5($ip . '|' . \strtolower($username));
            $failKey = "xb_dev:autologin_captcha_fail:{$failHash}";
            $fails = (int) Cache::get($failKey, 0);
            if ($fails >= 10) {
                return $this->fail('尝试次数过多，请稍后再试');
            }
            $model = Admin::where('username', $username)->find();
            $passOk = false;
            if ($model) {
                $hash = PasswdUtil::create($password);
                $passOk = hash_equals((string) $model['password'], $hash);
            }
            if (!$passOk || (string) ($model['state'] ?? '') === '10') {
                Cache::set($failKey, $fails + 1, 300);
                return $this->fail('账号或密码错误');
            }
            Cache::delete($failKey);
            $sessionId = request()->session()->getId();
            $captcha = (string) (Cache::get($sessionId) ?? '');
            // 验证码图片可能尚未写入缓存，返回空字符串由桌面端稍后重试
            return $this->successRes(['captcha' => $captcha]);
        } catch (\Throwable $th) {
            return $this->fail($th->getMessage());
        }
    }
}
