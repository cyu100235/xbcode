<?php

return [
    // 插件安装：写入该插件枚举类的字典数据
    'xbCode.Plugins.Install.install' => [
        [\plugin\xbDict\app\events\DictPluginEvent::class, 'install'],
    ],
    // 插件启用：写入该插件枚举类的字典数据
    'xbCode.Plugins.state' => [
        [\plugin\xbDict\app\events\DictPluginEvent::class, 'state'],
    ],
    // 插件卸载：清理该插件的字典数据
    'xbCode.Plugins.Uninstall.uninstall' => [
        [\plugin\xbDict\app\events\DictPluginEvent::class, 'uninstall'],
    ],
];
