<?php
/**
 * think-orm 连接覆盖（mysql / sqlite 双连接）
 *
 * connections 下同时声明 mysql 与 sqlite 两个连接（以连接名称为键），
 * default 直接复用 .env 的 DB_TYPE：sqlite 安装时 DB_TYPE=sqlite、DB_NAME 为 SQLite 数据库文件绝对路径，
 * MySQL 安装时 DB_TYPE=mysql、DB_NAME 为 MySQL 库名，不额外引入独立的 sqlite 环境变量。
 */
$type = strtolower(trim((string) env('DB_TYPE', 'mysql')));
if (!in_array($type, ['mysql', 'sqlite'], true)) {
    $type = 'mysql';
}
// MySQL 连接使用 DB_NAME
$mysqlDatabase = (string) env('DB_NAME', '');
// SQLite 连接同样复用 DB_NAME（sqlite 安装时安装器已写入规范化后的数据库文件绝对路径）
// 仅 SQLite 模式下启用该路径，MySQL 模式下留空，避免误连生成以库名命名的 SQLite 文件
$sqliteDatabase = $type === 'sqlite' ? str_replace('\\', '/', $mysqlDatabase) : '';
// SQLite 模式下相对路径按运行目录解析（源码部署为项目根目录，单文件部署为可执行文件所在目录）
if ($type === 'sqlite' && $sqliteDatabase !== '' && !preg_match('/^(?:[a-zA-Z]:\/|\/)/', $sqliteDatabase)) {
    $base = base_path(false);
    $resolved = realpath($base);
    if ($resolved !== false) {
        $base = $resolved;
    }
    $sqliteDatabase = rtrim(str_replace('\\', '/', $base), '/') . '/' . ltrim($sqliteDatabase, '/');
}
return [
    'default' => $type,
    'connections' => [
        // MySQL 连接（与根配置 config/think-orm.php 参数保持一致）
        'mysql' => [
            'type' => 'mysql',
            'hostname' => env('DB_HOST', '127.0.0.1'),
            'database' => $mysqlDatabase,
            'username' => env('DB_USER', ''),
            'password' => env('DB_PASS', ''),
            'hostport' => env('DB_PORT', '3306'),
            'params' => [
                \PDO::ATTR_TIMEOUT => 3,
            ],
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'prefix' => env('DB_PREFIX', 'xb_'),
            'break_reconnect' => true,
            'trigger_sql' => env('APP_DEBUG', false),
            'query' => \plugin\xbCode\base\BaseQuery::class,
            'bootstrap' => '',
        ],
        // SQLite 连接（按 think\db\connector\Sqlite 驱动约定：配置 type=sqlite + database 绝对路径，
        // 驱动 parseDsn() 会自动拼成 sqlite:{database}；不写 hostname/username/password 等网络账号字段）
        'sqlite' => [
            'type' => 'sqlite',
            'database' => $sqliteDatabase,
            'prefix' => env('DB_PREFIX', 'xb_'),
            'params' => [
                \PDO::ATTR_TIMEOUT => 5,
            ],
            'break_reconnect' => true,
            'trigger_sql' => env('APP_DEBUG', false),
            'query' => \plugin\xbCode\base\BaseQuery::class,
            'bootstrap' => '',
        ],
    ],
];
