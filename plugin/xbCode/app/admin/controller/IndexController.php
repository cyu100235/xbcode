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

use plugin\xbCode\api\Url;
use plugin\xbCode\api\TodoApi;
use plugin\xbCode\api\AppEntry;
use plugin\xbCode\api\PluginsApi;

/**
 * 首页控制器
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class IndexController extends BaseController
{
    /**
     * 客户端无需登录的方法
     * @var array
     */
    protected $noLogin = [
        'index',
        'site',
    ];

    /**
     * 无需权限校验的方法
     * 均为后台页面外壳与公用视图接口，不涉及具体业务操作
     * @var array
     */
    protected $noAuth = [
        'toolbar',
        'workbench',
        'todo',
        'sidebarAdDialog',
    ];

    /**
     * 首页视图
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function index()
    {
        return $this->adminView();
    }

    /**
     * 站点信息
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function site()
    {
        $builder = AppEntry::make(request()->app);
        // 设置工具栏列表
        $builder->toolbar($this->getConfig('toolbar', []));
        // 设置登录页数据
        $builder->loginData([
            'login_title' => '管理员登录',
        ]);
        // 设置页面视图接口
        $builder->publicView([
            'user' => Url::make('Admin/profile'),
            'toolbar' => Url::make('Index/toolbar'),
            'workbench' => Url::make('Admin/workbench'),
        ]);
        // 设置全局组件
        $components = $this->getConfig('components', []);
        $builder->globalComponents($components);
        // 设置扩展图标库
        $icons = $this->getConfig('icons', []);
        $builder->setIconsLinks($icons);
        // 设置待办免打扰路由（由各插件在自身 config/xbcode.php 中声明）
        $builder->setTodoQuiet($this->getConfig('todo_quiet', []));
        $data = $builder->get();
        return $this->successRes($data);
    }

    /**
     * 获取工具栏视图
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function toolbar()
    {
        $toolbar = $this->getConfig('toolbar', []);
        $toolbar = list_sort_by($toolbar, 'sort', 'asc');
        $toolbar = array_column($toolbar, 'name');
        return $this->display([
            'toolbar' => $toolbar,
        ]);
    }

    /**
     * 待办事项汇总
     * 数据由各插件在 config/xbcode.php 的 todo 配置中自行提供
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function todo()
    {
        return $this->successRes(TodoApi::summary((int) (request()->uid ?? 0)));
    }

    /**
     * 侧边栏广告弹窗组件页面
     * 返回 Vue 组件页面，弹窗遮罩、边框、内容与关闭交互均由组件自定义实现
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function sidebarAdDialog()
    {
        return $this->display([], 'app/admin/view/index/sidebar_ad_dialog');
    }

    /**
     * 获取工作台远程视图
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function workbench()
    {
        $workbench = $this->getWorkbenchView();
        return $this->display([
            'workbench' => $workbench,
        ]);
    }

    /**
     * 获取工作台列表
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 cy958416459@qq.com
     */
    private function getWorkbenchView()
    {
        $data = $this->getConfig('workbench', []);
        $length = count($data);
        if ($length > 1) {
            $data = array_filter($data, function ($item) {
                $name = $item['name'] ?? '';
                return $item['sort'] !== -999 && $name !== 'XbAdminWorkbench';
            });
        } else {
            $data = array_filter($data, function ($item) {
                return $item['sort'] === -999 && $item['name'] === 'XbAdminWorkbench';
            });
        }
        $data = array_values($data);
        $data = list_sort_by($data, 'sort', 'asc');
        $data = array_column($data, 'name');
        return $data;
    }

    /**
     * 获取全局配置
     * @param string $name 配置名称
     * @return array
     * @author 楚羽幽 958416459@qq.com
     * @copyright 贵州积木云网络科技有限公司
     */
    private function getConfig(string $name, mixed $default = null)
    {
        $files = xb_glob(base_path('/plugin/*/config/xbcode.php'));
        $data = [];
        foreach ($files as $path) {
            // 获取插件标识
            $pluginName = basename(dirname($path, 2));
            // 检测插件是否启用
            if (!PluginsApi::make()->hasEnabled($pluginName)) {
                continue;
            }
            // 读取配置文件内容
            $content = file_get_contents($path);
            if (empty($content)) {
                continue;
            }
            $config = include $path;
            if (empty($config)) {
                continue;
            }
            $configValue = $config[$name] ?? '';
            if (empty($configValue)) {
                continue;
            }
            $data = array_merge($data, $configValue);
        }
        if (empty($data)) {
            return $default;
        }
        return $data;
    }
}
