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
use support\Response;
use plugin\xbCode\api\Url;
use plugin\xbCode\enum\YesEnum;
use plugin\xbCode\app\model\Admin;
use plugin\xbCode\api\AdminLogApi;
use plugin\xbCode\event\AdminLogEvent;
use plugin\xbCode\enum\LogActionEnum;
use plugin\xbCode\enum\LogResultEnum;
use plugin\xbCode\app\model\AdminLog;
use plugin\xbCode\app\model\AdminRole;
use plugin\xbCode\builder\Renders\XbForm;
use plugin\xbCode\builder\Renders\XbCrud;
use plugin\xbCode\exception\business\ExceptionForbidden;

/**
 * 日志管理
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class AdminLogController extends BaseController
{
    /**
     * 日志列表
     * @param Request $request
     * @return Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function index(Request $request)
    {
        if ($request->get('_act')) {
            $builder = XbCrud::make();
            // 管理员日志列表实时刷新：每 3 秒静默拉取，弹窗打开期间暂停
            $builder->useCRUD()->interval(3000)->silentPolling(true)->stopAutoRefreshWhenModalIsOpen(true);
            // 表格顶部自动刷新说明：复用头部提示 Vue 组件渲染
            $builder->addHeaderPrompt('本页表格数据每 3 秒自动刷新，打开弹窗期间暂停刷新。')
                ->title('温馨提示')
                ->type('info')
                ->showIcon(true);
            // 清空日志属高危操作，仅系统管理员/系统角色可执行
            if ($this->isSystemAdmin()) {
                $builder->addHeaderConfirm('清空日志', Url::make('clear'), [
                    'title' => '清空日志',
                    'content' => '确定要清空所有操作日志吗？此操作不可恢复！',
                ])->danger();
            }
            $builder->addFilterInput('filter_username', '管理员账号');
            $builder->addFilterInput('filter_menu_title', '操作菜单');
            $builder->addFilterInput('filter_ip', '操作IP');
            $builder->addFilterSelect('filter_action', '操作类型')->options(LogActionEnum::options())->clearable(true);
            $builder->addFilterSelect('filter_result', '操作结果')->options(LogResultEnum::options())->clearable(true);
            $builder->addFilterDateRange('filter_create_at', '操作时间');
            $builder->addColumn('id', '序号')->width(80)->align('center');
            $builder->addColumn('username', '管理员账号')->width(130);
            $builder->addColumn('menu_title', '操作菜单')->width(140);
            $builder->addColumnMap('action', '操作类型', LogActionEnum::dict())->width(100);
            $builder->addColumn('method', '请求方式')->width(100);
            $builder->addColumn('ip', '操作IP')->width(130);
            $builder->addColumn('city', '所在城市')->width(140);
            $builder->addColumnMap('result', '操作结果', LogResultEnum::dict())->width(100);
            $builder->addColumnDateTime('create_at', '操作时间')->width(160)->align('center');
            $builder->setActionConfig('width', 130);
            $builder->addRightActionDialog('查看', Url::make('show'), [
                'title' => '查看日志',
                'size' => 'lg',
                'actions' => [],
            ])->primary(true);
            $builder->addRightActionConfirm('删除', Url::make('del'));
            return $this->successRes($builder);
        }
        $query = AdminLog::order('id desc');
        if (($username = trim((string) $request->get('filter_username', ''))) !== '') {
            $query->where('username', 'like', "%{$username}%");
        }
        if (($menuTitle = trim((string) $request->get('filter_menu_title', ''))) !== '') {
            $query->where('menu_title', 'like', "%{$menuTitle}%");
        }
        if (($ip = trim((string) $request->get('filter_ip', ''))) !== '') {
            $query->where('ip', 'like', "%{$ip}%");
        }
        if (in_array((string) $request->get('filter_action', ''), LogActionEnum::getColumn('value'), true)) {
            $query->where('action', (string) $request->get('filter_action'));
        }
        if (in_array((string) $request->get('filter_result', ''), LogResultEnum::getColumn('value'), true)) {
            $query->where('result', (string) $request->get('filter_result'));
        }
        $range = $request->get('filter_create_at', '');
        if (is_string($range)) {
            $range = explode(',', $range);
        }
        $range = array_values(array_filter((array) $range, function ($item) {
            return trim((string) $item) !== '';
        }));
        if (count($range) === 2) {
            $query->whereBetween('create_at', [trim((string) $range[0]), trim((string) $range[1])]);
        }
        $paginator = $query->paginate()->toArray();
        // 历史日志可能把路由地址直接写入操作菜单，展示时转为可读名称
        foreach ($paginator['data'] as &$row) {
            if (isset($row['menu_title'])) {
                $row['menu_title'] = AdminLogApi::formatMenuTitle((string) $row['menu_title']);
            }
        }
        unset($row);
        return $this->successData($paginator);
    }

    /**
     * 查看日志详情
     * @param Request $request
     * @return Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function show(Request $request)
    {
        $id = (int) $request->get('id');
        $model = AdminLog::where('id', $id)->find();
        if (!$model) {
            return $this->fail('数据不存在');
        }
        $data = $model->toArray();
        // 操作类型/结果转为可读文本
        $data['action_text'] = LogActionEnum::getFieldValue((string) $data['action'], (string) $data['action']);
        $data['result_text'] = LogResultEnum::getFieldValue((string) $data['result'], (string) $data['result']);
        // 历史日志菜单列可能是路由地址，展示时转为可读名称
        $data['menu_title'] = AdminLogApi::formatMenuTitle((string) ($data['menu_title'] ?? ''));
        // 操作参数格式化输出
        $data['params_text'] = $this->formatParams((string) $data['params']);
        $builder = XbForm::make();
        $builder->useForm()->wrapWithPanel(false);
        $builder->addRowGrid([
            $builder->addRowStatic('id', '序号'),
            $builder->addRowStatic('create_at', '操作时间'),
        ]);
        $builder->addRowGrid([
            $builder->addRowStatic('username', '管理员账号'),
            $builder->addRowStatic('menu_title', '操作菜单'),
        ]);
        $builder->addRowGrid([
            $builder->addRowStatic('action_text', '操作类型'),
            $builder->addRowStatic('result_text', '操作结果'),
        ]);
        $builder->addRowStatic('path', '请求地址');
        $builder->addRowTextarea('content', '操作内容')->disabled(true)->minRows(3);
        $builder->addRowCodeEdit('params_text', '操作参数')->language('json')->disabled(true)->size('lg');
        $builder->addRowGrid([
            $builder->addRowStatic('ip', '操作IP'),
            $builder->addRowStatic('city', '所在城市'),
        ]);
        $builder->addRowTextarea('user_agent', '浏览器标识')->disabled(true)->minRows(2);
        $builder->addRowTextarea('error', '失败原因')->disabled(true)->minRows(2);
        $builder->useForm()->static(true);
        // 只读查看，移除提交按钮
        $builder->addFormButton([]);
        $builder->setData($data);
        return $this->successRes($builder);
    }

    /**
     * 格式化操作参数
     * @param string $params 参数JSON字符串
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function formatParams(string $params): string
    {
        $params = trim($params);
        if ($params === '') {
            return '';
        }
        $data = json_decode($params, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $params;
        }
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /**
     * 删除日志
     * @param Request $request
     * @return Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function del(Request $request)
    {
        $id = (int) $request->get('id');
        $model = AdminLog::where('id', $id)->find();
        if (!$model) {
            return $this->fail('数据不存在');
        }
        $adminId = (int) ($request->uid ?? 0);
        $before = $model->toArray();
        // 删除前事件
        AdminLogEvent::dispatch(AdminLogEvent::BEFORE_DEL, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'before' => $before,
        ]);
        if (!$model->delete()) {
            return $this->fail('删除失败');
        }
        // 删除后事件
        AdminLogEvent::dispatch(AdminLogEvent::AFTER_DEL, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'before' => $before,
        ]);
        return $this->success('删除成功');
    }

    /**
     * 批量删除日志
     * @param Request $request
     * @return Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function delBatch(Request $request)
    {
        $ids = $request->get('id');
        if (is_string($ids)) {
            $ids = explode(',', $ids);
        }
        $ids = array_values(array_filter(array_map('intval', (array) $ids)));
        if (empty($ids)) {
            return $this->fail('请选择要删除的数据');
        }
        $adminId = (int) ($request->uid ?? 0);
        $rows = AdminLog::whereIn('id', $ids)->select()->toArray();
        // 删除前事件（按单条语义逐条派发）
        foreach ($rows as $row) {
            AdminLogEvent::dispatch(AdminLogEvent::BEFORE_DEL, [
                'admin_id' => $adminId,
                'id' => (int) $row['id'],
                'before' => $row,
            ]);
        }
        AdminLog::whereIn('id', $ids)->delete();
        // 删除后事件
        foreach ($rows as $row) {
            AdminLogEvent::dispatch(AdminLogEvent::AFTER_DEL, [
                'admin_id' => $adminId,
                'id' => (int) $row['id'],
                'before' => $row,
            ]);
        }
        return $this->success('删除成功');
    }

    /**
     * 清空日志
     * @param Request $request
     * @return Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function clear(Request $request)
    {
        // 清空日志属高危操作，仅系统管理员/系统角色可执行
        if (!$this->isSystemAdmin()) {
            throw new ExceptionForbidden('仅系统管理员可清空操作日志');
        }
        // 分块读取并删除，按单条语义派发事件，避免一次性加载全部日志占用内存
        $adminId = (int) ($request->uid ?? 0);
        $lastId = 0;
        while (true) {
            $rows = AdminLog::where('id', '>', $lastId)
                ->order('id asc')
                ->limit(500)
                ->select()
                ->toArray();
            if (empty($rows)) {
                break;
            }
            $chunkIds = [];
            foreach ($rows as $row) {
                $chunkIds[] = (int) $row['id'];
                // 清空日志前事件
                AdminLogEvent::dispatch(AdminLogEvent::BEFORE_CLEAR, [
                    'admin_id' => $adminId,
                    'id' => (int) $row['id'],
                    'before' => $row,
                ]);
            }
            $lastId = max($chunkIds);
            AdminLog::whereIn('id', $chunkIds)->delete();
            foreach ($rows as $row) {
                // 清空日志后事件
                AdminLogEvent::dispatch(AdminLogEvent::AFTER_CLEAR, [
                    'admin_id' => $adminId,
                    'id' => (int) $row['id'],
                    'before' => $row,
                ]);
            }
        }
        return $this->success('日志已清空');
    }

    /**
     * 是否系统管理员（管理员自身或所属角色 is_system=20）
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function isSystemAdmin(): bool
    {
        $adminId = (int) request()->uid;
        if ($adminId <= 0) {
            return false;
        }
        $isSystem = (string) Admin::where('id', $adminId)->value('is_system', '');
        if ($isSystem === YesEnum::YES['value']) {
            return true;
        }
        $roleId = (int) request()->role_id;
        if ($roleId <= 0) {
            return false;
        }
        $roleIsSystem = (string) AdminRole::where('id', $roleId)->value('is_system', '');
        return $roleIsSystem === YesEnum::YES['value'];
    }
}