<?php
namespace Deployer;

require 'recipe/common.php';

/*
|--------------------------------------------------------------------------
| 单文件二进制部署环境说明（在项目根目录执行）
|--------------------------------------------------------------------------
|
|   test —— 测试环境
|   prod —— 生产环境
|
| 单文件二进制部署模板（本文件需通过 -f deploy.binary.php 指定）；默认 deploy.php 为 Git 源码部署模板。
| 服务端只部署单文件二进制 build/xbcode（.env、nginx.conf、runtime、
| public/attachment 走 shared 软链）；每次执行 deploy 前会自动在本地构建一次最新二进制。
| 源码需由 tinywan/webman-staticphp 打包（staticphp:package），不依赖 Git 仓库与分支。
|
| 常用命令（末尾的 <环境> 换成 test 或 prod）：
|
| 0) 先确认配置和连通性
|    php vendor/bin/dep -f deploy.binary.php config <环境>
|    php vendor/bin/dep -f deploy.binary.php ssh <环境>
|
| 1) 查看可用命令/任务树
|    php vendor/bin/dep -f deploy.binary.php list
|    php vendor/bin/dep -f deploy.binary.php tree deploy
|
| 2) 首次部署
|    php vendor/bin/dep -f deploy.binary.php deploy:setup <环境>
|    php vendor/bin/dep -f deploy.binary.php deploy <环境>
|    php vendor/bin/dep -f deploy.binary.php webman:start <环境>
|
| 3) 常规发布
|    php vendor/bin/dep -f deploy.binary.php deploy test
|    php vendor/bin/dep -f deploy.binary.php deploy prod
|
| 4) 发布信息（可选）
|    php vendor/bin/dep -f deploy.binary.php deploy:info <环境>
|
| 5) 查看发布记录
|    php vendor/bin/dep -f deploy.binary.php releases <环境>
|
| 6) 回滚到上一版本
|    php vendor/bin/dep -f deploy.binary.php rollback <环境>
|
| 7) 回滚到指定版本（先看 releases，再指定 revision）
|    php vendor/bin/dep -f deploy.binary.php releases <环境>
|    php vendor/bin/dep -f deploy.binary.php rollback <环境> --revision=12
|
| 8) 仅预览执行计划（不真正执行）
|    php vendor/bin/dep -f deploy.binary.php deploy <环境> --plan
|    php vendor/bin/dep -f deploy.binary.php rollback <环境> --revision=12 --plan
|
| 9) 异常中断后手动解锁
|    php vendor/bin/dep -f deploy.binary.php deploy:unlock <环境>
|
| 10) Webman 运维命令
|    php vendor/bin/dep -f deploy.binary.php webman:status <环境>
|    php vendor/bin/dep -f deploy.binary.php webman:restart <环境>
|
| 11) 远程执行临时命令（排障）
|    php vendor/bin/dep -f deploy.binary.php run <环境> 'ls -lh {{current_path}}/xbcode'
|
| 12) 控制并行度/记录日志（多主机时更常用）
|    php vendor/bin/dep -f deploy.binary.php deploy <环境> --limit=1
|    php vendor/bin/dep -f deploy.binary.php deploy <环境> --log=deploy.log
|
| 13) 显示更详细输出（排障常用）
|    php vendor/bin/dep -f deploy.binary.php deploy <环境> -vvv
|
| 14) 手动单独构建单文件二进制（发布时已自动执行）
|    cd plugin/xbCode && npm run package
|    （或在项目根目录：php -d memory_limit=512M webman staticphp:package）
|
*/

// TODO 以下为默认配置，请根据实际情况进行修改，设置TODO都需要修改

// TODO 项目名（请修改成你的项目名称）
set('application', 'xbcode');

// 发布信息展示名称（单文件二进制部署，不依赖 Git 仓库与分支）
set('what', 'xbcode');

// 每次部署后保留最近发布版本数
set('keep_releases', 5);

// 启用 SSH 复用，提升部署速度
set('ssh_multiplexing', false);

// 避免部分环境下符号链接相对路径问题
set('use_relative_symlink', false);

