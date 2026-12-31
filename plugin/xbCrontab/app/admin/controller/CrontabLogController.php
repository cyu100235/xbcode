<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xhadmin.cn
 * @document http://doc.xhadmin.cn
 */
namespace plugin\xbCrontab\app\admin\controller;

use plugin\xbCode\api\Url;
use plugin\xbCode\XbController;
use plugin\xbCode\builder\Renders\XbCrud;
use plugin\xbCrontab\app\model\CrontabLog;
use plugin\xbCrontab\event\CrontabLogEvent;

/**
 * 定时任务日志控制器
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class CrontabLogController extends XbController
{
    /**
     * 列表
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function index()
    {
        if (request()->get('_act')) {
            $builder = XbCrud::make();
            $crontabId = (int) request()->get('id');
            // 顶部工具栏
            $builder->addHeaderConfirm('清除近7天日志', Url::make('clear')->query([
                'crontab_id' => $crontabId,
                'days' => 7,
            ]))->danger()->confirmLevel('确定要清除所有定时任务日志吗？此操作不可恢复！');
            $builder->addHeaderConfirm('清除近30天日志', Url::make('clear')->query([
                'crontab_id' => $crontabId,
                'days' => 30,
            ]))->danger()->confirmLevel('确定要清除所有定时任务日志吗？此操作不可恢复！');
            $builder->addHeaderConfirm('清除全部日志', Url::make('clear')->query([
                'crontab_id' => $crontabId,
            ]))->danger()->confirmLevel('确定要清除所有定时任务日志吗？此操作不可恢复！');

            $builder->addColumn('id', '序号')->width(100)->center();
            $builder->addColumn('cron.title', '所属任务');
            $builder->addColumn('run_second_time', '执行耗时(秒)')->width(150);
            $builder->addColumn('remarks', '执行备注');
            $builder->addColumn('create_at', '执行时间')->width(150);
            return $this->successRes($builder);
        }
        $crontabId = (int) request()->get('id');
        $where = [
            'crontab_id' => $crontabId,
        ];
        $model = CrontabLog::where($where)->with(['cron']);
        $data = $model->order('id desc')->paginate();
        return $this->successData($data);
    }

    /**
     * 清除日志
     * @return \support\Response
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function clear()
    {
        try {
            $crontabId = (int) request()->get('crontab_id');
            $days = (int) request()->get('days');
            $adminId = (int) (request()->uid ?? 0);
            // 分块读取并删除，按单条语义派发事件，避免一次性加载全部日志占用内存
            $count = 0;
            $lastId = 0;
            while (true) {
                $query = CrontabLog::where('crontab_id', $crontabId)
                    ->where('id', '>', $lastId)
                    ->order('id asc')
                    ->limit(500);
                if ($days) {
                    $query->where('create_at', '>=', date('Y-m-d', time() - $days * 86400));
                }
                $rows = $query->select()->toArray();
                if (empty($rows)) {
                    break;
                }
                $ids = [];
                foreach ($rows as $row) {
                    $ids[] = (int) $row['id'];
                    // 清除日志前事件
                    CrontabLogEvent::dispatch(CrontabLogEvent::BEFORE_CLEAR, [
                        'admin_id' => $adminId,
                        'id' => (int) $row['id'],
                        'crontab_id' => $crontabId,
                        'before' => $row,
                    ]);
                }
                $lastId = max($ids);
                CrontabLog::whereIn('id', $ids)->delete();
                foreach ($rows as $row) {
                    // 清除日志后事件
                    CrontabLogEvent::dispatch(CrontabLogEvent::AFTER_CLEAR, [
                        'admin_id' => $adminId,
                        'id' => (int) $row['id'],
                        'crontab_id' => $crontabId,
                        'before' => $row,
                    ]);
                }
                $count += count($rows);
            }
            return $this->success('成功清除 ' . $count . ' 条日志');
        } catch (\Throwable $e) {
            return $this->fail('清除日志失败：' . $e->getMessage());
        }
    }
}