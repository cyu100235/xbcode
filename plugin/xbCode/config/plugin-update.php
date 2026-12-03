<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */

return [
    // 是否启用核心插件更新检测（框架启动时执行）
    'enable' => true,
    // 插件仓库地址模板，{插件标识} 用 %s 占位
    'repo' => 'https://gitee.com/xbcode-plugin/%s.git',
    // 比对的分支
    'branch' => 'main',
    // git 命令超时时间（秒）：首次浅克隆较大插件（如 xbCode 约 27MB）需要更长时间
    'timeout' => 60,
    // git 可执行文件，Windows 下 git 不在 PATH 时可填绝对路径
    'git' => 'git',
    // 同一轮启动的去重时间窗口（秒）：多进程几乎同时启动时只检测一次，
    // 超过该窗口的再次启动会重新检测
    'interval' => 15,
];