// 保留共享文件（发布时不会被覆盖）
set('shared_files', [
    // 环境变量
    '.env',
    // Nginx 配置
    'nginx.conf',
]);

// 保留共享目录
set('shared_dirs', [
    // 缓存目录
    'runtime',
    // 附件目录
    'public/attachment'
]);

// 可写目录
set('writable_dirs', ['runtime']);
set('writable_mode', 'chmod');
set('writable_chmod_mode', '775');

// 单文件二进制部署：本地构建产物（发布前由 build:binary 自动生成）
set('binary_file', 'build/xbcode');

// 部署到服务端 release 目录中的二进制文件名
set('binary_name', 'xbcode');

// 发布前本地构建目标（按服务器平台可覆盖）
set('binary_target', 'linux-x86_64');
set('binary_prebuilt', 'bulk');

// TODO 测试环境（请按实际服务器修改）
host('test')
    // TODO 服务器地址
    ->setHostname('127.0.0.1')
    // TODO 远程用户名
    ->setRemoteUser('root')
    // TODO 远程端口
    ->setPort(22)
    // 指定连接服务器使用的本地私钥，避免无交互部署时走密码认证失败
    ->setIdentityFile('~/.ssh/id_rsa')
    // 首次连接自动接受主机指纹，避免阻塞
    ->setSshArguments([
        '-o StrictHostKeyChecking=accept-new',
    ])
    ->set('http_user', 'www')
    // TODO 部署目录（请修改成测试环境服务器上根目录）
    ->set('deploy_path', '/www/wwwroot/test.example.com');

// TODO 生产环境（请按实际服务器修改）
host('prod')
    // TODO 服务器地址
    ->setHostname('127.0.0.1')
    // TODO 远程用户名
    ->setRemoteUser('root')
    // TODO 远程端口
    ->setPort(22)
    // 指定连接服务器使用的本地私钥，避免无交互部署时走密码认证失败
    ->setIdentityFile('~/.ssh/id_rsa')
    // 首次连接自动接受主机指纹，避免阻塞
    ->setSshArguments([
        '-o StrictHostKeyChecking=accept-new',
    ])
    ->set('http_user', 'www')
    // TODO 部署目录（请修改成生产环境服务器上根目录）
    ->set('deploy_path', '/www/wwwroot/prod.example.com');

// 说明：Deployer 忽略任务回调返回值；PHP Tools（IDE）会把 task() 的
// @param callable():void|array|null 误解析为要求回调返回 array|null 并报 PHP0447，
// 故回调统一显式声明 : ?array 并在末尾 return null，不影响运行。
// 覆盖默认 deploy:release，规避当前环境下 release 阶段异常退出（exit 139）问题
task('deploy:release', function (): ?array {
    cd('{{deploy_path}}');

    // 清理残留 release（失败部署可能遗留普通目录，只判断软链会漏掉）
    if (test('[ -e release ] || [ -h release ]')) {
        run('rm -rf {{deploy_path}}/release');
    }

    $latest = run('cat .dep/latest_release || echo 0');
    $releaseName = strval(intval($latest) + 1);
    $releasePath = "releases/$releaseName";

    if (test("[ -d $releasePath ]")) {
        throw new \Deployer\Exception\Exception("Release name \"$releaseName\" already exists.");
    }

    // 新建之前先取最新的旧版本目录，用于 previous_release（copy_dirs 等任务依赖）
    $previous = trim(run('ls -1dt releases/*/ 2>/dev/null | head -n 1'));
    $previous = $previous !== '' ? basename(rtrim($previous, '/')) : '';

    run("echo $releaseName > .dep/latest_release");
    run("mkdir -p $releasePath");
    run("{{bin/symlink}} $releasePath {{deploy_path}}/release");

    // 写入发布元信息：deploy:cleanup / releases / rollback 均依赖 .dep/releases_log
    $metainfo = [
        'created_at' => timestamp(),
        'release_name' => $releaseName,
        'user' => get('user'),
        'target' => get('target'),
    ];
    run('echo ' . \Deployer\Support\escape_shell_argument(json_encode($metainfo)) . ' >> .dep/releases_log');

    if ($previous !== '') {
        set('previous_release', "{{deploy_path}}/releases/$previous");
    }
    return null;
});

