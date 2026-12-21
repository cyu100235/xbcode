## 语言（硬约束）

- 与本项目相关的所有输出一律使用中文：返回给用户的信息、状态描述、解释说明、提问与选项、代码注释、提交说明、文档内容。技术标识（类名、函数名、配置键、命令、错误原文）保持原样，不翻译。

## 修改范围（硬约束）

- **只允许改 `plugin/` 下的代码**。项目根目录的 `config/`、`app/`、`support/`、`public/`、`nginx.conf`、`.env` 等属于框架与项目骨架（随官方模板升级），**不得改动**。
- 需要调整框架配置或增加启动逻辑时，用插件自身能力注入：
  - 启动期覆盖配置 → `bootstrap/` 下实现 + `data/` 下放覆盖片段，用 `Config::load($dir, $excludes)` 合并（只需声明要覆盖的字段）。
  - 参考已实现的 [CacheIsolation](file:///d:/dev/project/device-management/plugin/xbCode/bootstrap/CacheIsolation.php)（按实例端口隔离缓存键，覆盖片段放在 `data/cache-isolation`）。
- 覆盖片段目录必须含 `app.php`（框架 `Config::loadFromDir` 的扫描前提；多级目录下还需 `enable` 为真），根级覆盖时用 exclude 跳过 `app`，避免覆盖项目自身的 `app` 配置。
- 可早于 bootstrap 执行的注入点：插件 `config/autoload.php` 的 `files`（`support/bootstrap.php` 会在所有 bootstrap 类之前 include），适合「必须先于连接创建」的配置改写。
- 新增插件时 `config/redis.php` 必须带 `'prefix' => FrameUtil::cacheNamespace()`（新建插件模板 `data/plugin/config/redis.tpl` 已含），否则该插件的 `redis.plugin.<插件名>.default` 连接会绕过按端口的环境隔离。

## 核心插件边界（硬约束）

核心插件仅 `xbCode`、`xbCrontab`、`xbDeveloper`、`xbUpload` 四个，属于平台基座。**禁止业务插件把业务代码写进核心插件**：

- 依赖方向单向：业务插件可 `use plugin\xbCode\...`，核心插件不得出现业务插件的标识、命名空间、路由、表名、配置分组或业务语义（含注释与示例，示例统一用 `{插件标识}` 占位）。
- 扩展走声明式：业务插件在自身 `config/xbcode.php` 声明 `toolbar` / `workbench` / `components` / `todo` / `todo_quiet` / `redirect` / `home` / `icons`，核心只做通用汇总。
- 注入走监听注册：跨插件行为由使用方在自己的 `bootstrap/` 或 `config/middleware.php` 注册；中间件可用框架原生 `plugin.<插件>.<模块>` 键为其他插件挂载（如用户插件用 `'plugin.xbUpload.api'` 为储存插件挂载用户端鉴权）。
- 跨插件调用走 `BaseBridge`：插件之间互相调用功能、业务代码或类时，必须先在自身插件内继承 [BaseBridge](file:///d:/coder/device-management/plugin/xbCode/base/BaseBridge.php)，声明目标插件标识（`pluginName()`）与目标类名（`targetClass()`，用 `::class`）并自行实现功能桥接类，由基类统一判断目标插件是否已安装 / 已启用 / 目标类是否存在；**不允许**直接调用目标插件类（含 `new`、静态调用、`use` 后直接访问等），目标插件可能未安装时在子类 `targetClass()` 的 PHPDoc 中加 `@disregard`。
- 可选能力插件（字典 `xbDict`、SaaS `xbSaas` 等）允许保留 `class_exists` / `installed()` 形式的集成守卫，但不得承载业务逻辑。
- 发现侵入时把逻辑搬回业务插件，不要在核心保留 `class_exists` 之类的业务兜底逻辑。
- 注释 / 示例 / 脚手架模板同样算侵入：业务插件名、业务路由、业务字段名一律换成 `{插件标识}`、`xbDemo`、`${uniq}` 等占位。
- 自检：在项目根目录执行 `Get-ChildItem -Path plugin\xbCode,plugin\xbCrontab,plugin\xbDeveloper,plugin\xbUpload -Recurse -File -Include *.php,*.vue,*.tpl,*.md | Where-Object { $_.FullName -notmatch '\\public\\|\\data\\amis-' } | Select-String -Pattern 'xb(Device|User|Invoice|Withdraw|Movie|AppVersion|UserRealName|DevDoc|Vip|Order)\b'`，结果应为空（`xbDict` / `xbSaas` 守卫除外）。详见项目根目录 `AGENTS.md` 的「核心插件边界」。

## 禁止修改核心插件（硬约束）

修改插件代码时，**禁止**修改 `plugin/xbCode`、`plugin/xbCrontab`、`plugin/xbDeveloper`、`plugin/xbUpload` 这四个核心插件的代码：

- 每个插件应在自身目录内实现自己的功能，**禁止跨插件实现功能**——不得把自身业务代码写进核心插件，也不得通过修改其他插件的代码来实现本插件的功能。
- **优先复用核心插件能力**：实现功能前先检索核心插件是否已有可复用的接口、枚举及相关代码（如工具类、通用方法、现有枚举等），有则直接复用，不要重复实现；只有核心插件没有可复用的代码时，才在自身插件目录内实现。
- 对核心的扩展一律通过上一节的声明式扩展点与注册机制完成；现有扩展点无法满足时，优先在本插件内实现（`config/`、`bootstrap/`、中间件、插槽等），确需改动核心时先与用户确认。

## 接口开发规范（缓存、性能、安全；硬约束）

所有插件 `api/` 模块下的接口（供控制器、客户端或其他插件调用的业务类方法，含核心插件自身接口）编写时必须同时满足缓存、性能、安全与并发要求：

- **必须按场景加缓存**：热点读、配置 / 字典 / 版本记录 / 开关、列表聚合、统计结果等必须走缓存（优先 `Cache::`，键名按 `xb_{插件}:{模块}:{业务}:{标识}` 规范并遵循缓存隔离的端口命名空间）；写操作（增删改、状态流转、配置变更）完成后必须同步清理或刷新对应缓存，避免脏数据与缓存雪崩（过期时间加随机抖动，必要时防击穿回源）。权限相关结果（菜单、字段、可见范围）的缓存键必须带上用户 / 角色 / 权限维度，禁止把不同权限的结果混用；禁止缓存密码、token、明文手机号等敏感数据。
- **尽可能使用内存 / 缓存，不要将 CPU 跑满**：禁止在请求热路径做全表扫描、循环查库（N+1）、重复计算、逐条查询与大数组全量加载；能用一次批量查询（`whereIn` / `group`）或请求内静态复用解决的不要拆多次；同请求重复取数用静态变量或缓存复用；重计算（排名、统计聚合、批量编解码、加密、正则等）必须缓存结果或异步化；大结果集必须分页 / 限制数量，避免单请求占用大量内存与 CPU。
- **必须评估安全**：参数必填与类型校验、归属与权限校验（防水平 / 垂直越权）、排序与字段白名单（防空注入 / 任意列）、输出字段最小化与敏感信息脱敏；免登录接口须明确鉴权边界并在控制器 `$noLogin` 中登记；不信任客户端传入的 ID、路径、分页与数量。
- **必须评估抗并发与大流量**：写热点（计数、库存、状态流转、幂等提交）使用事务、唯一索引、原子操作或锁，防止重复提交、超卖与脏覆盖；热门读接口做好缓存击穿 / 穿透保护，必要时加限流、防重与降级；接口需在注释中说明所采用的缓存策略、并发控制与限流 / 降级方案。

详见项目根目录 `AGENTS.md` 的同名章节。

## 调试产物与验证

- 调试产物（截图、日志等）统一存放在项目根目录下的 `runtime` 目录中自行新建的子目录内，不要散落在其他位置。
- 测试 amis schema 规则时，先复制一份 `plugin/xbCode/data/amis-6.13.0` 到项目根目录下的 `runtime` 目录下再改，不要直接改动原目录。
- 调试时生成的测试文件、截图文件，在调试完成后必须清理掉（删除 `runtime` 下产生的临时调试产物及项目内临时的测试脚本/文件）。
- 每次实现任务完成后，必须自行调试并验证，确保功能达到要求后才算完成，不必等用户提示。

## 版本号（plugin/ 下所有插件）

修改 `plugin/` 下任意插件（含业务插件；核心四件套按「禁止修改核心插件」本不应改动）时，**必须递增该插件自己的版本号**，但仅限「该插件上一次改动已经提交到 Git」的情况：

- 判定方法：动手改代码之前，先对该插件目录执行 `git status --porcelain plugin/{插件标识}`。
  - 输出为空 → 该插件改动都已提交，本次属于新一批改动，**递增一次**版本号，之后本次提交前的所有继续修改都不再累增。
  - 输出非空 → 该插件存在未提交变动，说明本次是同一批未提交改动的连续调整，**版本号保持不变**，不要改一次加一次。
- 插件按目录粒度各自独立判断，互不影响：某个插件有未提交变动只影响它自己，其它已提交的插件下次修改时仍需递增。
- 换句话说，同一批未提交改动无论修改多少次，版本号只在首次递增一次，等提交后才允许在下一次修改时再递增。
- 版本号唯一来源：`plugin/{插件标识}/plugins.json` 的 `version`（后台插件列表、`xb-plugin:update` 命令、更新 SQL 读取都用它）。
- 按 `X.Y.Z` 三段纯数字递增，不要 `v` 前缀、不要 `-beta` / `-rc` 后缀（[PluginValidate](file:///d:/coder/device-management/plugin/xbCode/app/validate/PluginValidate.php) 限制 2-10 字符，更新 SQL 也直接以版本号命名）：
  - **X 主版本号**：有破坏性更新或重大架构调整时递增，Y、Z 归零
  - **Y 次版本号**：新增向下兼容功能时递增，Z 归零
  - **Z 修订号**：修复问题或小优化时递增
- 需要改数据库结构时，同步新增 `plugin/{插件标识}/update/<新版本号>.sql`（如 `update/1.2.1.sql`）：[UpdateTrait](file:///d:/coder/device-management/plugin/xbCode/base/plugin/UpdateTrait.php) 按当前 `plugins.json` 的 `version` 读取同名 SQL，文件名与版本号不一致则该脚本不会执行。不涉及数据库则不必建空文件。
- 递增版本号后执行 `php webman xb-plugin:update <name>` 完成升级：这一步才会执行新版本 SQL，并把 `plugins.json` 里的新版本写回 `xb_plugins` 记录、刷新插件缓存；只改了 PHP / 前端代码也建议执行一次，避免后台插件列表显示旧版本。
- 提交说明按 `build: 升级<插件名>版本至<x.y.z>` 记录。

## 插件创建 / 安装 / 卸载

相关命令类位于 `plugin/xbDeveloper/command/`，统一通过项目根目录的 webman 控制台执行（`php webman <命令>`）。

### 创建插件 PluginCreate

- 命令：`php webman xb-plugin:create`
- 参数选项：
  - `--title` 插件标题（2-20 字）
  - `--name` 插件标识（2-20 字，字母开头，仅字母+数字）
  - `--author` 开发者名称（2-10 字符）
  - `--desc` 一句话描述（3-35 字）
  - `--gradient` 是否生成渐变色预览图，`y`/`n`，默认 `n`
- 未传的选项会转为交互式询问；全部参数齐全时为快速创建，不再二次确认。
- 校验逻辑在 [PluginsCreate.php](file:///d:/dev/project/nas-torrent/plugin/xbDeveloper/api/PluginsCreate.php)：`validate()` 校验字段与长度（可带 `xb` 前缀，校验前会先去掉首个 `xb`），`create()` 按 `plugin/xbDeveloper/data/plugin/` 下的 `.tpl` 模板生成插件骨架（目录、config、控制器、视图、`plugins.json`、`install.sql` 等），并生成 `preview.svg` 预览图、刷新插件缓存。
- 若 `plugin/{name}` 目录已存在会直接报错，不要重复创建。
- 生成的文件含模板占位符 `{PLUGIN_TITLE}`、`{PLUGIN_NAME}`、`{PLUGIN_DESC}`、`{PLUGIN_AUTHOR}`，创建时自动替换。
- 模板缺失时 `validateTpl()` 会列出缺失的 `.tpl` 路径，先补齐模板再创建。

### 安装插件 PluginInstall

- 命令：`php webman xb-plugin:install <name>`
- 复用 xbCode 后台安装流程 [PluginsInstallApi.php](file:///d:/dev/project/nas-torrent/plugin/xbCode/api/PluginsInstallApi.php)，按 `steps()` 依次执行 `preChecked` → `install` → `finish`，每步结束后刷新插件缓存。
- 已安装的插件会直接报错并提示改用 `xb-plugin:update`。
- 插件必须存在 `api/Install.php`，否则抛出“插件脚本文件不存在”。

### 卸载插件 PluginUnInstall

- 命令：`php webman xb-plugin:uninstall <name>`
- 复用 xbCode 后台卸载流程 [PluginsUninstallApi.php](file:///d:/dev/project/nas-torrent/plugin/xbCode/api/PluginsUninstallApi.php)，按 `steps()` 依次执行 `uninstall` → `finish`。
- 未安装的插件会直接报错，不会执行任何卸载脚本。

### 更新插件 PluginUpdate

- 命令：`php webman xb-plugin:update <name>`
- 复用 [PluginsUpdate.php](file:///d:/dev/project/nas-torrent/plugin/xbDeveloper/api/PluginsUpdate.php)（继承 xbCode `PluginsBaseApi`），按 `steps()` 依次执行 `update` → `finish`：`update` 调用插件 `api/Install.php` 的 `updateBefore` / `update` / `updateAfter`；`finish` 刷新插件记录（保留原启用状态）并刷新缓存。
- 未安装的插件会直接报错并提示先执行安装命令。
