# 插件市场（xbPlugins）

积木云官方云端插件市场插件。插件列表、购买、下载、安装、更新均通过云端接口完成，本地负责展示插件市场、校验购买状态、执行插件包下载与安装更新流程。

## 功能说明

- 插件市场列表：卡片展示插件标题、描述、作者、版本、价格、类型、依赖、安装状态与更新状态。
- 插件类型：
  - **通用插件**（`type = plugin`）：所有项目均可安装，可作为应用插件的依赖。
  - **应用插件**（`type = app`）：直接可用的项目，会在 `plugins` 字段中声明依赖的通用插件。安装应用插件前，必须先购买其依赖的全部通用插件；安装应用插件时，会将其依赖且已购买的通用插件全部安装。
- 云端账号：
  - 插件列表可在未登录云端账号时访问。
  - 购买、下载、安装、更新均需先登录云端账号。
  - 云端登录态按本地后台管理员隔离存储，支持扫码登录、退出登录。
- 模拟数据模式：默认开启，使用本地模拟测试数据走通全部界面与流程；关闭后连接配置的云端接口地址。

## 插件配置

后台「插件市场 → 配置」（`/app/xbCode/admin/Plugins/config?name=xbPlugins`）可配置：

| 配置项 | 字段 | 默认值 | 说明 |
| --- | --- | --- | --- |
| 云端接口地址 | `cloud_url` | `https://www.xbcode.net/api/` | 云端接口基地址，需以 `/` 结尾；调试环境可改为 `http://server.dev.xbcode.net/app/` |
| 模拟数据模式 | `mock_mode` | `20`（开启） | `20` 开启使用本地模拟数据，`10` 关闭并连接云端接口地址 |

## 云端接口规范

服务端按以下规范实现接口即可与本插件连通。所有接口均为 JSON 响应，路径相对于 `cloud_url`。

### 通用约定

- 请求头：
  - `Accept: application/json`
  - `Content-Type: application/json`（POST 请求）
  - `X-Requested-With: XMLHttpRequest`
  - `Xb-Server-Host: <当前站点域名>`（可选）
  - `Xb-Project-Name: <项目名称>`（可选）
  - `Authorization: Bearer <access_token>`（需要登录的接口携带）
- 响应结构：

```json
{
  "code": 200,
  "msg": "success",
  "data": {}
}
```

- `code`：`200`（兼容 `0`）表示成功；`401` 或 `12000` 表示云端登录已失效，本地会清空登录态并提示重新登录；其它非成功状态码均视为业务失败，`msg` 作为错误提示展示。
- 分页/列表等字段名如无特殊说明，以各接口定义为准。

### 1. 获取登录二维码

- 接口：`GET xbUser/api/Publics/qrcode`
- 登录要求：无需登录
- 成功返回 `data`：

```json
{
  "code": "qr_ticket_xxx",
  "url": "https://xxx/qrcode.png",
  "expire": 300
}
```

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `code` | string | 是 | 登录票据，检查扫码状态时回传 |
| `url` | string | 是 | 二维码图片地址（浏览器可直接展示） |
| `expire` | int | 否 | 二维码有效期（秒） |

### 2. 检查扫码登录状态

- 接口：`GET xbUser/api/Publics/checked?code=<登录票据>`
- 登录要求：无需登录
- 成功返回 `data`：

```json
{
  "state": 1,
  "token": {
    "access_token": "xxx",
    "expires_in": 604800
  },
  "user": {
    "id": 10001,
    "username": "xbcode_user",
    "nickname": "积木云用户",
    "avatar": "https://xxx/avatar.png"
  }
}
```

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `state` | int | `0` 等待扫码；`1` 登录成功；`2` 二维码已过期 |
| `token` | object | `state=1` 时返回，`access_token` 为访问令牌，`expires_in` 为有效期（秒） |
| `user` | object | `state=1` 时返回云端用户信息 |

兼容说明：旧版云端返回 `code=202` 表示等待扫码，或直接返回 `data.token.access_token` + `data.user` 时，本地客户端均可识别。

### 3. 退出登录

- 接口：`POST xbUser/api/Publics/logout`
- 登录要求：需要登录
- 请求体：`{}`
- 成功返回 `data`：`{}`

### 4. 插件列表

- 接口：`GET xbServerApp/api/Plugins/index`
- 登录要求：可选（不登录可访问；携带有效令牌时按当前云端账号返回 `purchased` 购买状态）
- 查询参数：
  - `type`：`plugin`（通用插件）/ `app`（应用插件），不传或 `all` 返回全部
  - `keyword`：按标题、标识、描述模糊搜索，可选
- 成功返回 `data`：

