<?php
/**
 * 积木云渲染器
 * @package  XbCode.0
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\api;

use Exception;
use support\think\Db;

/**
 * 最方便的mysql操作类,可以便捷导入.sql文件和将数据库导出为.sql文件
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class Mysql
{
    /**
     * 获取数据库配置
     * @param array $config
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getConfig(array $config = [])
    {
        // 获取数据库配置
        $thinkorm = config('think-orm', []);
        // 指定配置时按驱动类型落到对应连接名；未指定时使用当前默认连接
        $name = strtolower((string) ($config['type'] ?? '')) === 'sqlite' ? 'sqlite' : 'mysql';
        if (empty($config)) {
            $name = $thinkorm['default'] ?? 'mysql';
        }
        // 合并数据库配置至对应连接（sqlite 等独立连接不继承 mysql 的网络/账号字段）
        $connections = $thinkorm['connections'] ?? [];
        $database = $connections[$name] ?? [];
        $mergeConfig = array_merge($database, $config);
        $thinkorm['default'] = $name;
        $thinkorm['connections'][$name] = $mergeConfig;
        $thinkorm['connections']["plugin.xbCode.{$name}"] = $mergeConfig;
        return $thinkorm;
    }

    /**
     * 获取默认配置
     * @param string $name 驱动标识
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getDefaultConfig(string $name = '')
    {
        $config = self::getConfig();
        if(empty($name)){
            $name = $config['default'] ?? 'mysql';
        }
        $config = $config['connections'][$name] ?? [];
        return $config;
    }

    /**
     * 当前连接是否为 SQLite
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function isSqlite(): bool
    {
        try {
            $config = Db::getConfig();
            $default = $config['default'] ?? 'mysql';
            $type = $config['connections'][$default]['type'] ?? '';
            if ($type !== '') {
                return strtolower((string) $type) === 'sqlite';
            }
        } catch (\Throwable $th) {
            // 忽略未初始化时的异常，回退读取环境变量
        }
        $driver = strtolower(trim((string) env('DB_TYPE', 'mysql')));
        return $driver === 'sqlite';
    }

    /**
     * 获取当前连接的表前缀（优先取运行中的连接配置）
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function currentPrefix(): string
    {
        try {
            $config = Db::getConfig();
            $default = $config['default'] ?? 'mysql';
            $prefix = $config['connections'][$default]['prefix'] ?? null;
            if (is_string($prefix)) {
                return $prefix;
            }
        } catch (\Throwable $th) {
            // 忽略未初始化时的异常，回退读取配置文件
        }
        $config = static::getConfig();
        $default = $config['default'] ?? 'mysql';
        return (string) ($config['connections'][$default]['prefix'] ?? '');
    }

    /**
     * 获取表前缀
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getPrefix()
    {
        return self::getDefaultConfig()['prefix'];
    }

    /**
     * 动态连接数据库
     * @param array $config
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function connect(array $config)
    {
        $config = static::getConfig($config);
        // 设置数据库配置
        Db::setConfig($config);
    }

    /**
     * 执行SQL获取结果
     * @param string $sql
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function query(string $sql)
    {
        return Db::query($sql);
    }

    /**
     * 执行SQL语句
     * @param string $sql
     * @return int
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function execute(string $sql)
    {
        return Db::execute($sql);
    }

    /**
     * 获取数据库所有表名
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getTableNames()
    {
        if (static::isSqlite()) {
            // 复用 think-orm SQLite 驱动提供的 getTables()，过滤掉 sqlite_ 内部表
            $tables = Db::connect()->getTables();
            return array_values(array_filter($tables, function ($item) {
                return !str_starts_with((string) $item, 'sqlite_');
            }));
        }
        $result = Db::query('SELECT TABLE_NAME as table_name FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE()');
        return array_column($result, 'table_name');
    }

    /**
     * 判断数据表是否存在
     * @param string $name 完整数据表名（需要带前缀）
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function hasTable(string $name)
    {
        // 获取所有表名
        $tableNames = self::getTableNames();
        // 获取数据库表前缀
        $prefix = static::currentPrefix();
        $tableNames = array_map(function ($item) use ($prefix) {
            $item = str_replace($prefix, '', $item);
            $item = strtolower($item);
            return $item;
        }, $tableNames);
        // 判断表名是否存在
        $name = strtolower($name);
        $name = str_replace($prefix, '', $name);
        if (in_array($name, $tableNames)) {
            return true;
        }
        return false;
    }

    /**
     * 获取数据表结构
     * @param string $name
     * @return mixed
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getTable(string $name)
    {
        if (static::isSqlite()) {
            if (!in_array($name, static::getTableNames(), true)) {
                throw new Exception("数据表不存在：{$name}");
            }
            return [
                'TABLE_NAME' => $name,
                'CREATE_TIME' => '',
                'TABLE_COMMENT' => '',
                'ENGINE' => 'sqlite',
                'TABLE_COLLATION' => '',
            ];
        }
        // 获取表结构
        $result = Db::query("SELECT * FROM INFORMATION_SCHEMA.`TABLES` WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$name}';");
        if (!$result) {
            throw new Exception("数据表不存在：{$name}");
        }
        return current($result);
    }

    /**
     * 获取数据表字段
     * @param string $name
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getColumns(string $name)
    {
        if (static::isSqlite()) {
            // 复用 think-orm SQLite 驱动提供的 getFields()（内部通过 PRAGMA table_info 读取）
            $fields = Db::connect()->getFields($name);
            $columns = array_map(function ($item) {
                // 驱动返回的 type 形如 VARCHAR(50)、INTEGER、DECIMAL(10,2)
                $typeRaw = strtolower(trim((string) ($item['type'] ?? '')));
                $type = trim((string) preg_replace('/\(.*$/s', '', $typeRaw));
                $length = null;
                if (preg_match('/\((\d+)(?:,\s*(\d+))?\)/', $typeRaw, $m)) {
                    $length = isset($m[2]) && $m[2] !== '' ? "{$m[1]},{$m[2]}" : $m[1];
                }
                return [
                    'name' => $item['name'],
                    'type' => $type,
                    'length' => $length,
                    'enum_values' => null,
                    'comment' => '',
                    'default' => $item['default'] ?? null,
                    'is_null' => empty($item['notnull']),
                    'is_auto' => !empty($item['autoinc']) && $type === 'integer',
                ];
            }, $fields);
            return array_values($columns);
        }
        $result = Db::query("SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$name}';");
        $result = array_map(function ($item) {
            // 获取字段长度
            $dataType = strtolower($item['DATA_TYPE']);
            if (in_array($dataType, ['int', 'tinyint', 'smallint', 'mediumint', 'bigint'])) {
                // 整数类型：取显示宽度（MySQL 8.0+ 已废弃，保留兼容）
                $length = $item['NUMERIC_PRECISION'];
            } elseif (in_array($dataType, ['decimal', 'numeric', 'float', 'double'])) {
                // 浮点/小数类型：拼接精度和小数位
                $precision = $item['NUMERIC_PRECISION'];
                $scale     = $item['NUMERIC_SCALE'];
                $length = ($precision !== null && $scale !== null) ? "{$precision},{$scale}" : $precision;
            } else {
                // 字符串类型：取字符数
                $length = $item['CHARACTER_MAXIMUM_LENGTH'];
            }
            // 提取 enum/set 的枚举局（标准化为单引号值列表）
            $enumValues = null;
            if (in_array($dataType, ['enum', 'set'])) {
                // COLUMN_TYPE 格式： enum('v1','v2') 或 set('v1','v2')
                if (preg_match('/^(?:enum|set)\((.+)\)$/i', $item['COLUMN_TYPE'], $ev)) {
                    $enumValues = static::normalizeEnumValues($ev[1]);
                }
            }
            return [
                'name' => $item['COLUMN_NAME'],
                'type' => $item['DATA_TYPE'],
                'length' => $length,
                'enum_values' => $enumValues,
                'comment' => $item['COLUMN_COMMENT'],
                'default' => $item['COLUMN_DEFAULT'],
                'is_null' => $item['IS_NULLABLE'] === 'YES',
                'is_auto' => $item['EXTRA'] === 'auto_increment',
            ];
        }, $result);
        return $result;
    }

    /**
     * 获取数据表字段名
     * @param string $tableName
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getColumnName(string $tableName)
    {
        if (static::isSqlite()) {
            // 复用 think-orm SQLite 驱动提供的 getFields()
            return array_map('strval', array_keys(Db::connect()->getFields($tableName)));
        }
        $result = Db::query("SELECT COLUMN_NAME as column_name FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$tableName}';");
        return array_column($result, 'column_name');
    }

    /**
     * 获取数据表-列表
     * @param array $ignore
     * @return array[]
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getTableList(array $ignore = [])
    {
        $tableNames = self::getTableNames();
        $data = [];
        foreach ($tableNames as $name) {
            if (in_array($name, $ignore)) {
                continue;
            }
            $table = self::getTable($name);
            $data[] = [
                'create_at' => $table['CREATE_TIME'],
                'name' => $name,
                'title' => $table['TABLE_COMMENT'],
                'rows' => self::getTablesRows($name),
                'engine' => $table['ENGINE'],
                'charset' => $table['TABLE_COLLATION'],
            ];
        }
        return $data;
    }

    /**
     * 获取表的记录数
     * @param string $tableName
     * @return mixed
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getTablesRows(string $tableName)
    {
        return Db::table($tableName)->count();
    }

    /**
     * 获取SQL文件所有表名
     * @param string $path SQL文件路径
     * @param array $oldPrefix 旧的表前缀
     * @throws Exception
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getSqlNames(string $path, array $oldPrefix = [])
    {
        if (!file_exists($path)) {
            throw new Exception('SQL文件不存在');
        }
        // 获取表前缀
        $prefix = static::currentPrefix();
        $oldPrefix = array_map(function ($item) {
            return str_contains("`", $item) ? $item : "`{$item}";
        }, $oldPrefix);
        // 读取SQL文件内容
        $sql = file($path);
        $data = [];
        foreach ($sql as $value) {
            if (!str_contains($value, 'CREATE TABLE ')) {
                continue;
            }
            // 替换表前缀
            $value = str_replace($oldPrefix, "`{$prefix}", $value);
            // 表名称
            $tableName = preg_replace('/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?.*/i', '$1', $value);
            $tableName = trim((string) $tableName);
            // 匹配表名
            if ($tableName !== '' && !str_contains($tableName, ' ')) {
                $data[] = $tableName;
            }
        }
        return $data;
    }

    /**
     * 批量删除数据表
     * @param array $names
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function dropTables(array $names)
    {
        foreach ($names as $name) {
            // 检测表是否存在
            if (static::hasTable($name)) {
                static::dropTable($name);
            }
        }
        return true;
    }

    /**
     * 删除数据表
     * @param string $name 完整表名（需要带前缀）
     * @throws Exception
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function dropTable(string $name)
    {
        $name = trim($name);
        return Db::execute("DROP TABLE IF EXISTS `{$name}`");
    }

    /**
     * 将.sql文件导入到mysql数据库
     * @param string $sqlFilePath SQL文件路径
     * @param string|array $oldPrefix 您的sql文件表前缀，空则使用__PREFIX__
     * @param string $prefix 最终创建表前缀，空则使用配置文件的前缀
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function importSql(string $sqlFilePath, string|array $oldPrefix = '__PREFIX__', string $prefix = '')
    {
        if (!file_exists($sqlFilePath)) {
            throw new Exception('sql文件不存在');
        }
        // 获取数据库表前缀
        $prefix = $prefix ?: static::currentPrefix();
        // 是否 SQLite 连接：需要先把 MySQL 语法转换为 SQLite 语法
        $isSqlite = static::isSqlite();

        // 处理旧的表前缀
        if ($oldPrefix && is_array($oldPrefix)) {
            $oldPrefix = array_map(function ($item) {
                return str_contains("`", $item) ? $item : "`{$item}";
            }, $oldPrefix);
        } else {
            $oldPrefix = str_contains("`", $oldPrefix) ? $oldPrefix : "`{$oldPrefix}";
            $oldPrefix = [$oldPrefix];
        }

        //读取文件内容
        $sqlContent = file($sqlFilePath);

        $tmp = '';
        // 执行每个SQL语句
        foreach ($sqlContent as $line) {
            // 清除行首尾空格
            $lineSql = trim($line);
            // 跳过空行和注释
            if ($lineSql == '' || str_contains($lineSql, '--')) {
                continue;
            }
            // 检查是否出现批量注释
            if (str_contains($lineSql, '/*')) {
                throw new Exception('请手动删除/* */批量注释');
            }
            // 拼接SQL语句
            $tmp .= $line;
            // 如果语句以分号结尾，执行SQL语句
            if (substr(trim($line), -1) === ';') {
                $tmp = str_replace($oldPrefix, "`{$prefix}", $tmp);
                if ($isSqlite) {
                    foreach (SqliteSql::convert($tmp) as $statement) {
                        Db::execute($statement);
                    }
                } else {
                    $tmp = str_replace('INSERT INTO ', 'INSERT IGNORE INTO ', $tmp);
                    Db::execute($tmp);
                }
                $tmp = '';
            }
        }
    }

    /**
     * 获取建表 SQL
     * @param string $tableName 完整表名
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function getCreateTableSql(string $tableName): string
    {
        if (static::isSqlite()) {
            $safe = str_replace("'", "''", $tableName);
            $result = Db::query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = '{$safe}'");
            return (string) ($result[0]['sql'] ?? '');
        }
        $showTableInfo = Db::query("SHOW CREATE TABLE {$tableName}");
        return (string) ($showTableInfo[0]['Create Table'] ?? '');
    }

    /**
     * 预览表结构和数据
     * @param string $tableName
     * @param bool $withData
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function tablePreviewSql(string $tableName, bool $withData = true)
    {
        $content = '';
        $content .= "-- 表结构：`{$tableName}`\n";
        // 获取表结构
        $sqlInfo = static::getCreateTableSql($tableName);
        $content .= $sqlInfo . ";\n";
        // 是否导出表数据
        if ($withData) {
            // 导出表数据
            $result = Db::query("SELECT * FROM {$tableName}");
            if (!$result) {
                $content .= "-- {$tableName}表没有数据\n";
            } else {
                $content .= "-- 表数据：{$tableName}\n";
                foreach ($result as $row) {
                    // 输出表数据
                    $escapedValues = array_map(function ($value) {
                        return addslashes($value);
                    }, $row);
                    // 转义数据
                    $columns = implode("','", $escapedValues);
                    $content .= "INSERT INTO `$tableName` VALUES ('$columns');\n";
                }
            }
        }
        // 返回数据
        return $content;
    }

    /**
     * 将mysql数据库表结构和数据导出为.sql文件
     * @param string $file 导出的.sql文件路径
     * @param bool $withData 是否导出表数据(默认为true)
     * @param array $tables 要导出的表名数组(默认为空，即导出所有表)
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function exportSql(string $file, bool $withData = true, array $tables = [])
    {
        // 获取所有表名
        $allTables = static::getTableNames();
        // 打开输出文件
        $outputFile = fopen($file, 'w');

        // 循环每个表，导出结构和数据
        foreach ($allTables as $tableName) {
            // 如果指定了要导出的表，检查是否在其中
            if (!empty($tables) && !in_array($tableName, $tables)) {
                continue;
            }
            // 导出表结构
            fwrite($outputFile, "-- 表结构：$tableName\n");
            // 获取表结构
            $sqlInfo = static::getCreateTableSql($tableName);
            fwrite($outputFile, $sqlInfo . ";\n");

            if ($withData) {
                // 导出表数据
                $result = Db::query("SELECT * FROM {$tableName}");
                if (!$result) {
                    fwrite($outputFile, "/* " . $tableName . "表没有数据 */\n");
                } else {
                    fwrite($outputFile, "-- 表数据：$tableName\n");
                    foreach ($result as $row) {
                        // 输出表数据
                        $escapedValues = array_map(function ($value) {
                            return addslashes($value);
                        }, $row);
                        // 转义数据
                        $columns = implode("','", $escapedValues);
                        fwrite($outputFile, "INSERT INTO `$tableName` VALUES ('$columns');\n");
                    }
                }
            }
        }
    }

    /**
     * 将mysql数据库表数据导出为.sql文件
     * @param string $file 导出的.sql文件路径
     * @param array $tables 要导出的表名数组(默认为空，即导出所有表)
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function exportData(string $file, array $tables = [])
    {
        // 获取所有表名
        $allTables = static::getTableNames();
        // 打开输出文件
        $outputFile = fopen($file, 'w');

        // 循环每个表，导出结构和数据
        foreach ($allTables as $tableName) {
            // 如果指定了要导出的表，检查是否在其中
            if (!empty($tables) && !in_array($tableName, $tables)) {
                continue;
            }
            // 导出表数据
            $result = Db::query("SELECT * FROM {$tableName}");
            if (!$result) {
                fwrite($outputFile, "/* " . $tableName . "表没有数据 */\n");
            } else {
                fwrite($outputFile, "-- 表数据：$tableName\n");
                foreach ($result as $row) {
                    // 输出表数据
                    $escapedValues = array_map(function ($value) {
                        return addslashes($value);
                    }, $row);
                    // 转义数据
                    $columns = implode("','", $escapedValues);
                    fwrite($outputFile, "INSERT INTO `$tableName` VALUES ('$columns');\n");
                }
            }
        }
    }
    
    /**
     * 获取SQL语句中的表名
     * @param string $sql
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function getSqlTableName(string $sql)
    {
        $sql = trim($sql);
        // 获取表名
        $pattern = '/CREATE TABLE `(.+?)`/i';
        preg_match_all($pattern, $sql, $matches);
        return $matches[1] ?? [];
    }

    /**
     * 标准化 enum/set 枚举局列表（统一为已排序的单引号小写元素数组）
     * @param string $rawValues 枚举值原始字符串，如 'v1','v2' 或 "v1","v2"
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function normalizeEnumValues(string $rawValues): array
    {
        // 匹配单引号或双引号包裹的值
        preg_match_all('/[\'"]([^\'"]*)[\'"]/', $rawValues, $matches);
        $values = $matches[1] ?? [];
        // 统一小写后排序，消除引号风格和顺序差异的干扰
        $values = array_map('strtolower', $values);
        sort($values);
        return $values;
    }
}