-- 表结构：`xb_dict` 增加枚举数据快照列
-- 判定依据：source_data（上次同步时的枚举数据）与 dict_data（当前字典数据）不一致，视为管理员修改过，重建时整条跳过
-- 注：MySQL 5.7 不支持 ADD COLUMN IF NOT EXISTS，用 information_schema 判断后动态执行，保证可重复执行
SET @tbl := (SELECT REPLACE('`xb_dict`', '`', ''));
SET @has_source := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = 'source_data');
SET @sql := IF(@has_source > 0, 'SELECT 1',
  'ALTER TABLE `xb_dict` ADD COLUMN `source_data` text NULL COMMENT ''上次同步时的枚举数据快照（JSON对象），与字典数据不同即视为管理员修改过'' AFTER `dict_data`');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 清理早期版本遗留的无用字段 is_custom（代码中从未使用，当前数据均为默认值 10）
SET @has_is_custom := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = 'is_custom');
SET @sql := IF(@has_is_custom > 0,
  'ALTER TABLE `xb_dict` DROP COLUMN `is_custom`',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