// 上传进度条显示阈值：小于该大小的文件不显示进度（避免初始化 nginx.conf 等小文件刷屏）
const XB_UPLOAD_PROGRESS_MIN_BYTES = 1048576;

// 将字节数格式化为易读的大小文本
function xb_format_bytes(int $bytes): string
{
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    }
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}

// 生成一行上传进度文本（纯 ASCII 进度条，避免 Windows 控制台编码问题）
function xb_upload_progress_line(int $uploaded, int $total, float $startedAt, bool $finished = false): string
{
    $ratio = $total > 0 ? min(1.0, max(0.0, $uploaded / $total)) : 1.0;
    $barWidth = 24;
    $filled = (int) round($ratio * $barWidth);
    $elapsed = max(0.001, microtime(true) - $startedAt);
    $line = sprintf(
        '%s [%s%s] %3d%% %s / %s (%s/s)',
        $finished ? '上传完成' : '上传中',
        str_repeat('#', $filled),
        str_repeat('-', $barWidth - $filled),
        (int) floor($ratio * 100),
        xb_format_bytes($uploaded),
        xb_format_bytes($total),
        xb_format_bytes((int) round($uploaded / $elapsed))
    );
    if ($finished) {
        $line .= sprintf('，用时 %.1f 秒', $elapsed);
    }
    return $line;
}

// 将输出文本中的 Windows 反斜杠统一替换为正斜杠（仅用于展示，不影响实际文件操作）
function xb_forward_slashes(string $text): string
{
    return str_replace('\\', '/', $text);
}

// 向子进程 stdin 写入一段数据：类 Unix 用 select 等待可写，Windows 直接阻塞写
// 返回实际写入字节数；false 表示管道已断开
function xb_upload_write_chunk($pipe, string $data, bool $isWindows, string $localFile, string $remoteFile)
{
    if ($isWindows) {
        return @fwrite($pipe, $data);
    }

    $read = [];
    $write = [$pipe];
    $except = null;
    $ready = @stream_select($read, $write, $except, 0, 200000);
    if ($ready === false) {
        throw new \RuntimeException("上传文件失败：{$localFile} -> {$remoteFile}，无法监听上传管道");
    }
    if ($write === []) {
        return 0;
    }

    return @fwrite($pipe, $data);
}

