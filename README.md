# wiseadmin/wise-health-check

> 适用：WiseAdmin 1.0+ / PHP 8.1+ / ThinkPHP 6/8
> 状态：稳定
> 可独立使用：是 —— 检测项读取宿主环境；Web 看板默认 `/admin/health`
> 直接依赖：wise-support

> 环境与健康检测包 — PHP 运行环境健康检测，基于 ThinkPHP 8 开发，支持命令行检测、Web 后台健康看板、多渠道告警集成

[![PHP Version](https://img.shields.io/badge/PHP-%3E%3D8.1-blue)](https://www.php.net)
[![ThinkPHP](https://img.shields.io/badge/ThinkPHP-%5E8.0-green)](https://www.thinkphp.cn)
[![License](https://img.shields.io/badge/license-Apache%202.0-brightgreen)](LICENSE)
[![Packagist](https://img.shields.io/badge/packagist-wiseadmin%2Fwise--health--check-orange)](https://packagist.org/packages/wiseadmin/wise-health-check)

---

## ✨ 特性

- **10 项核心检测**：PHP 版本、扩展、目录权限、环境变量、数据库连接、Redis 连接、磁盘空间等
- **生产环境专项检测**：APP_DEBUG 检查、Xdebug 禁用检查、配置缓存检查
- **命令行工具**：`php think wise:health:check` 支持表格/JSON/静默三种输出模式
- **Web 健康看板**：`/admin/health` Bootstrap 风格页面，可视化展示检测结果
- **多渠道告警**：HTTP 推送 + Webhook 推送，支持自定义签名
- **详细修复建议**：每个异常项均输出具体的修复命令和配置指引
- **策略模式架构**：检测器可插拔，支持自定义扩展
- **后台安全体检**：聚合安全入口 / 登录验证码 / 调试模式 / 管理员弱口令 / 包配置，超管顶栏入口 + 体检页面
- **自动注册**：通过 Composer `extra.think.services` 实现开箱即用

---

## 📦 安装

```bash
composer require wiseadmin/wise-health-check
```

---

## 5 分钟最小示例

> 说明：数据库、Redis、目录权限等检测项读取宿主环境；Web 看板默认地址为 `/admin/health`。

```bash
# 表格报告
php think wise:health:check

# JSON 输出
php think wise:health:check --json

# CI/CD 静默模式：0=全部正常，1=存在异常
php think wise:health:check --quiet
```

## 🚀 快速开始

### 基本检测

```bash
php think wise:health:check
```

输出表格形式的检测报告：

```
========================================
  环境健康检测报告
========================================
  PHP 版本: 8.1.12
  环境:     local
  主机名:   server-001
  时间:     2025-06-15 22:30:00

+-------------------+--------+-----------------------------------------+
| 检测项            | 状态   | 结果                                    |
+-------------------+--------+-----------------------------------------+
| PHP 版本          | ✅ OK  | PHP 8.1.12，满足最低版本要求              |
| PHP 扩展          | ✅ OK  | 所有必需及推荐扩展均已加载                |
| 目录权限          | ❌ 错误 | 以下目录权限异常：runtime                |
+-------------------+--------+-----------------------------------------+

汇总：共 8 项检测，✅ 7 通过，⚠️ 0 警告，❌ 1 错误
```

### JSON 输出

```bash
php think wise:health:check --json
```

### 静默模式（仅返回状态码，适合 CI/CD）

```bash
php think wise:health:check --quiet
# 返回 0 = 全部正常，1 = 存在异常
```

### 触发告警

```bash
php think wise:health:check --alert
```

### Web 健康看板

默认访问地址：`/admin/health`

- 权限控制：支持 `none`/`login`/`auth` 三种模式
- 支持 AJAX/JSON 请求（添加 `?format=json` 参数）
- Bootstrap 5 风格界面，自动颜色标识状态

### 后台安全体检（WiseAdmin 宿主）

将分散的后台安全配置聚合为一份只读体检报告，视图与静态资源随包发布，卸载本包即彻底移除：

| 入口 | 地址 | 说明 |
|------|------|------|
| 体检页面 | `GET /admin/security_audit/index` | 页面（iframe 内打开），仅超管 |
| 徽标取数 | `GET /admin/security_audit/stats` | 汇总 JSON，供顶栏盾牌徽标轮询 |

- 顶栏入口由 `ExtPoints::ADMIN_FRONTEND_MODULE` 注入（仅超管收到模块地址，不进 menus 表）；
- 顶栏图标位置由注册 priority 决定（本包 = 100，靠前；wise-agent = 9999，靠后）：
  宿主按 priority 升序注入清单，前端并行 import 后按同一顺序串行 `init()`；
- 检查项清单（可用 `security.checker` 增删）：

| 检查器 | 说明 |
|--------|------|
| `AdminEntryChecker` | 后台安全入口是否开启 |
| `LoginCaptchaChecker` | 登录验证码是否开启（配置缺失时跳过） |
| `AppDebugChecker` | 调试模式（非生产仅提示） |
| `WeakAdminPasswordChecker` | 超管 / 默认 admin 弱口令 |
| `PackageConfigChecker` | wise-* 包配置 / 环境检查（复用 wise-support 的 ConfigCheckCollector） |

- 宿主适配项集中在配置 `security.*`：管理员表与字段名、超管 ID 来源、弱口令候选与扫描条数；
- 触发条件遵循「缺失即跳过」：宿主未提供 `config/entry.php`、未安装 wise-login-security 时不会误报风险；
- 页面 URL 前缀可在 `web.groups.security.prefix` 中改写（默认沿用 `/admin/security_audit`）。

### 自定义检测器

1. 实现 `wise\health\contract\CheckerInterface` 接口
2. 将类名添加到配置 `checker` 数组中

```php
use wise\health\context\HealthContext;
use wise\health\contract\CheckerInterface;
use wise\health\result\CheckResult;

class MyChecker implements CheckerInterface
{
    public function name(): string { return '自定义检测'; }
    public function run(HealthContext $context): CheckResult { /* ... */ }
    public function getFixSuggestion(): string { return '修复建议'; }
}
```

---

## ⚙️ 配置

配置文件 `config/wise-health-check.php` 包含以下配置区域：

| 配置项 | 说明 |
|--------|------|
| `checker` | 基础检测器列表（按顺序执行） |
| `production_extra_checks` | 生产环境额外检测项 |
| `thresholds` | 阈值（PHP 最低版本、磁盘最低空间） |
| `check_directories` | 需要检测权限的目录列表 |
| `alert` | 告警配置（渠道、开关） |
| `route_path` | 健康检查页面路由路径 |
| `security` | 安全体检（检查器列表 + 管理员表/字段/超管 ID/弱口令候选等宿主适配项） |
| `frontend` | 后台顶栏入口开关与前端模块 key |
| `web` | 路由分组（`health` 健康端点、`security` 安全体检页面）与前缀/中间件 |
| `db_connection` | 数据库连接名（`config/database.php` 的 connections key，可用 `ENV_CHECK_DB_CONNECTION` 覆盖） |
| `redis_connection` | Redis 缓存通道名（`config/cache.php` 的 stores key，可用 `ENV_CHECK_REDIS_CONNECTION` 覆盖） |

### Redis 检测配置

ThinkPHP 8 没有独立的 Redis 配置文件，连接参数写在 `config/cache.php` 的缓存通道里。检测器按以下顺序解析：

1. `redis_connection`（`ENV_CHECK_REDIS_CONNECTION`）指定的通道；
2. `cache.default` 指向的通道；
3. `cache.stores.*` 中第一个 `type=redis` 的通道；
4. 顶层 `redis` / `database.redis`（含 `default` 分组的旧式写法）。

```env
# 通道名必须与 config/cache.php 中 stores 的键名一致
# 本键由包声明为 env 契约（static 默认值 redis）：安装时自动播种，
# 存量项目执行 php think env:seed 即可补上（幂等，不覆盖已有值）
ENV_CHECK_REDIS_CONNECTION = redis
```

对应通道需按实际环境填好 `host` / `port` / `password` / `select`：

```php
// config/cache.php
'redis' => [
    'type'     => 'redis',
    'host'     => '127.0.0.1',
    'port'     => 6379,
    'password' => '',
    'select'   => 0,
    'timeout'  => 3.0,
],
```

严重级别按“是否真的用作默认缓存”区分：

- 解析到的通道正是 `cache.default` → 连接失败记 ❌ 错误（站点缓存确实不可用）；
- 其他通道（框架 `config/cache.php` 默认就声明了 `redis`，或 `ENV_CHECK_REDIS_CONNECTION` 指向非默认通道）→ 记 ⚠️ 警告，未使用 Redis 的站点可忽略。


### 告警配置

#### HTTP 推送

在 `.env` 中配置：

```env
ENV_CHECK_ALERT_ENABLED=true
ENV_CHECK_ALERT_HTTP_URL=https://your-alert-server.com/api/alerts
```

#### Webhook 推送（支持钉钉、企业微信）

```env
ENV_CHECK_ALERT_WEBHOOK_URL=https://oapi.dingtalk.com/robot/send?access_token=xxx
ENV_CHECK_ALERT_WEBHOOK_SECRET=your_secret
```

### 检测项清单

| 检测器 | 说明 | 环境 |
|--------|------|------|
| PhpVersionChecker | PHP 版本兼容性 | 全部 |
| ExtensionChecker | 必需/推荐扩展加载状态 | 全部 |
| DirectoryPermissionChecker | 关键目录读写权限 | 全部 |
| EnvFileChecker | .env 文件及变量完整性 | 全部 |
| DatabaseConnectionChecker | 数据库连接连通性 | 全部 |
| RedisConnectionChecker | Redis 连接验证 | 全部 |
| DiskSpaceChecker | 磁盘剩余空间 | 全部 |
| AppDebugChecker | APP_DEBUG 状态 | 仅生产 |
| XdebugChecker | Xdebug 加载状态 | 仅生产 |
| CacheConfigChecker | 配置缓存状态 | 仅生产 |

---

## 📂 目录结构

```
src/
├── Service.php                     # 服务提供者
├── alert/
│   ├── AlertDriverInterface.php    # 告警驱动接口
│   ├── HttpAlert.php               # HTTP 告警推送
│   └── WebhookAlert.php            # Webhook 告警推送
├── checker/
│   ├── AppDebugChecker.php         # APP_DEBUG 检测
│   ├── CacheConfigChecker.php      # 配置缓存检测
│   ├── DatabaseConnectionChecker.php # 数据库连接检测
│   ├── DirectoryPermissionChecker.php # 目录权限检测
│   ├── DiskSpaceChecker.php        # 磁盘空间检测
│   ├── EnvFileChecker.php          # 环境变量检测
│   ├── ExtensionChecker.php        # PHP 扩展检测
│   ├── PhpVersionChecker.php       # PHP 版本检测
│   ├── RedisConnectionChecker.php  # Redis 连接检测
│   └── XdebugChecker.php           # Xdebug 检测
├── command/
│   └── Check.php                   # wise:health:check
├── context/
│   └── HealthContext.php           # 健康检测上下文
├── contract/
│   └── CheckerInterface.php        # 检测器接口
├── controller/
│   └── admin/
│       └── SecurityAudit.php       # 后台安全体检（页面 + 徽标取数）
├── manager/
│   └── CheckManager.php            # 检测管理器
├── result/
│   └── CheckResult.php             # 检测结果
├── security/
│   ├── SecurityAuditManager.php    # 安全体检编排 / 汇总
│   ├── AdminContext.php            # 宿主管理员身份适配（超管判定）
│   ├── contract/
│   │   └── SecurityCheckInterface.php
│   └── checker/                    # 5 项安全检查器
├── RouteRegistrar.php              # 路由（health / security 分组）
└── HealthCheckServiceProvider.php  # 服务提供者

view/                               # 包内视图（经 ViewScope 解析，宿主可覆盖）
└── security_audit/index.html
public/                             # 静态资源（经 extra.think.publish 发布）
├── css/security-audit.css
└── js/security_audit.js, security-badge.js
```

### 架构

```
┌──────────────────────────────────────────────┐
│                CheckManager                   │
│  loadCheckers() → runAll() → getResults()    │
└────────────┬─────────────────────────────────┘
             │ 调度
    ┌────────┴──────────┬───────────┐
    ▼                   ▼           ▼
┌─────────┐       ┌─────────┐  ┌─────────┐
│ Checker │       │ Checker │  │ Checker │  ...
└────┬────┘       └────┬────┘  └────┬────┘
     │                 │            │
     └─────────┬───────┴─────┬──────┘
               ▼             ▼
         HealthContext   CheckResult
               │
         think\App / Env / Config
```

---

## 依赖关系

- **必需**：`topthink/framework`（^8.0）、`wise-support`、`ext-json`、`ext-mbstring`、`ext-openssl`

## 许可证

MIT
