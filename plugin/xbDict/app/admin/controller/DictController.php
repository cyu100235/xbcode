<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDict\app\admin\controller;

use support\Request;
use support\Response;
use plugin\xbCode\api\Url;
use plugin\xbDict\api\DictApi;
use plugin\xbCode\XbController;
use plugin\xbDict\app\model\Dict;
use plugin\xbCode\builder\Renders\XbForm;
use plugin\xbCode\builder\Renders\XbCrud;
use plugin\xbCode\exception\business\ExceptionBadRequest;

/**
 * 数据字典管理
 *
 * 仅提供字典列表与字典数据修改：字典由各插件枚举类自动写入，
 * 后台只允许调整字典数据的显示名称（value 保持不变）。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class DictController extends XbController
{
    /**
     * 字典列表
     * @param Request $request
     * @return Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function index(Request $request)
    {
        if ($request->get('_act')) {
            $builder = XbCrud::make();
            $builder->useCRUD();
            // 重新扫描全部插件枚举类并入库，完成后刷新列表
            $builder->addHeaderConfirm('同步全部', Url::make('sync'), [
                'title' => '同步全部字典',
                'content' => '将重新扫描所有插件的枚举类并写入字典，是否继续？',
            ])->primary()->icon('fa fa-refresh')->reload('crud');
            $builder->addFilterInput('label', '字典名称');
            $builder->addFilterInput('class_namespace', '枚举类');
            // 左侧侧边栏按插件筛选：值为插件标识，URL 参数为 _nav
            $builder->addSidebars(array_merge([
                ['label' => '全部', 'value' => ''],
            ], DictApi::pluginOptions()));

            $builder->addColumn('label', '字典名称')
                ->width(220)->textOverflow('default');
            $builder->addColumn('class_namespace', '枚举类命名空间')
                ->width(320)->textOverflow('default');
            $builder->addColumn('dict_count', '字典项')
                ->width(100)->align('center');
            $builder->addColumn('dict_text', '字典数据');
            // 创建时间与更新时间上下两行展示
            $builder->addColumnKeyValue('record_time', '记录时间', [
                ['label' => '创建', 'field' => 'create_at', 'placeholder' => '--'],
                ['label' => '更新', 'field' => 'update_at', 'placeholder' => '--'],
            ])->width(180);

            $builder->setActionConfig('width', 150);
            $builder->addRightActionConfirm('同步', Url::make('syncOne'), [
                'content' => '将按枚举类当前数据重新写入【${label}】的字典，是否继续？'
            ])->success(true);
            $builder->addRightActionDialog('修改', Url::make('edit'), [
                'title' => '修改字典【${label}】',
            ]);
            return $this->successRes($builder);
        }

        $query = Dict::order('id asc');
        if (($label = trim((string) $request->get('label', ''))) !== '') {
            $query->whereLike('label', "%{$label}%");
        }
        if (($namespace = trim((string) $request->get('class_namespace', ''))) !== '') {
            $query->whereLike('class_namespace', "%{$namespace}%");
        }
        if (($plugin = trim((string) $request->get('_nav', ''))) !== '') {
            $query->where('plugin_name', $plugin);
        }
        $data = $query->paginate()->toArray();
        foreach ($data['data'] as &$row) {
            $dict = DictApi::decode($row['dict_data'] ?? []);
            $row['dict_count'] = count($dict);
            // 字典数据按「枚举值=显示名称」逐项拼接展示
            $row['dict_text'] = implode('；', array_map(
                fn($value, $label) => "{$value}={$label}",
                array_keys($dict),
                array_values($dict)
            ));
            unset($row['dict_data']);
        }
        unset($row);
        return $this->successData($data);
    }

    /**
     * 同步全部字典
     *
     * 重新扫描已安装且已启用插件的 enum、app/enum 枚举类并入库：
     * 保留后台已修改的显示名称，补充新增枚举项、清理已移除的枚举项；
     * 被管理员修改过的字典整条跳过，需在列表中点「同步」单条解除。
     * @param Request $request
     * @return Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function sync(Request $request)
    {
        $result = DictApi::installAction()->syncAll();
        $synced = 0;
        $skipped = 0;
        foreach ($result as $item) {
            $synced += count($item['synced'] ?? []);
            $skipped += count($item['skipped'] ?? []);
        }
        $message = "同步完成，共同步 {$synced} 个枚举类的字典数据";
        if ($skipped > 0) {
            $message .= "；{$skipped} 个被修改过的字典已保留原样";
        }
        return $this->success($message);
    }

    /**
     * 同步单条字典
     *
     * 按枚举类当前数据重新写入该条字典记录（覆盖后台已修改的名称）。
     * @param Request $request
     * @return Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function syncOne(Request $request)
    {
        $id = (int) $request->get('id');
        $model = $this->findModel($id);
        $dict = DictApi::installAction()->syncOne($id);
        if (empty($dict)) {
            throw new ExceptionBadRequest("未找到枚举类 {$model->class_namespace} 对应的文件或枚举数据为空");
        }
        return $this->success("【{$model->label}】同步完成，共 " . count($dict) . ' 项');
    }

    /**
     * 修改字典
     * @param Request $request
     * @return Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function edit(Request $request)
    {
        $id = (int) $request->get('id');
        $model = $this->findModel($id);
        if ($request->method() === 'PUT') {
            $post = (array) $request->post();
            $rows = $this->parseRows($post['dict_data'] ?? []);
            if (empty($rows)) {
                throw new ExceptionBadRequest('字典数据不能为空');
            }
            if (empty(DictApi::installAction()->save($id, $rows))) {
                throw new ExceptionBadRequest('字典数据的枚举值与显示名称均不能为空');
            }
            return $this->success('保存成功');
        }
        $builder = XbForm::make();
        $builder->addRowStatic('label', '字典名称');
        $builder->addRowStatic('class_namespace', '枚举类命名空间');
        $builder->addRowStatic('plugin_name', '所属插件');
        // 枚举值固定只读，仅允许修改显示名称
        $builder->addRowTable('dict_data', '字典数据', function ($table) {
            $table->columns([
                [
                    'type' => 'text',
                    'name' => 'value',
                    'label' => '枚举值',
                    'width' => 160,
                ],
                [
                    'type' => 'input-text',
                    'name' => 'label',
                    'label' => '显示名称',
                    'required' => true,
                    'placeholder' => '请填写显示名称',
                ],
            ]);
            $table->addable(false)->removable(false)->copyable(false);
            $table->description('枚举值由枚举类决定不可修改；显示名称保存后立即生效');
        });
        $builder->setSaveMethod('PUT');
        $builder->setData([
            'label' => $model->label,
            'class_namespace' => $model->class_namespace,
            'plugin_name' => $model->plugin_name,
            // 转为行数组，保证 0、1、2 这类连续数字枚举值也有稳定的行结构
            'dict_data' => $this->toRows($model->dataList()),
        ]);
        return $this->successRes($builder);
    }

    /**
     * 字典数据转为表单行数组
     * @param array $dict 字典数据（value => label）
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function toRows(array $dict): array
    {
        $rows = [];
        foreach ($dict as $value => $label) {
            $rows[] = [
                'value' => (string) $value,
                'label' => $label,
            ];
        }
        return $rows;
    }

    /**
     * 解析提交的字典数据
     *
     * 兼容三种提交格式：表单表格行数组（[{value, label}]）、键值对行数组
     * （input-kv 提交的 [{key, value}]）与键值对象（{枚举值: 显示名称}）；
     * 忽略空枚举值与空显示名称。
     * @param mixed $data 提交的字典数据
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function parseRows(mixed $data): array
    {
        if (is_string($data) && $data !== '') {
            $data = json_decode($data, true) ?: [];
        }
        if (!is_array($data)) {
            return [];
        }
        $rows = [];
        foreach ($data as $key => $item) {
            if (is_array($item)) {
                // 键值对行（input-kv）：key 为枚举值，value 为显示名称
                if (array_key_exists('key', $item)) {
                    $rows[] = [
                        'value' => trim((string) $item['key']),
                        'label' => trim((string) ($item['value'] ?? $item['label'] ?? '')),
                    ];
                    continue;
                }
                // 表单表格行：value 为枚举值，label 为显示名称
                $rows[] = [
                    'value' => trim((string) ($item['value'] ?? '')),
                    'label' => trim((string) ($item['label'] ?? '')),
                ];
                continue;
            }
            // 键值对象：{枚举值: 显示名称}
            $rows[] = [
                'value' => trim((string) $key),
                'label' => trim((string) $item),
            ];
        }
        return $rows;
    }

    /**
     * 查找字典记录
     * @param int $id
     * @throws ExceptionBadRequest
     * @return Dict
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function findModel(int $id): Dict
    {
        if ($id <= 0) {
            throw new ExceptionBadRequest('数据不存在');
        }
        $model = Dict::where('id', $id)->find();
        if (!$model) {
            throw new ExceptionBadRequest('该数据不存在');
        }
        return $model;
    }
}
