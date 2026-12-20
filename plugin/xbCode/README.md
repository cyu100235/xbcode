<center>
基于 <b>渐进式动态页面构建渲染研发框架</b> 快速创建属于你自己的系统
</center>

### 🌈 框架介绍

xbCode 基于渐进式动态页面构建渲染框架，支持在线安装插件、卸载的集成化插件框架，提供丰富的扩展功能。为开发者赋能。

### ☘ 交流群

为了让 xbCode 框架能快速成长，欢迎加入开发者交流群，群内除技术相关话题以外禁止任何广告行为，在你加入群聊之前请先考虑清楚

QQ 群：592808248

### 🌈开源地址

Gitee开源地址：https://gitee.com/xbcode_net/xbcode

github开源地址：https://github.com/cyu100235/xbcode

```
下载源代码时，切记必须使用以下命令，否则克隆出来的插件代码会是空的
git clone --recurse-submodules https://gitee.com/xbcode_net/xbcode.git
```

### ☘ 功能特性

- [√] 基于 Webman 应用插件化系统
- [√] 插件在线安装和卸载
- [√] 自定义远程组件（定制化页面）
- [√] 基于 JSON 动态构建（动态表格、动态表单、定制化页面 Vue 远程组件）
- [√] 低耦合的插件化系统
- [√] 全局附件库
- [√] 小程序、网页、APP 等
- [√] 表格 Excel 导出
- [√] 自定义任务队列
- [√] 部门权限管理（支持数据权限）
- [×] 低代码可视化UI界面
- [×] 一键 CURD 代码
- [×] 更多功能正在加紧中...

### 🍚 系统亮点

```
· 基于动态渲染化构建技术，因此并无前端工程代码，用户端可选择任何前端技术。
· 如无特殊页面，无需编写一行前端代码，即可完成插件开发，助你开发效率提升10倍不止。
```

### 🍎 运行环境

```
Nignx（必须）
PHP 8.2（必须）
MySQL >= 5.7或8.0
Redis
```

> ***温馨提示：***虚拟空间不支持，推荐使用 bt 宝塔面板，服务器推荐阿里云 ecs 或腾讯云 cvm 云服务器

### 🔨 宝塔安装（推荐使用）

```
1、获取源代码

方式二：
使用命令下载：git clone --recurse-submodules https://gitee.com/xbcode_net/xbcode.git

方式一：
打开《积木云官网》下载源代码

2、宝塔-网站-PHP项目-添加站点-选择异步项目-填写站点信息-确定
填写域名，示例：demo.xbcode.net（您的域名）
设置PHP版本：8.1
设置运行用户：root
填写启动命令：php webman start

3、选择站点目录所有文件-右键-选择批量修改权限-所有者www-设置为755

4、点击选择刚才创建的站点-服务管理-运行目录-选择public

5、点击选择刚才创建的站点-配置文件-伪静态配置文件-填写（路径设置为您自己的站点目录）
include /www/wwwroot/demo.xbcode.net/nginx.conf;

6、访问刚才填写的域名进行安装，示例：demo.xbcode.net
```

### 🚀 部署方式

xbCode 提供两套 Deployer 部署模板（`plugin/xbCode/data/`），初始化项目时会分别生成根目录 `deploy.php`（Git 方式）与 `deploy.binary.php`（单文件方式），可按服务器条件选择。

#### 1. Git 源码部署（`deploy.php`，默认模板）

- **适用场景**：服务器可通过 SSH 直接拉取 Git 仓库；具备 PHP 与 Composer 环境；希望发布后自动同步数据库表结构、后台菜单、数据字典、插件定时任务并执行插件 `deploy` 钩子。
- **特点**：服务器维护仓库浅镜像并检出 release，执行 Composer 安装；`.env`、`nginx.conf`、`runtime`、`public/attachment` 走 shared 软链；支持 `--branch` / `--tag` 指定版本。
- **常用命令**（项目根目录执行）：

