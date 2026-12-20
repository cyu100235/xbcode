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
| 服务端只部署单文件二进制 build/device-management（.env、nginx.conf、runtime、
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
|    php vendor/bin/dep -f deploy.binary.php run <环境> 'ls -lh {{current_path}}/device-management'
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
set('binary_file', 'build/device-management');

// 部署到服务端 release 目录中的二进制文件名
set('binary_name', 'device-management');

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

// 通过本机 ssh 将本地文件流式写入服务器指定路径（不依赖本机 rsync/scp）
function xb_upload_file(string $localFile, string $remoteFile): void
{
    $host = currentHost();
    $command = array_merge(
        ['ssh', '-C'],
        $host->connectionOptionsArray(),
        [$host->connectionString(), 'cat > ' . escapeshellarg($remoteFile)]
    );

    $input = fopen($localFile, 'rb');
    if ($input === false) {
        throw new \RuntimeException("无法读取本地文件：{$localFile}");
    }

    $process = new \Symfony\Component\Process\Process($command);
    $process->setTimeout(1800);
    $process->setInput($input);
    try {
        $process->run();
    } finally {
        fclose($input);
    }

    if (!$process->isSuccessful()) {
        $error = trim($process->getErrorOutput() ?: $process->getOutput());
        throw new \RuntimeException("上传文件失败：{$localFile} -> {$remoteFile}，{$error}");
    }
}

// 解析本地二进制文件的绝对路径
function xb_local_binary_file(): string
{
    $binaryFile = (string) get('binary_file');
    $isAbsolute = $binaryFile !== ''
        && ($binaryFile[0] === '/' || $binaryFile[0] === '\\' || preg_match('/^[A-Za-z]:[\\\\\/]/', $binaryFile));
    return $isAbsolute ? $binaryFile : __DIR__ . DIRECTORY_SEPARATOR . ltrim($binaryFile, '/\\');
}

// 发布前在本地执行一次构建，确保上传的 build/device-management 是最新代码生成的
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

    info('开始本地构建单文件二进制：' . implode(' ', $command));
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
        output()->write($buffer);
    });

    if (!$process->isSuccessful()) {
        $error = trim($process->getErrorOutput() ?: $process->getOutput());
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
    $src = __DIR__ . '/plugin/xbCode/nginx.conf';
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

// 每次发布前先在本地构建最新单文件二进制
before('deploy', 'build:binary');

// 失败自动解锁
after('deploy:failed', 'deploy:unlock');

// 部署成功后初始化 nginx.conf 配置
after('deploy:success', 'nginx:init');
// 部署成功后重启
after('deploy:success', 'webman:restart');
// 部署成功后重载 Nginx，避免运行中的 Nginx 仍反代到旧端口
after('deploy:success', 'nginx:reload');
