<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDeveloper\command;

use Workerman\Worker;
use plugin\xbCode\utils\FrameUtil;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * 启动本地 HTTP 服务（用于 Windows 单文件 exe 桌面运行）
 *
 * Windows 单文件 phar 模式下 webman start 只会拉起 config/process.php 里的首个进程，
 * 不会加载 plugin/xbCode/config/process.php 中的 HTTP 服务，因此由本命令直接创建 HTTP Worker。
 *
 * 命令示例：
 *      xbcode.exe xb-serve
 *
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class BuildServe extends Command
{
    /**
     * 命令名称
     * @var string
     */
    protected static $defaultName = 'xb-serve';

    /**
     * 命令描述
     * @var string
     */
    protected static $defaultDescription = '启动 xbCode HTTP 服务（单文件桌面运行模式）';

    /**
     * 执行命令
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // 确保运行目录存在
        $paths = [
            runtime_path(),
            runtime_path('logs'),
            runtime_path('views'),
            xb_public_path('attachment'),
        ];
        foreach ($paths as $path) {
            if (!is_dir($path)) {
                @mkdir($path, 0777, true);
            }
        }
        // 读取服务端口与监听地址
        $port = FrameUtil::xbServerPort();
        $listenHost = (string) env('SERVER_LISTEN_HOST', '0.0.0.0');
        $config = (array) config('server', []);
        if (!empty($config['pid_file'])) {
            Worker::$pidFile = $config['pid_file'];
        }
        if (!empty($config['stdout_file'])) {
            Worker::$stdoutFile = $config['stdout_file'];
        }
        if (!empty($config['log_file'])) {
            Worker::$logFile = $config['log_file'];
        }
        // 创建 HTTP Worker（Windows 单文件模式仅支持单进程）
        $worker = new Worker("http://{$listenHost}:{$port}", []);
        $worker->name = 'xbcode';
        $worker->count = 1;
        $worker->onWorkerStart = function ($worker) {
            $app = new \Webman\App(
                config('app.request_class', \support\Request::class),
                \support\Log::channel('default'),
                app_path(),
                public_path()
            );
            $worker->onMessage = [$app, 'onMessage'];
            call_user_func([$app, 'onWorkerStart'], $worker);
        };
        $adminPath = ltrim(FrameUtil::getBackendUrl(), '/');
        $output->writeln("xbCode 服务已启动：http://127.0.0.1:{$port}/{$adminPath}");
        Worker::runAll();
        return self::SUCCESS;
    }
}
