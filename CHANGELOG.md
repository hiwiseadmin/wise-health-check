# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

## [1.0.5] - 2026-12-26

### 新增
- `EnvSeedProvider` 补齐 `ENV_CHECK_DB_CONNECTION`、`ENV_CHECK_ALERT_ENABLED`、`ENV_CHECK_WEB_ENABLED` 播种声明。
- 安全体检跳过项新增 `skipped` 字段与汇总计数，页面以「已跳过」徽标展示。

### 变更
- 缓存配置检查改为检查 `runtime/config.php`、`runtime/route.php`、`vendor/services.php`（对应 `optimize:config` / `optimize:route` / `service:discover`），适配 ThinkPHP 8。
- `--quiet` 仅抑制输出，不再提前返回：`--quiet --alert` 可在异常时正常触发告警。
- 告警驱动统一增加 `ext-curl` 守卫、仅允许 http/https、不跟随重定向、响应体上限 64KB、日志 URL 脱敏；Webhook 额外校验平台响应 `errcode`。
- 超管 ID 解析统一按「包配置 → wise-auth → app 配置」链路，均未配置时不视为超管；必需扩展与 `composer.json` 对齐为 json/mbstring/openssl/pdo/curl。
- 安全体检控制器拒绝访问统一返回 HTTP 403 JSON；统计接口异常返回 HTTP 500 且不回显异常详情。

### 修复
- Redis 连接检查增加 `ext-redis` 守卫与读超时，并在 `finally` 中关闭连接。
- 登录验证码检查的修复建议改为 `config/wise-auth.php` 的 `login.captcha.enabled`。
- 目录权限检查对非核心目录缺失不再误报；修复建议路径做 `escapeshellarg` 转义，Windows 下不再提示 chown/chmod。
- 包配置检查读取异常改为 warning 并写日志；弱口令检查对配置传入的表名/字段名做标识符校验；表格/JSON/告警统一 `APP_ENV` 缺省值为 `local`。

## [1.0.4] - 2026-12-01

### Added
- `ENV_CHECK_REDIS_CONNECTION` 纳入 env 播种契约（static 默认值 `redis`）：安装时自动写入，存量项目 `php think env:seed` 补种，无需手工添加。
- 目录权限检测新增 `runtime/` 顶层条目扫描（最多列出 50 项）：目录本身可写、但其中文件由 root 身份的 CLI/composer 创建时，列出条目名、属主与模式 —— 这类问题只影响状态文件与日志写入，业务主链路正常。

### Fixed
- Redis 检测不再只认 `cache.stores.default`：按 `ENV_CHECK_REDIS_CONNECTION` → `cache.default` → 任意 `type=redis` 通道 → `redis`/`database.redis` 的顺序解析，修复“已安装 Redis 仍提示未配置”的误报。
- 连接失败级别按“是否即 `cache.default` 通道”区分：默认缓存不可用记错误，其余记警告，避免未使用 Redis 的站点被误判为故障。
- 未配置 Redis 的分支补充修复建议；CLI 表格后完整输出修复建议（表格内仍按 60 字符截断）。
- 目录权限的修复建议由单纯 `chmod` 改为 `chown` + `chmod`：属主不一致时 chmod 无效，只给 chmod 会让人反复执行却不见效。
- 仅「目录内已存在条目」不可写时降为 WARNING（目录本身可写，判 ERROR 会让 `--quiet` 直接退出 1）；错误信息带上具体原因，不再只写「runtime 异常」。
- 以 root 运行时在通过结论与修复建议中显式标注：`is_writable()` 以当前进程身份判断、root 视角恒为 true，需用站点用户复核（`sudo -u <站点用户> php think wise:health:check`）。

## [1.0.3] - 2026-11-25

### Added
- 新增安全体检：后台安全入口、验证码、调试模式、弱口令与包配置检查，含超管页面与顶栏入口。

### Changed
- 调试模式检查在体检场景下仅提示；顶栏入口排序固定，避免被其他模块挤占。

## [1.0.0] - 2024-01-01

- Initial release

[1.0.0]: https://github.com/hiwiseadmin/wise-health-check/releases/tag/v1.0.0

[1.0.3]: https://github.com/hiwiseadmin/wise-health-check/releases/tag/v1.0.3

[1.0.4]: https://github.com/hiwiseadmin/wise-health-check/releases/tag/v1.0.4

[Unreleased]: https://github.com/hiwiseadmin/wise-health-check/compare/v1.0.5...HEAD
[1.0.5]: https://github.com/hiwiseadmin/wise-health-check/releases/tag/v1.0.5
