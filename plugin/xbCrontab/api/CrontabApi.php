<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCrontab\api;

use Exception;
use support\Log;
use Brick\VarExporter\VarExporter;
use plugin\xbCrontab\app\model\Crontab;
use plugin\xbCrontab\app\model\CrontabLog;
use plugin\xbCrontab\event\CrontabEvent;
use plugin\xbCrontab\event\CrontabLogEvent;
use plugin\xbCrontab\app\process\XbCrontab;
use plugin\xbCrontab\api\CronExpressionApi;
use plugin\xbCrontab\app\validate\CrontabValidate;

/**
 * 定时任务接口类
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class CrontabApi
{
    /**
     * 实例化
     * @return CrontabApi
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function make()
    {
        $class = new static;
        return $class;
    }

    /**
     * 添加定时任务
     * @param array $post
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function add(array $post)
    {
        xbValidate(CrontabValidate::class, $post, 'add');
        
        // 自动生成描述
        if (empty($post['cron_desc'])) {
            $post['cron_desc'] = CronExpressionApi::make()->parseCronExpression($post['cron_expression']);
        }
        
        $adminId = (int) (request()?->uid ?? 0);
        // 新增前事件
        CrontabEvent::dispatch(CrontabEvent::BEFORE_ADD, [
            'admin_id' => $adminId,
            'data' => $post,
        ]);
        $model = new Crontab;
        if (!$model->save($post)) {
            throw new Exception('添加定时任务失败');
        }
        $data = $model->toArray();
        // 新增后事件
        CrontabEvent::dispatch(CrontabEvent::AFTER_ADD, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'data' => $data,
        ]);
        // 发布定时任务更新事件
        ChannelClient::publish(XbCrontab::$eventName, $data);
        return $data;
    }

    /**
     * 编辑定时任务
     * @param int $id
     * @param array $post
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function edit(int $id, array $post)
    {
        xbValidate(CrontabValidate::class, $post, 'edit');
        
        // 自动生成描述
        if (empty($post['cron_desc'])) {
            $post['cron_desc'] = CronExpressionApi::make()->parseCronExpression($post['cron_expression']);
        }
        
        $model = Crontab::find($id);
        if (!$model) {
            throw new Exception('定时任务不存在');
        }
        $adminId = (int) (request()?->uid ?? 0);
        $before = $model->toArray();
        // 修改前事件
        CrontabEvent::dispatch(CrontabEvent::BEFORE_EDIT, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'before' => $before,
            'data' => $post,
        ]);
        if (!$model->save($post)) {
            throw new Exception('编辑定时任务失败');
        }
        $data = $model->toArray();
        // 修改后事件
        CrontabEvent::dispatch(CrontabEvent::AFTER_EDIT, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'before' => $before,
            'after' => $data,
        ]);
        // 发布定时任务更新事件
        ChannelClient::publish(XbCrontab::$eventName, $data);
        return $data;
    }

    /**
     * 删除定时任务
     * @param int $id
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function del(int $id)
    {
        $model = Crontab::find($id);
        if (!$model) {
            throw new Exception('定时任务不存在');
        }
        $data = $model->toArray();
        $adminId = (int) (request()?->uid ?? 0);
        // 删除前事件
        CrontabEvent::dispatch(CrontabEvent::BEFORE_DEL, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'before' => $data,
        ]);
        if (!$model->delete()) {
            throw new Exception('删除定时任务失败');
        }
        // 删除后事件
        CrontabEvent::dispatch(CrontabEvent::AFTER_DEL, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'before' => $data,
        ]);
        // 发布定时任务更新事件
        ChannelClient::publish(XbCrontab::$eventName, $data);
        return $data;
    }

    /**
     * 立即执行一次定时任务
     * @param Crontab $model 定时任务模型
     * @throws Exception
     * @return float 任务执行耗时(秒)
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function run(Crontab $model)
    {
        // 开始时间
        $startTime = microtime(true);
        try {
            // 获取任务执行类实例
            $taskApi = TaskApi::make();
            // 获取可执行方法列表
            $methods = $taskApi->getMethods();
            /**
             * 获取任务类型
             * @var string
             */
            $type = $model['type'];
            if (!isset($methods[$type])) {
                throw new Exception("任务类型:{$type}，不存在");
            }
            // 调用任务执行方法
            $method = $methods[$type];
            $result = $taskApi->$method($model['command']);
            // 记录任务耗时(秒)
            $runSecondTime = microtime(true) - $startTime;
            // 更新数据
            $this->saveRunResult($model, [
                'last_time' => date('Y-m-d H:i:s'),
                'error' => '',
            ]);
            // 记录执行日志（含执行目标的返回结果）
            $this->saveLog((int)$model['id'], $runSecondTime, $this->formatRemark($result));
            return $runSecondTime;
        } catch (\Throwable $th) {
            // 记录任务耗时(秒)
            $runSecondTime = microtime(true) - $startTime;
            // 更新数据
            $this->saveRunResult($model, [
                'last_time' => date('Y-m-d H:i:s'),
                'state' => '30',
                'error' => $th->getMessage(),
            ]);
            // 记录执行日志
            $this->saveLog((int)$model['id'], $runSecondTime, $th->getMessage());
            throw new Exception($th->getMessage());
        }
    }

    /**
     * 保存任务执行结果并派发事件
     * @param Crontab $model 定时任务模型
     * @param array $data 执行结果数据
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function saveRunResult(Crontab $model, array $data): void
    {
        $adminId = (int) (request()?->uid ?? 0);
        $before = $model->toArray();
        // 执行结果写入前事件
        CrontabEvent::dispatch(CrontabEvent::BEFORE_RUN, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'before' => $before,
            'data' => $data,
        ]);
        $model->save($data);
        // 执行结果写入后事件
        CrontabEvent::dispatch(CrontabEvent::AFTER_RUN, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'before' => $before,
            'after' => $model->toArray(),
        ]);
    }

    /**
     * 记录任务执行日志
     * @param int $crontabId 定时任务ID
     * @param float $runSecondTime 执行耗时(秒)
     * @param string $remarks 执行备注
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function saveLog(int $crontabId, float $runSecondTime, string $remarks)
    {
        $adminId = (int) (request()?->uid ?? 0);
        $data = [
            'crontab_id' => $crontabId,
            'run_second_time' => $runSecondTime,
            'remarks' => $remarks,
        ];
        // 记录日志前事件
        CrontabLogEvent::dispatch(CrontabLogEvent::BEFORE_LOG, [
            'admin_id' => $adminId,
            'crontab_id' => $crontabId,
            'data' => $data,
        ]);
        $logModel = new CrontabLog;
        $logModel->save($data);
        // 记录日志后事件
        CrontabLogEvent::dispatch(CrontabLogEvent::AFTER_LOG, [
            'admin_id' => $adminId,
            'id' => (int) $logModel['id'],
            'crontab_id' => $crontabId,
            'data' => $logModel->toArray(),
        ]);
    }

    /**
     * 格式化执行结果备注
     * @param mixed $result 任务执行返回结果
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function formatRemark($result): string
    {
        $result = is_string($result) ? trim($result) : '';
        // 无返回结果时使用默认备注
        if ($result === '') {
            return '任务执行完成';
        }
        return '任务执行完成：' . $result;
    }

    /**
     * 导出定时任务
     * @param int $crontabIds 定时任务ID
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function exportCrontab(array $crontabIds)
    {
        $data = Crontab::whereIn('id', $crontabIds)->select()->toArray();
        if (empty($data)) {
            throw new Exception('定时任务不存在');
        }
        $crontabs = [];
        foreach ($data as $value) {
            $path = base_path("plugin/{$value['plugin']}/config/crontab.php");
            $crontab = [];
            if (file_exists($path)) {
                $crontab = include $path;
            }
            $crontab = array_column($crontab, null, 'name');
            $crontab[$value['name']] = [
                'title' => $value['title'],
                'name' => $value['name'],
                'plugin' => $value['plugin'],
                'type' => $value['type'],
                'cron_expression' => $value['cron_expression'],
                'cron_desc' => $value['cron_desc'],
                // 导出的配置统一保存与环境无关的标准命令，单文件入口在任务执行时再适配
                'command' => TaskApi::canonicalCommand((string) $value['command']),
            ];
            // 重设索引
            $crontab = array_values($crontab);
            $commit = <<<PHP
            /**
             * 定时任务配置文件
             * title 任务名称
             * name 任务标识
             * plugin 所属插件
             * type 任务类型
             * cron_expression Cron表达式
             * cron_desc 周期描述
             * command 执行命令
             */
            PHP;
            $content = VarExporter::export($crontab);
            $content = "<?php\n{$commit}\nreturn {$content};\n";
            // 保存文件：单文件部署无插件源码目录，运行时以数据库为准，跳过写回插件源码配置
            if (!is_phar()) {
                file_put_contents($path, $content);
            }
        }
    }

    /**
     * 导出插件旗下所有定时任务
     * @param string $name 插件标识
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function exportPlugin(string $name)
    {
        $data = Crontab::where('plugin', $name)->column('id');
        $this->exportCrontab($data);
    }
    
    /**
     * 获取定时任务执行描述
     * @param string $cronDesc Cron描述
     * @param string $cronExpression Cron表达式
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function getRunDesc(string $cronDesc, string $cronExpression = '')
    {
        // 优先使用描述
        if (!empty($cronDesc)) {
            return $cronDesc;
        }
        // 如果没有描述，从表达式解析
        return CronExpressionApi::make()->parseCronExpression($cronExpression);
    }

    /**
     * 获取插件定时任务配置
     * @param string $pluginName
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function getPluginCrontab(string $pluginName)
    {
        $configPath = base_path("/plugin/{$pluginName}/config/crontab.php");
        if (!file_exists($configPath)) {
            return [];
        }
        $data = include $configPath;
        if (empty($data)) {
            return [];
        }
        return $data;
    }

    /**
     * 安装插件定时任务
     * @param string $pluginName
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function install(string $pluginName)
    {
        $data = $this->getPluginCrontab($pluginName);
        foreach ($data as $value) {
            if (!is_array($value)) {
                continue;
            }
            $value['state'] = '20';
            $value['plugin'] = $pluginName;
            // 已存在同名任务则不重复安装，保留后台手工调整过的配置
            $exists = Crontab::where([
                'plugin' => $pluginName,
                'name' => $value['name'] ?? '',
            ])->find();
            if ($exists) {
                continue;
            }
            // 确保有描述
            if (empty($value['cron_desc'])) {
                $value['cron_desc'] = CronExpressionApi::make()->parseCronExpression($value['cron_expression'] ?? '');
            }
            try {
                $this->add($value);
            } catch (\Throwable $th) {
                Log::error("安装定时任务出错：{$th->getMessage()}");
            }
        }
    }

    /**
     * 同步插件定时任务配置
     *
     * 以插件 config/crontab.php 为准：缺失的任务补齐，已存在的任务仅同步配置项，
     * 保留后台手工调整的任务状态与历史执行日志（不重建表、不重置自增ID）。
     *
     * 管理员修改保护：source_data 记录上次同步时的配置快照，
     * 当前配置与快照不一致即视为管理员修改过，整条跳过不动，直到管理员改回一致或使用 --force。
     * @param string $pluginName 插件标识
     * @param bool   $force 忽略快照差异，强制按配置文件同步
     * @throws \Throwable
     * @return array{created:int, updated:int, unchanged:int, skipped:array, failed:array}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function sync(string $pluginName, bool $force = false): array
    {
        $result = [
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'skipped' => [],
            'failed' => [],
        ];
        $data = $this->getPluginCrontab($pluginName);
        foreach ($data as $value) {
            if (!is_array($value) || empty($value['name'])) {
                continue;
            }
            try {
                $model = Crontab::where([
                    'plugin' => $pluginName,
                    'name' => $value['name'],
                ])->find();
                // 目标配置：以插件 config/crontab.php 为准
                $target = $this->snapshot([
                    'title' => $value['title'] ?? '',
                    'type' => $value['type'] ?? '',
                    'cron_expression' => $value['cron_expression'] ?? '',
                    'cron_desc' => $value['cron_desc'] ?? '',
                    'command' => $value['command'] ?? '',
                ]);
                // 新任务：启用状态写入
                if (!$model) {
                    $value['state'] = '20';
                    $value['plugin'] = $pluginName;
                    if (empty($value['cron_desc'])) {
                        $value['cron_desc'] = CronExpressionApi::make()->parseCronExpression($value['cron_expression'] ?? '');
                    }
                    // 记录本次同步的配置快照
                    $value['source_data'] = json_encode($this->snapshot([
                        'title' => $value['title'] ?? '',
                        'type' => $value['type'] ?? '',
                        'cron_expression' => $value['cron_expression'] ?? '',
                        'cron_desc' => $value['cron_desc'] ?? '',
                        'command' => $value['command'] ?? '',
                    ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $this->add($value);
                    $result['created']++;
                    continue;
                }
                // 当前数据库中的配置
                $current = $this->snapshot([
                    'title' => (string) $model->title,
                    'type' => (string) $model->type,
                    'cron_expression' => (string) $model->cron_expression,
                    'cron_desc' => (string) $model->cron_desc,
                    'command' => (string) $model->command,
                ]);
                // 快照存在且与当前配置不一致：管理员修改过，整条跳过
                $source = $this->decodeSnapshot($model->getData('source_data'));
                if (!$force && $source && $source !== $current) {
                    $result['skipped'][] = $value['name'];
                    continue;
                }
                // 已有任务：只同步配置项，保留 state 与日志关联
                $post = $target;
                $post['name'] = $value['name'];
                $post['plugin'] = $pluginName;
                if (empty($post['cron_desc'])) {
                    $post['cron_desc'] = CronExpressionApi::make()->parseCronExpression($post['cron_expression']);
                }
                // 历史数据无快照：以配置为基准写入快照；若当前配置与基准不同，视为管理员修改过并冻结，
                // 避免升级后的首次同步覆盖管理员数据（宁可漏更新也不覆盖）
                if (!$source && !$force) {
                    $adminId = (int) (request()?->uid ?? 0);
                    $before = $model->toArray();
                    $updateData = [
                        'source_data' => json_encode($target, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ];
                    // 修改前事件
                    CrontabEvent::dispatch(CrontabEvent::BEFORE_EDIT, [
                        'admin_id' => $adminId,
                        'id' => (int) $model['id'],
                        'before' => $before,
                        'data' => $updateData,
                    ]);
                    Crontab::where('id', $model->id)->update($updateData);
                    // 修改后事件
                    CrontabEvent::dispatch(CrontabEvent::AFTER_EDIT, [
                        'admin_id' => $adminId,
                        'id' => (int) $model['id'],
                        'before' => $before,
                        'after' => array_merge($before, $updateData),
                    ]);
                    if ($current !== $target) {
                        $result['skipped'][] = $value['name'];
                    } else {
                        $result['unchanged']++;
                    }
                    continue;
                }
                // 配置无差异时跳过，避免无意义的写库与进程通知
                if (!$force && $current === $target) {
                    $result['unchanged']++;
                    continue;
                }
                // 同步后刷新快照，后续重建以本次配置为基准判定是否被修改
                $post['source_data'] = json_encode($target, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $this->edit((int) $model->id, $post);
                $result['updated']++;
            } catch (\Throwable $th) {
                $result['failed'][] = "{$value['name']}: {$th->getMessage()}";
            }
        }
        return $result;
    }

    /**
     * 规整配置快照字段（固定键与字符串类型，便于逐字段比对）
     * @param array $data
     * @return array{title:string,type:string,cron_expression:string,cron_desc:string,command:string}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function snapshot(array $data): array
    {
        return [
            'title' => (string) ($data['title'] ?? ''),
            'type' => (string) ($data['type'] ?? ''),
            'cron_expression' => (string) ($data['cron_expression'] ?? ''),
            'cron_desc' => (string) ($data['cron_desc'] ?? ''),
            'command' => (string) ($data['command'] ?? ''),
        ];
    }

    /**
     * 解析配置快照
     * @param mixed $value 快照 JSON
     * @return array 字段不完整时返回空数组，视为无快照
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private function decodeSnapshot(mixed $value): array
    {
        if (is_array($value)) {
            $data = $value;
        } elseif (is_string($value) && $value !== '') {
            $data = json_decode($value, true);
        } else {
            $data = [];
        }
        if (!is_array($data) || empty($data)) {
            return [];
        }
        $snapshot = $this->snapshot($data);
        // 全部为空说明不是有效快照
        if (implode('', $snapshot) === '') {
            return [];
        }
        return $snapshot;
    }

    /**
     * 卸载定时任务
     * @param string $pluginName
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function uninstall(string $pluginName)
    {
        $rows = Crontab::where('plugin', $pluginName)->select()->toArray();
        $adminId = (int) (request()?->uid ?? 0);
        // 删除前事件（按单条语义逐条派发）
        foreach ($rows as $row) {
            CrontabEvent::dispatch(CrontabEvent::BEFORE_DEL, [
                'admin_id' => $adminId,
                'id' => (int) $row['id'],
                'before' => $row,
            ]);
        }
        $result = Crontab::where('plugin', $pluginName)->delete();
        // 删除后事件
        foreach ($rows as $row) {
            CrontabEvent::dispatch(CrontabEvent::AFTER_DEL, [
                'admin_id' => $adminId,
                'id' => (int) $row['id'],
                'before' => $row,
            ]);
        }
        return $result;
    }
}
