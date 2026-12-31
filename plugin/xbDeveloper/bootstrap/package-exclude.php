<?php
/**
 * 构建打包配置覆盖：执行 webman build:phar / staticphp:package 时，
 * 将根目录 nginx.conf（仅当前源码站点反代使用）排除出打包产物，
 * 并让排除正则同时匹配 Windows 反斜杠路径。
 * 单文件产物内部使用 plugin/xbCode/nginx.conf 模板，并在安装/部署时生成站点 nginx.conf。
 */
if (PHP_SAPI === 'cli' && !Phar::running()) {
    $command = $_SERVER['argv'][1] ?? '';
    if (in_array($command, ['build:phar', 'staticphp:package'], true)) {
        \Webman\Config::load(
            dirname(__DIR__) . '/data/console-exclude',
            [],
            'plugin.webman.console'
        );
    }
}