```bash
# 首次部署
php vendor/bin/dep deploy:setup test
php vendor/bin/dep deploy test
php vendor/bin/dep webman:start test

# 常规发布
php vendor/bin/dep deploy test
php vendor/bin/dep deploy prod
php vendor/bin/dep deploy prod --branch=main --tag=v1.2.3

# 计划预览 / 发布记录 / 回滚
php vendor/bin/dep deploy prod --plan
php vendor/bin/dep releases prod
php vendor/bin/dep rollback prod --revision=12
```

#### 2. 单文件二进制部署（`deploy.binary.php`）

- **适用场景**：服务器不便开放 Git 拉取、未安装 PHP/Composer 运行环境，或希望每次只发布一个可执行程序、快速回滚；也支持在 Windows/macOS 开发机上跨平台打出 Linux 生产包。
- **特点**：使用 `tinywan/webman-staticphp` 在本地打包 `build/device-management`（默认 `linux-x86_64` + `bulk` 扩展预设）；每次 `deploy` 前自动执行一次 `build:binary` 构建，再通过 SSH 流式上传到新 release、`chmod 755` 并做 SHA-256 校验。服务端 release 仅包含该二进制及 `.env`、`nginx.conf`、`runtime`、`public/attachment` 共享软链，进程启停使用 `./device-management`。该方式不执行依赖服务器源码的数据库表结构/菜单/字典/定时任务同步与 `deploy-hook`，相关变更需在打包前于带源码环境处理。
- **常用命令**（项目根目录执行；本模板需用 `-f deploy.binary.php` 指定）：

```bash
# 手动单独构建（发布时已自动构建；Windows 下也可 cd plugin/xbCode && npm run package）
php -d memory_limit=512M webman staticphp:package

# 首次部署 / 常规发布
php vendor/bin/dep -f deploy.binary.php deploy:setup test
php vendor/bin/dep -f deploy.binary.php deploy test
php vendor/bin/dep -f deploy.binary.php deploy prod

# 计划预览 / 发布记录 / 回滚 / 进程运维
php vendor/bin/dep -f deploy.binary.php deploy prod --plan
php vendor/bin/dep -f deploy.binary.php releases prod
php vendor/bin/dep -f deploy.binary.php rollback prod --revision=12
php vendor/bin/dep -f deploy.binary.php webman:status prod
php vendor/bin/dep -f deploy.binary.php webman:restart prod
```

### 官方导航

[积木云官网](http://xbcode.net/) |
[在线体验](http://demo.xbcode.net/admin/) |
[开发文档](http://doc.xbcode.net/) |
[插件市场](http://xbcode.net/plugins)

### ⚡ 系统演示

![登录界面](/public/preview/1.png)

![工作台界面](/public/preview/2.png)

![插件界面](/public/preview/3.png)

![管理员账号](/public/preview/4.png)

![系统设置](/public/preview/5.png)

<b style="color:red;">当前域名正在备案中，请稍后访问。</b>
系统演示： http://demo.xbcode.net/admin 账号：admin 密码：123456

---

### 📸 特别鸣谢

排名不分先后，感谢这些软件的开发者：webman、vue、mysql、redis、uniapp、amis、echarts、swiper、element-ui 等，如有遗漏请联系我！

---

### 🎬 开发团队

产品：楚羽幽

文档：楚羽幽

---

### 📺 使用须知

1、允许用于个人学习、毕业设计、教学案例、公益事业、商业使用；

2、如果商用必须保留版权信息，请自觉遵守，如需去除版权需购买商业授权；

3、允许商业使用，但禁止将本项目的代码和资源进行二次发布（包括但不限于重新分发、转售、上架销售等任何形式），产生的一切后果责任由侵权者自负。

---

### 💾 版权信息

本项目包含的第三方源码和二进制文件之版权信息另行标注。

版权所有 Copyright © 2018-2025 by 积木云 (http://www.xbcode.net)

All rights reserved。

xbcode 商标和著作权所有者为贵州积木云网络科技有限公司。

感谢每一位贡献代码的朋友。

如果对您有帮助，您可以点右上角 💘Star💘 支持
