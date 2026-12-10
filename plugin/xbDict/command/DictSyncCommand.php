<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDict\command;

use plugin\xbCode\api\Mysql;
use plugin\xbDict\api\DictApi;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * 重建数据字典
 *
 * 重新扫描各插件 enum、app/enum 目录下的枚举类并写入字典：
 * 保留后台已修改的显示名称，补充新增枚举项，清理已移除的枚举项。
 *
 * 命令示例：
 *   php webman xb-dict:sync
 *
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class DictSyncCommand extends Command
{
    /**
     * 命令名称
     * @var string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static $defaultName = 'xb-dict:sync';

    /**
     * 命令描述
     * @var string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static $defaultDescription = '重建数据字典（扫描各插件枚举类并重新入库）';

    /**
     * 执行命令
     * @param InputInterface  $input
     * @param OutputInterface $output
     * @return int
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // 字典表不存在时跳过（插件未安装或首次部署尚未建表）
        if (!Mysql::hasTable('dict')) {
            $output->writeln('<fg=yellow>未检测到数据字典数据表，跳过字典重建</fg=yellow>');
            return self::SUCCESS;
        }

        try {
            $result = DictApi::installAction()->syncAll();
        } catch (\Throwable $th) {
            $output->writeln("<fg=red>字典重建失败：{$th->getMessage()}</fg=red>");
            // 字典同步失败不影响部署流程
            return self::SUCCESS;
        }

        $synced = 0;
        $skipped = [];
        foreach ($result as $plugin => $item) {
            $synced += count($item['synced'] ?? []);
            foreach ($item['skipped'] ?? [] as $class) {
                $skipped[] = $class;
            }
        }
        $output->writeln("<info>字典重建完成，同步 {$synced} 个枚举类的字典数据</info>");
        if ($skipped) {
            $output->writeln('<comment>已跳过 ' . count($skipped) . ' 个被管理员修改过的字典（保持原样）：</comment>');
            foreach ($skipped as $class) {
                $output->writeln("  - {$class}");
            }
        }
        return self::SUCCESS;
    }
}
