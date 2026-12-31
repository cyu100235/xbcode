<?php
return [
    // 定时任务删除后：级联清理该任务的执行日志
    'xbCrontab.Crontab.del.after' => [
        [\plugin\xbCrontab\app\events\CrontabLogEvent::class, 'delete'],
    ],
    // 插件安装：写入该插件 config/crontab.php 声明的定时任务
    'xbCode.Plugins.Install.install' => [
        [\plugin\xbCrontab\app\events\CrontabPluginEvent::class, 'install'],
    ],
    // 插件启用：补充写入该插件的定时任务
    'xbCode.Plugins.state' => [
        [\plugin\xbCrontab\app\events\CrontabPluginEvent::class, 'state'],
    ],
    // 插件卸载：清理该插件的定时任务
    'xbCode.Plugins.Uninstall.uninstall' => [
        [\plugin\xbCrontab\app\events\CrontabPluginEvent::class, 'uninstall'],
    ],
];
