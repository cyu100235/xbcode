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
use GuzzleHttp\Client;
use plugin\xbPlugins\exception\CloudAuthException;

/**
 * 插件市场云端接口客户端
 * 真实模式按 README.md 中的接口规范请求云端服务，模拟模式交由 MockCloud 处理。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class CloudClient
{
    /**
     * 获取登录二维码
     * @return array{code:string, url:string}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function loginQrcode(): array
    {
        if (CloudConfig::isMock()) {
            return MockCloud::loginQrcode();
        }
        $data = static::data(static::send('GET', 'xbUser/api/Publics/qrcode'));
        if (empty($data['code']) || empty($data['url'])) {
            throw new Exception('获取云端登录二维码失败');
        }
        return $data;
    }

    /**
     * 检查扫码登录状态
     * @param string $code 登录票据
     * @return array{state:int, token?:array, user?:array}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function checkLogin(string $code): array
    {
        if (CloudConfig::isMock()) {
            return MockCloud::checkLogin($code);
        }
        $response = static::send('GET', 'xbUser/api/Publics/checked', ['code' => $code]);
        $rawCode = (int) ($response['code'] ?? 0);
        // 兼容旧版云端以 202 表示等待扫码
        if ($rawCode === 202) {
            return ['state' => 0];
        }
        $data = static::checkEnvelope($response);
        if (isset($data['state'])) {
            $state = (int) $data['state'];
            if ($state === 1) {
                $token = static::normalizeToken($data['token'] ?? []);
                if (empty($token['access_token'])) {
                    throw new Exception('云端登录失败：未返回访问令牌');
                }
                return [
                    'state' => 1,
                    'token' => $token,
                    'user' => is_array($data['user'] ?? null) ? $data['user'] : [],
                ];
            }
            return ['state' => $state];
        }
        // 兼容旧版云端直接返回 token 与 user 结构
        $token = static::normalizeToken($data['token'] ?? []);
        if (!empty($token['access_token'])) {
            return [
                'state' => 1,
                'token' => $token,
                'user' => is_array($data['user'] ?? null) ? $data['user'] : [],
            ];
        }
        return ['state' => 0];
    }

    /**
     * 退出云端登录
     * @param string|null $token 访问令牌
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function logout(?string $token): void
    {
        if (CloudConfig::isMock()) {
            MockCloud::logout($token);
            return;
        }
        if (empty($token)) {
            return;
        }
        static::checkEnvelope(static::send('POST', 'xbUser/api/Publics/logout', [], $token));
    }

    /**
     * 获取插件市场列表
     * @param string|null $token 可选访问令牌，未登录时传 null
     * @param array $query 查询参数：type、keyword
     * @return array{items:array, total:int}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function pluginList(?string $token = null, array $query = []): array
    {
        if (CloudConfig::isMock()) {
            return MockCloud::pluginList($token, $query);
        }
        $params = [];
        if (!empty($query['type'])) {
            $params['type'] = (string) $query['type'];
        }
        if (!empty($query['keyword'])) {
            $params['keyword'] = (string) $query['keyword'];
        }
        $data = static::data(static::send('GET', 'xbServerApp/api/Plugins/index', $params, $token ?: null));
        if (isset($data['items']) && is_array($data['items'])) {
            return [
                'items' => $data['items'],
                'total' => (int) ($data['total'] ?? count($data['items'])),
            ];
        }
        // 兼容服务端直接返回数组列表
        $items = array_is_list($data) ? $data : [];
        return [
            'items' => $items,
            'total' => count($items),
        ];
    }

    /**
     * 购买插件
     * @param string $token 访问令牌
     * @param string $name 插件标识
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function buyPlugin(string $token, string $name): array
    {
        if (CloudConfig::isMock()) {
            return MockCloud::buyPlugin($token, $name);
        }
        $data = static::data(static::send('POST', 'xbServerApp/api/Plugins/buy', ['name' => $name], $token));
        if (!array_key_exists('paid', $data)) {
            $data['paid'] = true;
        }
        $data['paid'] = (bool) $data['paid'];
        return $data;
    }

    /**
     * 获取插件包下载信息
     * @param string $token 访问令牌
     * @param string $name 插件标识
     * @param string $version 版本号
     * @return array{url:string, md5?:string, size?:int}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function downloadInfo(string $token, string $name, string $version): array
    {
        if (CloudConfig::isMock()) {
            return MockCloud::downloadInfo($token, $name, $version);
        }
        $data = static::data(static::send('POST', 'xbServerApp/api/Plugins/download', [
            'name' => $name,
            'version' => $version,
        ], $token));
        if (empty($data['url'])) {
            throw new Exception('云端未返回插件包下载地址');
        }
        $data['url'] = static::resolveUrl((string) $data['url']);
        return $data;
    }

    /**
     * 下载插件包到本地文件
     * @param string $token 访问令牌
     * @param string $name 插件标识
     * @param string $version 版本号
     * @param string $savePath 保存路径
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function downloadPackage(string $token, string $name, string $version, string $savePath): void
    {
        if (CloudConfig::isMock()) {
            MockCloud::downloadPackage($token, $name, $version, $savePath);
            return;
        }
        $info = static::downloadInfo($token, $name, $version);
        $dir = dirname($savePath);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $tmpPath = $savePath . '.part';
        if (file_exists($tmpPath)) {
            @unlink($tmpPath);
        }
        try {
            $client = new Client([
                'timeout' => 120,
                'connect_timeout' => 10,
                'http_errors' => false,
                'verify' => true,
            ]);
            $response = $client->get($info['url'], [
                'sink' => $tmpPath,
                'headers' => [
                    'User-Agent' => 'xbPlugins/1.0',
                ],
            ]);
            $status = $response->getStatusCode();
            if ($status < 200 || $status >= 300) {
                throw new Exception("插件包下载失败，HTTP 状态码：{$status}");
            }
            if (!is_file($tmpPath) || filesize($tmpPath) <= 0) {
                throw new Exception('插件包下载失败，文件内容为空');
            }
            if (!empty($info['size']) && (int) $info['size'] > 0 && filesize($tmpPath) !== (int) $info['size']) {
                throw new Exception('插件包大小校验失败，文件可能已损坏');
            }
            if (!empty($info['md5']) && md5_file($tmpPath) !== strtolower((string) $info['md5'])) {
                throw new Exception('插件包校验失败，MD5 不一致');
            }
            if (file_exists($savePath)) {
                @unlink($savePath);
            }
            if (!@rename($tmpPath, $savePath)) {
                copy($tmpPath, $savePath);
                @unlink($tmpPath);
            }
        } catch (\Throwable $th) {
            if (file_exists($tmpPath)) {
                @unlink($tmpPath);
            }
            if ($th instanceof Exception) {
                throw $th;
            }
            throw new Exception('插件包下载失败：' . $th->getMessage());
        }
    }

    /**
     * 发送云端请求并返回原始响应数据
     * @param string $method 请求方法
     * @param string $path 接口路径
     * @param array $params 请求参数
     * @param string|null $token 访问令牌
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function send(string $method, string $path, array $params = [], ?string $token = null): array
    {
        $url = rtrim(CloudConfig::cloudUrl(), '/') . '/' . ltrim($path, '/');
        $headers = [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
            'User-Agent' => 'xbPlugins/1.0',
        ];
        if (!empty($token)) {
            $headers['Authorization'] = "Bearer {$token}";
        }
        try {
            $host = request() ? request()->host() : '';
        } catch (\Throwable $th) {
            $host = '';
        }
        if (!empty($host)) {
            $headers['Xb-Server-Host'] = $host;
        }
        $projectName = (string) config('project.name', '');
        if ($projectName !== '') {
            $headers['Xb-Project-Name'] = $projectName;
        }
        $options = [
            'headers' => $headers,
            'timeout' => 15,
            'connect_timeout' => 5,
            'http_errors' => false,
        ];
        if (strtoupper($method) === 'GET') {
            $options['query'] = $params;
        } else {
            $options['json'] = empty($params) ? new \stdClass() : $params;
        }
        try {
            $client = new Client();
            $response = $client->request(strtoupper($method), $url, $options);
        } catch (\Throwable $th) {
            throw new Exception('云端服务连接失败：' . $th->getMessage());
        }
        $status = $response->getStatusCode();
        $body = (string) $response->getBody();
        if ($body === '') {
            throw new Exception("云端服务返回为空（HTTP {$status}）");
        }
        $json = json_decode($body, true);
        if (!is_array($json)) {
            throw new Exception("云端服务返回数据格式错误（HTTP {$status}）");
        }
        return $json;
    }

    /**
     * 解析成功响应数据
     * @param array $response 云端响应
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function data(array $response): array
    {
        return static::checkEnvelope($response);
    }

    /**
     * 校验响应状态码并返回 data
     * @param array $response 云端响应
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function checkEnvelope(array $response): array
    {
        $code = isset($response['code']) ? (int) $response['code'] : null;
        if ($code === null) {
            throw new Exception('云端服务返回格式错误，缺少状态码');
        }
        if (in_array($code, [0, 200], true)) {
            $data = $response['data'] ?? [];
            return is_array($data) ? $data : [];
        }
        $msg = (string) ($response['msg'] ?? $response['message'] ?? '云端服务请求失败');
        if (in_array($code, [401, 12000], true)) {
            CloudAuth::clear();
            throw new CloudAuthException($msg ?: '云端账号登录已失效，请重新登录');
        }
        throw new Exception($msg);
    }

    /**
     * 统一令牌返回结构
     * @param mixed $token
     * @return array{access_token:string, expires_in:int}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function normalizeToken(mixed $token): array
    {
        if (is_string($token)) {
            return [
                'access_token' => $token,
                'expires_in' => 604800,
            ];
        }
        if (!is_array($token)) {
            return ['access_token' => '', 'expires_in' => 604800];
        }
        return [
            'access_token' => (string) ($token['access_token'] ?? $token['token'] ?? ''),
            'expires_in' => (int) ($token['expires_in'] ?? $token['expire_in'] ?? 604800),
        ];
    }

    /**
     * 解析相对下载地址
     * @param string $url 下载地址
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function resolveUrl(string $url): string
    {
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        $parts = parse_url(CloudConfig::cloudUrl());
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return $url;
        }
        $origin = $parts['scheme'] . '://' . $parts['host'];
        if (!empty($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }
        if (str_starts_with($url, '/')) {
            return $origin . $url;
        }
        return rtrim(CloudConfig::cloudUrl(), '/') . '/' . ltrim($url, '/');
    }
}
