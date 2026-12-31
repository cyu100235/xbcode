<?php
namespace Deployer;

require 'recipe/common.php';

/*
|--------------------------------------------------------------------------
| 部署环境说明（在项目根目录执行）
|--------------------------------------------------------------------------
|
|   test —— 测试环境
|   prod —— 生产环境
|
| Git 源码部署模板（默认 deploy.php）：服务器拉取仓库并安装依赖。
| 如需单文件二进制部署（发布前自动构建 build/xbcode），请使用 deploy.binary.php 模板，
| 命令中需加 -f deploy.binary.php 指定（如 php vendor/bin/dep -f deploy.binary.php deploy test）。
|
| 常用命令（末尾的 <环境> 换成 test 或 prod）：
|
| 0) 先确认配置和连通性
|    php vendor/bin/dep config <环境>
|    php vendor/bin/dep ssh <环境>
|
| 1) 查看可用命令/任务树
|    php vendor/bin/dep list
|    php vendor/bin/dep tree deploy
|
| 2) 首次部署
|    php vendor/bin/dep deploy:setup <环境>
|    php vendor/bin/dep deploy <环境>
|    php vendor/bin/dep webman:start <环境>
|
| 3) 常规发布
|    php vendor/bin/dep deploy test
|    php vendor/bin/dep deploy prod
|
| 4) 发布前检查（可选）
|    php vendor/bin/dep deploy:info <环境>
|    php vendor/bin/dep deploy:check_remote <环境>
|
| 5) 查看发布记录
|    php vendor/bin/dep releases <环境>
|
| 6) 回滚到上一版本
|    php vendor/bin/dep rollback <环境>
|
| 7) 回滚到指定版本（先看 releases，再指定 revision）
|    php vendor/bin/dep releases <环境>
|    php vendor/bin/dep rollback <环境> --revision=12
|
| 8) 仅预览执行计划（不真正执行）
|    php vendor/bin/dep deploy <环境> --plan
|    php vendor/bin/dep rollback <环境> --revision=12 --plan
|
| 9) 异常中断后手动解锁
|    php vendor/bin/dep deploy:unlock <环境>
|
| 10) Webman 运维命令
|    php vendor/bin/dep webman:status <环境>
|    php vendor/bin/dep webman:restart <环境>
|
| 11) 远程执行临时命令（排障）
|    php vendor/bin/dep run <环境> 'cd {{current_path}} && php -v'
|
| 12) 按需指定分支/标签发布
|    php vendor/bin/dep deploy <环境> --branch=main
|    php vendor/bin/dep deploy <环境> --tag=v1.2.3
|
| 13) 控制并行度/记录日志（多主机时更常用）
|    php vendor/bin/dep deploy <环境> --limit=1
|    php vendor/bin/dep deploy <环境> --log=deploy.log
|
| 14) 显示更详细输出（排障常用）
|    php vendor/bin/dep deploy <环境> -vvv
|
| 15) 手动重建后台菜单（清空后按已安装且已启用插件的菜单文件重新导入）
|    php vendor/bin/dep run <环境> 'cd {{current_path}} && php webman xb-menu:recreate'
|
| 16) 手动同步定时任务（按插件 crontab 配置增量补齐与更新）
|    php vendor/bin/dep run <环境> 'cd {{current_path}} && php webman xb-crontab:sync'
|
| 17) 手动重建数据字典（扫描各插件枚举类并重新入库）
|    php vendor/bin/dep run <环境> 'cd {{current_path}} && php webman xb-dict:sync'
|
*/

// TODO 以下为默认配置，请根据实际情况进行修改，设置TODO都需要修改

// TODO 项目名（请修改成你的项目名称）
set('application', 'xbcode');

// TODO Git仓库（请改成你的真实仓库地址）
set('repository', 'git@gitee.com:xbcode_net/xbcode.git');

// 默认分支
set('branch', 'main');

// 每次部署后保留最近发布版本数
set('keep_releases', 5);

// 启用 SSH 复用，提升部署速度
set('ssh_multiplexing', false);