// 把本地文件流式写入指定命令的标准输入（如 ssh ... cat > 远端文件），上传大文件时按进度打印进度条
function xb_upload_stream(array $command, string $localFile, string $remoteFile, bool $showProgress): void
{
    $displayLocal = xb_forward_slashes($localFile);
    $input = fopen($localFile, 'rb');
    if ($input === false) {
        throw new \RuntimeException("无法读取本地文件：{$displayLocal}");
    }

    $total = (int) @filesize($localFile);
    $timeout = 1800;
    $startedAt = microtime(true);
    $showProgress = $showProgress && $total >= XB_UPLOAD_PROGRESS_MIN_BYTES;

    // Windows 下子进程输出走管道时非阻塞读取不可靠，统一用临时文件承接 stdout / stderr
    $outFile = tempnam(sys_get_temp_dir(), 'xb_upload_out_');
    $errFile = tempnam(sys_get_temp_dir(), 'xb_upload_err_');
    if ($outFile === false || $errFile === false) {
        fclose($input);
        throw new \RuntimeException("无法创建上传临时文件");
    }

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $outFile, 'w'],
        2 => ['file', $errFile, 'w'],
    ];
    $process = @proc_open($command, $descriptors, $pipes);
    if (!is_resource($process)) {
        fclose($input);
        @unlink($outFile);
        @unlink($errFile);
        throw new \RuntimeException("无法启动上传进程：{$displayLocal} -> {$remoteFile}");
    }

    $isWindows = DIRECTORY_SEPARATOR === '\\';
    if (!$isWindows) {
        // Windows 管道不支持可靠的 select 写等待，仅在类 Unix 上启用非阻塞写
        stream_set_blocking($pipes[0], false);
    }

    $uploaded = 0;
    $lastDrawAt = 0.0;
    $lastDrawRatio = 0.0;
    $stdout = '';
    $stderr = '';
    $pending = '';
    $writeFailed = false;
    $exitCode = null;

    try {
        while (true) {
            if ($pending === '') {
                if (feof($input)) {
                    // 本地文件读取完毕，关闭 stdin 通知远端结束接收
                    fclose($pipes[0]);
                    $pipes[0] = null;
                    break;
                }
                $chunk = fread($input, 65536);
                if ($chunk === false) {
                    throw new \RuntimeException("读取本地文件失败：{$displayLocal}");
                }
                if ($chunk === '') {
                    usleep(1000);
                    continue;
                }
                $pending = $chunk;
            }

            if (microtime(true) - $startedAt > $timeout) {
                proc_terminate($process);
                throw new \RuntimeException("上传文件超时（{$timeout} 秒）：{$displayLocal} -> {$remoteFile}");
            }

            $written = xb_upload_write_chunk($pipes[0], $pending, $isWindows, $displayLocal, $remoteFile);
            if ($written === false) {
                // ssh 提前退出（认证失败、远端磁盘写满等），关闭 stdin 后收集错误输出
                $writeFailed = true;
                fclose($pipes[0]);
                $pipes[0] = null;
                break;
            }
            if ($written === 0) {
                // 管道暂时写不进去：若进程已退出按提前结束处理，否则稍后重试
                $status = proc_get_status($process);
                if (!$status['running']) {
                    $exitCode = (int) $status['exitcode'];
                    $writeFailed = true;
                    fclose($pipes[0]);
                    $pipes[0] = null;
                    break;
                }
                usleep(1000);
                continue;
            }

            $pending = (string) substr($pending, $written);
            $uploaded += $written;

            if ($showProgress) {
                $now = microtime(true);
                $ratio = $total > 0 ? min(1.0, $uploaded / $total) : 1.0;
                if ($now - $lastDrawAt >= 0.2 && ($ratio - $lastDrawRatio >= 0.1 || $now - $lastDrawAt >= 2.0)) {
                    writeln(xb_upload_progress_line($uploaded, $total, $startedAt));
                    $lastDrawAt = $now;
                    $lastDrawRatio = $ratio;
                }
            }
        }

        // 等待远端执行完成
        while ($exitCode === null) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                $exitCode = (int) $status['exitcode'];
                break;
            }
            if (microtime(true) - $startedAt > $timeout) {
                proc_terminate($process);
                throw new \RuntimeException("上传文件超时（{$timeout} 秒）：{$displayLocal} -> {$remoteFile}");
            }
            usleep(20000);
        }
    } finally {
        if (is_resource($input)) {
            fclose($input);
        }
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        $closedCode = proc_close($process);
        if ($exitCode === null) {
            $exitCode = $closedCode;
        }
        $stdout = (string) @file_get_contents($outFile);
        $stderr = (string) @file_get_contents($errFile);
        @unlink($outFile);
        @unlink($errFile);
    }

    if ($exitCode !== 0) {
        $error = trim($stderr !== '' ? $stderr : $stdout);
        throw new \RuntimeException("上传文件失败：{$displayLocal} -> {$remoteFile}，{$error}");
    }
    if ($writeFailed) {
        $error = trim($stderr !== '' ? $stderr : $stdout);
        throw new \RuntimeException("上传文件失败：{$displayLocal} -> {$remoteFile}，远端提前结束接收" . ($error !== '' ? "，{$error}" : ''));
    }

    if ($showProgress) {
        writeln(xb_upload_progress_line($total, $total, $startedAt, true));
    }
}

// 通过本机 ssh 将本地文件流式写入服务器指定路径（不依赖本机 rsync/scp）
function xb_upload_file(string $localFile, string $remoteFile): void
{
    $host = currentHost();
    $command = array_merge(
        ['ssh', '-C'],
        $host->connectionOptionsArray(),
        [$host->connectionString(), 'cat > ' . escapeshellarg($remoteFile)]
    );

    xb_upload_stream($command, $localFile, $remoteFile, true);
}

