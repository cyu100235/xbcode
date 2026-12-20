<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\{PLUGIN_NAME}\api;

use plugin\xbCode\api\TodoProviderInterface;

/**
 * 后台待办事项
 * 由 xbCode 工具栏汇总展示，插件在 config/xbcode.php 的 todo 中注册本类
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class Todo implements TodoProviderInterface
{
    /**
     * 待办条目示例
     * 条目结构见 config/xbcode.php 的 todo 注释；count 为 0 时不展示，
     * 请按业务替换为真实待处理数量（如 Model::where('status', '10')->count()）
     * 提示：待办会被前端定时轮询，统计查询请尽可能使用缓存（如 Cache::get / Cache::set，
     * 设置较短有效期并加随机抖动），并在新增 / 状态变更 / 删除等写操作后清理缓存，
     * 避免每次轮询都直接统计数据库
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function items(): array
    {
        // 示例待办数量：0 表示当前没有待处理数据，不展示待办
        // 实际业务请优先读取缓存，缓存未命中再回源数据库并写入短时缓存
        $count = 0;
        return [
            [
                'title' => '待处理事项',
                'desc' => '示例待办，请按业务替换统计逻辑',
                'count' => $count,
                'icon' => 'ScheduleOutlined',
                'path' => '/app/{PLUGIN_NAME}/admin/Index/index',
                'query' => [],
                'sort' => 1,
            ],
        ];
    }
}