// 部署过程会连续建立大量 SSH 短连接（每个 run/test 都是一次独立 ssh），
// 服务器 sshd 的 MaxStartups / 防火墙限流在连接过密时会直接丢弃新建连接，
// 表现为 Connection timed out、kex_exchange_identification 等连接阶段失败，
// 与远端命令本身无关。这里包装 Deployer 的 sshClient：仅在「连接阶段」失败时
// 退避重试，远端命令已开始执行后的失败不重试，避免重复执行写操作。
const XB_SSH_CONNECT_MAX_ATTEMPTS = 5;

function xb_is_ssh_connect_failure(\Deployer\Exception\RunException $exception): bool
{
    if ($exception->getExitCode() !== -1) {
        return false;
    }
    return (bool) preg_match(
        '/ssh: connect to host|ssh_exchange_identification|kex_exchange_identification|banner exchange/i',
        $exception->getErrorOutput()
    );
}

final class XbRetryingSshClient
{
    /** @var \Deployer\Component\Ssh\Client */
    private $client;

    public function __construct($client)
    {
        $this->client = $client;
    }

    public function run(\Deployer\Host\Host $host, string $command, array $config = []): string
    {
        $attempt = 0;
        while (true) {
            $attempt++;
            try {
                return $this->client->run($host, $command, $config);
            } catch (\Deployer\Exception\RunException $exception) {
                if ($attempt >= XB_SSH_CONNECT_MAX_ATTEMPTS || !xb_is_ssh_connect_failure($exception)) {
                    throw $exception;
                }
                $delay = min(2 ** $attempt, 10);
                warning("SSH 连接失败，{$delay} 秒后重试（第 {$attempt} 次）：" . trim($exception->getErrorOutput()));
                sleep($delay);
            }
        }
    }
}

$xbOriginalSshClientFactory = Deployer::get()->raw('sshClient');
Deployer::get()['sshClient'] = static function ($container) use ($xbOriginalSshClientFactory) {
    return new XbRetryingSshClient($xbOriginalSshClientFactory($container));
};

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

// PHP 可执行文件（请修改成你的服务器上 PHP 可执行文件路径）
set('bin/php', '/www/server/php/82/bin/php');

// Composer 参数（生产环境）
set('composer_options', '--verbose --prefer-dist --no-progress --no-interaction --no-dev --optimize-autoloader');

// 远端执行 git 时使用的 Gitee 公钥（注意：这是服务器上的公钥路径）
set('remote_git_identity_file', '~/.ssh/id_rsa');
// 增加连接与心跳超时，避免链路异常时 SSH 长时间无响应
set('remote_git_ssh_command', 'ssh -i {{remote_git_identity_file}} -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new -o ConnectTimeout=15 -o ServerAliveInterval=15 -o ServerAliveCountMax=3');
// 远端 git 拉取总超时与空闲超时（秒），卡住时尽快失败并进入重试
set('remote_git_timeout', 300);
set('remote_git_idle_timeout', 60);

// 测试环境（请按实际服务器修改）
host('test')
    // TODO 服务器地址
    ->setHostname('127.0.0.1')
    // TODO 远程用户名
    ->setRemoteUser('root')
    // TODO 远程端口
    ->setPort(22)
    // 指定连接服务器使用的本地私钥，避免无交互部署时走密码认证失败
    ->setIdentityFile('~/.ssh/id_rsa')
    // 开启 Agent 转发，远端拉取私有仓库时复用本机密钥
    ->setForwardAgent(true)
    // 首次连接自动接受主机指纹，避免阻塞
    ->setSshArguments([
        '-o StrictHostKeyChecking=accept-new',
    ])
    ->set('branch', 'main')
    ->set('http_user', 'www')
    // TODO 部署目录（请修改成测试环境服务器上根目录）
    ->set('deploy_path', '/www/wwwroot/test.example.com');

// 生产环境（请按实际服务器修改）
host('prod')
    // TODO 服务器地址
    ->setHostname('127.0.0.1')
    // TODO 远程用户名
    ->setRemoteUser('root')
    // TODO 远程端口
    ->setPort(22)
    // 指定连接服务器使用的本地私钥，避免无交互部署时走密码认证失败
    ->setIdentityFile('~/.ssh/id_rsa')
    // 开启 Agent 转发，远端拉取私有仓库时复用本机密钥
    ->setForwardAgent(true)
    // 首次连接自动接受主机指纹，避免阻塞
    ->setSshArguments([
        '-o StrictHostKeyChecking=accept-new',
    ])
    ->set('branch', 'main')
    ->set('http_user', 'www')
    // TODO 部署目录（请修改成生产环境服务器上根目录）
    ->set('deploy_path', '/www/wwwroot/prod.example.com');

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