// 解析本地二进制文件的绝对路径（统一用正斜杠，避免 Windows 下路径混用反斜杠）
function xb_local_binary_file(): string
{
    $binaryFile = (string) get('binary_file');
    $isAbsolute = $binaryFile !== ''
        && ($binaryFile[0] === '/' || $binaryFile[0] === '\\' || preg_match('/^[A-Za-z]:[\\\\\/]/', $binaryFile));
    $path = $isAbsolute ? $binaryFile : __DIR__ . '/' . ltrim($binaryFile, '/\\');
    return str_replace('\\', '/', $path);
}

// 发布前在本地执行一次构建，确保上传的 build/xbcode 是最新代码生成的
task('build:binary', function (): ?array {
    $projectRoot = __DIR__;
    $binaryFile = xb_local_binary_file();

    // 清理旧产物，规避 Windows 下 spc 自动补 .exe 且目标已存在时遗留旧文件的问题
    foreach ([$binaryFile, $binaryFile . '.exe'] as $oldFile) {
        if (is_file($oldFile)) {
            @unlink($oldFile);
        }
    }

    $command = [
        PHP_BINARY,
        '-d', 'memory_limit=512M',
        $projectRoot . DIRECTORY_SEPARATOR . 'webman',
        'staticphp:package',
        '--target=' . get('binary_target'),
        '--prebuilt=' . get('binary_prebuilt'),
    ];

    info('开始本地构建单文件二进制：' . xb_forward_slashes(implode(' ', $command)));
    $process = new \Symfony\Component\Process\Process($command, $projectRoot, [
        // 清空代理变量，避免 Windows 下 staticphp 主动为 HTTPS 下载指定代理导致 TLS 握手失败
        'http_proxy' => '',
        'HTTP_PROXY' => '',
        'https_proxy' => '',
        'HTTPS_PROXY' => '',
        'SPC_PROXY' => '',
    ]);
    $process->setTimeout(1800);
    $process->run(static function (string $type, string $buffer): void {
        // 子进程（staticphp 等）输出的 Windows 路径统一转成正斜杠展示
        output()->write(xb_forward_slashes($buffer));
    });

    if (!$process->isSuccessful()) {
        $error = xb_forward_slashes(trim($process->getErrorOutput() ?: $process->getOutput()));
        throw new \RuntimeException("单文件二进制构建失败：{$error}");
    }
    if (!is_file($binaryFile)) {
        throw new \RuntimeException("单文件二进制构建完成但未找到产物：{$binaryFile}");
    }

    info("单文件二进制构建完成：{$binaryFile}");
    return null;
})->once();

// 单文件二进制部署：仅上传本地构建好的可执行文件到新 release，服务端无需源码与依赖
task('deploy:update_code', function (): ?array {
    $localFile = xb_local_binary_file();

    if (!is_file($localFile)) {
        throw new \RuntimeException(
            "未找到单文件二进制 {$localFile}，请先执行本地构建：php webman staticphp:package"
        );
    }

    $releasePath = parse('{{release_path}}');
    $remoteFile = $releasePath . '/' . get('binary_name');

    info("上传单文件二进制 {$localFile} 到 {$remoteFile}");
    xb_upload_file($localFile, $remoteFile);
    run('chmod 755 ' . escapeshellarg($remoteFile));

    // 校验上传完整性，避免大文件传输损坏
    $localHash = (string) hash_file('sha256', $localFile);
    $remoteHash = strtok(trim(run('sha256sum ' . escapeshellarg($remoteFile))), " \t");
    if (!hash_equals($localHash, (string) $remoteHash)) {
        throw new \RuntimeException("二进制文件校验失败：本地 {$localHash}，远端 {$remoteHash}");
    }

    // 发布记录使用二进制内容摘要，供 releases 列表展示
    run('echo ' . escapeshellarg(substr($localHash, 0, 12)) . ' > ' . escapeshellarg($releasePath . '/REVISION'));
    return null;
});

