<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDict\api;

use Throwable;
use ReflectionClass;
use support\think\Cache;
use plugin\xbDict\app\model\Dict;
use plugin\xbDict\event\DictEvent;
use plugin\xbCode\api\Mysql;
use plugin\xbCode\base\BaseEnum;
use plugin\xbCode\app\model\Plugins;

/**
 * 数据字典接口类
 *
 * 字典数据来源为各插件 enum / app/enum 目录下的枚举类：
 * - label：枚举类注释的第一行
 * - class_namespace：枚举类命名空间（不含前导反斜杠）
 * - plugin_name：枚举类所在插件目录名
 * - dict_data：枚举常量组成的键值对（value => label）
 *
 * 枚举类取值（BaseEnum）优先读取本插件的字典数据，未取到字典时回退枚举常量。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class DictApi
{
    /**
     * 字典缓存键前缀
     * @var string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public const CACHE_PREFIX = 'xb_dict_enum_';

    /**
     * 字典所属插件选项缓存键
     * @var string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected const PLUGIN_OPTIONS_CACHE_KEY = 'xb_dict_enum_plugin_options';

    /**
     * 插件选项缓存时长（秒）：字典同步 / 保存后主动清理
     * @var int
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected const PLUGIN_OPTIONS_CACHE_TTL = 60;

    /**
     * 数据表是否存在的检测结果
     * @var bool|null
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static ?bool $tableExists = null;

    /**
     * 数据表检测时间（表不存在时允许重试，避免插件安装后长期读到旧结果）
     * @var int
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static int $tableCheckedAt = 0;

    /**
     * 实例化
     * @return static
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function make(): static
    {
        return new static;
    }

    /**
     * 安装动作实例（插件安装/卸载流程使用）
     * @return static
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function installAction(): static
    {
        return new static;
    }

    /**
     * 获取字典所属插件选项
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function pluginOptions(): array
    {
        try {
            $cached = Cache::get(self::PLUGIN_OPTIONS_CACHE_KEY);
            if (is_array($cached)) {
                return $cached;
            }
        } catch (Throwable $e) {
            // 缓存不可用时直接回源数据库
        }
        if (!static::tableReady()) {
            return [];
        }
        try {
            $names = Dict::order('plugin_name asc')->group('plugin_name')->column('plugin_name');
        } catch (Throwable) {
            return [];
        }
        $options = [];
        foreach ($names as $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            // 展示插件标题，取不到时回退插件标识
            $title = static::pluginTitle($name);
            $options[] = [
                'label' => $title !== '' ? $title : $name,
                'value' => $name,
            ];
        }
        try {
            Cache::set(self::PLUGIN_OPTIONS_CACHE_KEY, $options, self::PLUGIN_OPTIONS_CACHE_TTL);
        } catch (Throwable $e) {
            // 缓存写入失败不影响本次返回
        }
        return $options;
    }

    /**
     * 清理字典插件选项缓存
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function clearPluginOptionsCache(): void
    {
        try {
            Cache::delete(self::PLUGIN_OPTIONS_CACHE_KEY);
        } catch (Throwable $e) {
            // 缓存不可用时等待自然过期
        }
    }

    /**
     * 读取插件标题
     * @param string $name 插件标识
     * @return string 取不到时返回空字符串
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function pluginTitle(string $name): string
    {
        $file = base_path() . "/plugin/{$name}/plugins.json";
        if (!is_file($file)) {
            return '';
        }
        $json = json_decode((string) file_get_contents($file), true);
        return trim((string) ($json['title'] ?? ''));
    }

    /**
     * 获取枚举类的字典数据（value => label）
     * @param string $class 枚举类命名空间
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function data(string $class): array
    {
        $class = ltrim(trim($class), '\\');
        if ($class === '' || !static::tableReady()) {
            return [];
        }
        $key = static::cacheKey($class);
        try {
            $cache = Cache::get($key);
            if (is_array($cache)) {
                return $cache;
            }
        } catch (Throwable) {
            // 缓存不可用时直接回源数据库
        }
        try {
            $value = Dict::where('class_namespace', $class)->value('dict_data');
        } catch (Throwable) {
            return [];
        }
        $data = static::decode($value);
        try {
            Cache::set($key, $data);
        } catch (Throwable) {
            // 缓存写入失败不影响字典读取
        }
        return $data;
    }

    /**
     * 同步指定插件的字典数据
     *
     * 重建规则（整条跳过策略）：
     * - 记录已存在、快照非空，且当前字典数据与快照不一致：视为管理员修改过，整条跳过不动；
     * - 其余情况（新增、未修改、或历史数据无快照）：以枚举类数据为准写入，并同步刷新快照。
     * 历史数据无快照时先按「已存在值优先」合并，合并结果与枚举不同则随即被判定为已修改并冻结，
     * 宁可漏更新也不覆盖管理员数据。
     * @param string $plugin 插件标识
     * @return array{synced: string[], skipped: string[]} 已同步与被跳过的枚举类命名空间
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function install(string $plugin = ''): array
    {
        $plugin = trim($plugin);
        if ($plugin === '' || !static::tableReady()) {
            return ['synced' => [], 'skipped' => []];
        }
        $rows = $this->scan($plugin);
        // 记录旧数据，便于清理已移除的枚举类与缓存
        $oldNames = Dict::where('plugin_name', $plugin)->column('class_namespace');
        // 扫描到的全部枚举类（含被跳过的），已移除枚举类的判定以此为准
        $scanned = array_column($rows, 'class_namespace');
        $synced = [];
        $skipped = [];
        $savedRows = [];
        // 待清理的已移除枚举类
        $remove = array_values(array_diff($oldNames, $scanned));
        $adminId = (int) (request()?->uid ?? 0);
        // 字典同步前事件
        DictEvent::dispatch(DictEvent::BEFORE_SYNC, [
            'admin_id' => $adminId,
            'plugin' => $plugin,
            'id' => 0,
            'before' => [],
            'data' => $rows,
            'removed' => $remove,
        ]);
        foreach ($rows as $row) {
            $model = Dict::where('class_namespace', $row['class_namespace'])->find();
            if (!$model) {
                $model = new Dict;
            }
            $latest = $row['dict_data'];
            $source = static::decode($model->getData('source_data'));
            $current = static::decode($model->getData('dict_data'));
            // 已有快照且当前值与快照不一致：管理员修改过，整条跳过
            if ($model->id && $source && $current !== $source) {
                $skipped[] = $row['class_namespace'];
                continue;
            }
            // 历史数据无快照时按「已存在值优先」合并，避免升级即覆盖管理员数据
            if ($source) {
                $dict = $latest;
            } else {
                $dict = [];
                foreach ($latest as $value => $label) {
                    $dict[$value] = isset($current[$value]) && $current[$value] !== '' ? $current[$value] : $label;
                }
            }
            $model->save([
                'label' => $row['label'],
                'class_namespace' => $row['class_namespace'],
                'plugin_name' => $plugin,
                'dict_data' => static::encode($dict),
                'source_data' => static::encode($latest),
            ]);
            $synced[] = $row['class_namespace'];
            $savedRows[] = $model->toArray();
        }
        // 清理该插件下已不存在的枚举类
        if ($remove) {
            Dict::whereIn('class_namespace', $remove)->delete();
        }
        // 失效缓存
        foreach (array_unique(array_merge($oldNames, $scanned)) as $name) {
            static::forget($name);
        }
        static::clearPluginOptionsCache();
        // 字典同步后事件
        DictEvent::dispatch(DictEvent::AFTER_SYNC, [
            'admin_id' => $adminId,
            'plugin' => $plugin,
            'id' => 0,
            'before' => [],
            'after' => $savedRows,
            'data' => $savedRows,
            'removed' => $remove,
            'synced' => $synced,
            'skipped' => $skipped,
        ]);
        return ['synced' => $synced, 'skipped' => $skipped];
    }

    /**
     * 同步单条字典
     *
     * 重新解析该字典记录对应的枚举类文件，以枚举类当前数据覆盖字典数据，
     * 并同步刷新快照——即管理员主动点击「同步」后，该字典解除冻结、恢复跟随枚举。
     * @param int $id 字典记录ID
     * @return array 同步后的字典数据（value => label），未找到枚举类时返回空数组
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function syncOne(int $id): array
    {
        if ($id <= 0 || !static::tableReady()) {
            return [];
        }
        $model = Dict::where('id', $id)->find();
        if (!$model) {
            return [];
        }
        $class = (string) $model->class_namespace;
        $plugin = (string) $model->plugin_name;
        if ($class === '' || $plugin === '') {
            return [];
        }
        // 按命名空间末段类名定位枚举类文件
        $name = basename(str_replace('\\', '/', $class));
        $files = [
            base_path() . "/plugin/{$plugin}/enum/{$name}.php",
            base_path() . "/plugin/{$plugin}/app/enum/{$name}.php",
        ];
        foreach ($files as $file) {
            if (!is_file($file)) {
                continue;
            }
            $row = $this->parse($file);
            if (!$row || $row['class_namespace'] !== $class) {
                continue;
            }
            $dict = static::encode($row['dict_data']);
            $data = [
                'label' => $row['label'],
                'dict_data' => $dict,
                // 同步快照，解除该字典的冻结状态
                'source_data' => $dict,
            ];
            $adminId = (int) (request()?->uid ?? 0);
            $before = $model->toArray();
            // 字典同步前事件
            DictEvent::dispatch(DictEvent::BEFORE_SYNC, [
                'admin_id' => $adminId,
                'plugin' => $plugin,
                'id' => (int) $model['id'],
                'before' => $before,
                'data' => $data,
                'removed' => [],
            ]);
            $model->save($data);
            static::forget($class);
            static::clearPluginOptionsCache();
            // 字典同步后事件
            DictEvent::dispatch(DictEvent::AFTER_SYNC, [
                'admin_id' => $adminId,
                'plugin' => $plugin,
                'id' => (int) $model['id'],
                'before' => $before,
                'after' => $model->toArray(),
                'data' => [$model->toArray()],
                'removed' => [],
                'synced' => [$class],
                'skipped' => [],
            ]);
            return $row['dict_data'];
        }
        return [];
    }

    /**
     * 清理指定插件的字典数据
     * @param string $plugin 插件标识
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function uninstall(string $plugin = ''): void
    {
        $plugin = trim($plugin);
        if ($plugin === '' || !static::tableReady()) {
            return;
        }
        $rows = Dict::where('plugin_name', $plugin)->select()->toArray();
        $names = array_column($rows, 'class_namespace');
        if ($rows) {
            $adminId = (int) (request()?->uid ?? 0);
            // 字典清理前事件
            DictEvent::dispatch(DictEvent::BEFORE_UNINSTALL, [
                'admin_id' => $adminId,
                'plugin' => $plugin,
                'data' => $rows,
            ]);
            Dict::where('plugin_name', $plugin)->delete();
            // 字典清理后事件
            DictEvent::dispatch(DictEvent::AFTER_UNINSTALL, [
                'admin_id' => $adminId,
                'plugin' => $plugin,
                'data' => $rows,
            ]);
        }
        foreach ($names as $name) {
            static::forget($name);
        }
        static::clearPluginOptionsCache();
    }

    /**
     * 同步全部插件的字典数据
     *
     * 仅扫描已安装且已启用的插件（与菜单重建口径一致），已修改的字典按整条跳过策略处理。
     * @return array 各插件同步结果，键为插件标识，值为 {synced: string[], skipped: string[]}
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function syncAll(): array
    {
        if (!static::tableReady()) {
            return [];
        }
        $plugins = $this->allowPlugins();
        $result = [];
        foreach ($plugins as $plugin) {
            $result[$plugin] = $this->install($plugin);
        }
        // 清理未安装/未启用插件、以及插件目录已被删除的字典数据
        $staleRows = Dict::whereNotIn('plugin_name', $plugins)->select()->toArray();
        if ($staleRows) {
            $adminId = (int) (request()?->uid ?? 0);
            // 按插件分组，逐插件派发清理事件
            $grouped = [];
            foreach ($staleRows as $row) {
                $grouped[(string) $row['plugin_name']][] = $row;
            }
            foreach ($grouped as $stalePlugin => $rows) {
                DictEvent::dispatch(DictEvent::BEFORE_UNINSTALL, [
                    'admin_id' => $adminId,
                    'plugin' => (string) $stalePlugin,
                    'data' => $rows,
                ]);
            }
            Dict::whereNotIn('plugin_name', $plugins)->delete();
            foreach ($grouped as $stalePlugin => $rows) {
                DictEvent::dispatch(DictEvent::AFTER_UNINSTALL, [
                    'admin_id' => $adminId,
                    'plugin' => (string) $stalePlugin,
                    'data' => $rows,
                ]);
            }
            foreach ($staleRows as $row) {
                static::forget((string) $row['class_namespace']);
            }
        }
        static::clearPluginOptionsCache();
        return $result;
    }

    /**
     * 获取可同步的插件标识：已安装且已启用
     *
     * 以 xb_plugins 记录为准（有记录即已安装，state=20 为已启用），
     * 并限定本地存在插件目录，避免记录残留导致扫描失败。
     * @return string[]
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function allowPlugins(): array
    {
        try {
            $names = Plugins::where('state', '20')->column('name') ?: [];
        } catch (Throwable) {
            return [];
        }
        $plugins = [];
        foreach ($names as $name) {
            $name = trim((string) $name);
            if ($name !== '' && is_dir(base_path() . "/plugin/{$name}")) {
                $plugins[] = $name;
            }
        }
        return $plugins;
    }

    /**
     * 编码字典数据为 JSON 对象字符串
     *
     * 强制以对象形式存储，避免 0、1、2 这类连续数字键被编码成 JSON 数组。
     * @param array $dict 字典数据（value => label）
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function encode(array $dict): string
    {
        return json_encode((object) $dict, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * 保存后台修改的字典数据
     *
     * 只写字典数据、不动快照：保存后当前值与快照不同，即视为管理员修改过，
     * 后续重建会整条跳过，直到管理员主动点「同步」。
     * @param int $id 字典记录ID
     * @param array $rows 字典数据行：[['value' => '', 'label' => ''], ...]
     * @return array 保存后的字典数据（value => label）
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function save(int $id, array $rows): array
    {
        $model = $id > 0 ? Dict::where('id', $id)->find() : null;
        if (!$model) {
            return [];
        }
        $dict = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $value = trim((string) ($row['value'] ?? ''));
            $label = trim((string) ($row['label'] ?? ''));
            if ($value === '' || $label === '') {
                continue;
            }
            $dict[$value] = $label;
        }
        if (empty($dict)) {
            return [];
        }
        $adminId = (int) (request()?->uid ?? 0);
        $before = $model->toArray();
        // 字典数据保存前事件
        DictEvent::dispatch(DictEvent::BEFORE_SAVE, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'before' => $before,
            'data' => $rows,
        ]);
        $model->save([
            'dict_data' => static::encode($dict),
        ]);
        static::forget((string) $model->class_namespace);
        static::clearPluginOptionsCache();
        // 字典数据保存后事件
        DictEvent::dispatch(DictEvent::AFTER_SAVE, [
            'admin_id' => $adminId,
            'id' => (int) $model['id'],
            'before' => $before,
            'after' => $model->toArray(),
        ]);
        return $dict;
    }

    /**
     * 扫描插件的枚举类
     * @param string $plugin 插件标识
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function scan(string $plugin): array
    {
        $base = base_path() . "/plugin/{$plugin}";
        $rows = [];
        foreach (['/enum', '/app/enum'] as $dir) {
            $path = $base . $dir;
            if (!is_dir($path)) {
                continue;
            }
            $files = xb_glob($path . '/*.php') ?: [];
            foreach ($files as $file) {
                $row = $this->parse($file);
                if ($row) {
                    $rows[] = $row;
                }
            }
        }
        return $rows;
    }

    /**
     * 解析单个枚举类文件
     * @param string $file 文件路径
     * @return array|null
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function parse(string $file): ?array
    {
        $content = (string) file_get_contents($file);
        if (!preg_match('/namespace\s+([^;]+);/i', $content, $nsMatch)) {
            return null;
        }
        if (!preg_match('/(?:abstract\s+|final\s+)?class\s+([A-Za-z0-9_]+)/i', $content, $classMatch)) {
            return null;
        }
        $namespace = trim($nsMatch[1]);
        $class = trim($classMatch[1]);
        if ($namespace === '' || $class === '') {
            return null;
        }
        $className = "{$namespace}\\{$class}";
        try {
            if (!class_exists($className)) {
                require_once $file;
            }
            if (!class_exists($className, false)) {
                return null;
            }
            $reflect = new ReflectionClass($className);
            if ($reflect->isAbstract() || !$reflect->isSubclassOf(BaseEnum::class)) {
                return null;
            }
        } catch (Throwable) {
            return null;
        }
        // 字典名称取类注释第一行
        $label = $this->docTitle((string) $reflect->getDocComment());
        if ($label === '') {
            return null;
        }
        // 字典数据：value => label
        $dict = [];
        try {
            foreach ($reflect->getConstants() as $constant) {
                if (!is_array($constant) || !isset($constant['label'], $constant['value'])) {
                    continue;
                }
                // 仅收录标量值，复杂结构无法作为字典键
                if (!is_scalar($constant['value']) || !is_scalar($constant['label'])) {
                    continue;
                }
                $value = trim((string) $constant['value']);
                if ($value === '') {
                    continue;
                }
                $dict[$value] = (string) $constant['label'];
            }
        } catch (Throwable) {
            return null;
        }
        if (empty($dict)) {
            return null;
        }
        return [
            'label' => $label,
            'class_namespace' => $className,
            'dict_data' => $dict,
        ];
    }

    /**
     * 取类注释的第一行有效文本
     * @param string $doc 类注释
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function docTitle(string $doc): string
    {
        if ($doc === '') {
            return '';
        }
        $lines = preg_split('/\r\n|\r|\n/', $doc) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            $line = trim($line, "/* \t");
            if ($line === '' || str_starts_with($line, '@')) {
                continue;
            }
            return $line;
        }
        return '';
    }

    /**
     * 解析字典数据（JSON 对象字符串）
     * @param mixed $value
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function decode(mixed $value): array
    {
        if (is_array($value)) {
            $data = $value;
        } elseif (is_string($value) && $value !== '') {
            $data = json_decode($value, true);
        } else {
            $data = [];
        }
        if (!is_array($data)) {
            return [];
        }
        $dict = [];
        foreach ($data as $key => $label) {
            $key = trim((string) $key);
            if ($key === '') {
                continue;
            }
            $dict[$key] = (string) $label;
        }
        return $dict;
    }

    /**
     * 获取字典缓存键
     * @param string $class 枚举类命名空间
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function cacheKey(string $class): string
    {
        return static::CACHE_PREFIX . md5(ltrim($class, '\\'));
    }

    /**
     * 失效指定枚举类的字典缓存
     * @param string $class 枚举类命名空间
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function forget(string $class): void
    {
        $class = ltrim(trim($class), '\\');
        if ($class === '') {
            return;
        }
        try {
            Cache::delete(static::cacheKey($class));
        } catch (Throwable) {
            // 缓存不可用时忽略
        }
    }

    /**
     * 检测字典数据表是否可用
     * @return bool
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected static function tableReady(): bool
    {
        $now = time();
        // 表不存在时每 10 秒重试一次，避免插件安装后长期读到旧结果
        if (static::$tableExists === true) {
            return true;
        }
        if (static::$tableExists === false && $now - static::$tableCheckedAt < 10) {
            return false;
        }
        static::$tableCheckedAt = $now;
        try {
            static::$tableExists = Mysql::hasTable('dict');
        } catch (Throwable) {
            static::$tableExists = false;
        }
        return static::$tableExists;
    }
}