// 覆盖默认 deploy:update_code，规避当前环境下内置任务异常退出（exit 139）问题
// Gitee 到服务器的全量传输易中途断流或卡死，改为在服务器维护一个浅镜像裸仓库：
// 每次只做浅增量 fetch，再从本地镜像克隆出 release，失败时带真实错误输出重试
task('deploy:update_code', function (): ?array {
    $attempts = 3;
    $branch = get('branch');
    $repository = get('repository');
    $deployPath = get('deploy_path');
    $mirror = $deployPath . '/.dep/repo.git';
    $releasePath = get('release_path');
    $sshCommand = parse(get('remote_git_ssh_command'));
    $fetchOptions = [
        'env' => [
            'GIT_SSH_COMMAND' => $sshCommand,
            'GIT_TERMINAL_PROMPT' => '0',
        ],
        'timeout' => intval(get('remote_git_timeout')),
        'idle_timeout' => intval(get('remote_git_idle_timeout')),
    ];
    $lastError = '';

    // 提取真实报错（git 输出在 RunException 的 output / errorOutput 中，getMessage 只有通用提示）
    $describeError = static function (\Throwable $e): string {
        $message = $e->getMessage();
        if ($e instanceof \Deployer\Exception\RunException) {
            $detail = trim($e->getErrorOutput());
            if ($detail === '') {
                $detail = trim($e->getOutput());
            }
            if ($detail !== '') {
                $lines = preg_split('/\r?\n/', $detail);
                $message .= "\n" . implode("\n", array_slice($lines, -8));
            }
        }
        return $message;
    };

    for ($i = 1; $i <= $attempts; $i++) {
        try {
            // 首次发布初始化本地镜像裸仓库；后续仅增量更新
            if (!test('[ -f ' . escapeshellarg($mirror) . '/HEAD ]')) {
                run('rm -rf ' . escapeshellarg($mirror));
                run('mkdir -p ' . escapeshellarg($deployPath . '/.dep'));
                run('git init --bare -q ' . escapeshellarg($mirror));
            }

            // 仓库地址变更时同步更新 mirror 的 origin
            $originUrl = trim(run('git -C ' . escapeshellarg($mirror) . ' config --get remote.origin.url 2>/dev/null || true'));
            if ($originUrl !== $repository) {
                run('git -C ' . escapeshellarg($mirror) . ' remote remove origin 2>/dev/null || true');
                run('git -C ' . escapeshellarg($mirror) . ' remote add origin ' . escapeshellarg($repository));
            }
            run('git -C ' . escapeshellarg($mirror) . ' symbolic-ref HEAD ' . escapeshellarg('refs/heads/' . $branch));

            // 只拉取目标分支最新一次提交；--progress 让空闲超时能及时感知传输卡死
            run(
                'git -C ' . escapeshellarg($mirror)
                . ' fetch --depth 1 --no-tags --force --prune --progress origin '
                . escapeshellarg('+refs/heads/' . $branch . ':refs/heads/' . $branch)
                . ' 2>&1',
                $fetchOptions
            );

            // 从本地镜像克隆到 release_path，保留 .git 供后续子模块任务使用
            // 仅拉取目标分支最新提交，子模块交给 deploy:submodule 单独处理
            run('rm -rf ' . escapeshellarg($releasePath));
            run('git clone --local --quiet ' . escapeshellarg($mirror) . ' ' . escapeshellarg($releasePath) . ' 2>&1');
            run('git -C ' . escapeshellarg($releasePath) . ' remote set-url origin ' . escapeshellarg($repository));
            run('git -C ' . escapeshellarg($releasePath) . ' checkout --force ' . escapeshellarg($branch) . ' 2>&1');

            // 清理镜像中已不可达的旧对象，避免体积持续增长
            run('git -C ' . escapeshellarg($mirror) . ' gc --auto --prune=now --quiet 2>&1 || true');

            $lastError = '';
            break;
        } catch (\Throwable $e) {
            $lastError = $describeError($e);
            if ($i < $attempts) {
                warning("克隆仓库失败（第 {$i}/{$attempts} 次）：{$lastError}，5 秒后重试");
                run('sleep ' . ($i * 5));
            }
        }
    }
    if ($lastError !== '') {
        throw new \RuntimeException("克隆仓库失败（已重试 {$attempts} 次）：{$lastError}");
    }
    run('cd ' . escapeshellarg($releasePath) . ' && git rev-parse HEAD > REVISION');
    return null;
});

