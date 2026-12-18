<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */

/**
 * 跨域配置
 * 默认不放行任何跨域来源（同源请求本就不需要跨域头）。
 * 确有跨域需求时在 .env 里声明 CORS_ALLOWED_ORIGINS，多个来源用英文逗号分隔，
 * 形如 https://a.example.com,https://b.example.com。
 * 不要配置成 *：带凭据的跨域请求不允许通配符，也不应无条件放行任意站点。
 */
return [
    'allowed_origins' => (string) env('CORS_ALLOWED_ORIGINS', ''),
];
