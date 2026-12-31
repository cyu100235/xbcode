<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDeveloper\app\admin\controller;

use support\Request;
use plugin\xbCode\api\Url;
use plugin\xbCode\XbController;
use plugin\xbCode\builder\Renders\XbForm;
use plugin\xbCode\builder\Renders\XbCrud;
use plugin\xbDeveloper\api\BuildPackageApi;
use plugin\xbDeveloper\enum\BuildSourceEnum;
use plugin\xbDeveloper\enum\BuildTypeEnum;
use plugin\xbDeveloper\enum\PackageTypeEnum;

/**
 * 构建管理
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class BuildPackageController extends XbController
{
    /**
     * 构建历史列表
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function index(Request $request)
    {
        if ($request->get('_act')) {
            $builder = XbCrud::make();
            $builder->addHeaderDialog('构建安装包', Url::make('build'), [
                'title' => '构建安装包',
            ])->primary();
            $builder->addColumnImage('icon_url', '图标')->align('center');
            $builder->addColumn('title', '安装包名称');
            $builder->addColumn('package_name', '应用包名')
                ->width(160);
            $builder->addColumnMap('build_type', '构建类型', BuildTypeEnum::dict())->width(150);
            $builder->addColumnMap('source', '软件类型', BuildSourceEnum::dict())->width(150);
            $builder->addColumn('source_url', '远程网页URL')
                ->width(220);
            $builder->addColumn('version', '版本名称')->width(100)->align('center');
            $builder->addColumn('update_base_url', '在线更新地址')
                ->width(220);
            $builder->addColumn('size_format', '安装包大小')->width(150)->align('center');
            $builder->addColumn('create_at', '构建时间')->width(170)->align('center');
            $builder->setActionConfig('width', 200);
            $builder->addRightActionDialog('复用构建', Url::make('build'), [
                'title' => '复用【${title}】进行构建',
            ])->success(true);
            $builder->addRightActionUrl('下载', '${download_url}')->visibleOn('!!this.download_url');
            $builder->addRightActionConfirm('删除', 'DELETE:' . Url::make('del')->get(), [
                'content' => '是否确认删除该构建记录及安装包文件？',
            ])->danger(true);
            return $this->successRes($builder);
        }
        $page = max(1, (int) $request->get('page', 1));
        $perPage = (int) $request->get('perPage', $request->get('limit', 10));
        if ($perPage <= 0) {
            $perPage = 10;
        }
        $data = BuildPackageApi::make()->getHistory($page, $perPage);
        // successData 约定：传入含 data 键的数组视为分页结构
        return $this->successData([
            'data' => $data['items'],
            'total' => $data['total'],
            'current_page' => $data['current_page'],
        ]);
    }

    /**
     * 构建安装包
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function build(Request $request)
    {
        if ($request->method() === 'POST') {
            $type = strtolower(trim((string) $request->post('type', 'exe')));
            if ($type === '') {
                $type = 'exe';
            }
            if (!isset(BuildPackageApi::TYPES[$type])) {
                return $this->fail('不支持的构建类型：' . $type);
            }
            $source = strtolower(trim((string) $request->post('source', 'local')));
            if ($source === '') {
                $source = 'local';
            }
            if (!in_array($source, ['local', 'remote'], true)) {
                return $this->fail('不支持的打包来源');
            }
            $url = trim((string) $request->post('url', ''));
            if ($source === 'remote' && $url === '') {
                return $this->fail('请填写网页 URL');
            }
            try {
                $entry = BuildPackageApi::make()->buildExe([
                    'type' => $type,
                    'icon' => (string) $request->post('icon', ''),
                    'source' => $source,
                    'url' => $source === 'remote' ? $url : '',
                    'app_name' => (string) $request->post('app_name', ''),
                    'package_name' => (string) $request->post('package_name', ''),
                    'update_base_url' => (string) $request->post('update_base_url', ''),
                ], (int) ($request->uid ?? 0));
            } catch (\Throwable $th) {
                return $this->fail($th->getMessage());
            }
            return $this->success('安装包构建成功', [
                'id' => $entry['id'],
                'filename' => $entry['filename'],
                'download_url' => $entry['download_url'],
            ]);
        }
        // 默认应用名称取自系统设置「网站名称」
        $defaultAppName = BuildPackageApi::make()->defaultAppName();
        $builder = XbForm::make();
        // 构建类型与打包来源合并为一行
        $builder->addRowGrid([
            $builder->addRowSelect('type', '构建类型', 'exe')
                ->required(true)
                ->options(PackageTypeEnum::options())
                ->description('选择要构建的安装包类型'),
            $builder->addRowSelect('source', '打包来源', 'local')
                ->required(true)
                ->options(BuildSourceEnum::options())
                ->description('选择要打包的项目来源'),
        ]);
        // 应用名称与在线更新地址合并为一行
        $builder->addRowGrid([
            $builder->addRowInput('app_name', '应用名称', $defaultAppName)
                ->placeholder('示例：积木云控制台')
                ->trimContents(true)
                ->showCounter(true)
                ->required(true)
                ->minLength(2)
                ->maxLength(20)
                ->validations([
                    'minLength' => 2,
                    'maxLength' => 20,
                ])
                ->validationErrors([
                    'minLength' => '应用名称长度不能小于 2 位',
                    'maxLength' => '应用名称长度不能超过 20 位',
                ])
                ->description('用于安装程序展示、窗口标题、托盘提示与快捷方式名称'),
            $builder->addRowInput('package_name', '应用包名', '')
                ->trimContents(true)
                ->showCounter(true)
                ->required(true)
                ->minLength(5)
                ->maxLength(50)
                ->validations([
                    'matchRegexp' => '/^[A-Za-z][A-Za-z0-9.-]*$/',
                    'minLength' => 5,
                    'maxLength' => 50,
                ])
                ->validationErrors([
                    'matchRegexp' => '应用包名必须以字母开头，仅支持字母、数字、点号和横线',
                    'minLength' => '应用包名长度不能小于 5 位',
                    'maxLength' => '应用包名长度不能超过 50 位',
                ])
                ->description('必须字母开头，支持字母、数字、点号和横线'),
        ]);
        $builder->addRowInput('update_base_url', '在线更新地址', '')
                ->placeholder('示例：https://www.example.com')
                ->trimContents(true)
                ->validations([
                    'isUrl' => true,
                    'matchRegexp' => '/^https?:\\/\\//i',
                ])
                ->validationErrors([
                    'isUrl' => '请输入正确的在线更新地址',
                    'matchRegexp' => '在线更新地址需以 http:// 或 https:// 开头',
                ])
                ->description('填写部署 xbAppVersion 插件的地址，留空则不启用在线更新');
        $builder->addRowInput('url', '网页URL', '')
            ->visibleOn('this.source == "remote"')
            ->requiredOn('this.source == "remote"')
            ->trimContents(true)
            ->validations([
                'isUrl' => true,
                'matchRegexp' => '/^https?:\\/\\//i',
            ])
            ->validationErrors([
                'isUrl' => '请输入正确的网页 URL',
                'matchRegexp' => '网页 URL 需以 http:// 或 https:// 开头',
            ])
            ->description('填写要打包的网页地址，示例：https://www.example.com');
        $builder->addRowUploadImage('icon', '安装图标')
            ->accept('.png,.jpg,.jpeg,.webp')
            ->description('建议上传 256×256 的 PNG 透明背景图标，不传则使用默认图标。安装器、启动程序、窗口与托盘均使用该图标展示。');
        $builder->setSaveMethod('POST');
        return $this->successRes($builder);
    }

    /**
     * 删除构建历史及安装包文件
     * @param Request $request
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function del(Request $request)
    {
        $ids = $request->input('ids', []);
        if (empty($ids)) {
            $id = (string) $request->input('id', '');
            if ($id !== '') {
                $ids = [$id];
            }
        }
        if (is_string($ids)) {
            $ids = explode(',', $ids);
        }
        if (empty($ids)) {
            return $this->fail('请选择要删除的构建记录');
        }
        BuildPackageApi::make()->delete((array) $ids, (int) ($request->uid ?? 0));
        return $this->success('删除完成');
    }
}