// 初始化并更新 Git 子模块（首次部署及后续更新都可复用）
task('deploy:submodule', function (): ?array {
    run('cd {{release_path}} && git submodule sync --recursive');
    run('cd {{release_path}} && GIT_SSH_COMMAND="{{remote_git_ssh_command}}" git submodule update --init --recursive');
    return null;
});

// 读取当前实例的 webman 监听端口（取自 current/nginx.conf）
function xb_webman_port(): int
{
    $content = (string) run('cat {{current_path}}/nginx.conf 2>/dev/null || true');
    if (preg_match('/proxy_pass\s+http:\/\/[0-9.]+:(\d+)/', $content, $matches)) {
        return (int) $matches[1];
    }
    return 0;
}

// 校验 webman 是否已真正启动：daemon 模式下父进程会先返回成功，
// 端口被占用等启动失败只会写入 workerman.log，必须确认端口已监听
function xb_webman_is_running(): bool
{
    $port = xb_webman_port();
    if ($port <= 0) {
        return false;
    }
    return test("ss -lnt 2>/dev/null | grep -Eq '[:.]{$port}[[:space:]]'");
}

// 列出阻止 webman 绑定的端口占用：LISTEN 状态（其他进程监听中）或本地自连接
// （nginx 反代 127.0.0.1:{port} 时临时端口恰好同号，形成 127.0.0.1:{port} -> 127.0.0.1:{port}，
// 这类连接会一直占住端口，webman 绑定直接报 Address in use，必须先等它释放）
function xb_webman_port_busy(int $port): string
{
    $program = '$4 ~ /[:.]' . $port . '$/ && ($1 == "LISTEN" || $4 == $5)';
    return trim((string) run('ss -tanpH 2>/dev/null | awk ' . escapeshellarg($program) . ' || true'));
}

// 把各站点的 webman 端口（含 crontab channel 的端口 + 1）加入系统保留端口：
// webman 停机/重启窗口内 nginx 反代 127.0.0.1:{port}，内核恰好分配同号临时端口时会在本机
// 形成 TCP 自连接（127.0.0.1:{port} -> 127.0.0.1:{port}），长期占住端口导致 webman 重启
// 绑定报 Address in use；保留端口后内核分配临时端口会跳过这些端口。
// 每次按当前 nginx.conf 实际端口重新计算，所以新服务器、端口变化后都会自动补齐；
// 同时写入 /etc/sysctl.conf 与 /etc/sysctl.d/ 保证重启后仍生效。
// 返回合并后的配置串，无需变更时返回 null；失败只告警不中断（重启本身有等待与回滚兜底）
function xb_reserve_webman_ports(): ?string
{
    try {
        if (!test('command -v sysctl >/dev/null 2>&1')) {
            return null;
        }
        $current = trim((string) run('sysctl -n net.ipv4.ip_local_reserved_ports 2>/dev/null || true'));
        $ports = [];
        $addPort = static function (int $port) use (&$ports): void {
            if ($port > 0 && $port < 65536) {
                $ports[$port] = true;
            }
        };
        $port = xb_webman_port();
        if ($port > 0) {
            $addPort($port);
            $addPort($port + 1);
        }
        // 同机其他站点已使用的端口一并保留
        $parentDir = dirname(parse('{{deploy_path}}'));
        $output = (string) run(
            'grep -ho ' . escapeshellarg('proxy_pass http://[0-9.]*:[0-9]*')
            . ' ' . escapeshellarg($parentDir) . '/*/shared/nginx.conf 2>/dev/null || true'
        );
        foreach (preg_split('/\r?\n/', $output) as $line) {
            if (preg_match('/:(\d+)$/', trim($line), $matches)) {
                $addPort((int) $matches[1]);
                $addPort((int) $matches[1] + 1);
            }
        }
        // 已在当前保留配置里的端口（含区间写法）不重复追加
        $ranges = [];
        foreach (explode(',', $current) as $item) {
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            if (str_contains($item, '-')) {
                [$start, $end] = array_map('intval', explode('-', $item, 2));
                $ranges[] = [$start, $end];
            } else {
                $ranges[] = [(int) $item, (int) $item];
            }
        }
        $append = [];
        foreach (array_keys($ports) as $p) {
            $covered = false;
            foreach ($ranges as [$start, $end]) {
                if ($p >= $start && $p <= $end) {
                    $covered = true;
                    break;
                }
            }
            if (!$covered) {
                $append[] = (int) $p;
            }
        }
        if (empty($append)) {
            return null;
        }
        sort($append);
        $merged = ($current === '' ? '' : $current . ',') . implode(',', $append);
        run('sysctl -w ' . escapeshellarg('net.ipv4.ip_local_reserved_ports=' . $merged) . ' >/dev/null');
        // 持久化：重复执行先删旧行再追加，避免多条配置冲突
        $line = 'net.ipv4.ip_local_reserved_ports = ' . $merged;
        foreach (['/etc/sysctl.conf', '/etc/sysctl.d/99-zz-xb-reserved-ports.conf'] as $file) {
            run('mkdir -p ' . escapeshellarg(dirname($file)) . ' 2>/dev/null || true');
            run('sed -i ' . escapeshellarg('/^[[:space:]]*net.ipv4.ip_local_reserved_ports[[:space:]]*=/d') . ' ' . escapeshellarg($file) . ' 2>/dev/null || true');
            run('echo ' . escapeshellarg($line) . ' >> ' . escapeshellarg($file));
        }
        return $merged;
    } catch (\Throwable $exception) {
        warning('写入系统保留端口失败（不影响部署，重启会等待端口释放且失败时自动回滚）：' . $exception->getMessage());
        return null;
    }
}

