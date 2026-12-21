<?php

/**
 * @desc StaticPHP 3.0 构建与打包插件配置
 * @author Tinywan(ShaoBo Wan)
 */

declare(strict_types=1);

return [
    'enable' => true,

    'spc' => [
        // 锁定 StaticPHP 版本，也可设为 'latest' 自动查询 LATEST_VERSION.txt，或 'nightly'
        'version' => '3.0.0',
        // 工作目录（用于存放 spc 二进制、source、pkgroot、buildroot），相对项目根目录或绝对路径
        'work_dir' => 'runtime/staticphp',
        // 如本地已有编译好的 spc 二进制，可直接指定绝对路径；留空则自动管理到 work_dir
        'binary' => '',
        // 下载源镜像前缀（默认官方 dl.static-php.dev）
        'download_base_url' => 'https://dl.static-php.dev/v3/spc-bin',
        // 并行下载并发数
        'parallel' => 10,
        // 可选 HTTP/SOCKS5 代理（如 http://127.0.0.1:7897），留空则自动读取 SPC_PROXY / HTTPS_PROXY / HTTP_PROXY
        'proxy' => '',
    ],

    'prebuilt' => [
        // 官方预构建 php-bin 下载源（免 Visual Studio / 免 Docker，10 秒跨平台出包）
        'base_url' => 'https://dl.static-php.dev/v3/php-bin',
        // 预设组合：auto（Windows 自动选 spc-max，Linux/macOS 自动选 common）| common | bulk | gnu-bulk | minimal | spc-max | spc-min
        // 使用 bulk：包含 event / opcache / apcu / imagick / gd / redis 等生产常用扩展
        'preset' => 'bulk',
        // 目标平台：auto（当前系统）| linux-x86_64 | linux-aarch64 | macos-aarch64 | macos-x86_64 | windows-x64
        // 默认打生产服务器使用的 Linux x86_64；需要其它平台可在命令中加 --target
        'target' => 'linux-x86_64',
    ],

    'craft' => [
        // 支持 8.1 / 8.2 / 8.3 / 8.4 / 8.5 / 8.6
        // 与项目运行环境 PHP 8.2 保持一致，同时用于选择对应版本的预构建 micro.sfx
        'php_version' => '8.2',
        // 默认仅构建 cli + micro
        'sapi' => ['cli', 'micro'],
        // Linux/macOS 推荐 Webman 扩展
        'extensions' => [
            'bcmath',
            'ctype',
            'curl',
            'dom',
            'event',
            'fileinfo',
            'filter',
            'mbstring',
            'opcache',
            'openssl',
            'pcntl',
            'pdo',
            'pdo_mysql',
            'pdo_sqlite',
            'phar',
            'posix',
            'redis',
            'session',
            'simplexml',
            'sockets',
            'sqlite3',
            'tokenizer',
            'xml',
            'zip',
            'zlib',
        ],
        // Windows 自动精简的默认扩展（不含 Unix 专属 pcntl / posix / event）
        'windows_extensions' => [
            'bcmath',
            'ctype',
            'filter',
            'mbstring',
            'phar',
            'session',
            'tokenizer',
            'zlib',
        ],
    ],

    'build' => [
        // 输出目录（相对项目根目录或绝对路径）
        'output_dir' => 'build',
        // 最终单文件可执行程序名称（Windows 自动补 .exe）
        'output_name' => 'xbcode',
        // 构建输出的 PHAR 文件路径（相对项目根目录或绝对路径）
        'phar_path' => 'build/xbcode.phar',
        // 合并进单文件二进制的 php.ini 定制项
        'custom_ini' => [
            'memory_limit=512M',
            'upload_max_filesize=10M',
            'post_max_size=30M',
        ],
        // 可选：指定已有的 micro.sfx 绝对路径；留空则自动查找 work_dir/buildroot/bin/micro.sfx
        'micro_sfx' => '',
    ],
];
