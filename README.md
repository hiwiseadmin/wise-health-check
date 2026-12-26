# wiseadmin/wise-health-check

> 适用：WiseAdmin 1.0+ / PHP 8.1+ / ThinkPHP 8
> 状态：稳定
> 可独立使用：命令行检测可独立使用；后台安全体检页依赖 WiseAdmin 宿主的后台控制器基类
> 直接依赖：`topthink/framework`、`wiseadmin/wise-support`
> 可选依赖：`wiseadmin/wise-auth`
> 生态入口：[WiseAdmin 框架](https://www.wiseadmin.top/) · [文档](https://docs.wiseadmin.top/) · Demo：`composer create-project wiseadmin/framework`

> 环境与健康检测包 — PHP 运行环境健康检测，基于 ThinkPHP 8 开发，支持命令行检测、JSON 健康端点、后台安全体检与告警推送

[![PHP Version](https://img.shields.io/badge/PHP-%3E%3D8.1-blue)](https://www.php.net)
[![ThinkPHP](https://img.shields.io/badge/ThinkPHP-%5E8.0-green)](https://www.thinkphp.cn)
[![License](https://img.shields.io/badge/license-Apache%202.0-brightgreen)](LICENSE)
[![Packagist](https://img.shields.io/badge/packagist-wiseadmin%2Fwise--health--check-orange)](https://packagist.org/packages/wiseadmin/wise-health-check)

---

## ✨ 特性

- **10 项核心检测**：PHP 版本、PHP 扩展、目录权限、环境变量、数据库连接、Redis 连接、磁盘空间（基础 7 项）+ APP_DEBUG、Xdebug、配置缓存（生产专项 3 项）
- **命令行工具**：`php think wise:health:check` 支持表格 / JSON / 静默输出，返回 CI 友好的退出码（0=全部正常，1=存在警告或错误）
- **JSON 健康端点**：`GET /admin/health` 返回汇总与明细 JSON（仅超级管理员，非超管 HTTP 403）
- **后台安全体检**：聚合安全入口 / 登录验证码 / 调试模式 / 管理员弱口令 / 包配置检查，超管顶栏入口 + 体检页面 + 徽标取数
- **告警推送**：HTTP 推送与 Webhook 推送（钉钉 / 企业微信，支持签名），可通过 `--alert` 在异常时触发
- **修复建议**：异常项均输出具体修复命令或配置指引
- **策略模式架构**：检测器实现 `CheckerInterface` 可插拔，支持自定义扩展
- **自动注册**：通过 Composer `extra.think.services` 实现开箱即用

---

## 📦 安装

```bash
composer require wiseadmin/wise-health-check
```

包静态资源（`public/css`、`public/js`）通过 `extra.think.publish` 发布到
`public/statics/plugins/wise-health-check`，供后台安全体检页面使用。

---

## 5 分钟最小示例

> 说明：数据库、Redis、目录权限等检测项读取宿主环境；健康端点默认地址为 `/admin/health`（JSON）。

```bash
# 表格报告
php think wise:health:check

# JSON 输出
php think wise:health:check --json

# CI/CD 静默模式：0=全部正常，1=存在警告或错误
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
  PHP 版本: 8.3.8
  环境:     local
  主机名:   server-001
  时间:     2025-06-15 22:30:00

+-------------------+--------+-----------------------------------------+
| 检测项            | 状态   | 结果                                    |
+-------------------+--------+-----------------------------------------+
| PHP 版本          | ✅ OK  | PHP 8.3.8，满足最低版本要求（≥ 8.0.0）   |
| PHP 扩展          | ✅ OK  | 所有必需及推荐扩展均已加载                |
| 目录权限          | ❌ 错误 | 以下目录权限异常：runtime                |
+-------------------+--------+-----------------------------------------+

汇总：共 7 项检测，✅ 6 通过，⚠️ 0 警告，❌ 1 错误

修复建议：
  · 目录权限
    ...
```

### JSON 输出

```bash
php think wise:health:check --json
```

输出结构：`summary`（`total/ok/warning/error/all_ok`）、`results`（每项 `name/status/message/fix_suggestion/data`）、
`context`（`env/php/hostname/time`）。

### 静默模式（适合 CI/CD 与定时巡检）

```bash
php think wise:health:check --quiet
# 返回 0 = 全部正常，1 = 存在警告或错误
```

注意：警告（warning）也属于异常，`--quiet` 同样返回 1（与汇总 `all_ok` 语义一致）。

### 触发告警

```bash
php think wise:health:check --alert
# 仅在存在异常且 config('wise-health-check.alert.enabled') = true 时发送 HTTP / Webhook 告警
# 定时巡检推荐：php think wise:health:check --quiet --alert（静默输出 + 异常时告警）
```

### Web 健康端点

默认路由前缀：`/admin/health`（由 `route_path` / `web` 配置决定）

- 注册 `GET /admin/health`，**仅返回 JSON**（`summary` + `results`，与 CLI `--json` 同一结果结构；不渲染 HTML 页面，也不支持 `?format=json`）
- 仅超级管理员可访问，非超管返回 HTTP 403 JSON（控制器自持鉴权，不依赖可被路由前缀改写绕过的宿主中间件）
- 总开关：`web.enable`；兼容旧配置 `web_enabled`（显式 false 时关闭）、`route_path`（作为未配置 `web.prefix` 时的前缀）

### 后台安全体检（WiseAdmin 宿主）

将分散的后台安全配置聚合为一份只读体检报告，视图与静态资源随包发布，卸载本包即彻底移除：

| 入口 | 地址 | 说明 |
|------|------|------|
| 体检页面 | `GET /admin/security_audit/index` | 页面（iframe 内打开），仅超管；非超管 HTTP 403 |
| 徽标取数 | `GET /admin/security_audit/stats` | 汇总 JSON（缓存 60 秒），供顶栏徽标轮询，仅超管 |

- 顶栏入口由 `ExtPoints::ADMIN_FRONTEND_MODULE` 注入（仅超管收到模块地址，不进 menus 表）；
- 顶栏图标位置由注册 priority 决定（本包 = 100，靠前）；
- 检查项清单（可用 `security.checker` 增删）：

| 检查器 | 说明 |
|--------|------|
| `AdminEntryChecker` | 后台安全入口是否开启（读取 `config/entry.php`，未提供时跳过） |
| `LoginCaptchaChecker` | 登录验证码是否开启（读取 `wise-auth.login.captcha`，未配置时跳过） |
| `AppDebugChecker` | 调试模式（生产开启判错误，非生产仅提示） |
| `WeakAdminPasswordChecker` | 超管 / 默认 admin 弱口令扫描（bcrypt 校验常见弱口令） |
| `PackageConfigChecker` | wise-* 包配置 / 环境检查（复用 wise-support 的 ConfigCheckCollector） |

- 宿主适配项集中在配置 `security.*`：管理员表与字段名、超管 ID 来源、弱口令候选与扫描条数；
- 触发条件遵循「缺失即跳过」：宿主未提供 `config/entry.php`、未配置登录安全时不会误报风险；跳过项在报告与汇总中单独列示，不计入「已通过」；
- 页面 URL 前缀可在 `web.groups.security.prefix` 中改写（默认 `admin/security_audit`）；
- 安全体检建议在后台低峰期使用；`/stats` 汇总缓存 60 秒，`index` 页面每次打开实时执行检查（含弱口令 bcrypt 校验）；
- 超管 ID 解析顺序：`wise-health-check.security.super_admin_ids` → `wise-auth.super_admin_ids` → `app.super_admin_ids`，均未配置时不视为超管。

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
    public function run(HealthContext $context): CheckResult { return CheckResult::ok($this->name(), '通过'); }
    public function getFixSuggestion(): string { return '修复建议'; }
}
```

---

## ⚙️ 配置

配置文件 `config/wise-health-check.php` 包含以下配置区域：

| 配置项 | 说明 |
|--------|------|
| `version` | 包版本（用于前端静态资源缓存失效，与发布版本保持一致） |
| `checker` | 基础检测器列表（按顺序执行） |
| `production_extra_checks` | 生产环境额外检测项 |
| `thresholds` | 阈值（`disk_free_percent`、`disk_free_gb`、`php_min_version`） |
| `check_directories` | 需要检测权限的目录列表；除 `runtime`、`public` 外，不存在的目录会跳过不判异常 |
| `db_connection` | 数据库连接名（`config/database.php` 的 connections key，可用 `ENV_CHECK_DB_CONNECTION` 覆盖） |
| `redis_connection` | Redis 缓存通道名（`config/cache.php` 的 stores key，可用 `ENV_CHECK_REDIS_CONNECTION` 覆盖，默认 `redis`） |
| `alert` | 告警配置（`enabled` 开关 + `channels.http` / `channels.webhook` 的 url、secret、timeout） |
| `route_path` | 健康检查端点路由前缀（兼容旧配置，默认 `/admin/health`） |
| `web_enabled` | 是否启用 Web 路由（兼容旧配置，`ENV_CHECK_WEB_ENABLED`） |
| `web` | 路由配置：`enable`、`prefix`、`middleware`、`groups.health`、`groups.security`（含 enable/prefix/middleware） |
| `security` | 安全体检：`checker` 列表、管理员表与字段（`admin_table`/`admin_*_field`/`admin_active_status`）、`default_admin_username`、`super_admin_ids`、`weak_password_candidates`、`weak_password_scan_limit` |
| `frontend` | 后台顶栏入口开关 `enable` 与前端模块 key `key` |

### 环境变量（.env 播种契约）

以下键通过 `EnvSeedProvider` 声明，安装时自动播种（幂等，不覆盖已有值）：

| 环境变量 | 默认值 | 说明 |
|----------|--------|------|
| `ENV_CHECK_REDIS_CONNECTION` | `redis` | Redis 缓存通道名（`config/cache.php` 的 stores 键名） |
| `ENV_CHECK_DB_CONNECTION` | `mysql` | 数据库连接名（`config/database.php` 的 connections 键名） |
| `ENV_CHECK_ALERT_ENABLED` | `false` | 是否允许异常时推送告警 |
| `ENV_CHECK_WEB_ENABLED` | `true` | 是否注册环境检查 Web 路由 |
| `ENV_CHECK_ALERT_HTTP_URL` | 空 | HTTP 告警回调地址（外部配置，需手工填写） |
| `ENV_CHECK_ALERT_WEBHOOK_URL` | 空 | Webhook 告警地址（外部配置，需手工填写） |
| `ENV_CHECK_ALERT_WEBHOOK_SECRET` | 空 | Webhook 签名密钥（外部配置，钉钉加签时填写） |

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

未安装 `ext-redis` 扩展时检测器会直接给出安装指引并按上述级别返回结果；连接与读取均设置了超时并在结束后关闭连接。

### 告警配置

告警能力依赖 `ext-curl`（已写入 `composer.json` 必需依赖）。告警 URL 仅允许 `http` / `https`，不跟随重定向，响应体读取上限 64KB；
日志中的 URL 会对 `access_token`/`sign`/`secret`/`token` 等参数脱敏。Webhook 推送会额外校验平台响应中的 `errcode`（钉钉/企业微信业务错误返回 HTTP 200 的场景）。

在 `.env` 中配置（并确保 `ENV_CHECK_ALERT_ENABLED=true`）：

```env
ENV_CHECK_ALERT_ENABLED=true
ENV_CHECK_ALERT_HTTP_URL=https://your-alert-server.com/api/alerts
```

#### Webhook 推送（支持钉钉、企业微信）

```env
ENV_CHECK_ALERT_ENABLED=true
ENV_CHECK_ALERT_WEBHOOK_URL=https://oapi.dingtalk.com/robot/send?access_token=xxx
ENV_CHECK_ALERT_WEBHOOK_SECRET=your_secret
```

钉钉加签：`sign = base64(hmac_sha256(timestamp . "\n" . secret))` 通过 URL 查询参数发送；企业微信不使用签名。
告警触发条件：命令显式传入 `--alert`、`alert.enabled=true`、且检查结果存在警告或错误。

### 检测项清单

| 检测器 | 说明 | 环境 |
|--------|------|------|
| PhpVersionChecker | PHP 版本兼容性（阈值 `thresholds.php_min_version`，默认 8.0.0；包安装要求 8.1+） | 全部 |
| ExtensionChecker | 必需/推荐扩展加载状态 | 全部 |
| DirectoryPermissionChecker | 关键目录读写权限与 runtime 顶层条目属主 | 全部 |
| EnvFileChecker | .env 文件及关键变量（APP_DEBUG/DB_HOST/DB_NAME/DB_USER）完整性 | 全部 |
| DatabaseConnectionChecker | 数据库连接连通性 | 全部 |
| RedisConnectionChecker | Redis 连接验证 | 全部 |
| DiskSpaceChecker | 磁盘剩余空间 | 全部 |
| AppDebugChecker | APP_DEBUG 状态 | 仅生产（安全体检中所有环境运行，非生产仅提示） |
| XdebugChecker | Xdebug 加载状态 | 仅生产 |
| CacheConfigChecker | 配置缓存、路由缓存、服务发现缓存是否已生成 | 仅生产 |

必需扩展：`json`、`mbstring`、`openssl`、`pdo`、`curl`（与 `composer.json` 一致）；推荐扩展：`fileinfo`、`tokenizer`、`redis`、`gd`、`bcmath`、`intl`、`zip`、`xml`。

---

## 📂 目录结构

```
config/
└── wise-health-check.php           # 包默认配置（合并到宿主配置）

src/
├── HealthCheckServiceProvider.php  # 服务提供者（配置合并/命令/路由/顶栏入口/env 播种）
├── RouteRegistrar.php              # 路由（health JSON 端点 / security 安全体检分组）
├── alert/
│   ├── AlertDriverInterface.php    # 告警驱动接口
│   ├── HttpRequestTrait.php        # HTTP 请求公共能力（curl 守卫 / 协议限制 / URL 脱敏）
│   ├── HttpAlert.php               # HTTP 告警推送
│   └── WebhookAlert.php            # Webhook 告警推送（钉钉/企业微信签名与 errcode 校验）
├── checker/
│   ├── AppDebugChecker.php         # APP_DEBUG 检测
│   ├── CacheConfigChecker.php      # 配置/路由/服务发现缓存检测（仅生产）
│   ├── DatabaseConnectionChecker.php # 数据库连接检测
│   ├── DirectoryPermissionChecker.php # 目录权限检测
│   ├── DiskSpaceChecker.php        # 磁盘空间检测
│   ├── EnvFileChecker.php          # 环境变量检测
│   ├── ExtensionChecker.php        # PHP 扩展检测
│   ├── PhpVersionChecker.php       # PHP 版本检测
│   ├── RedisConnectionChecker.php  # Redis 连接检测
│   └── XdebugChecker.php           # Xdebug 检测（仅生产）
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
└── security/
    ├── AdminContext.php            # 宿主管理员身份适配（超管判定/超管 ID 解析）
    ├── SecurityAuditManager.php    # 安全体检编排 / 汇总
    ├── contract/
    │   └── SecurityCheckInterface.php
    └── checker/                    # 安全体检检查器
        ├── AdminEntryChecker.php
        ├── LoginCaptchaChecker.php
        ├── PackageConfigChecker.php
        └── WeakAdminPasswordChecker.php

view/                               # 包内视图（经 ViewScope 解析，宿主可覆盖）
└── security_audit/index.html
public/                             # 静态资源（经 extra.think.publish 发布）
├── css/security-audit.css
└── js/security-badge.js, security_audit.js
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

- **必需**：`php >= 8.1`、`topthink/framework ^8.0`、`wiseadmin/wise-support`、`ext-json`、`ext-mbstring`、`ext-openssl`、`ext-pdo`、`ext-curl`
- **可选**：`wiseadmin/wise-auth`（后台安全体检 RBAC 权限判定，class_exists 守卫）、`ext-redis`（Redis 连接检测）、`fileinfo` / `tokenizer` / `gd` / `bcmath` / `intl` / `zip` / `xml`（推荐扩展）
- **开发依赖**：`phpunit/phpunit ^10.5 || ^11.0`、`mockery/mockery ^1.6`

## 许可证

Apache-2.0
