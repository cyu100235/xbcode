# 数据字典（xbDict）

将各插件的枚举类集中为可维护的字典数据，并在后台提供字典列表与显示名称修改。

## 数据来源

字典数据来自 `plugin/*/enum`、`plugin/*/app/enum` 目录下继承 `plugin\xbCode\base\BaseEnum` 的枚举类：

| 字段 | 来源 |
| --- | --- |
| `label` | 枚举类注释的第一行（如 `设备认领状态`） |
| `class_namespace` | 枚举类命名空间（不含前导反斜杠，如 `plugin\xbDevice\enum\ClaimStateEnum`） |
| `plugin_name` | 枚举类所在插件目录名（如 `xbDevice`） |
| `dict_data` | 枚举常量组成的键值对（枚举 `value` => 枚举 `label`） |

## 何时同步

- 安装本插件：扫描 `plugin` 下所有插件并全量写入；
- 其他插件安装（`xbCode.Plugins.Install.install`）：同步该插件；
- 其他插件启用（`xbCode.Plugins.state` 为 `20`）：同步该插件；
- 其他插件卸载（`xbCode.Plugins.Uninstall.uninstall`）：清理该插件的字典数据。

同步逻辑全部由本插件 `config/event.php` 监听 xbCode 的事件完成，核心插件内不含字典相关代码。

后台修改只更新 `dict_data` 中显示名称；枚举类再次同步时会保留后台改过的显示名称，并补充枚举中新增的值、移除已删除的值。

## 枚举读取

`BaseEnum` 的取值方法（`toArray` / `dict` / `options` / `switch` / `style` / `getColumn` / `getFieldValue`）
优先读取本插件的字典数据，未取到字典时回退枚举常量。字典读取结果按枚举类缓存，
字典同步或后台保存后自动失效。

## 后台菜单

- 字典列表：`admin/Dict/index`（左侧侧边栏按插件筛选，右侧为字典数据表格）
- 修改字典：`admin/Dict/edit`（枚举值只读，仅修改显示名称）
- 同步全部：顶部按钮，重新扫描所有插件枚举类入库（保留后台改过的显示名称）
- 同步单条：列表右侧按钮，按该行枚举类当前数据覆盖字典（含显示名称）
