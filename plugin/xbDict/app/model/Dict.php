<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDict\app\model;

use plugin\xbCode\Model;
use plugin\xbDict\api\DictApi;

/**
 * 数据字典模型
 *
 * 每条记录对应一个枚举类：label 为类注释，class_namespace 为枚举类命名空间，
 * plugin_name 为枚举类所在插件目录名，dict_data 存 value => label 的 JSON 对象。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class Dict extends Model
{
    /**
     * 字典数据（value => label 键值对）
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function dataList(): array
    {
        return DictApi::decode($this->getData('dict_data'));
    }
}
