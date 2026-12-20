<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDeveloper\utils;

use Exception;

/**
 * GIT工具类
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class GitUtil
{
    /**
     * 克隆仓库
     * @param string $url 仓库地址
     * @param string $targetPath 克隆路径
     * @param string $branch 分支名称
     * @throws Exception
     * @return string|bool|null
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function clone(string $url, string $targetPath, string $branch = '')
    {
        // 验证函数是否开启
        self::verifyExec('shell_exec');
        if (!is_dir($targetPath)) {
            mkdir($targetPath, 0777, true);
        }
        // 转换路径
        $url = escapeshellcmd($url);
        // 克隆命令
        $command = "git clone {$url} {$targetPath} 2>&1";
        if (!empty($branch)) {
            $command = "git clone -b {$branch} {$url} {$targetPath} 2>&1";
        }
        // 执行命令
        $output = shell_exec($command);
        if (empty($output)) {
            throw new Exception("克隆失败，请检查仓库地址");
        }
        return $output;
    }

    /**
     * 创建插件子模块
     * @param string $url 仓库地址
     * @param string $name 插件标识
     * @throws Exception
     * @return bool|string|null
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function subModules(string $url,string $name)
    {
        // 验证函数是否开启
        self::verifyExec('shell_exec');
        // 获取仓库模块列表
        $modules = static::getModules();
        if (in_array($name, $modules)) {
            throw new Exception('该插件标识已经存在');
        }
        // 目标地址
        $targetPath = "plugin/{$name}";
        // 转换路径
        $url = escapeshellcmd($url);
        // 克隆命令
        $command = "git submodule add -f {$url} {$targetPath} 2>&1";
        if (!empty($branch)) {
            $command = "git submodule add -f {$branch} {$url} {$targetPath} 2>&1";
        }
        // 执行命令
        $output = shell_exec($command);
        if (empty($output)) {
            throw new Exception("克隆子模块失败，请检查仓库地址");
        }
        return $output;
    }

    /**
     * 克隆递归克隆主项目和子模块仓库
     * @param string $url 仓库地址
     * @param string $targetPath 克隆路径
     * @param string $branch 分支名称
     * @throws Exception
     * @return bool|string|null
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 cy958416459@qq.com
     */
    public static function cloneModules(string $url, string $targetPath, string $branch = '')
    {
        // 验证函数是否开启
        self::verifyExec('shell_exec');
        if (!is_dir($targetPath)) {
            mkdir($targetPath, 0777, true);
        }
        // 转换路径
        $url = escapeshellcmd($url);
        // 克隆命令
        $command = "git clone --recurse-submodules {$url} {$targetPath} 2>&1";
        if (!empty($branch)) {
            $command = "git clone --recurse-submodules -b {$branch} {$url} {$targetPath} 2>&1";
        }
        // 执行命令
        $output = shell_exec($command);
        if (empty($output)) {
            throw new Exception("克隆失败，请检查仓库地址");
        }
        return $output;
    }
    
    /**
     * 将本地插件目录关联至远程仓库并推送代码
     * 远程仓库可为空仓库，也可仅有 README.md、README.en.md 等初始化文件
     * @param string $url 仓库地址
     * @param string $dirPath 本地插件目录
     * @param string $commit 提交信息
     * @throws Exception
     * @return string 推送分支名称
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function linkRepository(string $url, string $dirPath, string $commit = '')
    {
        self::verifyExec('exec');
        if (!is_dir($dirPath)) {
            throw new Exception('插件目录不存在');
        }
        if (is_dir($dirPath . '/.git') || is_file($dirPath . '/.git')) {
            throw new Exception('插件目录已是Git仓库');
        }
        $dir = escapeshellarg($dirPath);
        $remote = escapeshellarg($url);
        // 获取仓库默认分支，空仓库返回空字符串
        $branch = static::remoteBranch($url);
        // 初始化本地仓库
        static::runCommand("git init", $dir, '初始化Git仓库失败');
        // 绑定远程仓库
        static::runCommand("git remote add origin {$remote}", $dir, '绑定远程仓库失败');
        if ($branch === '') {
            // 空仓库：无提交记录，直接沿用本地默认分支
            [$branch, $code] = static::execute("cd {$dir} && git symbolic-ref --short HEAD");
            $branch = trim($branch);
            if ($code !== 0 || $branch === '' || !preg_match('/^[0-9A-Za-z._\/-]+$/', $branch)) {
                throw new Exception('获取仓库默认分支失败');
            }
        } else {
            // 本地分支对齐远程默认分支后再合并提交记录
            static::runCommand("git symbolic-ref HEAD refs/heads/{$branch}", $dir, '设置本地分支失败');
            static::runCommand("git fetch origin", $dir, '拉取远程仓库失败');
            static::runCommand("git reset -q --mixed FETCH_HEAD", $dir, '合并远程仓库失败');
            // 远程仓库仅允许存在初始化说明文件，避免覆盖已有插件代码
            $tree = static::runCommand("git ls-tree -r --name-only FETCH_HEAD", $dir, '读取远程仓库文件列表失败');
            $files = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', trim($tree)) ?: [])));
            $allowFiles = ['README.md', 'README.en.md'];
            $unexpected = array_diff($files, $allowFiles);
            if (!empty($unexpected)) {
                throw new Exception('远程仓库已存在业务文件（' . implode('、', array_slice($unexpected, 0, 5)) . '），请改用「从仓库创建」');
            }
            // 恢复仓库独有文件（如 README.en.md），本地已存在文件保留本地内容
            foreach ($files as $file) {
                if (file_exists($dirPath . '/' . $file)) {
                    continue;
                }
                static::runCommand("git checkout FETCH_HEAD -- " . escapeshellarg($file), $dir, "恢复远程文件 {$file} 失败");
            }
        }
        // 未设置提交者身份时补充默认身份，避免无全局配置时提交失败
        if (trim(static::execute("cd {$dir} && git config user.name")[0]) === '') {
            static::runCommand("git config user.name xbCode", $dir, '设置提交者名称失败');
        }
        if (trim(static::execute("cd {$dir} && git config user.email")[0]) === '') {
            static::runCommand("git config user.email xbcode@xbcode.net", $dir, '设置提交者邮箱失败');
        }
        // 暂存并提交插件代码
        static::runCommand("git add -A", $dir, '暂存插件文件失败');
        $message = $commit === '' ? 'feat: 初始化插件代码仓库' : $commit;
        static::runCommand("git commit -m " . escapeshellarg($message), $dir, '提交插件代码失败');
        // 推送至远程仓库
        static::runCommand("git push -u origin {$branch}", $dir, '推送仓库失败');
        return $branch;
    }

    /**
     * 移除目录下的Git仓库信息（用于关联失败回滚）
     * @param string $dirPath 目标目录
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function removeRepository(string $dirPath)
    {
        $gitPath = $dirPath . '/.git';
        if (!file_exists($gitPath) && !is_link($gitPath)) {
            return;
        }
        if (is_dir($gitPath) && !is_link($gitPath)) {
            static::removeDirectory($gitPath);
            return;
        }
        unlink($gitPath);
    }

    /**
     * 递归删除目录
     * @param string $path 目录路径
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static function removeDirectory(string $path)
    {
        $items = scandir($path) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $itemPath = "{$path}/{$item}";
            if (is_dir($itemPath) && !is_link($itemPath)) {
                static::removeDirectory($itemPath);
                continue;
            }
            // Git对象文件为只读，需先恢复写权限再删除
            if (!is_writable($itemPath)) {
                @chmod($itemPath, 0666);
            }
            @unlink($itemPath);
        }
        if (!is_writable($path)) {
            @chmod($path, 0777);
        }
        @rmdir($path);
    }

    /**
     * 获取远程仓库默认分支，空仓库返回空字符串
     * @param string $url 仓库地址
     * @throws Exception
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function remoteBranch(string $url): string
    {
        [$output, $code] = static::execute("git ls-remote --symref " . escapeshellarg($url) . " HEAD");
        if ($code !== 0) {
            throw new Exception('无法访问Git仓库：' . trim($output));
        }
        // 空仓库无任何引用，输出为空
        if (trim($output) === '') {
            return '';
        }
        $branch = '';
        if (preg_match('/^ref:\s+refs\/heads\/(\S+)\s+HEAD/m', $output, $match)) {
            $branch = $match[1];
        } elseif (preg_match('/refs\/heads\/(\S+)/', $output, $match)) {
            $branch = $match[1];
        }
        if ($branch === '' || !preg_match('/^[0-9A-Za-z._\/-]+$/', $branch)) {
            throw new Exception('无法识别仓库默认分支');
        }
        return $branch;
    }

    /**
     * 在指定目录下执行命令
     * @param string $command 命令
     * @param string $dir 已转义的目录
     * @param string $message 失败提示
     * @throws Exception
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function runCommand(string $command, string $dir, string $message): string
    {
        [$output, $code] = static::execute("cd {$dir} && {$command}");
        if ($code !== 0) {
            $detail = trim($output);
            throw new Exception($detail === '' ? $message : "{$message}：{$detail}");
        }
        return $output;
    }

    /**
     * 执行命令并获取输出与退出码
     * @param string $command 命令
     * @throws Exception
     * @return array [输出内容, 退出码]
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function execute(string $command): array
    {
        self::verifyExec('exec');
        $lines = [];
        $code = 0;
        exec("{$command} 2>&1", $lines, $code);
        return [implode("\n", $lines), (int) $code];
    }

    /**
     * 判断目标目录是否git仓库或子模块
     * @param string $dirPath
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 cy958416459@qq.com
     */
    public static function hasGitRepository(string $dirPath): bool
    {
        if (!is_dir($dirPath)) {
            return false;
        }
        $name = basename($dirPath);
        $modulePath = base_path("/.git/modules/plugin/{$name}");
        if (is_dir($dirPath . '/.git') || is_file($dirPath . '/.git') || is_dir($modulePath)) {
            return true;
        }
        return false;
    }
    
    /**
     * 推送代码至远程仓库
     * @param string $path 仓库路径
     * @param string $commit 提交信息
     * @throws Exception
     * @return bool|string|null
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 cy958416459@qq.com
     */
    public static function push(string $path, string $commit)
    {
        self::verifyExec('shell_exec');
        if (!is_dir($path)) {
            throw new Exception('仓库目录不存在');
        }
        if (!is_writable($path)) {
            throw new Exception('仓库目录无写权限');
        }
        if (empty($commit)) {
            throw new Exception('提交信息不能为空');
        }
        // 判断是否有文件变动
        $command = "cd {$path} && git status 2>&1";
        $output = (string) shell_exec($command);
        if (empty($output)) {
            throw new Exception('判断文件变动失败，请检查仓库地址');
        }
        if (str_contains($output, 'nothing to commit')) {
            throw new Exception('没有可提交的变更，请先修改文件');
        }
        // 转义提交信息，防止命令注入
        $commit = escapeshellarg($commit);
        // 添加所有文件
        $command = "cd {$path} && git add . 2>&1";
        $output = (string) shell_exec($command);
        $outputLower = strtolower($output);
        if (str_contains($outputLower, 'error') || str_contains($outputLower, 'fatal')) {
            throw new Exception('添加文件失败：' . trim($output));
        }
        // 添加提交信息
        $command = "cd {$path} && git commit -m {$commit} 2>&1";
        $output = (string) shell_exec($command);
        $outputLower = strtolower($output);
        if (empty($output)) {
            throw new Exception('添加提交信息失败，请检查仓库地址');
        }
        if (str_contains($outputLower, 'error') || str_contains($outputLower, 'fatal')) {
            throw new Exception('添加提交信息失败：' . trim($output));
        }
        if (str_contains($outputLower, 'nothing to commit')) {
            throw new Exception('没有可提交的变更，请先修改文件');
        }
        // 提交推送仓库
        $command = "cd {$path} && git push 2>&1";
        $output = shell_exec($command);
        if (empty($output)) {
            throw new Exception('推送仓库失败，请检查仓库地址');
        }
        // 判断推送是否成功：输出中包含 error 或 fatal 则视为失败
        $outputLower = strtolower($output);
        if (str_contains($outputLower, 'error') || str_contains($outputLower, 'fatal')) {
            throw new Exception('推送失败：' . trim($output));
        }
        // 判断仓库是否最新
        if (str_contains($outputLower, 'up-to-date')) {
            throw new Exception('仓库已最新，无需推送');
        }
        return $output;
    }

    /**
     * 拉取更新
     * @param string $path
     * @throws Exception
     * @return bool|string|null
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function pull(string $path)
    {
        // 验证函数是否开启
        self::verifyExec('shell_exec');
        if (!is_dir($path)) {
            throw new Exception('仓库目录不存在');
        }
        // 克隆命令
        $command = "cd {$path} && git pull 2>&1";
        // 执行命令
        $output = shell_exec($command);
        if (empty($output)) {
            throw new Exception("拉取更新失败，请检查仓库地址");
        }
        return $output;
    }

    /**
     * 获取最近提交记录
     * @param string $dirPath
     * @param int $limit
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 cy958416459@qq.com
     */
    public static function getCommitList(string $dirPath, int $limit = 10)
    {
        self::verifyExec('shell_exec');
        if (!is_dir($dirPath)) {
            throw new Exception('仓库目录不存在');
        }
        // 获取提交信息命令（日期格式：yyyy-MM-dd HH:mm:ss，正序排列）
        $command = "cd {$dirPath} && git log -n {$limit} --reverse --pretty=format:'{\"commit\":\"%h\",\"author\":\"%an\",\"date\":\"%ad\",\"subject\":\"%s\"}' --date=format:'%Y-%m-%d %H:%M:%S'";
        // 执行命令
        $output = shell_exec($command);
        if (empty($output)) {
            throw new Exception("获取提交信息失败，请检查仓库地址");
        }
        // 将输出按行分割并转换为数组
        $lines = array_filter(explode("\n", $output), fn($line) => !empty(trim($line)));
        $data = [];
        foreach ($lines as $line) {
            $json = json_decode($line, true);
            if ($json !== null) {
                $data[] = $json;
            }
        }
        return $data;
    }

    /**
     * 获取子仓库模块列表
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getModules()
    {
        $modulePath = base_path('/.git/modules/plugin');
        if (!is_dir($modulePath)) {
            return [];
        }
        $modules = xb_glob($modulePath . '/*', GLOB_ONLYDIR);
        $modules = array_map(function ($module) {
            $module = str_replace("\\", '/', $module);
            return basename($module);
        }, $modules);
        return $modules;
    }

    /**
     * 验证函数是否开启
     * @param string $funName
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function verifyExec(string $funName = 'exec')
    {
        if (!function_exists($funName)) {
            throw new Exception("应用插件操作，未开启【{$funName}】函数");
        }
    }
}
