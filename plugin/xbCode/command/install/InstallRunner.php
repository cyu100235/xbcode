<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbCode\command\install;

use Exception;
use think\facade\Db;
use plugin\xbCode\api\Mysql;
use plugin\xbCode\api\Packages;
use plugin\xbCode\api\Composer;
use plugin\xbCode\api\ConfigApi;
use plugin\xbCode\api\PluginsApi;
use plugin\xbCrontab\api\CrontabApi;
use plugin\xbCode\utils\FrameUtil;
use plugin\xbCode\utils\PasswdUtil;
use Webman\ThinkCache\driver\Redis;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * 系统安装执行器（命令行）
 *
 * 安装业务流程：
 *   1. 环境检测（由命令类输出）
 *   2. 安装信息校验（数据库 / Redis / 站点）
 *   3. 执行安装（插件表结构、站点数据）
 *   4. 写入安装配置（.env、服务端口、插件记录、缓存）
 *   5. 输出安装信息
 *
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class InstallRunner
{
    /**
     * 数据库配置
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected array $database;

    /**
     * Redis配置
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected array $redis;

    /**
     * 站点配置
     * @var array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected array $site;

    /**
     * 命令行输出
     * @var OutputInterface
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected OutputInterface $output;

    /**
     * 分配的服务端口（内网访问端口）
     * @var int
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected int $serverPort = 0;

    /**
     * 构造函数
     * @param array $database 数据库配置
     * @param array $redis Redis配置
     * @param array $site 站点配置
     * @param OutputInterface $output 命令行输出
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function __construct(array $database, array $redis, array $site, OutputInterface $output)
    {
        $this->database = $database;
        $this->redis = $redis;
        $this->site = $site;
        $this->output = $output;
    }

    /**
     * 获取数据库类型（mysql / sqlite）
     * @param array $database 数据库配置
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function databaseType(array $database): string
    {
        $type = strtolower(trim((string) ($database['type'] ?? 'mysql')));
        return $type !== '' ? $type : 'mysql';
    }

    /**
     * 规范化 SQLite 数据库文件路径（相对路径按项目根目录解析，统一使用 / 分隔）
     * @param string $path 数据库文件路径
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function normalizeSqlitePath(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '';
        }
        $path = str_replace('\\', '/', $path);
        // 绝对路径：Windows 盘符路径或 Unix 根路径
        if (!preg_match('/^(?:[a-zA-Z]:\/|\/)/', $path)) {
            // base_path(false)：源码部署为项目根目录，单文件（phar / staticphp）部署为可执行文件所在目录
            $base = base_path(false);
            $resolved = realpath($base);
            if ($resolved !== false) {
                $base = $resolved;
            }
            $path = rtrim(str_replace('\\', '/', $base), '/') . '/' . ltrim($path, '/');
        }
        return $path;
    }

    /**
     * 解析 SQLite 数据库文件路径：目录形式自动追加默认文件名 xbcode.sqlite，再规范化为绝对路径
     * @param string $path 数据库文件或目录路径
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function resolveSqlitePath(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '';
        }
        $path = str_replace('\\', '/', $path);
        // 目录形式（以 / 结尾、已存在目录或无扩展名的路径）统一落为 xbcode.sqlite 文件
        $isDirLike = str_ends_with($path, '/')
            || is_dir($path)
            || pathinfo($path, PATHINFO_EXTENSION) === '';
        if ($isDirLike) {
            $path = rtrim($path, '/') . '/xbcode.sqlite';
        }
        return static::normalizeSqlitePath($path);
    }

    /**
     * 数据库配置校验（对应安装控制器 checked 的数据库部分）
     * @param array $database
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function verifyDatabase(array $database): void
    {
        if (static::databaseType($database) === 'sqlite') {
            static::verifySqliteDatabase($database);
            return;
        }
        if (empty($database['host'])) {
            throw new Exception('请输入主机地址');
        }
        if (empty($database['database'])) {
            throw new Exception('请输入数据库名称');
        }
        if (empty($database['username'])) {
            throw new Exception('请输入数据库用户');
        }
        if (!isset($database['password']) || $database['password'] === '') {
            throw new Exception('请输入数据库密码');
        }
        if (empty($database['port'])) {
            throw new Exception('请输入数据库端口');
        }
        try {
            $dsn = "mysql:host={$database['host']};dbname={$database['database']};port={$database['port']};";
            $params = [
                \PDO::MYSQL_ATTR_INIT_COMMAND => "set names utf8mb4",
                \PDO::ATTR_EMULATE_PREPARES => false,
                \PDO::ATTR_TIMEOUT => 5,
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            ];
            new \PDO($dsn, $database['username'], $database['password'], $params);
        } catch (\Throwable $e) {
            // 数据库连接失败错误码
            $errorCode = [1040, 1041, 1042, 1043, 1044, 1045];
            if (in_array($e->getCode(), $errorCode)) {
                throw new Exception('数据库连接失败，请检查数据库配置');
            }
            throw new Exception($e->getMessage());
        }
    }

    /**
     * SQLite 数据库配置校验
     * @param array $database
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function verifySqliteDatabase(array $database): void
    {
        if (empty($database['database'])) {
            throw new Exception('请输入 SQLite 数据库文件路径');
        }
        if (!extension_loaded('pdo_sqlite')) {
            throw new Exception('PDO SQLite 扩展未安装');
        }
        if (trim((string) $database['database']) === ':memory:') {
            throw new Exception('SQLite 不支持使用 :memory: 内存库安装，请指定数据库文件路径');
        }
        $path = static::resolveSqlitePath((string) $database['database']);
        // ThinkORM 4.0 的 SQLite 连接使用 sqlite:/绝对路径 形式 dsn，路径需使用正斜杠
        if (str_contains($path, '\\')) {
            throw new Exception('SQLite 数据库文件路径需使用正斜杠 / 分隔');
        }
        if (preg_match('/\s/', $path)) {
            throw new Exception('SQLite 数据库文件路径不能包含空格');
        }
        if (preg_match('/[^\x20-\x7E]/', $path)) {
            throw new Exception('SQLite 数据库文件路径不能包含中文或非 ASCII 字符');
        }
        $dir = dirname($path);
        // 目录不存在时自动创建（默认 data/db 等安装场景无需手动建目录）
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new Exception("SQLite 数据库目录创建失败：{$dir}");
        }
        if (!is_writable($dir)) {
            throw new Exception("SQLite 数据库目录不可写：{$dir}");
        }
        if (is_file($path) && !is_writable($path)) {
            throw new Exception("SQLite 数据库文件不可写：{$path}");
        }
        try {
            new \PDO('sqlite:' . $path, null, null, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => 5,
            ]);
        } catch (\Throwable $e) {
            throw new Exception('SQLite 数据库连接失败：' . $e->getMessage());
        }
    }

    /**
     * Redis配置校验（对应安装控制器 checked 的 Redis 部分）
     * @param array $redis
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function verifyRedis(array $redis): void
    {
        if (empty($redis)) {
            throw new Exception('Redis配置参数错误');
        }
        // 跳过Redis配置
        $state = $redis['enabled'] ?? '20';
        if ($state === '10') {
            return;
        }
        if (!isset($redis['host']) || empty($redis['host'])) {
            throw new Exception('请输入Redis主机地址');
        }
        if (!isset($redis['port']) || empty($redis['port'])) {
            throw new Exception('请输入Redis主机端口');
        }
        if (!isset($redis['prefix']) || empty($redis['prefix'])) {
            throw new Exception('请输入Redis前缀');
        }
        if (!class_exists('Redis')) {
            throw new Exception('Redis扩展未安装');
        }
        try {
            new Redis([
                'host' => $redis['host'] ?? '127.0.0.1',
                'port' => $redis['port'] ?? 6379,
                'password' => $redis['password'] ?? '',
                'select' => 0,
                'timeout' => 0,
                'expire' => 0,
                'persistent' => false,
                'prefix' => $redis['prefix'] ?? 'xb_',
                'tag_prefix' => 'tag:',
                'serialize' => [],
            ]);
        } catch (\Throwable $th) {
            if (strpos($th->getMessage(), 'password')) {
                throw new Exception('Redis密码错误');
            }
            throw new Exception("Redis错误：{$th->getMessage()}");
        }
    }

    /**
     * 站点配置校验（对应安装控制器 site）
     * @param array $site
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function verifySite(array $site): void
    {
        if (empty($site)) {
            throw new Exception('站点数据错误');
        }
        if (!isset($site['web_name']) || empty($site['web_name'])) {
            throw new Exception('请输入站点名称');
        }
        if (!isset($site['web_url']) || empty($site['web_url'])) {
            throw new Exception('请输入站点域名');
        }
        if (!filter_var($site['web_url'], FILTER_SANITIZE_URL)) {
            throw new Exception('请输入正确的域名地址');
        }
        if (!isset($site['username']) || empty($site['username'])) {
            throw new Exception('请输入站点管理员账号');
        }
        if (strlen($site['username']) < 5) {
            throw new Exception('管理员账号长度不能小于5位');
        }
        if (!isset($site['password']) || empty($site['password'])) {
            throw new Exception('请输入站点管理员密码');
        }
        if (strlen($site['password']) < 6 || strlen($site['password']) > 20) {
            throw new Exception('管理员密码不能小于6位或大于20位');
        }
    }

    /**
     * 同步系统插件的 Composer 依赖
     * 依赖声明与已安装状态未发生变化时直接复用上次检查结果，避免重复执行耗时检查
     * @param callable|null $tick 等待过程中的刷新回调
     * @return bool 是否有依赖被实际安装或更新
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function syncComposer(?callable $tick = null): bool
    {
        $stateFile = runtime_path('temp') . '/composer-sync-state.json';
        $fingerprint = static::composerFingerprint();
        if ($fingerprint !== '' && static::readComposerFingerprint($stateFile) === $fingerprint) {
            if ($tick) {
                $tick();
            }
            return false;
        }
        $changed = false;
        foreach (PluginsApi::SYSTEM_PLUGINS as $name => $title) {
            if ($tick) {
                $tick();
            }
            if (Composer::install($name, $tick)) {
                $changed = true;
            }
        }
        static::writeComposerFingerprint($stateFile, static::composerFingerprint());
        return $changed;
    }

    /**
     * 计算 Composer 依赖检查指纹
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function composerFingerprint(): string
    {
        $files = [];
        foreach (array_keys(PluginsApi::SYSTEM_PLUGINS) as $name) {
            $files[] = base_path() . "/plugin/{$name}/plugins.json";
        }
        $root = base_path(false);
        $files[] = "{$root}/composer.json";
        $files[] = "{$root}/composer.lock";
        $files[] = "{$root}/vendor/composer/installed.json";
        $parts = [];
        foreach ($files as $file) {
            $parts[$file] = is_file($file) ? md5_file($file) : '';
        }
        return md5((string) json_encode($parts));
    }

    /**
     * 读取依赖检查指纹
     * @param string $stateFile 状态文件路径
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function readComposerFingerprint(string $stateFile): string
    {
        if (!is_file($stateFile)) {
            return '';
        }
        $data = json_decode((string) @file_get_contents($stateFile), true);
        return is_array($data) ? (string) ($data['fingerprint'] ?? '') : '';
    }

    /**
     * 写入依赖检查指纹
     * @param string $stateFile 状态文件路径
     * @param string $fingerprint 指纹
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function writeComposerFingerprint(string $stateFile, string $fingerprint): void
    {
        $dir = dirname($stateFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($stateFile, json_encode([
            'fingerprint' => $fingerprint,
            'time' => time(),
        ]));
    }

    /**
     * 安装前预检（对应安装控制器 checked 的插件安装前置检测）
     * @param bool $composerSynced 是否已完成 Composer 依赖同步
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function precheck(bool $composerSynced = false): void
    {
        foreach (PluginsApi::SYSTEM_PLUGINS as $name => $title) {
            $class = "\\plugin\\{$name}\\api\\Install";
            if (!class_exists($class)) {
                throw new Exception("{$name}插件安装类不存在");
            }
            if (!method_exists($class, 'install')) {
                throw new Exception("{$name}插件安装方法不存在");
            }
            if (!method_exists($class, 'installBefore')) {
                throw new Exception("{$name}插件安装前置方法不存在");
            }
            // 检测安装前依赖（composer 依赖、插件依赖）
            $install = new $class;
            $install->installBefore('', !$composerSynced);
        }
    }

    /**
     * 执行安装：安装所有系统插件表结构
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function installStructure(): void
    {
        // 连接数据库
        Mysql::connect($this->getDbConfig());
        foreach (PluginsApi::SYSTEM_PLUGINS as $name => $pluginTitle) {
            $class = "\\plugin\\{$name}\\api\\Install";
            if (!class_exists($class)) {
                throw new Exception("{$pluginTitle}插件安装类不存在");
            }
            if (!method_exists($class, 'install')) {
                throw new Exception("{$pluginTitle}插件安装方法不存在");
            }
            // 获取插件配置
            $config = Packages::config($name);
            // 实例化安装类并执行安装
            $install = new $class;
            $install->install($config['version']);
            $this->output->writeln("安装 【{$pluginTitle}】 插件成功...");
        }
    }

    /**
     * 执行安装：写入站点配置与管理员数据
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function installData(): void
    {
        // 连接数据库
        Mysql::connect($this->getDbConfig());
        // 当前日期时间
        $dateTime = date('Y-m-d H:i:s');
        // 写入站点配置
        $settings = [
            'web_name' => $this->site['web_name'],
            'web_title' => '基于渐进式动态Web开发框架',
            'web_url' => $this->site['web_url'],
            'web_keywords' => '积木云,xbcode,基于渐进式动态Web开发框架',
            'web_desc' => 'xbcode基于渐进式动态Web开发框架',
            'web_logo' => '',
        ];
        // 写入登录配置（独立选项卡）
        $loginSettings = [
            'login_bg' => '',
            'login_ad' => '',
            'captcha_state' => '10',
            'login_idle_timeout' => '60',
            'login_token_ttl_hours' => '24',
        ];
        ConfigApi::make('system')->set([
            'system' => $settings,
            'login' => $loginSettings,
        ]);
        $this->output->writeln('写入站点配置完成...');
        // 写入总后台权限角色
        $roleId = Db::name('admin_role')->insertGetId([
            'create_at' => $dateTime,
            'update_at' => $dateTime,
            'admin_id' => 0,
            'title' => '系统管理员',
            'is_system' => '20',
        ]);
        // 写入总后台管理员
        Db::name('admin')->save([
            'create_at' => $dateTime,
            'update_at' => $dateTime,
            'role_id' => $roleId,
            'admin_id' => 0,
            'username' => $this->site['username'],
            'password' => PasswdUtil::create($this->site['password']),
            'state' => '20',
            'is_system' => '20',
            'nickname' => '系统管理员',
            'avatar' => '',
        ]);
        $this->output->writeln('写入管理员数据完成...');
    }

    /**
     * 写入安装配置（.env、服务端口、插件记录）
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function writeConfig(): void
    {
        // 连接数据库
        Mysql::connect($this->getDbConfig());
        $database = $this->database;
        $redis = $this->redis;
        // 读取模板文件
        $envTplPath = base_path('/plugin/xbCode/command/install/data/env.tpl');
        $envPath = base_path(false) . '/.env';
        if (!file_exists($envTplPath)) {
            throw new Exception('安装配置文件模板不存在');
        }
        // 读取配置文件
        $envConfig = file_get_contents($envTplPath);
        // 缓存配置
        $cacheType = $redis['enabled'] ?? '10';
        $cacheType = $cacheType == '20' ? 'redis' : 'file';
        // 数据库类型（mysql / sqlite）
        $dbType = static::databaseType($database);
        $isSqlite = $dbType === 'sqlite';
        if ($isSqlite) {
            $database['database'] = static::resolveSqlitePath((string) $database['database']);
        }
        // 替换配置文件参数
        $str1 = [
            '{DB_TYPE}',
            '{HOSTNAME}',
            '{DATABASE}',
            '{USERNAME}',
            '{PASSWORD}',
            '{HOSTPORT}',
            '{PREFIX}',
            '{CACHE_TYPE}',
            '{REDIS_HOST}',
            '{REDIS_PORT}',
            '{REDIS_PASSWD}',
            '{REDIS_PREFIX}',
        ];
        $str2 = [
            $dbType,
            $isSqlite ? '' : ($database['host'] ?? ''),
            $database['database'],
            $isSqlite ? '' : ($database['username'] ?? ''),
            $isSqlite ? '' : ($database['password'] ?? ''),
            $isSqlite ? '' : ($database['port'] ?? ''),
            $database['prefix'],
            $cacheType,
            $redis['host'] ?? '127.0.0.1',
            $redis['port'] ?? '6379',
            $redis['password'] ?? '',
            $redis['prefix'] ?? 'xb_',
        ];
        $envConfig = str_replace($str1, $str2, $envConfig);
        // 写入配置文件
        file_put_contents($envPath, $envConfig);
        $this->output->writeln('写入 .env 配置文件完成...');
        // 重写项目根 composer.json 应用信息
        $this->writeComposerMeta();
        // 分配服务端口：以插件模板伪静态文件的端口为基准累加100
        $templateNginx = base_path('/plugin/xbCode/nginx.conf');
        $port = (int) (FrameUtil::xbGetNginxConf($templateNginx) ?: 39000) + 100;
        // 端口被占用时继续累加100，直到找到可用端口
        $attempts = 0;
        while (
            function_exists('socket_create')
            && $attempts < 100
            && !FrameUtil::checkedPort($port)
        ) {
            $port += 100;
            $attempts++;
        }
        // 写回根目录伪静态文件
        FrameUtil::updateServerPort($port);
        // 记录内网访问端口
        $this->serverPort = $port;
        $this->output->writeln("分配服务端口完成：{$port}");
        // 安装系统插件记录
        foreach (PluginsApi::SYSTEM_PLUGINS as $name => $title) {
            $plugin = PluginsApi::make()->get($name);
            // 安装系统插件记录
            PluginsApi::make()->install($name, $plugin, '20');
            // 启用插件状态
            PluginsApi::make()->state($name, '20');
        }
        $this->output->writeln('安装系统插件记录完成...');
        // 刷新插件缓存
        PluginsApi::make()->getCache(true);
        // 补装系统插件的定时任务（安装阶段 xbCrontab 尚未启用，各插件任务会被跳过）
        if (class_exists('plugin\xbCrontab\api\CrontabApi') && Mysql::hasTable('crontab')) {
            foreach (array_keys(PluginsApi::SYSTEM_PLUGINS) as $name) {
                CrontabApi::make()->install($name);
            }
            $this->output->writeln('安装系统插件定时任务完成...');
        }
        // 刷新配置缓存
        ConfigApi::make('')->getCache(true);
        // 重新平滑启动框架
        FrameUtil::delayReload(2);
    }

    /**
     * 写入项目根 composer.json 应用信息
     *
     * 以安装模板 composer.tpl 为数据源，仅更新根 composer.json 中
     * name/version/type/keywords/homepage/license/description/authors/support
     * 这些应用信息字段，其余 require/autoload 等配置保持原样；
     * 单文件（phar）部署时根目录只读，无需写入文件。
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function writeComposerMeta(): void
    {
        // 单文件部署不写入文件
        if (is_phar()) {
            $this->output->writeln('单文件部署模式，跳过写入 composer.json 应用信息');
            return;
        }
        $tplPath = base_path('/plugin/xbCode/command/install/data/composer.tpl');
        if (!is_file($tplPath)) {
            throw new Exception('安装配置模板 composer.tpl 不存在');
        }
        $tpl = json_decode((string) file_get_contents($tplPath), true);
        if (!is_array($tpl)) {
            throw new Exception('安装配置模板 composer.tpl 解析失败');
        }
        $path = base_path(false) . '/composer.json';
        if (!is_file($path)) {
            throw new Exception('composer.json 文件不存在');
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            throw new Exception('composer.json 解析失败');
        }
        // 按约定顺序取模板中的应用信息字段，version 缺省为 1.0.0
        $metaKeys = ['name', 'version', 'type', 'keywords', 'homepage', 'license', 'description', 'authors', 'support'];
        $meta = [];
        foreach ($metaKeys as $key) {
            if ($key === 'version') {
                $version = trim((string) ($tpl['version'] ?? ''));
                $meta[$key] = $version !== '' ? $version : '1.0.0';
            } elseif (array_key_exists($key, $tpl)) {
                $meta[$key] = $tpl[$key];
            }
        }
        // 应用信息块在前，其余配置按原顺序保留
        $result = $meta + $data;
        $json = json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        file_put_contents($path, $json);
        $this->output->writeln('写入 composer.json 应用信息完成...');
    }

    /**
     * 获取安装完成信息（对应安装控制器 complete）
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function getCompleteInfo(): array
    {
        // 获取后台地址
        $adminUrl = FrameUtil::getBackendUrl();
        if (!str_starts_with($adminUrl, '/')) {
            $adminUrl = "/{$adminUrl}";
        }
        if (!str_ends_with($adminUrl, '/')) {
            $adminUrl = "{$adminUrl}/";
        }
        // 提示消息词
        $message = '应用安装成功，以下是安装相关信息';
        // 返回成功
        return [
            'message' => $message,
            'admin_url' => $adminUrl,
        ];
    }

    /**
     * 获取分配的服务端口（内网访问端口）
     * @return int
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function getServerPort(): int
    {
        return $this->serverPort;
    }

    /**
     * 获取数据库连接配置（使用 think-orm 原生键名）
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function getDbConfig(): array
    {
        if (static::databaseType($this->database) === 'sqlite') {
            // 按 think\db\connector\Sqlite 驱动约定：type=sqlite + database 绝对路径，驱动自动拼出 sqlite:{database} DSN
            $path = static::resolveSqlitePath((string) ($this->database['database'] ?? ''));
            return [
                'type' => 'sqlite',
                'database' => $path,
                'prefix' => ($this->database['prefix'] ?? '') ?: 'xb_',
                'params' => [
                    \PDO::ATTR_TIMEOUT => 5,
                ],
                'break_reconnect' => true,
                'trigger_sql' => false,
                'query' => \plugin\xbCode\base\BaseQuery::class,
            ];
        }
        return [
            'type' => $this->database['type'] ?? 'mysql',
            'hostname' => $this->database['host'],
            'hostport' => (string) $this->database['port'],
            'database' => $this->database['database'],
            'username' => $this->database['username'],
            'password' => $this->database['password'],
            'charset' => 'utf8mb4',
            'prefix' => $this->database['prefix'],
        ];
    }
}
