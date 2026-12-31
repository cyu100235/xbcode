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

use plugin\xbDeveloper\api\ServerExeApi;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * 打包 phar（覆盖 webman 内置 build:phar，改为剪枝遍历加速 Windows 打包）
 *
 * 原实现使用 Phar::buildFromDirectory，会先完整遍历 node_modules / .git / runtime 等
 * 被排除的大目录再过滤，Windows 下远超 staticphp 的 300 秒超时限制；本命令按同一套
 * 排除规则剪枝目录，产出与之一致的 phar，供 staticphp:package 合并为单文件程序。
 *
 * 命令示例：
 *      php -d phar.readonly=0 webman build:phar
 *
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class BuildPhar extends Command
{
    /**
     * 命令名称
     * @var string
     */
    protected static $defaultName = 'build:phar';

    /**
     * 命令描述
     * @var string
     */
    protected static $defaultDescription = '将项目打包为 phar（排除开发期大目录，供 staticphp 生成单文件程序）';

    /**
     * 执行命令
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            ServerExeApi::make()->buildPhar(static function (string $line) use ($output): void {
                $output->writeln($line);
            });
            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
    }
}