// 首次部署后可手动执行：dep webman:start <环境>
task('webman:start', function (): ?array {
    // 先停止 webman
    run('cd {{current_path}} && ./{{binary_name}} stop');
    // 再启动 webman
    run('cd {{current_path}} && ./{{binary_name}} start -d');
    return null;
});

// 常规发布结束后重启 webman
task('webman:restart', function (): ?array {
    // 先停止 webman
    run('cd {{current_path}} && ./{{binary_name}} stop');
    // 再启动 webman
    run('cd {{current_path}} && ./{{binary_name}} start -d');
    return null;
});

// 查看进程状态（排障时很有用）
task('webman:status', function (): ?array {
    run('cd {{current_path}} && ./{{binary_name}} status');
    return null;
});

// 部署后同步数据库表结构（以各插件 install.sql 为准）
task('db:table-sync', function (): ?array {
    $env = '{{current_path}}/.env';
    // 首次部署时 shared/.env 可能仅被 touch 为空文件，此时数据库配置为空，直接同步会连接失败
    if (!test("[ -f $env ]") || !test("[ -s $env ]")) {
        warning('跳过表结构同步，需要执行程序安装后配置数据库连接');
        return null;
    }
    run('cd {{current_path}} && ./{{binary_name}} xb-table:sync');
    return null;
});

// 部署后重建后台菜单（清空菜单表，按已安装且已启用插件的 config/menu.php 重新导入）
task('db:menu-recreate', function (): ?array {
    $env = '{{current_path}}/.env';
    if (!test("[ -f $env ]") || !test("[ -s $env ]")) {
        warning('跳过菜单重建，需要执行程序安装后配置数据库连接');
        return null;
    }
    run('cd {{current_path}} && ./{{binary_name}} xb-menu:recreate');
    return null;
});

// 部署后重建数据字典（扫描各插件枚举类并重新入库）
task('db:dict-sync', function (): ?array {
    $env = '{{current_path}}/.env';
    if (!test("[ -f $env ]") || !test("[ -s $env ]")) {
        warning('跳过字典重建，需要执行程序安装后配置数据库连接');
        return null;
    }
    run('cd {{current_path}} && ./{{binary_name}} xb-dict:sync');
    return null;
});

// 部署后同步插件定时任务（按插件 config/crontab.php 增量补齐与更新）
task('db:crontab-sync', function (): ?array {
    $env = '{{current_path}}/.env';
    if (!test("[ -f $env ]") || !test("[ -s $env ]")) {
        warning('跳过定时任务同步，需要执行程序安装后配置数据库连接');
        return null;
    }
    run('cd {{current_path}} && ./{{binary_name}} xb-crontab:sync');
    return null;
});

// 首次部署时用插件内置的 nginx.conf 初始化共享伪静态配置（仅首次，后续不覆盖）
// 说明：nginx.conf 属于 shared_files，会被软链到 shared/nginx.conf 并共享给各版本，
// 根目录的 nginx.conf 即指向该文件。首次写入后不再覆盖，
// 避免覆盖运行时自动调整过的端口等配置。
task('nginx:init', function (): ?array {
    $dst = parse('{{deploy_path}}/shared/nginx.conf');
    // 已存在且非空说明不是首次部署，保持现状
    if (test('[ -s ' . escapeshellarg($dst) . ' ]')) {
        return null;
    }
    $src = xb_forward_slashes(__DIR__ . '/plugin/xbCode/nginx.conf');
    if (!is_file($src)) {
        warning("未找到 {$src}，跳过 nginx.conf 初始化");
        return null;
    }
    xb_upload_file($src, $dst);
    return null;
});

// 重载 Nginx，确保站点反代端口与 shared/nginx.conf 一致（未安装或未运行时忽略）
task('nginx:reload', function (): ?array {
    $command = 'if command -v nginx >/dev/null 2>&1; then'
        . ' nginx -t >/dev/null 2>&1 && nginx -s reload;'
        . ' elif [ -x /www/server/nginx/sbin/nginx ]; then'
        . ' /www/server/nginx/sbin/nginx -t >/dev/null 2>&1 && /www/server/nginx/sbin/nginx -s reload;'
        . ' fi';
    run($command . ' || true');
    return null;
});

