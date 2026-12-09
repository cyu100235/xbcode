<?php
namespace plugin\xbCode\utils;

use Exception;
use Tinywan\Jwt\JwtToken;
use plugin\xbCode\api\AdminSession;

/**
 * 令牌工具类
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class TokenUtil
{
    /**
     * 创建令牌
     * @param array $data 扩展数据
     * @param int $expire 过期时间
     * @param string $client 客户端类型
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function create(array $data, int $expire = 86400, string $client = 'web')
    {
        if (!isset($data['id'])) {
            throw new Exception('参数错误，缺少ID');
        }
        if (!isset($data['state'])) {
            throw new Exception('参数错误，缺少状态');
        }
        // 追加数据
        $data['access_exp'] = $expire;
        // 转小写
        $client = strtolower($client);
        if ($client === 'mobile') {
            // 移动端
            $data['client'] = JwtToken::TOKEN_CLIENT_MOBILE;
        }else{
            // 网页端
            $data['client'] = JwtToken::TOKEN_CLIENT_WEB;
        }
        $token = JwtToken::generateToken($data);
        return $token;
    }
    
    /**
     * 刷新token
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function refreshToken()
    {
        try {
            // 获取扩展数据
            $data   = JwtToken::getExtend();
            // 创建新令牌（有效期按后台「登录令牌有效期」配置签发）
            $result = self::create($data, AdminSession::tokenTtl());
        } catch (\Throwable $th) {
            throw new Exception($th->getMessage(), 12000);
        }
        return $result;
    }

    /**
     * 退出登录（注销令牌）
     * @param string $client 客户端类型
     * @return bool
     * @throws Exception
     * @copyright 贵州积木云网络有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function logout(string $client = 'web')
    {
        try {
            // 转小写
            $client = strtolower($client);
            if ($client === 'mobile') {
                // 移动端
                $jwtClient = JwtToken::TOKEN_CLIENT_MOBILE;
            } else {
                // 网页端
                $jwtClient = JwtToken::TOKEN_CLIENT_WEB;
            }
            // 调用JWT库的clear方法注销令牌
            return JwtToken::clear($jwtClient);
        } catch (\Throwable $th) {
            throw new Exception('退出登录失败：' . $th->getMessage(), 12001);
        }
    }
}
