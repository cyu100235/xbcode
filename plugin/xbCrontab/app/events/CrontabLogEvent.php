<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @version  1.0
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCrontab\app\events;

use plugin\xbCrontab\app\model\CrontabLog;
use plugin\xbCrontab\event\CrontabLogEvent as CrontabLogRecordEvent;

/**
 * 定时任务日志事件
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class CrontabLogEvent
{
    /**
     * 删除定时任务日志
     * @param array $crontab
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function delete(array $crontab)
    {
        $crontabId = (int) ($crontab['id'] ?? 0);
        $adminId = (int) (request()?->uid ?? 0);
        $lastId = 0;
        while (true) {
            $rows = CrontabLog::where('crontab_id', $crontabId)
                ->where('id', '>', $lastId)
                ->order('id asc')
                ->limit(500)
                ->select()
                ->toArray();
            if (empty($rows)) {
                break;
            }
            $ids = [];
            foreach ($rows as $row) {
                $ids[] = (int) $row['id'];
                // 删除前事件（按单条语义逐条派发）
                CrontabLogRecordEvent::dispatch(CrontabLogRecordEvent::BEFORE_DEL, [
                    'admin_id' => $adminId,
                    'id' => (int) $row['id'],
                    'crontab_id' => $crontabId,
                    'before' => $row,
                ]);
            }
            $lastId = max($ids);
            CrontabLog::whereIn('id', $ids)->delete();
            foreach ($rows as $row) {
                // 删除后事件
                CrontabLogRecordEvent::dispatch(CrontabLogRecordEvent::AFTER_DEL, [
                    'admin_id' => $adminId,
                    'id' => (int) $row['id'],
                    'crontab_id' => $crontabId,
                    'before' => $row,
                ]);
            }
        }
    }
}
