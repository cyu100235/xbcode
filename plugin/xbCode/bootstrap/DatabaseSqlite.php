<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\bootstrap;

use Throwable;
use Webman\Config;

/**
 * SQLite 数据库配置注入
 *
 * 安装时若选择 SQLite，安装程序会在 .env 中写入 DB_TYPE = sqlite。
 * 项目根目录 config/think-orm.php 的驱动类型写死为 mysql，按约定不能改根目录配置，
 * 因此在启动早期用 Config::load 注入覆盖片段（data/database-sqlite），
 * 仅当 DB_TYPE=sqlite 时将默认连接切换为 sqlite，未启用时覆盖片段返回空数组不生效。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class DatabaseSqlite
{
    /**
     * 应用 SQLite 数据库配置覆盖
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function apply(): void
    {
        $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'database-sqlite';
        if (!is_dir($dir)) {
            return;
        }
        try {
            // 覆盖片段目录按根级键合并，app.php 仅为满足框架扫描前提，用 exclude 跳过
            Config::load($dir, ['app']);
        } catch (Throwable $e) {
            // 配置注入属于部署增强，异常时退回框架默认配置，不阻断进程启动
        }
    }
}