// 启动 webman 并等待校验：端口被占用或残留连接时先等待释放（TIME_WAIT 最长 60 秒），
// 释放后再启动；端口冲突类失败会持续重试到超时，其它启动错误（如代码异常导致启动即崩溃）
// 重试少量次数后立即失败，交由上层任务回滚上一版本，避免无效等待拉长停机时间
function xb_start_webman(int $timeout = 120): void
{
    $port = xb_webman_port();
    $deadline = microtime(true) + $timeout;
    $attempt = 0;
    $otherFailures = 0;
    $loggedBusy = false;
    $lastLog = '';
    $logFile = '{{current_path}}/runtime/logs/workerman.log';
    while (true) {
        if ($port > 0 && !xb_webman_is_running()) {
            $busy = xb_webman_port_busy($port);
            if ($busy !== '') {
                if (!$loggedBusy) {
                    warning("webman 端口 {$port} 被占用，等待释放：\n" . $busy);
                    $loggedBusy = true;
                }
                if (microtime(true) >= $deadline) {
                    break;
                }
                sleep(2);
                continue;
            }
        }
        $attempt++;
        $logOffset = intval(trim((string) run('wc -l < ' . $logFile . ' 2>/dev/null || echo 0')));
        try {
            run('cd {{current_path}} && {{bin/php}} webman start -d');
        } catch (\Deployer\Exception\RunException $exception) {
            // 启动命令自身失败同样视为本次启动未成功，下面统一读取日志判断原因
        }
        for ($wait = 0; $wait < 5; $wait++) {
            sleep(1);
            if (xb_webman_is_running()) {
                return;
            }
        }
        $newLog = trim((string) run('tail -n +' . ($logOffset + 1) . ' ' . $logFile . ' 2>/dev/null | head -n 20 || true'));
        if ($newLog !== '') {
            $lastLog = $newLog;
        }
        $isPortConflict = str_contains($newLog, 'Address in use') || str_contains($newLog, 'Address already in use');
        if (!$isPortConflict) {
            $otherFailures++;
            if ($otherFailures >= 2) {
                break;
            }
        }
        if (microtime(true) >= $deadline) {
            break;
        }
        warning("webman 第 {$attempt} 次启动未成功，继续重试");
        sleep(2);
    }
    $detail = "webman 启动失败（端口 {$port}），请检查服务器 runtime/logs/workerman.log 以及监听端口是否被占用";
    $holders = trim((string) run(
        'ss -tanp 2>/dev/null | grep -E ' . escapeshellarg('[:.]' . $port . '[[:space:]]') . ' || true'
    ));
    if ($holders !== '') {
        $detail .= "。当前占用该端口的连接：\n{$holders}";
    }
    if ($lastLog !== '') {
        $detail .= "。workerman.log 末尾：\n{$lastLog}";
    }
    throw new \RuntimeException($detail);
}