```json
{
  "items": [
    {
      "name": "xbNotice",
      "title": "消息通知",
      "desc": "消息通知通用插件，为应用插件提供站内信、短信与邮件通知能力",
      "version": "1.0.2",
      "author": "积木云",
      "home_url": "",
      "type": "plugin",
      "price": 29,
      "preview": "https://xxx/app/xbNotice/preview.svg",
      "composer": {},
      "plugins": {},
      "purchased": false,
      "changelog": "新增邮件模板配置",
      "update_at": "2025-07-08"
    }
  ],
  "total": 1
}
```

插件条目字段沿用 `plugins.json` 字段，并补充市场字段：

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `name` | string | 是 | 插件标识，2-20 位字母开头，仅字母、数字、下划线 |
| `title` | string | 是 | 插件名称 |
| `desc` | string | 是 | 插件描述 |
| `version` | string | 是 | 最新版本号，如 `1.0.2` |
| `author` | string | 是 | 插件作者 |
| `home_url` | string | 否 | 插件主页地址 |
| `type` | string | 是 | `plugin` 通用插件 / `app` 应用插件 |
| `price` | number | 是 | 售价（元），`0` 表示免费插件 |
| `preview` | string | 否 | 预览图地址，可为完整 URL 或站内相对路径 |
| `composer` | object | 否 | Composer 依赖，结构同 `plugins.json` 的 `composer` |
| `plugins` | object | 否 | 依赖的插件映射 `{插件标识: 版本约束}`；应用插件在此声明依赖的通用插件，通用插件一般为空 |
| `purchased` | bool | 否 | 当前云端账号是否已购买；免费插件本地始终视为已购买；未登录时按 `false` 处理 |
| `changelog` | string | 否 | 更新日志 |
| `update_at` | string | 否 | 更新时间 |

本地会在返回数据上补充以下字段供界面使用：`is_free`、`install`（`20` 已安装 / `10` 未安装）、`installed`、`local_version`、`state`、`update`（`20` 有更新 / `10` 无更新）、`update_available`、`dependencies`（应用插件依赖明细）、`deps_purchased`、`deps_installed`。

### 5. 购买插件

- 接口：`POST xbServerApp/api/Plugins/buy`
- 登录要求：需要登录
- 请求体：`{"name": "xbNotice"}`
- 成功返回 `data`：

```json
{
  "name": "xbNotice",
  "paid": true,
  "order_no": "202508010001",
  "pay_url": "",
  "qr_code": "",
  "msg": "购买成功"
}
```

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `paid` | bool | `true` 表示已完成购买；`false` 表示订单已创建但尚未支付 |
| `order_no` | string | 订单号，可选 |
| `pay_url` | string | 支付页面地址，可选；`paid=false` 且返回该字段时本地会新窗口打开 |
| `qr_code` | string | 支付二维码地址，可选 |
| `msg` | string | 提示信息 |

说明：购买应用插件不会自动购买其依赖的通用插件，依赖的通用插件需分别购买（购买弹窗中支持逐个购买依赖插件）。

### 6. 下载插件包

- 接口：`POST xbServerApp/api/Plugins/download`
- 登录要求：需要登录
- 请求体：`{"name": "xbNotice", "version": "1.0.2"}`
- 成功返回 `data`：

```json
{
  "url": "https://xxx/download/xbNotice-1.0.2.zip",
  "md5": "b1946ac92492d2347c6235b4d2611184",
  "size": 123456,
  "filename": "xbNotice-1.0.2.zip"
}
```

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `url` | string | 是 | 插件包下载地址，支持完整 URL、站内绝对路径或相对 `cloud_url` 的路径 |
| `md5` | string | 否 | 插件包 MD5，返回后本地下载会校验 |
| `size` | int | 否 | 插件包字节大小，返回后本地下载会校验 |
| `filename` | string | 否 | 文件名 |

说明：服务端需校验登录与购买状态（免费插件及已购买插件允许下载）；安装、更新流程中的「下载」步骤均调用该接口，同样要求已登录云端账号。

## 插件包规范

- 压缩格式：ZIP，根目录直接包含插件文件，或仅包含一个一级目录。
- 必须包含：
  - `plugins.json`：与本地插件信息文件一致，包含 `title`、`desc`、`version`、`author`、`home_url`、`composer`、`plugins` 等字段；可包含 `name`，若存在必须与插件标识一致；`version` 必须与请求下载的版本号一致。
  - `preview.svg`：插件预览图，缺少时核心插件信息读取会失败。
  - `api/Install.php`：安装脚本类，命名空间 `plugin\{插件标识}\api`，继承 `plugin\xbCode\base\BasePlugin`。
  - `install.sql`：数据库安装脚本（可为空，但文件需存在）。
  - `config/`：插件配置目录，至少包含 `app.php` 等基础配置。
- 安全约束：禁止包含绝对路径、`..` 目录穿越路径；本地解压前会校验以上内容，更新前会备份旧目录，更新失败自动回滚。

## 本地安装与更新流程

### 通用插件安装

