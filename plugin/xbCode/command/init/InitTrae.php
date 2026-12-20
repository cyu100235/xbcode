<?php
/**
 * 安装 .trae 规则文件
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\command\init;

use Exception;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * 安装 .trae 规则文件
 *
 * 把插件 data/trae 下的规则模板复制到项目根目录的 .trae 目录。
 * 目标文件已存在时跳过，避免覆盖项目自己维护的规则。
 *
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class InitTrae
{
    /**
     * 规则文件列表
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static array $files = [
        [
            'from' => '/plugin/xbCode/data/trae/git-commit-message.md',
            'to' => '/.trae/rules/git-commit-message.md',
            'remarks' => '安装提交信息规则文件完成...',
        ],
    ];

    /**
     * 执行安装
     * @param OutputInterface|null $output 命令行输出
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function execute(?OutputInterface $output = null): void
    {
        foreach (self::$files as $value) {
            $oldPath = base_path($value['from']);
            $newPath = base_path(false) . $value['to'];
            if (!file_exists($oldPath)) {
                throw new Exception("{$oldPath} 文件不存在");
            }
            // 已存在则跳过，不覆盖用户自行维护的规则
            if (file_exists($newPath)) {
                $output?->writeln("{$value['remarks']}（目标已存在，跳过）");
                continue;
            }
            if (!is_dir(dirname($newPath))) {
                mkdir(dirname($newPath), 0755, true);
            }
            copy($oldPath, $newPath);
            $output?->writeln($value['remarks']);
        }
    }
}
