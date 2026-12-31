<?php

return [
    [
        'title' => '插件管理',
        'path' => 'Plugins',
        'type' => '10',
        'icon' => 'AppstoreOutlined',
        'params' => '',
        'is_show' => '20',
        'is_system' => '20',
        'sort' => 5,
        'children' => [
            [
                'title' => '开发辅助',
                'path' => 'DeveloperPlugin',
                'type' => '10',
                'icon' => '',
                'params' => '',
                'is_show' => '20',
                'is_system' => '20',
                'sort' => 50,
                'children' => [
                    [
                        'title' => '开发辅助',
                        'path' => 'admin/Index/index',
                        'type' => '20',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '创建插件',
                        'path' => 'admin/Index/create',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '安装插件',
                        'path' => 'admin/Index/install',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '更新插件',
                        'path' => 'admin/Index/update',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '卸载插件',
                        'path' => 'admin/Index/uninstall',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '导出插件数据',
                        'path' => 'admin/Index/export',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '更新插件菜单',
                        'path' => 'admin/Index/menus',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '重建所有菜单',
                        'path' => 'admin/Index/recreateMenus',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '执行插件SQL',
                        'path' => 'admin/Index/sql',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '克隆插件仓库',
                        'path' => 'admin/Index/clone',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '空仓库创建插件',
                        'path' => 'admin/Index/cloneEmpty',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '推送插件代码',
                        'path' => 'admin/Index/push',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '设置插件图标',
                        'path' => 'admin/Index/icon',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '构建版本补丁',
                        'path' => 'admin/Index/package',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '查看插件详情',
                        'path' => 'admin/Index/detail',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ]
                ]
            ],
            [
                'title' => '构建管理',
                'path' => 'BuildManager',
                'type' => '10',
                'icon' => '',
                'params' => '',
                'is_show' => '20',
                'is_system' => '20',
                'sort' => 100,
                'children' => [
                    [
                        'title' => '构建历史',
                        'path' => 'admin/BuildPackage/index',
                        'type' => '20',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '构建打包',
                        'path' => 'admin/BuildPackage/build',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                    [
                        'title' => '删除构建历史',
                        'path' => 'admin/BuildPackage/del',
                        'type' => '30',
                        'icon' => '',
                        'params' => '',
                        'is_show' => '10',
                        'is_system' => '20',
                        'children' => []
                    ],
                ]
            ]
        ]
    ]
];