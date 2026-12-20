<?php

use plugin\xbCode\builder\Components\Form\FieldSet;
use plugin\xbCode\builder\Components\Form\InputText;
use plugin\xbCode\builder\Components\Form\Radios;

return [
    FieldSet::make()
        ->name('panel')
        ->title('插件配置')
        ->body([
            InputText::make()
                ->name('cloud_url')
                ->label('云端接口地址')
                ->value('https://www.xbcode.net/api/')
                ->description('插件市场云端接口基地址，需以 / 结尾；调试环境可填写 http://server.dev.xbcode.net/app/')
                ->get(),
            Radios::make()
                ->name('mock_mode')
                ->label('模拟数据模式')
                ->value('20')
                ->options([
                    ['label' => '开启（使用本地模拟测试数据，无需真实云端服务）', 'value' => '20'],
                    ['label' => '关闭（连接上方配置的云端接口地址）', 'value' => '10'],
                ])
                ->description('服务端接口开发完成前可保持开启，用于本地调试界面与完整流程')
                ->get(),
        ])
        ->get(),
];
