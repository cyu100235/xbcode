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
 * 核心插件更新检测脚本（独立进程执行）
 *
 * 由 bootstrap/PluginUpdateBootstrap 在框架启动后以独立进程方式拉起，
 * 避免首次浅克隆较大插件（如 xbCode 约 27MB）时阻塞 HTTP 工作进程的事件循环。
 *
 * 手动执行：
 *   php plugin/xbCode/script/plugin-update-check.php
 * 清理缓存（runtime/plugin-update，约 30MB）：
 *   删除该目录即可，下次检测会重新浅克隆
 */
use plugin\xbCode\api\PluginUpdateCheckApi;

$root = dirname(__DIR__, 3);
chdir($root);

require_once $root . '/vendor/autoload.php';
require_once $root . '/support/bootstrap.php';

try {
    PluginUpdateCheckApi::notice();
    exit(0);
} catch (\Throwable $th) {
    // 后台检测失败不应影响任何业务流程
    exit(1);
}
