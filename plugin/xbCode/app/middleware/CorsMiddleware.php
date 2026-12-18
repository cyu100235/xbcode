<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\app\middleware;

use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

/**
 * 跨域中间件
 *
 * 只对白名单内的来源回写 CORS 头。早期实现把请求头 Origin 原样回写，
 * 并固定带上 Access-Control-Allow-Credentials: true，等于任何站点都能携带登录态
 * 跨域读取本站响应，属于跨域资源共享（CORS）配置缺陷。
 * 白名单通过 .env 的 CORS_ALLOWED_ORIGINS 声明，多个来源用英文逗号分隔。
 * 同源请求不输出跨域头即可，浏览器本就不会对同源响应做跨域校验；
 * 因此不再依据 Host 请求头判定同源，避免伪造 Host（DNS 重绑定）绕过白名单。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class CorsMiddleware implements MiddlewareInterface
{
    /**
     * 允许的跨域请求方法
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected const ALLOW_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];

    /**
     * 客户端未声明需放行的请求头时的兜底列表
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected const DEFAULT_ALLOW_HEADERS = ['Authorization', 'Content-Type', 'Accept', 'Origin', 'X-Requested-With'];

    /**
     * 处理请求
     * @param \Webman\Http\Request $request
     * @param callable $handler
     * @return \Webman\Http\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function process(Request $request, callable $handler): Response
    {
        // 规范化来源：缺失（非同源跨域场景）或非法时不输出任何跨域头
        $origin = $this->normalizeOrigin((string) $request->header('origin', ''));
        if ($origin === '' || !in_array($origin, $this->allowedOrigins(), true)) {
            return $handler($request);
        }
        // 预检请求直接应答，避免进入后续鉴权、路由环节返回 401/404 导致预检失败
        if ($request->method() === 'OPTIONS' && $request->header('access-control-request-method')) {
            $response = response('', 204);
        } else {
            // 继续向洋葱芯穿越，直至执行控制器得到响应
            $response = $handler($request);
        }
        // 回写规范化后的来源，既与白名单严格一致，也不会把 Origin 里的换行写进响应头
        $headers = [
            'Access-Control-Allow-Origin' => $origin,
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Allow-Methods' => implode(', ', static::ALLOW_METHODS),
            'Access-Control-Allow-Headers' => $this->allowHeaders($request),
            // 跨域下载需要读取文件名，见 builder/Components/Action/DownloadAction
            'Access-Control-Expose-Headers' => 'Content-Disposition',
            'Access-Control-Max-Age' => '86400',
            // 响应内容随来源变化，避免代理或缓存把某个来源的头复用给其它来源
            'Vary' => $this->mergeVary($response),
        ];
        // 逐个覆盖写入，避免 withHeaders 的递归合并产生重复响应头
        foreach ($headers as $name => $value) {
            $response->withHeader($name, $value);
        }
        // 返回响应
        return $response;
    }

    /**
     * 解析配置的来源白名单
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function allowedOrigins(): array
    {
        $origins = [];
        foreach (explode(',', (string) config('plugin.xbCode.cors.allowed_origins', '')) as $item) {
            $origin = $this->normalizeOrigin($item);
            if ($origin !== '') {
                $origins[] = $origin;
            }
        }
        return $origins;
    }

    /**
     * 规范化来源地址
     * 仅接受 http/https 的协议 + 域名 + 端口，带路径、参数、空白或换行的一律视为非法
     * @param string $origin
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function normalizeOrigin(string $origin): string
    {
        $origin = trim($origin);
        if ($origin === '' || strlen($origin) > 255 || strpbrk($origin, " \t\r\n") !== false) {
            return '';
        }
        $parts = parse_url($origin);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }
        $scheme = strtolower((string) $parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return '';
        }
        if (!empty($parts['user']) || !empty($parts['query']) || !empty($parts['fragment'])) {
            return '';
        }
        if (!empty($parts['path']) && $parts['path'] !== '/') {
            return '';
        }
        $host = strtolower((string) $parts['host']);
        $port = $parts['port'] ?? null;
        return $port ? "{$scheme}://{$host}:{$port}" : "{$scheme}://{$host}";
    }

    /**
     * 允许的请求头
     * 以客户端声明为准，但只保留合法字符，避免把任意内容写进响应头
     * @param \Webman\Http\Request $request
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function allowHeaders(Request $request): string
    {
        $declared = (string) preg_replace(
            '/[^A-Za-z0-9\-_, ]/',
            '',
            (string) $request->header('access-control-request-headers', '')
        );
        $declared = trim($declared);
        return $declared === '' ? implode(', ', static::DEFAULT_ALLOW_HEADERS) : $declared;
    }

    /**
     * 合并 Vary 响应头
     * 响应中已有 Vary（如 Accept-Encoding）时追加 Origin，避免覆盖掉原有值
     * @param \Webman\Http\Response $response
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function mergeVary(Response $response): string
    {
        $vary = trim((string) $response->getHeader('Vary'));
        if ($vary === '') {
            return 'Origin';
        }
        return stripos($vary, 'origin') !== false ? $vary : "{$vary}, Origin";
    }
}
