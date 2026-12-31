<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\api;

use Exception;

/**
 * MySQL 语句转 SQLite 语句
 *
 * 插件的 install.sql / update 脚本均按 MySQL 语法编写，
 * 在 SQLite 模式下导入前需要先做语法转换：
 * - 去掉 MySQL 专属语法（ENGINE、CHARSET、ROW_FORMAT、COMMENT、UNSIGNED、ON UPDATE CURRENT_TIMESTAMP、USING BTREE 等）
 * - enum / set 映射为 VARCHAR(255)，整数映射为 INTEGER，decimal 映射为 NUMERIC
 * - AUTO_INCREMENT 主键映射为 INTEGER PRIMARY KEY AUTOINCREMENT
 * - KEY / INDEX 拆分为独立的 CREATE INDEX 语句，索引名加表名前缀避免 SQLite 全局重名
 * - INSERT INTO 改为 INSERT OR IGNORE INTO
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class SqliteSql
{
    /**
     * 将一条 MySQL 语句转换为 SQLite 可执行的语句列表
     * @param string $sql MySQL 语句
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function convert(string $sql): array
    {
        $sql = trim($sql);
        if ($sql === '') {
            return [];
        }
        $sql = rtrim($sql, "; \t\n\r\0\x0B");
        if ($sql === '') {
            return [];
        }
        if (preg_match('/^CREATE\s+TABLE\b/i', $sql)) {
            return self::convertCreateTable($sql);
        }
        if (preg_match('/^DROP\s+TABLE\b/i', $sql)) {
            return [$sql];
        }
        if (preg_match('/^ALTER\s+TABLE\b/i', $sql)) {
            return self::convertAlterTable($sql);
        }
        if (preg_match('/^TRUNCATE\s+(?:TABLE\s+)?(`?[a-zA-Z0-9_]+`?)/i', $sql, $m)) {
            return ["DELETE FROM {$m[1]}"];
        }
        if (stripos($sql, ' ON DUPLICATE KEY ') !== false) {
            throw new Exception('SQLite 不支持 ON DUPLICATE KEY UPDATE 语句');
        }
        $sql = preg_replace('/^INSERT\s+INTO\b/i', 'INSERT OR IGNORE INTO', $sql);
        $sql = str_replace('INSERT IGNORE INTO', 'INSERT OR IGNORE INTO', $sql);
        return [$sql];
    }

    /**
     * 转换 CREATE TABLE 语句，返回建表语句与索引语句
     * @param string $sql MySQL 建表语句
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static function convertCreateTable(string $sql): array
    {
        if (!preg_match('/^CREATE\s+TABLE\s+(IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?\s*\(/i', $sql, $m, PREG_OFFSET_CAPTURE)) {
            throw new Exception('无法解析 CREATE TABLE 语句：' . mb_substr($sql, 0, 120));
        }
        $ifNotExists = trim((string) ($m[1][0] ?? '')) !== '';
        $table = $m[2][0];
        $openPos = $m[0][1] + strlen($m[0][0]) - 1;
        $closePos = self::findMatchingParen($sql, $openPos);
        $body = substr($sql, $openPos + 1, $closePos - $openPos - 1);
        $parts = self::splitTopLevel($body);
        $columns = [];
        $constraints = [];
        $indexes = [];
        $autoIncColumn = null;
        $primaryColumns = null;
        foreach ($parts as $part) {
            $item = trim($part);
            if ($item === '') {
                continue;
            }
            // 反引号包裹的列定义
            if (preg_match('/^`([^`]+)`\s*(.*)$/s', $item, $col)) {
                [$defSql, $isAuto] = self::convertColumnDef($col[1], $col[2]);
                $columns[] = $defSql;
                if ($isAuto) {
                    $autoIncColumn = $col[1];
                }
                continue;
            }
            // 未加反引号的普通列定义（排除表级约束关键字）
            if (!preg_match('/^(PRIMARY|UNIQUE|KEY|INDEX|FULLTEXT|SPATIAL|CONSTRAINT|FOREIGN|CHECK)\b/i', $item) && preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\s+(.*)$/s', $item, $col)) {
                [$defSql, $isAuto] = self::convertColumnDef($col[1], $col[2]);
                $columns[] = $defSql;
                if ($isAuto) {
                    $autoIncColumn = $col[1];
                }
                continue;
            }
            // 主键定义
            if (preg_match('/^PRIMARY\s+KEY\s*(?:`?[a-zA-Z0-9_]+`?\s*)?\(([^)]*)\)/i', $item, $pk)) {
                $primaryColumns = trim($pk[1]);
                continue;
            }
            // 唯一索引 → 内联 UNIQUE 约束
            if (preg_match('/^UNIQUE\s+(?:KEY|INDEX)\s*(?:`?[a-zA-Z0-9_]+`?)?\s*\(([^)]*)\)/i', $item, $uniq)) {
                $constraints[] = 'UNIQUE (' . trim($uniq[1]) . ')';
                continue;
            }
            if (preg_match('/^UNIQUE\s*\(([^)]*)\)/i', $item, $uniq)) {
                $constraints[] = 'UNIQUE (' . trim($uniq[1]) . ')';
                continue;
            }
            // 普通索引 → 独立 CREATE INDEX
            if (preg_match('/^(?:KEY|INDEX)\s*(`?[a-zA-Z0-9_]+`?)?\s*\(([^)]*)\)/i', $item, $idx)) {
                $name = trim((string) ($idx[1] ?? ''), '` ');
                $cols = trim($idx[2]);
                if ($name === '') {
                    $name = 'idx_' . count($indexes);
                }
                $indexes[] = "CREATE INDEX IF NOT EXISTS `{$table}_{$name}` ON `{$table}` ({$cols})";
                continue;
            }
            // 全文 / 空间索引 SQLite 不支持，直接跳过
            if (preg_match('/^(FULLTEXT|SPATIAL)\s+(?:KEY|INDEX)/i', $item)) {
                continue;
            }
            // 其它约束（FOREIGN KEY / CHECK / CONSTRAINT）按 SQLite 语法保留
            $constraint = preg_replace('/\s+USING\s+BTREE/i', '', $item);
            if (trim((string) $constraint) !== '') {
                $constraints[] = trim($constraint);
            }
        }
        // 单列自增主键已内联为 INTEGER PRIMARY KEY AUTOINCREMENT，不再重复添加 PRIMARY KEY
        if ($primaryColumns !== null) {
            $cols = array_map(function ($item) {
                return trim($item, '` ');
            }, explode(',', $primaryColumns));
            $alreadyInline = $autoIncColumn !== null && count($cols) === 1 && $cols[0] === $autoIncColumn;
            if (!$alreadyInline) {
                array_unshift($constraints, 'PRIMARY KEY (' . $primaryColumns . ')');
            }
        }
        $defs = array_merge($columns, $constraints);
        $createSql = 'CREATE TABLE ' . ($ifNotExists ? 'IF NOT EXISTS ' : '') . "`{$table}` (\n  " . implode(",\n  ", $defs) . "\n)";
        return array_merge([$createSql], $indexes);
    }

    /**
     * 转换 ALTER TABLE 语句
     * @param string $sql MySQL 语句
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static function convertAlterTable(string $sql): array
    {
        if (!preg_match('/^ALTER\s+TABLE\s+`?([a-zA-Z0-9_]+)`?\s+(.*)$/is', $sql, $m)) {
            throw new Exception('无法解析 ALTER TABLE 语句');
        }
        $table = $m[1];
        $clauses = self::splitTopLevel($m[2]);
        $statements = [];
        foreach ($clauses as $clause) {
            $clause = trim($clause);
            if ($clause === '') {
                continue;
            }
            // 添加唯一索引
            if (preg_match('/^ADD\s+UNIQUE\s+(?:INDEX|KEY)\s*(`?[a-zA-Z0-9_]+`?)?\s*\(([^)]*)\)/i', $clause, $add)) {
                $name = trim((string) ($add[1] ?? ''), '` ');
                $cols = trim($add[2]);
                if ($name === '') {
                    $name = 'uniq_' . count($statements);
                }
                $statements[] = "CREATE UNIQUE INDEX IF NOT EXISTS `{$table}_{$name}` ON `{$table}` ({$cols})";
                continue;
            }
            // 添加普通索引
            if (preg_match('/^ADD\s+(?:INDEX|KEY)\s*(`?[a-zA-Z0-9_]+`?)?\s*\(([^)]*)\)/i', $clause, $add)) {
                $name = trim((string) ($add[1] ?? ''), '` ');
                $cols = trim($add[2]);
                if ($name === '') {
                    $name = 'idx_' . count($statements);
                }
                $statements[] = "CREATE INDEX IF NOT EXISTS `{$table}_{$name}` ON `{$table}` ({$cols})";
                continue;
            }
            // 添加列
            if (preg_match('/^ADD\s+(?:COLUMN\s+)?(?:IF\s+NOT\s+EXISTS\s+)?`([^`]+)`\s*(.*)$/is', $clause, $add)) {
                $def = preg_replace('/\s+(?:AFTER\s+`?[a-zA-Z0-9_]+`?|FIRST)\s*$/i', '', $add[2]);
                [$defSql] = self::convertColumnDef($add[1], (string) $def);
                $statements[] = "ALTER TABLE `{$table}` ADD COLUMN {$defSql}";
                continue;
            }
            // 删除列
            if (preg_match('/^DROP\s+COLUMN\s+`?([a-zA-Z0-9_]+)`?/i', $clause, $drop)) {
                $statements[] = "ALTER TABLE `{$table}` DROP COLUMN `{$drop[1]}`";
                continue;
            }
            // 删除索引
            if (preg_match('/^DROP\s+(?:INDEX|KEY)\s+`?([a-zA-Z0-9_]+)`?/i', $clause, $drop)) {
                $statements[] = "DROP INDEX IF EXISTS `{$drop[1]}`";
                continue;
            }
            if (preg_match('/^(MODIFY|CHANGE)\b/i', $clause)) {
                throw new Exception('SQLite 不支持 ALTER TABLE MODIFY / CHANGE COLUMN 语法');
            }
            throw new Exception('SQLite 不支持该 ALTER TABLE 子句：' . $clause);
        }
        return $statements;
    }

    /**
     * 转换单个字段定义
     * @param string $name 字段名
     * @param string $def MySQL 字段定义（不含字段名）
     * @throws Exception
     * @return array{0:string,1:bool} [SQLite 字段定义, 是否为自增字段]
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static function convertColumnDef(string $name, string $def): array
    {
        $def = trim($def);
        // 去掉列注释（支持反斜杠与单引号转义）
        $def = (string) preg_replace('/\s+COMMENT\s+\'(?:\\\\.|\'\'|[^\'])*\'/is', '', $def);
        $def = (string) preg_replace('/\s+COMMENT\s+"(?:\\\\.|""|[^"])*"/is', '', $def);
        // 去掉 ON UPDATE CURRENT_TIMESTAMP
        $def = (string) preg_replace('/\s+ON\s+UPDATE\s+CURRENT_TIMESTAMP(?:\(\d*\))?/i', '', $def);
        // 去掉列级字符集与排序规则
        $def = (string) preg_replace('/\s+CHARACTER\s+SET\s+\w+/i', '', $def);
        $def = (string) preg_replace('/\s+COLLATE\s+[`"\w]+/i', '', $def);
        // 自增标识
        $autoIncrement = preg_match('/\bAUTO_INCREMENT\b/i', $def) === 1;
        $def = (string) preg_replace('/\bAUTO_INCREMENT\b/i', '', $def);
        $def = (string) preg_replace('/\b(?:UNSIGNED|ZEROFILL)\b/i', '', $def);
        $def = trim((string) preg_replace('/\s+/', ' ', $def));
        if (!preg_match('/^([a-zA-Z]+)\s*(\([^)]*\))?\s*(.*)$/s', $def, $m)) {
            throw new Exception("无法解析字段定义：{$name} {$def}");
        }
        $base = strtolower($m[1]);
        $args = $m[2] ?? '';
        $rest = trim((string) ($m[3] ?? ''));
        $type = self::mapType($base, $args);
        if ($autoIncrement) {
            // SQLite 自增主键必须是 INTEGER PRIMARY KEY AUTOINCREMENT
            $rest = trim((string) preg_replace('/\bPRIMARY\s+KEY\b/i', '', $rest));
            $sql = '`' . $name . '` INTEGER PRIMARY KEY AUTOINCREMENT';
            if ($rest !== '') {
                $sql .= ' ' . $rest;
            }
            return [$sql, true];
        }
        $rest = trim((string) preg_replace('/\s+/', ' ', $rest));
        $sql = '`' . $name . '` ' . $type . ($rest !== '' ? ' ' . $rest : '');
        return [$sql, false];
    }

    /**
     * MySQL 类型映射为 SQLite 类型
     * @param string $base 基础类型名（小写）
     * @param string $args 类型参数，如 (11)、(10,2)
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static function mapType(string $base, string $args): string
    {
        switch ($base) {
            case 'tinyint':
            case 'smallint':
            case 'mediumint':
            case 'int':
            case 'integer':
            case 'bigint':
            case 'bool':
            case 'boolean':
                return 'INTEGER';
            case 'decimal':
            case 'numeric':
            case 'dec':
            case 'fixed':
            case 'double':
            case 'float':
            case 'real':
                return 'NUMERIC';
            case 'enum':
            case 'set':
                return 'VARCHAR(255)';
            case 'char':
            case 'varchar':
                if ($args !== '') {
                    return strtoupper($base) . $args;
                }
                return $base === 'char' ? 'CHAR(1)' : 'VARCHAR(255)';
            case 'text':
            case 'tinytext':
            case 'mediumtext':
            case 'longtext':
            case 'json':
                return 'TEXT';
            case 'blob':
            case 'tinyblob':
            case 'mediumblob':
            case 'longblob':
            case 'binary':
            case 'varbinary':
                return 'BLOB';
            case 'datetime':
            case 'timestamp':
                return 'DATETIME';
            case 'date':
                return 'DATE';
            case 'time':
                return 'TIME';
            case 'year':
                return 'INTEGER';
            default:
                return strtoupper($base) . $args;
        }
    }

    /**
     * 按顶层逗号拆分（忽略括号内、引号内的逗号）
     * @param string $sql 待拆分内容
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static function splitTopLevel(string $sql): array
    {
        $parts = [];
        $current = '';
        $depth = 0;
        $quote = null;
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $ch = $sql[$i];
            if ($quote !== null) {
                $current .= $ch;
                if ($ch === '\\' && $quote !== '`' && $i + 1 < $length) {
                    $current .= $sql[++$i];
                    continue;
                }
                if ($ch === $quote) {
                    if (($quote === "'" || $quote === '"') && $i + 1 < $length && $sql[$i + 1] === $quote) {
                        $current .= $sql[++$i];
                        continue;
                    }
                    $quote = null;
                }
                continue;
            }
            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $quote = $ch;
                $current .= $ch;
                continue;
            }
            if ($ch === '(') {
                $depth++;
                $current .= $ch;
                continue;
            }
            if ($ch === ')') {
                $depth--;
                $current .= $ch;
                continue;
            }
            if ($ch === ',' && $depth === 0) {
                $parts[] = trim($current);
                $current = '';
                continue;
            }
            $current .= $ch;
        }
        if (trim($current) !== '') {
            $parts[] = trim($current);
        }
        return $parts;
    }

    /**
     * 查找与指定左括号匹配的右括号位置
     * @param string $sql SQL 文本
     * @param int $openPos 左括号位置
     * @throws Exception
     * @return int
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    private static function findMatchingParen(string $sql, int $openPos): int
    {
        $depth = 0;
        $quote = null;
        $length = strlen($sql);
        for ($i = $openPos; $i < $length; $i++) {
            $ch = $sql[$i];
            if ($quote !== null) {
                if ($ch === '\\' && $quote !== '`' && $i + 1 < $length) {
                    $i++;
                    continue;
                }
                if ($ch === $quote) {
                    if (($quote === "'" || $quote === '"') && $i + 1 < $length && $sql[$i + 1] === $quote) {
                        $i++;
                        continue;
                    }
                    $quote = null;
                }
                continue;
            }
            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $quote = $ch;
                continue;
            }
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }
        throw new Exception('SQL 语句括号不匹配');
    }
}
