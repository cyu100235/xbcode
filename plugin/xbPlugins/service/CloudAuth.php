<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbPlugins\service;

use Exception;
use support\think\Cache;
use plugin\xbPlugins\exception\CloudAuthException;

/**
 * 插件市场云端账号登录态管理
 * 登录态按本地后台管理员隔离存储在缓存中。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class CloudAuth
{
    /**
     * 云端登录缓存键前缀
     */
    protected const KEY_PREFIX = 'xbplugins-cloud-auth-';

    /**
     * 默认登录有效期（秒）
     */
    protected const DEFAULT_TTL = 604800;

    /**
     * 获取当前管理员的缓存键
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function key(): string
    {
        $uid = 0;
        try {
            if (request() && !empty(request()->uid)) {
                $uid = (int) request()->uid;
            }
        } catch (\Throwable $th) {
            $uid = 0;
        }
        return self::KEY_PREFIX . $uid;
    }

    /**
     * 获取登录态数据
     * @return array{token:string, user:array, expires_at:int}|array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getAuth(): array
    {
        try {
            $auth = Cache::get(self::key());
        } catch (\Throwable $th) {
            return [];
        }
        if (!is_array($auth) || empty($auth['token'])) {
            return [];
        }
        if (!empty($auth['expires_at']) && (int) $auth['expires_at'] < time()) {
            static::clear();
            return [];
        }
        return $auth;
    }

    /**
     * 获取云端访问令牌
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getToken(): string
    {
        return (string) (static::getAuth()['token'] ?? '');
    }

    /**
     * 获取云端用户信息
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getUser(): array
    {
        $user = static::getAuth()['user'] ?? [];
        return is_array($user) ? $user : [];
    }

    /**
     * 是否已登录云端账号
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function isLogin(): bool
    {
        return static::getToken() !== '';
    }

    /**
     * 保存云端登录态
     * @param array $token 令牌数据
     * @param array $user 用户信息
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function setLogin(array $token, array $user = []): void
    {
        $accessToken = (string) ($token['access_token'] ?? $token['token'] ?? '');
        if ($accessToken === '') {
            throw new Exception('云端登录失败：未返回访问令牌');
        }
        $expiresIn = (int) ($token['expires_in'] ?? self::DEFAULT_TTL);
        if ($expiresIn <= 0) {
            $expiresIn = self::DEFAULT_TTL;
        }
        Cache::set(self::key(), [
            'token' => $accessToken,
            'user' => $user,
            'expires_at' => time() + $expiresIn,
        ], $expiresIn);
    }

    /**
     * 清除云端登录态
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function clear(): void
    {
        try {
            Cache::delete(self::key());
        } catch (\Throwable $th) {
        }
    }

    /**
     * 校验已登录并返回访问令牌
     * @throws CloudAuthException
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function requireToken(): string
    {
        $token = static::getToken();
        if ($token === '') {
            throw new CloudAuthException('请先登录云端账号后再操作');
        }
        return $token;
    }

    /**
     * 获取云端登录二维码
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function qrcode(): array
    {
        return CloudClient::loginQrcode();
    }

    /**
     * 检查扫码登录结果
     * @param string $code 登录票据
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function checkLogin(string $code): array
    {
        $result = CloudClient::checkLogin($code);
        $state = (int) ($result['state'] ?? 0);
        if ($state === 1) {
            static::setLogin($result['token'] ?? [], $result['user'] ?? []);
            return [
                'state' => 1,
                'user' => static::getUser(),
            ];
        }
        return ['state' => $state];
    }

    /**
     * 退出云端账号登录
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function logout(): void
    {
        $token = static::getToken();
        if ($token !== '') {
            try {
                CloudClient::logout($token);
            } catch (\Throwable $th) {
                // 云端退出失败不影响本地清理登录态
            }
        }
        static::clear();
    }
}
