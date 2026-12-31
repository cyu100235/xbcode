<?php
/**
 * 积木云渲染器
 *
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\api;

use Throwable;
use support\Log;
use Webman\Http\Request;
use Webman\Http\Response;
use Tinywan\Jwt\JwtToken;
use plugin\xbCode\enum\LogActionEnum;
use plugin\xbCode\enum\LogResultEnum;
use plugin\xbCode\utils\IpUtil;
use plugin\xbCode\utils\FieldLabelUtil;
use plugin\xbCode\event\AdminLogEvent;
use plugin\xbCode\app\model\AdminLog;
use plugin\xbCode\app\model\AdminRule;

/**
 * 管理员操作日志接口
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class AdminLogApi
{
    /**
     * 需要过滤的噪声参数
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private const NOISE_KEYS = ['_act', '_method', 'xbValidate', '_token'];

    /**
     * 敏感参数关键词，命中后脱敏
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private const SENSITIVE_KEYS = ['password', 'passwd', 'pwd', 'secret', 'token', 'authorization', 'appkey', 'app_secret'];

    /**
     * 差量对比时忽略的字段（主键与自动时间戳每次都会变化，不体现业务修改）
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private const EDIT_IGNORE_KEYS = ['id', 'create_at', 'update_at'];

    /**
     * 常用字段中文标注
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private const FIELD_LABELS = [
        'title' => '标题',
        'short_title' => '短名称',
        'name' => '名称',
        'username' => '账号',
        'nickname' => '昵称',
        'mobile' => '手机号',
        'email' => '邮箱',
        'avatar' => '头像',
        'path' => '路由地址',
        'method' => '请求方式',
        'icon' => '图标',
        'params' => '附带参数',
        'pid' => '父级',
        'role_id' => '角色',
        'state' => '状态',
        'is_show' => '是否显示',
        'is_system' => '是否系统',
        'is_default' => '是否默认',
        'sort' => '排序',
        'remark' => '备注',
        'content' => '内容',
        'type' => '类型',
        'value' => '值',
        'group' => '分组',
    ];

    /**
     * 常用操作方法中文名称（未登记为菜单的操作按此命名，避免直接展示路由地址）
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private const ACTION_LABELS = [
        'add' => '添加',
        'edit' => '修改',
        'del' => '删除',
        'delBatch' => '批量删除',
        'rowEdit' => '编辑列',
        'quickSave' => '快捷保存',
        'quickSaveItem' => '快捷保存',
        'state' => '状态变更',
        'batchStatus' => '批量状态变更',
        'clear' => '清空',
        'config' => '保存配置',
        'tabs' => '保存配置',
        'import' => '导入',
        'importTemplate' => '导入模板',
        'export' => '导出',
        'install' => '安装',
        'uninstall' => '卸载',
        'refresh' => '刷新',
        'recreateMenus' => '重建菜单',
        'reset' => '重置',
        'resetTask' => '重置任务',
        'kick' => '强制下线',
        'kickAll' => '全部强制下线',
        'kickoutLogin' => '强制下线',
        'auth' => '授权',
        'theme' => '主题设置',
        'audit' => '审核',
        'pay' => '支付',
        'void' => '作废',
        'sync' => '同步',
        'syncOne' => '同步',
        'settleCycle' => '结算周期设置',
        'adjustBalance' => '调整余额',
        'adjustPoints' => '调整积分',
        'push' => '推送',
        'save' => '保存',
        'create' => '创建',
        'enable' => '启用/禁用',
        'rotate' => '轮换',
        'upload' => '上传',
        'issue' => '发放',
    ];

    /**
     * 菜单标题缓存
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static array $menuTitleCache = [];

    /**
     * 创建实例
     * @return AdminLogApi
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function make()
    {
        return new static;
    }

    /**
     * 采集修改操作执行前的数据快照
     * 必须在业务处理前调用，返回 [主键 => 数据行]，仅修改操作（PUT）才采集，异常时返回空数组
     * @param Request $request
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function snapshot(Request $request): array
    {
        try {
            if (strtoupper($request->method()) !== 'PUT') {
                return [];
            }
            $ids = $this->parseIds($request->input('ids', ''));
            if (!$ids) {
                $ids = $this->parseIds($request->input('id', ''));
            }
            if (!$ids) {
                return [];
            }
            $modelClass = FieldLabelUtil::resolveModelClass((string) ($request->controller ?? ''));
            if (!$modelClass || !class_exists($modelClass)) {
                return [];
            }
            $rows = [];
            foreach ($modelClass::whereIn('id', $ids)->select()->toArray() as $row) {
                $rows[(int) $row['id']] = $row;
            }
            return $rows;
        } catch (Throwable $th) {
            return [];
        }
    }

    /**
     * 解析主键列表
     * @param mixed $ids 单个主键或逗号分隔的多个主键
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function parseIds(mixed $ids): array
    {
        if (is_string($ids)) {
            $ids = explode(',', $ids);
        }
        return array_values(array_filter(array_map('intval', (array) $ids)));
    }

    /**
     * 记录管理员操作日志
     * @param Request $request
     * @param Response $response
     * @param array $oldRows 操作执行前的数据快照，用于差量对比
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function record(Request $request, Response $response, array $oldRows = [])
    {
        try {
            // 仅记录增删改操作，GET不记录
            $method = strtoupper($request->method());
            if (!in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
                return;
            }
            // 解析操作结果
            [$result, $error] = $this->parseResult($response);
            // 操作类型（管理员登录单独识别）
            $action = $this->isLoginRequest($request) ? LogActionEnum::LOGIN['value'] : $this->parseAction($method);
            // 请求参数（脱敏）
            $params = $this->buildParams($request);
            // 组装日志数据
            $data = [
                'admin_id' => (int) ($request->uid ?? 0),
                'username' => (string) ($request->username ?? ''),
                'menu_title' => $this->getMenuTitle($request),
                'action' => $action,
                'method' => $method,
                'path' => $this->getPath($request),
                // 仅成功的修改才做真实差量对比，失败时按提交参数罗列
                'content' => $this->buildContent(
                    $request,
                    $method,
                    $action,
                    $params,
                    $result === LogResultEnum::SUCCESS['value'] ? $oldRows : []
                ),
                'params' => json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'ip' => (string) $request->getRealIp(),
                'city' => '',
                'user_agent' => mb_substr((string) $request->header('user-agent', ''), 0, 500),
                'result' => $result,
                'error' => $error,
            ];
            // 补充操作人（未登录接口如登录，取提交账号）
            if (empty($data['username'])) {
                $data['username'] = (string) ($params['username'] ?? $this->getLoginUsername());
            }
            // 查询所在城市
            $data['city'] = IpUtil::getCity($data['ip']);
            // 新增前事件
            AdminLogEvent::dispatch(AdminLogEvent::BEFORE_ADD, [
                'admin_id' => (int) $data['admin_id'],
                'data' => $data,
            ]);
            // 保存日志
            $model = new AdminLog;
            if ($model->save($data)) {
                // 新增后事件
                AdminLogEvent::dispatch(AdminLogEvent::AFTER_ADD, [
                    'admin_id' => (int) $data['admin_id'],
                    'id' => (int) $model['id'],
                    'data' => $model->toArray(),
                ]);
            }
        } catch (Throwable $th) {
            // 日志记录失败不影响业务
            Log::error("管理员操作日志记录失败：{$th->getMessage()}");
        }
    }

    /**
     * 解析操作结果
     * @param Response $response
     * @return array [result, error]
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function parseResult(Response $response): array
    {
        if ($response->getStatusCode() >= 400) {
            return [LogResultEnum::FAIL['value'], 'HTTP状态码：' . $response->getStatusCode()];
        }
        $body = json_decode((string) $response->rawBody(), true);
        if (!is_array($body) || !array_key_exists('status', $body)) {
            return [LogResultEnum::FAIL['value'], '响应数据格式错误'];
        }
        if ((int) $body['status'] === 0) {
            return [LogResultEnum::SUCCESS['value'], ''];
        }
        return [LogResultEnum::FAIL['value'], mb_substr((string) ($body['msg'] ?? ''), 0, 500)];
    }

    /**
     * 是否管理员登录请求
     * @param Request $request
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function isLoginRequest(Request $request): bool
    {
        return $this->getPath($request) === 'admin/Publics/login';
    }

    /**
     * 解析操作类型
     * @param string $method
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function parseAction(string $method): string
    {
        return match ($method) {
            'POST' => LogActionEnum::ADD['value'],
            'PUT' => LogActionEnum::EDIT['value'],
            default => LogActionEnum::DELETE['value'],
        };
    }

    /**
     * 构建脱敏后的请求参数
     * @param Request $request
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function buildParams(Request $request): array
    {
        $data = $request->all();
        $params = [];
        foreach ($data as $key => $value) {
            if (in_array($key, self::NOISE_KEYS, true)) {
                continue;
            }
            if ($this->isSensitive($key)) {
                $params[$key] = '******';
                continue;
            }
            $params[$key] = $value;
        }
        return $params;
    }

    /**
     * 是否敏感字段
     * @param string $key
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function isSensitive(string $key): bool
    {
        $key = strtolower($key);
        foreach (self::SENSITIVE_KEYS as $word) {
            if (str_contains($key, $word)) {
                return true;
            }
        }
        return false;
    }

    /**
     * 构建可读的操作内容
     * @param Request $request
     * @param string $method
     * @param string $action
     * @param array $params
     * @param array $oldRows 操作执行前的数据快照
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function buildContent(Request $request, string $method, string $action, array $params, array $oldRows): string
    {
        $menuTitle = $this->getMenuTitle($request);
        // 管理员登录
        if ($action === LogActionEnum::LOGIN['value']) {
            $username = (string) ($params['username'] ?? ($request->username ?? ''));
            $content = "管理员「{$username}」登录系统";
            return mb_substr($content, 0, 500);
        }
        if ($method === 'DELETE') {
            $ids = $params['id'] ?? ($params['ids'] ?? '');
            $ids = is_array($ids) ? implode(',', $ids) : (string) $ids;
            $content = "删除「{$menuTitle}」" . ($ids !== '' ? "：ID={$ids}" : '');
            return mb_substr($content, 0, 500);
        }
        $labels = FieldLabelUtil::fromController((string) ($request->controller ?? ''));
        if ($method === 'PUT') {
            return $this->buildEditContent($request, $menuTitle, $params, $oldRows, $labels);
        }
        // POST 新增
        $fields = $this->buildFieldList($params, $labels);
        $content = "新增「{$menuTitle}」" . ($fields !== '' ? "：{$fields}" : '');
        return mb_substr($content, 0, 500);
    }

    /**
     * 构建修改内容（差量对比，小白也能看懂）
     * 旧值取请求执行前采集的快照，新值取执行后库中的实际数据，
     * 避免批量接口（如批量解绑）把"执行后的结果"当成旧值导致方向颠倒。
     * @param Request $request
     * @param string $menuTitle
     * @param array $params
     * @param array $oldRows 操作执行前的数据快照
     * @param array $labels 表字段备注映射
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function buildEditContent(Request $request, string $menuTitle, array $params, array $oldRows, array $labels = []): string
    {
        $ids = $this->parseIds($params['ids'] ?? ($params['id'] ?? 0));
        if (!$ids) {
            $ids = $this->parseIds($request->get('id', 0));
        }
        $header = "修改「{$menuTitle}」" . ($ids ? '(ID=' . implode(',', $ids) . ')' : '');
        // 无快照（非标准接口或读取失败）时，退回按提交参数罗列
        if (!$oldRows) {
            $fields = $this->buildFieldList($params, $labels);
            return mb_substr($header . ($fields !== '' ? "：{$fields}" : ''), 0, 500);
        }
        $newRows = $this->loadRowsByIds($request, $ids);
        $changes = [];
        foreach ($oldRows as $id => $oldRow) {
            if (!isset($newRows[$id])) {
                continue;
            }
            $newRow = $newRows[$id];
            foreach ($oldRow as $key => $oldValue) {
                if (in_array($key, self::EDIT_IGNORE_KEYS, true) || !array_key_exists($key, $newRow)) {
                    continue;
                }
                $oldText = $this->formatValue($oldValue);
                $newText = $this->formatValue($newRow[$key]);
                if ($oldText === $newText) {
                    continue;
                }
                $label = FieldLabelUtil::label((string) $key, $labels, self::FIELD_LABELS);
                $pair = "{$label}：{$oldText} → {$newText}";
                $changes[$pair] = ($changes[$pair] ?? 0) + 1;
            }
        }
        if (!$changes) {
            return mb_substr($header . '：未检测到数据变化', 0, 500);
        }
        $total = count($oldRows);
        $list = [];
        foreach ($changes as $pair => $count) {
            // 批量操作时同一变化合并显示条数
            $list[] = $total > 1 ? "{$pair}（{$count} 条）" : $pair;
        }
        return mb_substr($header . '：' . implode('；', $list), 0, 500);
    }

    /**
     * 按主键加载执行后的数据行
     * @param Request $request
     * @param array $ids
     * @return array [主键 => 数据行]
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function loadRowsByIds(Request $request, array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $modelClass = FieldLabelUtil::resolveModelClass((string) ($request->controller ?? ''));
        if (!$modelClass || !class_exists($modelClass)) {
            return [];
        }
        try {
            $rows = [];
            foreach ($modelClass::whereIn('id', $ids)->select()->toArray() as $row) {
                $rows[(int) $row['id']] = $row;
            }
            return $rows;
        } catch (Throwable $th) {
            return [];
        }
    }

    /**
     * 构建字段列表文本
     * @param array $params
     * @param array $labels 表字段备注映射
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function buildFieldList(array $params, array $labels = []): string
    {
        $list = [];
        foreach ($params as $key => $value) {
            if ($key === 'id') {
                continue;
            }
            $label = FieldLabelUtil::label((string) $key, $labels, self::FIELD_LABELS);
            $list[] = "{$label}={$this->formatValue($value)}";
        }
        return implode('，', $list);
    }

    /**
     * 格式化字段值
     * @param mixed $value
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function formatValue(mixed $value): string
    {
        if (is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (is_bool($value)) {
            $value = $value ? '是' : '否';
        }
        if ($value === null) {
            $value = '';
        }
        $value = (string) $value;
        return $value === '' ? '空' : $value;
    }

    /**
     * 获取操作菜单名称
     * @param Request $request
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function getMenuTitle(Request $request): string
    {
        $path = $this->getPath($request);
        if ($path === '') {
            return '未知菜单';
        }
        if (array_key_exists($path, self::$menuTitleCache)) {
            return self::$menuTitleCache[$path];
        }
        $title = $this->findMenuTitle($path);
        if ($title === '') {
            // 未登记为权限菜单的操作，按「所属模块 + 动作」生成可读名称，不直接展示路由地址
            $title = $this->buildFallbackTitle($path, $request);
        }
        self::$menuTitleCache[$path] = $title;
        return $title;
    }

    /**
     * 按权限菜单地址查询菜单名称
     * @param string $path 菜单地址
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function findMenuTitle(string $path): string
    {
        try {
            $title = (string) AdminRule::where('path', $path)->value('title', '');
            if ($title !== '') {
                return $title;
            }
            $title = (string) AdminRule::whereLike('path', "%{$path}%")->value('title', '');
            if ($title !== '') {
                return $title;
            }
            // 兼容菜单地址不带模块前缀（如 Movie/index）的历史数据
            $shortPath = preg_replace('#^[^/]+/#', '', $path);
            if ($shortPath !== '' && $shortPath !== $path) {
                return (string) AdminRule::where('path', $shortPath)->value('title', '');
            }
        } catch (Throwable $th) {
            return '';
        }
        return '';
    }

    /**
     * 为未登记菜单的操作生成可读名称
     * @param string $path 菜单地址
     * @param Request $request
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function buildFallbackTitle(string $path, Request $request): string
    {
        $segments = explode('/', trim($path, '/'));
        $action = (string) array_pop($segments);
        $controller = (string) array_pop($segments);
        $actionTitle = self::ACTION_LABELS[$action] ?? '';
        $groupTitle = '';
        try {
            $query = AdminRule::whereLike('path', "%/{$controller}/%");
            // 通用配置路由的 plugin 来自路由参数，优先于控制器所属插件
            $plugin = $request->route ? (string) ($request->route->param('plugin') ?? '') : '';
            if ($plugin === '') {
                $plugin = (string) ($request->plugin ?? '');
            }
            if ($plugin !== '') {
                $query->where('plugin', $plugin);
            }
            $sibling = $query->field('id,pid')->find();
            if ($sibling) {
                // 向上回溯到目录级菜单名称（最多三级），如「短剧管理」
                $pid = (int) ($sibling['pid'] ?? 0);
                for ($i = 0; $i < 3 && $pid > 0; $i++) {
                    $parent = AdminRule::where('id', $pid)->field('title,pid')->find();
                    if (!$parent) {
                        break;
                    }
                    $groupTitle = (string) ($parent['title'] ?? '');
                    $pid = (int) ($parent['pid'] ?? 0);
                }
            }
        } catch (Throwable $th) {
            $groupTitle = '';
        }
        if ($groupTitle !== '' && $actionTitle !== '') {
            return "{$groupTitle}-{$actionTitle}";
        }
        if ($groupTitle !== '') {
            return $groupTitle;
        }
        if ($actionTitle !== '') {
            return $actionTitle;
        }
        return '其他操作';
    }

    /**
     * 规整菜单标题：历史日志或未匹配菜单可能把路由地址写入菜单列，展示时转为可读名称
     * @param string $menuTitle 菜单标题
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function formatMenuTitle(string $menuTitle): string
    {
        $menuTitle = trim($menuTitle);
        if ($menuTitle === '' || !str_contains($menuTitle, '/')) {
            return $menuTitle;
        }
        $action = basename($menuTitle);
        return self::ACTION_LABELS[$action] ?? '其他操作';
    }

    /**
     * 获取请求路径（模块/控制器/方法）
     * @param Request $request
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function getPath(Request $request): string
    {
        $controller = (string) ($request->controller ?? '');
        $action = (string) ($request->action ?? '');
        if ($controller === '' || $action === '') {
            return '';
        }
        // 控制器名称（去除后缀）
        $suffix = config('app.controller_suffix', 'Controller');
        $controllerName = basename(str_replace('\\', '/', $controller));
        $controllerName = str_replace($suffix, '', $controllerName);
        // 通用配置路由（/app/{plugin}/admin/Config|Tabs/{name}）按路由参数还原真实菜单地址
        if ($controllerName === 'Config' && $request->route) {
            $name = trim((string) ($request->route->param('name') ?? ''));
            if ($name !== '') {
                if ($action === 'config') {
                    $action = $name;
                } elseif ($action === 'tabs') {
                    $controllerName = 'Tabs';
                    $action = $name;
                }
            }
        }
        // 模块名称
        $module = (string) ($request->app ?? '');
        $path = "{$controllerName}/{$action}";
        return $module !== '' ? "{$module}/{$path}" : $path;
    }

    /**
     * 从令牌获取登录账号
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function getLoginUsername(): string
    {
        try {
            $user = JwtToken::getExtend();
            return (string) ($user['username'] ?? '');
        } catch (Throwable $th) {
            return '';
        }
    }
}