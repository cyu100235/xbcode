<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\app\admin\controller;

use support\Request;
use plugin\xbCode\api\Url;
use plugin\xbCode\event\AdminEvent;
use plugin\xbCode\app\model\Admin;
use plugin\xbCode\utils\PasswdUtil;
use plugin\xbCode\app\model\AdminRole;
use plugin\xbCode\builder\Renders\XbForm;
use plugin\xbCode\builder\Renders\XbCrud;
use plugin\xbCode\app\validate\AdminValidate;
use plugin\xbCode\builder\Components\Form\Group;

/**
 * 管理员管理
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class AdminController extends BaseController
{
    /**
     * 列表
     * @param Request $request
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function index(Request $request)
    {
        $act = $request->get('_act');
        if ($act) {
            $builder = XbCrud::make();
            $builder->addHeaderDialog('添加用户', Url::make('Admin/add'), [
                'title' => '添加管理员用户',
                'size' => 'md',
            ]);
            $builder->addColumn('id', '序号')->width(100);
            $builder->addColumnImage('avatar', '用户头像');
            $builder->addColumn('username', '登录账号');
            $builder->addColumn('nickname', '用户昵称');
            $builder->addColumn('role.title', '所属角色')->minWidth(180);
            $builder->addColumn('login_ip', '登录IP')->minWidth(150);

            $builder->setActionConfig('width', 130);
            $builder->addRightActionDialog('修改', Url::make('edit'), [
                'title' => '修改管理员用户',
                'size' => 'md',
            ]);
            $builder->addRightActionConfirm('删除', Url::make('del'));
            return $this->successRes($builder);
        }
        $adminId = $request->uid;
        $data = Admin::with(['role'])
            ->where('admin_id', $adminId)
            ->order('id desc')
            ->paginate();
        return $this->successData($data);
    }

    /**
     * 添加
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function add(Request $request)
    {
        if ($request->method() == 'POST') {
            $adminId = $request->uid;
            $post = $request->post();
            $post['admin_id'] = $adminId;

            // 数据验证
            xbValidate(AdminValidate::class, $post, 'add');

            // 新增前事件
            AdminEvent::dispatch(AdminEvent::BEFORE_ADD, [
                'admin_id' => (int) $adminId,
                'data' => $post,
            ]);

            $model = new Admin;
            if (!$model->save($post)) {
                return $this->fail('保存失败');
            }

            // 新增后事件
            AdminEvent::dispatch(AdminEvent::AFTER_ADD, [
                'admin_id' => (int) $adminId,
                'id' => (int) $model['id'],
                'data' => $model->toArray(),
            ]);
            return $this->success('保存成功');
        }
        $builder = $this->formView();
        $builder->setSaveMethod('POST');
        return $this->successRes($builder);
    }

    /**
     * 修改
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function edit(Request $request)
    {
        $id = $request->get('id');
        $model = Admin::where('id', $id)->find();
        if (!$model) {
            return $this->fail('该数据不存在');
        }
        if ($request->method() == 'PUT') {
            $post = $request->post();

            // 数据验证
            xbValidate(AdminValidate::class, $post, 'edit');

            if (empty($post['password'])) {
                unset($post['password']);
            }

            $before = $model->toArray();
            // 修改前事件
            AdminEvent::dispatch(AdminEvent::BEFORE_EDIT, [
                'admin_id' => (int) $request->uid,
                'id' => (int) $model['id'],
                'before' => $before,
                'data' => $post,
            ]);

            if (!$model->save($post)) {
                return $this->fail('保存失败');
            }

            // 修改后事件
            AdminEvent::dispatch(AdminEvent::AFTER_EDIT, [
                'admin_id' => (int) $request->uid,
                'id' => (int) $model['id'],
                'before' => $before,
                'after' => $model->toArray(),
            ]);
            return $this->success('保存成功');
        }
        $formData = $model->toArray();
        $formData['password'] = '';
        $builder = $this->formView();
        $builder->setSaveMethod('PUT');
        $builder->setData($formData);
        return $this->successRes($builder);
    }

    /**
     * 删除
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function del(Request $request)
    {
        $id = $request->get('id');
        $model = Admin::where('id', $id)->find();
        if (!$model) {
            return $this->fail('该数据不存在');
        }
        // 检测是否系统管理员
        if ($model['is_system'] == '20') {
            return $this->fail('无法删除系统管理员');
        }
        $before = $model->toArray();
        // 删除前事件
        AdminEvent::dispatch(AdminEvent::BEFORE_DEL, [
            'admin_id' => (int) $request->uid,
            'id' => (int) $model['id'],
            'before' => $before,
        ]);
        // 执行删除
        if (!$model->delete()) {
            return $this->fail('删除失败');
        }
        // 删除后事件
        AdminEvent::dispatch(AdminEvent::AFTER_DEL, [
            'admin_id' => (int) $request->uid,
            'id' => (int) $model['id'],
            'before' => $before,
        ]);
        return $this->success('删除成功');
    }

    /**
     * 修改个人资料
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function profile(Request $request)
    {
        $adminId = $request->uid;
        $model = Admin::where('id', $adminId)->find();
        if (!$model) {
            return $this->fail('该数据不存在');
        }
        if ($request->method() === 'PUT') {
            $post = $request->post();
            $data = [
                'nickname' => $post['nickname'],
                'avatar' => $post['upload'] ?? $model['avatar'],
            ];
            // 是否存在修改密码
            if (!empty($post['originpwd'])) {
                // 原登录密码与旧密码一致
                if ($post['originpwd'] === $post['newpassword']) {
                    return $this->fail('新密码不能与原密码一致');
                }
                // 验证登录密码
                $password = PasswdUtil::create($post['originpwd']);
                $originPwd = (string) $model['password'];
                if ($password !== $originPwd) {
                    return $this->fail('原登录密码错误');
                }
                $data['password'] = $post['newpassword'];
            }
            $before = $model->toArray();
            // 修改个人资料前事件
            AdminEvent::dispatch(AdminEvent::BEFORE_PROFILE, [
                'admin_id' => (int) $adminId,
                'id' => (int) $model['id'],
                'before' => $before,
                'data' => $data,
            ]);
            if (!$model->save($data)) {
                return $this->fail('个人资料修改失败');
            }
            // 修改个人资料后事件
            AdminEvent::dispatch(AdminEvent::AFTER_PROFILE, [
                'admin_id' => (int) $adminId,
                'id' => (int) $model['id'],
                'before' => $before,
                'after' => $model->toArray(),
            ]);
            return $this->success('个人资料修改成功');
        }
        $formData = $model->toArray();
        unset($formData['password']);
        $builder = XbForm::make();
        $builder->useForm()->wrapWithPanel(false);
        $builder->addRowInput('username', '登录账号')->disabled(true);
        $builder->addRowInput('originpwd', '原登录密码')->description('请填写原来登录密码')->password();
        $builder->addRowInput('newpassword', '新登录密码')->description('请填写新的登录密码')->password();
        $builder->addRowInput('nickname', '用户昵称')->description('用户昵称，2-10位');
        $builder->addRowUploadImage('upload', '用户头像')->description('建议尺寸:200 * 200 px');
        $builder->setSaveMethod('PUT');
        $builder->setData($formData);
        return $this->successRes($builder);
    }

    /**
     * 表单视图
     * @return XbForm
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function formView()
    {
        $adminId = request()->uid;
        $roles = AdminRole::where('admin_id', $adminId)
            ->order('sort asc,id asc')
            ->column('title as label,id as value');
        $builder = XbForm::make();
        /** @var Group */
        $userGroup = Group::make()->className('flex-1');
        // Flex布局
        $builder->addRowFlex('login', [
            $builder->addRowUploadImage('avatar', ''),
            $userGroup->body([
                $builder->addRowInput('username', '登录账号')->columnRatio(12),
                $builder->addRowInput('password', '登录密码')->className('mt-1')->password(),
            ]),
        ])->justify('flex-start')->alignItems('start');
        // 用户信息分组
        $builder->addRowGroup('user', [
            $builder->addRowSelect('role_id', '所属角色')->options($roles),
            $builder->addRowInput('nickname', '用户昵称'),
        ]);
        return $builder;
    }
}
