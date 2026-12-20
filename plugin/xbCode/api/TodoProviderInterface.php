<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\api;

/**
 * 后台待办事项提供者接口
 *
 * 业务插件在自身 config/xbcode.php 的 `todo` 中声明实现本接口的类
 * （直接写类名或 `[类名, 'items']` 均可），由 TodoApi 统一汇总展示到右上角待办。
 * 条目结构见 TodoApi 类注释。
 */
interface TodoProviderInterface
{
    /**
     * 获取当前插件的待办条目
     * @return array 待办条目数组
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function items(): array;
}