// 解析 Composer 依赖声明（支持 package 或 package:constraint）
function xb_deploy_parse_package_spec(string $spec): array
{
    $spec = trim($spec);
    $pos = strpos($spec, ':');
    if ($pos === false) {
        return [$spec, ''];
    }
    return [trim(substr($spec, 0, $pos)), trim(substr($spec, $pos + 1))];
}

// 读取项目已安装的 Composer 包信息
function xb_deploy_installed_packages(): array
{
    static $packages = null;
    if ($packages !== null) {
        return $packages;
    }
    $packages = [];
    $path = __DIR__ . '/vendor/composer/installed.json';
    if (!is_file($path)) {
        return $packages;
    }
    $data = json_decode((string) file_get_contents($path), true);
    $list = $data['packages'] ?? (is_array($data) ? $data : []);
    foreach ($list as $item) {
        $name = strtolower((string) ($item['name'] ?? ''));
        if ($name !== '' && !isset($packages[$name])) {
            $packages[$name] = $item;
        }
    }
    return $packages;
}

// 单文件部署前检查所有插件声明的 Composer 依赖是否已安装
// 仅用于单文件二进制部署模板，Git 源码部署模板不注册此任务
task('composer:check', function (): ?array {
    $installed = xb_deploy_installed_packages();
    $pluginFiles = glob(__DIR__ . '/plugin/*/plugins.json') ?: [];
    sort($pluginFiles);
    $checked = 0;
    $errors = [];
    foreach ($pluginFiles as $path) {
        $plugin = basename(dirname($path));
        $content = @file_get_contents($path);
        if (empty($content)) {
            continue;
        }
        $data = json_decode($content, true);
        if (!is_array($data) || empty($data['composer']) || !is_array($data['composer'])) {
            continue;
        }
        foreach ($data['composer'] as $class => $spec) {
            $checked++;
            $spec = trim((string) $spec);
            [$packageName] = xb_deploy_parse_package_spec($spec);
            if ($packageName === '') {
                $errors[] = "插件 {$plugin}: Composer 依赖声明为空";
                continue;
            }
            $info = $installed[strtolower($packageName)] ?? null;
            if ($info === null) {
                $errors[] = "插件 {$plugin}: 未安装 Composer 包 {$packageName}";
                continue;
            }
            // 有安装路径时再确认 vendor 目录实际存在，避免 installed.json 过期
            $installPath = (string) ($info['install-path'] ?? '');
            if ($installPath !== '') {
                $dir = __DIR__ . '/vendor/composer/' . $installPath;
                if (!is_dir($dir)) {
                    $errors[] = "插件 {$plugin}: Composer 包 {$packageName} 安装目录不存在";
                }
            }
        }
    }
    if (!empty($errors)) {
        throw new \RuntimeException(
            "插件 Composer 依赖检查未通过（" . count($errors) . " 项）：\n- " . implode("\n- ", $errors)
        );
    }
    info("所有插件 Composer 依赖检查通过，共检查 {$checked} 项");
    return null;
});

// 每次发布前先在本地构建最新单文件二进制
before('deploy', 'build:binary');
// 单文件打包前检查所有插件 Composer 依赖（后注册的 before 钩子先执行）
before('deploy', 'composer:check');

// 失败自动解锁
after('deploy:failed', 'deploy:unlock');

// 部署成功后初始化 nginx.conf 配置
after('deploy:success', 'nginx:init');
// 部署成功后同步表结构
after('deploy:success', 'db:table-sync');
// 部署成功后重建后台菜单
after('deploy:success', 'db:menu-recreate');
// 部署成功后重建数据字典
after('deploy:success', 'db:dict-sync');
// 部署成功后同步定时任务
after('deploy:success', 'db:crontab-sync');
// 部署成功后重启
after('deploy:success', 'webman:restart');
// 部署成功后重载 Nginx，避免运行中的 Nginx 仍反代到旧端口
after('deploy:success', 'nginx:reload');
