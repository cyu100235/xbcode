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

use plugin\xbCode\utils\FrameUtil;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use plugin\xbCode\command\install\EnvironmentUtil;
use plugin\xbCode\command\install\InstallRunner;

/**
 * 桌面安装器专用安装命令
 *
 * Windows 命令行参数按系统 ANSI 编码传递，直接通过 --web-name 等参数传入中文会乱码，
 * 因此由安装器把 UTF-8 的安装信息写入 JSON 文件，本命令读取后复用 InstallRunner 完成安装，
 * 并以纯 ASCII JSON 输出结果（ok / message / admin_url / port）。
 *
 * 命令示例：
 *      xbcode.exe xb-build-install --config=data/install.json --force
 *
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class BuildInstall extends Command
{
    /**
     * 命令名称
     * @var string
     */
    protected static $defaultName = 'xb-build-install';

    /**
     * 命令描述
     * @var string
     */
    protected static $defaultDescription = '桌面安装器安装命令（从 UTF-8 JSON 文件读取安装信息）';

    /**
     * 配置命令
     * @return void
     */
    protected function configure()
    {
        $this->addOption('config', null, InputOption::VALUE_REQUIRED, '安装信息 JSON 文件路径');
        $this->addOption('force', null, InputOption::VALUE_NONE, '系统已安装时强制重新安装');
    }

    /**
     * 执行命令
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $result = $this->install($input);
            $output->writeln(json_encode($result));
            return self::SUCCESS;
        } catch (\Throwable $th) {
            $output->writeln(json_encode([
                'ok' => false,
                'message' => $th->getMessage(),
            ]));
            return self::FAILURE;
        }
    }

    /**
     * 执行安装
     * @param InputInterface $input
     * @throws \Throwable
     * @return array
     */
    protected function install(InputInterface $input): array
    {
        $configFile = (string) $input->getOption('config');
        if ($configFile === '' || !is_file($configFile)) {
            throw new \Exception('安装配置文件不存在');
        }
        $content = (string) file_get_contents($configFile);
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        $config = json_decode($content, true);
        if (!is_array($config)) {
            throw new \Exception('安装配置文件解析失败');
        }
        $force = (bool) $input->getOption('force');
        if (FrameUtil::checked() && !$force) {
            throw new \Exception('系统已经安装完成，如需重新安装请使用 --force 参数');
        }
        // 环境检测
        $failed = [];
        foreach (EnvironmentUtil::get() as $group) {
            foreach ($group['children'] as $item) {
                if (empty($item['status'])) {
                    $failed[] = "{$group['title']}-{$item['title']}";
                }
            }
        }
        if (!empty($failed)) {
            throw new \Exception('环境检测未通过：' . implode('；', $failed));
        }
        // 整理安装信息
        $database = array_merge([
            'type' => 'sqlite',
            'host' => '',
            'port' => '',
            'database' => 'data/db',
            'username' => '',
            'password' => '',
            'prefix' => 'xb_',
        ], (array) ($config['database'] ?? []));
        $database['type'] = strtolower(trim((string) $database['type'])) === 'sqlite' ? 'sqlite' : 'mysql';
        if ($database['type'] === 'sqlite') {
            $database['database'] = InstallRunner::resolveSqlitePath((string) $database['database']);
        }
        $redis = (array) ($config['redis'] ?? []);
        $redis['enabled'] = (string) ($redis['enabled'] ?? '10') === '20' ? '20' : '10';
        if ($redis['enabled'] !== '20') {
            $redis = ['enabled' => '10'];
        }
        $site = array_merge([
            'web_name' => '积木云',
            'web_url' => 'http://127.0.0.1',
            'username' => 'admin',
            'password' => '123456',
        ], (array) ($config['site'] ?? []));
        // 校验
        InstallRunner::verifyDatabase($database);
        InstallRunner::verifyRedis($redis);
        InstallRunner::verifySite($site);
        $nullOutput = new NullOutput();
        $runner = new InstallRunner($database, $redis, $site, $nullOutput);
        $runner->precheck(true);
        $runner->installStructure();
        $runner->installData();
        $runner->writeConfig();
        $this->seedCityData();
        $info = $runner->getCompleteInfo();
        return [
            'ok' => true,
            'message' => $info['message'] ?? '安装成功',
            'admin_url' => $info['admin_url'] ?? '/backend/',
            'port' => $runner->getServerPort(),
        ];
    }

    /**
     * 预置地区联动数据，避免首次启动时远程下载阻塞服务启动
     * @return void
     */
    protected function seedCityData(): void
    {
        try {
            $source = base_path('plugin/xbDeveloper/data/city/city.json');
            if (!is_file($source)) {
                return;
            }
            $target = runtime_path('temp/city.json');
            if (is_file($target) && filesize($target) > 0) {
                return;
            }
            $dir = dirname($target);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            @copy($source, $target);
        } catch (\Throwable $th) {
        }
    }
}
