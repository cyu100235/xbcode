-- 表结构：`xb_crontab` 增加配置快照列
-- 判定依据：source_data（上次同步时的配置快照）与当前配置不一致，视为管理员修改过，重建时整条跳过
-- 注：MySQL 5.7 不支持 ADD COLUMN IF NOT EXISTS，用 information_schema 判断后动态执行，保证可重复执行
SET @tbl := (SELECT REPLACE('`xb_crontab`', '`', ''));
SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = 'source_data');
SET @sql := IF(@has_source > 0, 'SELECT 1',
  'ALTER TABLE `xb_crontab` ADD COLUMN `source_data` text NULL COMMENT ''上次同步时的配置快照（JSON对象），与当前配置不同即视为管理员修改过'' AFTER `command`');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