// 取上一版本 release 目录名（releases 下小于当前版本号的最大版本），用于启动失败自动回滚
function xb_previous_release(): string
{
    $current = trim((string) run('readlink {{deploy_path}}/current 2>/dev/null || true'));
    $currentName = basename(rtrim($current, '/'));
    $currentNum = ctype_digit($currentName) ? intval($currentName) : PHP_INT_MAX;
    $list = trim((string) run('ls -1 {{deploy_path}}/releases 2>/dev/null || true'));
    $best = -1;
    foreach (preg_split('/\r?\n/', $list) as $name) {
        $name = trim($name);
        if ($name === '' || !ctype_digit($name)) {
            continue;
        }
        $num = intval($name);
        if ($num < $currentNum && $num > $best) {
            $best = $num;
        }
    }
    return $best >= 0 ? (string) $best : '';
}

// 切换 current 软链到指定 release 目录
function xb_switch_release(string $releaseName): void
{
    run('cd {{deploy_path}} && ln -sfn ' . escapeshellarg('releases/' . $releaseName) . ' current');
}

// 首次部署后可手动执行：dep webman:start <环境>
task('webman:start', function (): ?array {
    // 启动前先按当前 nginx.conf 端口补写系统保留端口，避免停机窗口内被 nginx 自连接占用
    $merged = xb_reserve_webman_ports();
    if ($merged !== null) {
        info("已将 webman 端口保留为系统保留端口：{$merged}");
    }
    // 先停止 webman
    run('cd {{current_path}} && {{bin/php}} webman stop');
    // 再启动 webman
    xb_start_webman();
    return null;
});

// 常规发布结束后重启 webman：新版本启动失败时自动切回上一版本并启动，避免线上长时间不可用
task('webman:restart', function (): ?array {
    // 启动前先按当前 nginx.conf 端口补写系统保留端口（兜底端口变化后手动重启的情况）
    $merged = xb_reserve_webman_ports();
    if ($merged !== null) {
        info("已将 webman 端口保留为系统保留端口：{$merged}");
    }
    // 先停止 webman
    run('cd {{current_path}} && {{bin/php}} webman stop');
    // 再启动 webman
    try {
        xb_start_webman();
        return null;
    } catch (\Throwable $exception) {
        $previous = xb_previous_release();
        if ($previous === '') {
            throw $exception;
        }
        warning("新版本 webman 启动失败，自动回滚到上一版本 releases/{$previous}");
        // 清理可能残留的新版本进程，避免占用端口影响回滚启动
        try {
            run('cd {{current_path}} && {{bin/php}} webman stop');
        } catch (\Throwable $ignored) {
        }
        try {
            xb_switch_release($previous);
            xb_start_webman();
        } catch (\Throwable $rollbackException) {
            throw new \RuntimeException(
                "新版本 webman 启动失败，且自动回滚到 releases/{$previous} 后仍启动失败：{$rollbackException->getMessage()}；新版本启动失败原因：{$exception->getMessage()}",
                0,
                $exception
            );
        }
        throw new \RuntimeException(
            "新版本 webman 启动失败，已自动回滚到 releases/{$previous} 并恢复服务，请排查后重新发布：{$exception->getMessage()}",
            0,
            $exception
        );
    }
});

// 查看进程状态（排障时很有用）
task('webman:status', function (): ?array {
    run('cd {{current_path}} && {{bin/php}} webman status');
    return null;
});

// 首次部署时用插件内置的 nginx.conf 初始化根目录伪静态（仅首次，后续不覆盖）
// 说明：nginx.conf 属于 shared_files，会被软链到 shared/nginx.conf 并共享给各版本，
// 根目录的 nginx.conf 即指向该文件。首次写入后不再覆盖，
// 避免覆盖运行时自动调整过的端口等配置。
task('nginx:init', function (): ?array {
    $dst = '{{current_path}}/nginx.conf';
    // 已存在且非空说明不是首次部署，保持现状
    if (test("[ -s $dst ]")) {
        return null;
    }
    $src = '{{current_path}}/plugin/xbCode/nginx.conf';
    if (!test("[ -f $src ]")) {
        // 注意：中文逗号属于合法的变量名字符，此处必须用 {} 明确变量边界
        warning("未找到 {$src}，跳过 nginx.conf 初始化");
        return null;
    }
    run("cp -f $src $dst");
    return null;
});

