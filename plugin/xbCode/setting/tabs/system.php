<?php

use plugin\xbCode\enum\SwitchEnum;
use plugin\xbCode\builder\Components\GridSchema;
use plugin\xbCode\builder\Components\Form\FieldSet;
use plugin\xbCode\builder\Components\Form\Radios;
use plugin\xbCode\builder\Components\Form\InputText;
use plugin\xbCode\builder\Components\Form\Textarea;
use plugin\xbCode\builder\Components\Form\InputImage;
use plugin\xbCode\builder\Components\Form\InputNumber;
use plugin\xbCode\builder\Components\ButtonGroupSelect;

return [
    FieldSet::make()
        ->name('system')
        ->title('基本配置')
        ->setVariable('sort', 0)
        ->body([
            GridSchema::make()
                // 配置模板顶层项必须包含 name 与 type
                ->name('web_icp_layout')
                // PC 端（>=768px）按 12 栅格占 4 列（约 33%），其他设备整宽（xs 12）
                ->xs(12)
                ->md(4)
                // 添加组件合集
                ->addColumns([
                    InputText::make()
                        ->name('web_name')
                        ->label('网站名称')
                        ->description('应用名称，显示在浏览器标签页')
                        ->get(),
                    InputText::make()
                        ->name('web_url')
                        ->label('网站标题')
                        ->description('网站标题，显示在浏览器标签页')
                        ->get(),
                    InputText::make()
                        ->name('web_title')
                        ->label('网站域名')
                        ->description('非必要情况，请勿修改域名，否则可能导致部分功能异常，以斜杠结尾，示例：https://xiaobai.host/')
                        ->get(),
                    InputText::make()
                        ->name('web_keywords')
                        ->label('网站关键词')
                        ->description('网站关键词，可以用于SEO优化')
                        ->get(),
                    InputText::make()
                        ->name('web_desc')
                        ->label('网站描述')
                        ->description('网站描述，可以用于SEO优化')
                        ->get(),
                    InputImage::make()
                        ->name('web_logo')
                        ->label('站点图标')
                        ->description('建议尺寸：300*300像素，支持jpg，jpeg，png格式')
                        ->get(),
                ])->get(),
        ])
        ->get(),
    FieldSet::make()
        ->name('login')
        ->title('登录配置')
        ->setVariable('sort', 1)
        ->body([
            GridSchema::make()
                // 配置模板顶层项必须包含 name 与 type
                ->name('login_layout')
                // PC 端（>=768px）按 12 栅格占 4 列（约 33%），其他设备整宽（xs 12）
                ->xs(12)
                ->md(4)
                ->addColumns([
                    InputImage::make()
                        ->name('login_bg')
                        ->label('登录页背景')
                        ->description('建议尺寸：1920*1080像素，支持jpg、jpeg、png格式图片与MP4视频')
                        ->get(),
                    InputImage::make()
                        ->name('login_ad')
                        ->label('登录页广告')
                        ->description('建议尺寸：400*400像素，支持jpg、jpeg、png格式图片与MP4视频')
                        ->get(),
                    ButtonGroupSelect::make()
                        ->name('captcha_state')
                        ->label('登录验证码')
                        ->value('10')
                        ->description('登录后台是否开启必须验证码')
                        ->options(SwitchEnum::options())
                        ->get(),
                    InputText::make()
                        ->name('login_idle_timeout')
                        ->label('登录空闲超时')
                        ->value(60)
                        ->suffix('分钟')
                        ->description('登录后超过该时间无任何操作将自动踢出登录，默认 60 分钟（1 小时），填 0 表示不限制')
                        ->get(),
                    InputText::make()
                        ->name('login_token_ttl_hours')
                        ->label('登录令牌有效期')
                        ->value(24)
                        ->suffix('小时')
                        ->description('后台登录令牌有效时长，单位：小时，默认 24；填 0 或留空按 24 处理，仅对之后登录的账号生效')
                        ->get(),
                ])->get(),
        ])
        ->get(),
    FieldSet::make()
        ->name('sidebar_ad')
        ->title('侧边栏广告')
        ->setVariable('sort', 2)
        ->body([
            GridSchema::make()
                ->name('sidebar_ad_layout')
                ->xs(12)
                ->md(4)
                ->addColumns([
                    Radios::make()
                        ->name('enabled')
                        ->label('启用广告卡片')
                        ->description('开启后在「用户中心」布局侧边栏左下角展示活动卡片')
                        ->options(SwitchEnum::options())
                        ->value('10')
                        ->inline(true)
                        ->get(),
                    ButtonGroupSelect::make()
                        ->name('style')
                        ->label('卡片样式')
                        ->description('选择活动卡片的配色主题，如开通会员、限时活动等')
                        ->options([
                            ['label' => '会员尊享金', 'value' => 'gold'],
                            ['label' => '科技蓝', 'value' => 'blue'],
                            ['label' => '活力橙', 'value' => 'orange'],
                            ['label' => '节日红', 'value' => 'red'],
                            ['label' => '清新绿', 'value' => 'green'],
                        ])
                        ->value('gold')
                        ->get(),
                    InputText::make()
                        ->name('title')
                        ->label('卡片标题')
                        ->description('卡片主标题，如：开通会员、限时活动')
                        ->get(),
                    Textarea::make()
                        ->name('desc')
                        ->label('卡片描述')
                        ->description('卡片补充说明文案，建议简短')
                        ->maxRows(3)
                        ->get(),
                    InputImage::make()
                        ->name('image')
                        ->label('卡片配图')
                        ->description('可选，展示在卡片顶部，建议尺寸 400*160 像素')
                        ->get(),
                    InputText::make()
                        ->name('button_text')
                        ->label('按钮文案')
                        ->description('如：立即开通、查看详情，留空则不显示按钮')
                        ->get(),
                    InputText::make()
                        ->name('url')
                        ->label('跳转地址')
                        ->description('支持站内路径或 http(s) 链接，留空则卡片不可点击')
                        ->get(),
                    Radios::make()
                        ->name('target')
                        ->label('打开方式')
                        ->options([
                            ['label' => '当前页面', 'value' => '_self'],
                            ['label' => '新窗口', 'value' => '_blank'],
                        ])
                        ->value('_self')
                        ->inline(true)
                        ->get(),
                ])->get(),
        ])
        ->get(),
];