市场侧准备步骤：`preChecked`（云端登录、插件存在、已购买或免费、未安装）→ `download`（调用云端下载接口并校验）→ `unzip`（解压到 `plugin/{标识}`）。准备完成后，界面直接复用 xbCode 的插件安装弹窗与 `plugin\xbCode\api\PluginsInstallApi` 安装流程：`preChecked`（插件信息与依赖校验）→ `install`（执行插件 `api/Install.php` 安装脚本与数据库、菜单、配置）→ `finish`（写入插件安装记录、触发安装完成事件、刷新插件缓存）。

### 应用插件安装

`preChecked`（额外校验应用插件自身与全部依赖通用插件均已购买）→ `deps`（下载、解压依赖中尚未安装的通用插件，并复用 xbCode 的安装流程完成依赖插件安装）→ `download` → `unzip`，准备完成后同样复用 xbCode 的插件安装流程完成应用插件自身安装。

- 任一依赖通用插件未购买时，预检直接提示对应插件名称并终止安装。
- 依赖通用插件已安装时自动跳过。
- 应用插件自身仍按插件包安装，依赖的通用插件会先被安装。

### 插件更新

市场侧准备步骤：`preChecked`（云端登录、已购买或免费、本地已安装且云端版本更高）→ `download` → `unzip`（备份旧目录后覆盖部署）。准备完成后复用 xbDeveloper 的 `PluginsUpdate` 更新流程：`update`（执行插件 `api/Install.php` 的更新脚本与 `update/<版本号>.sql`，触发更新事件）→ `finish`（保留原启用状态更新插件记录、清理备份、刷新缓存）。更新弹窗参考 xbCode 插件安装弹窗实现，按步骤输出进度，完成后弹出提示并刷新列表；更新脚本执行失败时会恢复旧目录。

## 模拟测试数据

模拟数据模式（默认开启）下提供以下数据：

| 标识 | 名称 | 类型 | 价格 | 依赖通用插件 | 说明 |
| --- | --- | --- | --- | --- | --- |
| `xbDict` | 数据字典 | 通用插件 | 免费 | 无 | 对应本机已安装插件，展示已安装状态 |
| `xbCrontab` | 定时任务 | 通用插件 | 免费 | 无 | 对应本机已安装插件 |
| `xbUpload` | 储存引擎 | 通用插件 | 免费 | 无 | 对应本机已安装插件 |
| `xbNotice` | 消息通知 | 通用插件 | ￥29.00 | 无 | 付费，初始未购买 |
| `xbMember` | 会员中心 | 通用插件 | 免费 | 无 | 免费通用插件 |
| `xbPay` | 支付中心 | 通用插件 | ￥59.00 | 无 | 付费，初始未购买 |
| `xbBlog` | 博客应用 | 应用插件 | ￥199.00 | `xbNotice`、`xbMember` | 未购买 `xbNotice` 时不可安装 |
| `xbMall` | 商城应用 | 应用插件 | ￥299.00 | `xbPay`、`xbMember` | 未购买 `xbPay` 时不可安装 |

- 模拟登录：二维码为本地生成的占位图，轮询后自动确认登录，返回模拟用户 `xbcode_demo`。
- 模拟购买：购买记录保存在缓存键 `xbplugins-mock-purchased` 中，清除缓存即可重置购买状态。
- 模拟下载：按插件信息即时生成最小可安装插件骨架（含 `plugins.json`、`preview.svg`、`api/Install.php`、空 `install.sql` 与基础配置），可完整走通下载、解压、安装、更新流程。
- 切换真实接口：在插件配置中关闭「模拟数据模式」并填写正确的「云端接口地址」。

## 本地后台接口一览

| 地址 | 方法 | 说明 |
| --- | --- | --- |
| `app/xbPlugins/admin/Plugins/index` | GET | 插件市场列表；带 `_act` 返回页面视图 |
| `app/xbPlugins/admin/Plugins/buy` | GET/POST | GET 返回购买弹窗视图，POST 执行购买 |
| `app/xbPlugins/admin/Plugins/install` | GET/POST | GET 返回安装准备视图，POST 执行安装准备步骤（依赖、下载、解压），随后复用 `app/xbCode/admin/Plugins/install` 完成安装 |
| `app/xbPlugins/admin/Plugins/update` | GET/POST | GET 返回更新视图与步骤（市场准备步骤 + xbDeveloper 更新步骤），POST 按步骤执行更新准备并复用 `PluginsUpdate` 完成更新 |
| `app/xbPlugins/admin/Server/login` | GET | 云端账号扫码登录弹窗视图 |
| `app/xbPlugins/admin/Server/qrcode` | GET | 获取登录二维码 / 传 `code` 检查扫码状态 |
| `app/xbPlugins/admin/Server/user` | GET | 云端账号信息弹窗视图 |
| `app/xbPlugins/admin/Server/userinfo` | GET | 获取当前本地管理员绑定的云端账号信息 |
| `app/xbPlugins/admin/Server/logout` | POST | 退出云端账号登录 |
