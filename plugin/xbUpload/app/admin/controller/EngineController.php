<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbUpload\app\admin\controller;

use plugin\xbCode\api\Url;
use plugin\xbCode\XbController;
use plugin\xbCode\api\ConfigApi;
use plugin\xbCode\api\ConfigView;
use plugin\xbCode\api\PluginsApi;
use plugin\xbUpload\api\EngineApi;
use plugin\xbUpload\event\EngineEvent;
use plugin\xbUpload\enum\UseStateEnum;
use plugin\xbCode\builder\Renders\XbCrud;
use plugin\xbCode\builder\Renders\XbForm;
use plugin\xbUpload\app\model\UploadEngine;

/**
 * 引擎管理
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class EngineController extends XbController
{
    /**
     * 引擎列表
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function index()
    {
        if (request()->get('_act', '')) {
            $builder = XbCrud::make();
            // 设置快速编辑
            $builder->useCRUD()->quickSaveItemApi(Url::make('quickSave'));

            // 添加表格头部介绍
            $description = <<<HTML
            <div style="line-height:2;">
                <div>1.引擎储存方式分为 本地储存 和 对象存储 两种方式。</div>
                <div>2.如重新切换对象存储，需要将 public/attachment 目录下的资源文件重新上传至新的对象存储空间。</div>
                <div>3.需将对象存储的图片域名添加到微信小程序官方后台request合法域名和downloadFile合法域名。</div>
            </div>
            HTML;
            $builder->addHeaderPrompt($description)->title('温馨提示');

            // 添加表格列
            $builder->addColumn('title', '储存方式');
            $builder->addColumnHtml('desc', '储存介绍');
            $builder->addColumnHtml('prompt', '储存提示词');
            // 是否已配置
            $builder->addColumnMap('config', '配置状态', [
                '10' => '<span class="label label-default">未配置</span>',
                '20' => '<span class="label label-success">已配置</span>',
            ])->width(100)->align('center');
            // 连接检测结果
            $builder->addColumnMap('connect', '连接状态', [
                '10' => '<span class="label label-default">未检测</span>',
                '20' => '<span class="label label-success">已连通</span>',
                '30' => '<span class="label label-danger">不可用</span>',
            ])->width(100)->align('center');
            // 连接异常时展示具体原因
            $builder->addColumnTpl('connect_message', '检测信息', <<<HTML
            <span style="font-size: 12px; color: #FF4D4F;">\${connect_message}</span>
            HTML)->width(220);
            $builder->addColumnSwitch('state', '默认使用', UseStateEnum::switch());

            // 设置操作按钮
            $builder->setActionConfig('width', 260);
            $builder->addRightActionConfirm('检测连接', Url::make('check')
                ->query([
                    'name' => '${name}',
                ]), [
                'content' => '是否确认检测该储存方式的配置与连通性？',
            ])->success();
            $builder->addRightActionDialog('储存设置', Url::make('config')
                ->query([
                    'name' => '${name}'
                ]))->title('${title} - 储存设置')->primary();
            $builder->addRightActionLink('文件管理', Url::make('Upload/index')
                ->query([
                    'name' => '${name}',
                ]))->isBack()->warning();
            return $this->successRes($builder);
        }
        $data = EngineApi::make()->getList();
        return $this->successData($data);
    }

    /**
     * 快速编辑
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function quickSave()
    {
        $name = request()->post('name', '');
        $model = UploadEngine::where('name', $name)->find();
        if (!$model) {
            return $this->fail('云储存引擎不存在');
        }
        // 获取当前选中
        $active = ConfigApi::make('upload')->get('active');
        if ($active === $name) {
            return $this->fail('不可取消，请直接启用其他引擎');
        }
        // 检测插件是否启用
        if (!PluginsApi::make()->hasEnabled($model['plugin'])) {
            return $this->fail('插件未启用，请先启用插件');
        }
        $adminId = (int) (request()->uid ?? 0);
        // 切换默认引擎前事件
        EngineEvent::dispatch(EngineEvent::BEFORE_STATE, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'name' => $name,
            'before' => ['active' => $active],
            'data' => ['active' => $name],
        ]);
        // 保存选中配置
        ConfigApi::make('upload')->set([
            'active' => $name,
        ]);
        // 切换默认引擎后事件
        EngineEvent::dispatch(EngineEvent::AFTER_STATE, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'name' => $name,
            'before' => ['active' => $active],
            'after' => ['active' => $name],
        ]);
        // 返回数据
        return $this->success('保存成功');
    }

    /**
     * 检测引擎配置与连通性
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function check()
    {
        $name = request()->get('name', '');
        $result = EngineApi::make()->check($name);
        if (!$result['ok']) {
            return $this->fail($result['message'] ?: '连接检测失败');
        }
        return $this->success('连接检测成功，配置可用');
    }

    /**
     * 配置引擎
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function config()
    {
        $name = request()->get('name', '');
        $model = UploadEngine::where('name', $name)->find();
        if (!$model) {
            return $this->fail('云储存引擎不存在');
        }
        $fileName = 'upload';
        // 配置模板路径
        $path = "{$model['plugin']}/{$fileName}";
        // 获取配置模板
        $template = ConfigView::getConfigTemplate($path, 'config');
        if (request()->method() === 'PUT') {
            $post = request()->post();
            $state = (string) request()->post('state', '10');
            // 删除无用数据
            unset($post['state']);
            unset($post['type']);
            // 获取验证器
            $validate = array_find($template, function ($item) {
                return $item['name'] === 'xbValidate' && !empty($item['value']);
            });
            $validate = $validate['value'] ?? '';
            if ($validate) {
                xbValidate($validate, $post);
                unset($post['xbValidate']);
            }
            // 设置默认引擎
            if ($state === '20') {
                $adminId = (int) (request()->uid ?? 0);
                $oldActive = ConfigApi::make($path)->get('active', '');
                // 切换默认引擎前事件
                EngineEvent::dispatch(EngineEvent::BEFORE_STATE, [
                    'admin_id' => $adminId,
                    'id' => (int) $model['id'],
                    'name' => $name,
                    'before' => ['active' => $oldActive],
                    'data' => ['active' => $name],
                ]);
                ConfigApi::make($path)->set([
                    "active" => $name,
                ]);
                // 切换默认引擎后事件
                EngineEvent::dispatch(EngineEvent::AFTER_STATE, [
                    'admin_id' => $adminId,
                    'id' => (int) $model['id'],
                    'name' => $name,
                    'before' => ['active' => $oldActive],
                    'after' => ['active' => $name],
                ]);
            }
            $data = [
                $name => $post
            ];
            // 保存配置
            ConfigApi::make($path)->set($data);
            // 清除旧的连接检测结果，重新检测
            EngineApi::make()->clearConnectCache($name);
            // 返回数据
            return $this->success('保存配置成功');
        }
        // 转换数据为数组
        $data = $model->toArray();
        // 获取配置数据
        $config = ConfigApi::make($path)->level(true)->get($name, []);
        $builder = XbForm::make();
        // 添加表单行
        $builder->addRowInput("type", '储存方式', $data['title'], [
            'static' => true,
        ]);
        $builder->addRowRenderComponents($template);
        $builder->setSaveMethod('PUT');
        $builder->setData($config);
        return $this->successRes($builder);
    }
}
