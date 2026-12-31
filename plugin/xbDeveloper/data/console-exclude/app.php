<?php
/**
 * 控制台打包配置覆盖：读取根配置全部字段，追加根目录 nginx.conf（仅当前源码站点反代使用）
 * 与仅开发期使用的构建命令文件排除项。必须保留 exclude_pattern / build_dir 等其余配置。
 */
$rootConfigFile = dirname(__DIR__, 4) . '/config/plugin/webman/console/app.php';
$config = is_file($rootConfigFile) ? require $rootConfigFile : [];
if (!is_array($config)) {
    $config = [];
}
$exclude = [];
if (is_array($config['exclude_files'] ?? null)) {
    $exclude = $config['exclude_files'];
}
$exclude[] = 'nginx.conf';
// 仅用于开发期构建单文件程序的命令与业务类，不打入运行产物
$exclude[] = 'plugin/xbDeveloper/command/BuildPhar.php';
$exclude[] = 'plugin/xbDeveloper/api/ServerExeApi.php';
$config['exclude_files'] = array_values(array_unique($exclude));

// Windows 下 Phar::buildFromDirectory 传入的路径为反斜杠，原 exclude_pattern 用正斜杠匹配会全部失效，
// 导致把 runtime / .git / uniapp / node_modules 等大目录全部打包而超时；这里让路径分隔符同时匹配 / 与 \。
if (!empty($config['exclude_pattern']) && is_string($config['exclude_pattern'])) {
    $config['exclude_pattern'] = str_replace('/', '[/\\\\]', $config['exclude_pattern']);
}
return $config;