// 部署后同步数据库表结构（以插件 install.sql 为准）
task('db:table-sync', function (): ?array {
    $env = '{{current_path}}/.env';
    // 首次部署时 shared/.env 可能仅被 touch 为空文件，此时数据库配置为空，
    // 直接同步会报 "Access denied for user ''"，因此先检测 .env 已存在且内容非空。
    if (!test("[ -f $env ]") || !test("[ -s $env ]")) {
        warning("跳过表结构同步，需要执行程序安装后配置数据库连接");
        return null;
    }
    run('cd {{current_path}} && {{bin/php}} webman xb-table:sync');
    return null;
});

// 部署后重建后台菜单（清空菜单表，按已安装且已启用插件的 config/menu.php 重新导入）
task('db:menu-recreate', function (): ?array {
    $env = '{{current_path}}/.env';
    // 与表结构同步一致：首次部署 .env 为空时数据库配置不可用，跳过
    if (!test("[ -f $env ]") || !test("[ -s $env ]")) {
        warning("跳过菜单重建，需要执行程序安装后配置数据库连接");
        return null;
    }
    run('cd {{current_path}} && {{bin/php}} webman xb-menu:recreate');
    return null;
});

// 部署后重建数据字典（扫描各插件枚举类并重新入库）
task('db:dict-sync', function (): ?array {
    $env = '{{current_path}}/.env';
    // 与表结构同步一致：首次部署 .env 为空时数据库配置不可用，跳过
    if (!test("[ -f $env ]") || !test("[ -s $env ]")) {
        warning("跳过字典重建，需要执行程序安装后配置数据库连接");
        return null;
    }
    run('cd {{current_path}} && {{bin/php}} webman xb-dict:sync');
    return null;
});

// 部署后同步插件定时任务（按插件 config/crontab.php 增量补齐与更新）
task('db:crontab-sync', function (): ?array {
    $env = '{{current_path}}/.env';
    // 与表结构同步一致：首次部署 .env 为空时数据库配置不可用，跳过
    if (!test("[ -f $env ]") || !test("[ -s $env ]")) {
        warning("跳过定时任务同步，需要执行程序安装后配置数据库连接");
        return null;
    }
    run('cd {{current_path}} && {{bin/php}} webman xb-crontab:sync');
    return null;
});

// 执行部署后置业务类
task('deploy:hook', function (): ?array {
    run('cd {{current_path}} && {{bin/php}} plugin/xbCode/hooks/deploy-hook.php');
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

// 部署成功后调用：确保当前端口已加入系统保留端口
task('sysctl:reserve-ports', function (): ?array {
    $merged = xb_reserve_webman_ports();
    if ($merged !== null) {
        info("已将 webman 端口保留为系统保留端口，避免 nginx 反代占用同号临时端口：{$merged}");
    }
    return null;
});

// 失败自动解锁
after('deploy:failed', 'deploy:unlock');

// 代码拉取后更新子模块
after('deploy:update_code', 'deploy:submodule');

// 部署成功后同步nginx.conf配置文件
after('deploy:success', 'nginx:init');
// 部署成功后同步表结构
after('deploy:success', 'db:table-sync');
// 部署成功后重建后台菜单
after('deploy:success', 'db:menu-recreate');
// 部署成功后重建数据字典
after('deploy:success', 'db:dict-sync');
// 部署成功后同步定时任务
after('deploy:success', 'db:crontab-sync');
// 部署成功后执行部署后置业务
after('deploy:success', 'deploy:hook');
// 部署成功后保留 webman 端口，避免重启窗口内 nginx 反代占用同号临时端口
after('deploy:success', 'sysctl:reserve-ports');
// 部署成功后重启
after('deploy:success', 'webman:restart');
// 部署成功后重载 Nginx，避免运行中的 Nginx 仍反代到旧端口
after('deploy:success', 'nginx:reload');
