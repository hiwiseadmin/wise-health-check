# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

## [1.0.2] - 2026-11-24

### Added
- 安全体检能力：`SecurityAuditManager`（编排/汇总）+ 5 项检查器（后台安全入口、登录验证码、调试模式、管理员弱口令、wise-* 包配置）
- 检查器契约 `SecurityCheckInterface`（在 `CheckerInterface` 之上追加稳定 `code()`，可与 CLI / 告警复用同一实现）
- 后台安全体检页面：`GET /admin/security_audit/index`（页面）与 `/admin/security_audit/stats`（徽标取数，均仅超管）
- 顶栏「安全体检」入口：经 `ExtPoints::ADMIN_FRONTEND_MODULE` 注入，仅超管渲染，不进 menus 表
- 包内视图 `view/security_audit/` 与静态资源 `public/css`、`public/js`（经 `extra.think.publish` 发布）
- 配置项：`version`、`security.*`（表/字段/超管 ID/弱口令候选等宿主适配）、`frontend.*`、`web.groups.security.*`

### Changed
- `AppDebugChecker` 兼顾安全体检场景：非生产环境不再判为异常（仅提示），并统一为单一实现，消除与宿主安全体检的重复判定
- 顶栏入口注册优先级固定为 100（框架默认值），排在 `admin.frontend.module` 清单靠前位置（wise-agent=9999 之后/靠后），使顶栏图标落位确定

## [1.0.0] - 2024-01-01

### Added
- Initial release

[1.0.0]: https://github.com/hiwiseadmin/wise-health-check/releases/tag/v1.0.0

[Unreleased]: https://github.com/hiwiseadmin/wise-health-check/compare/v1.0.2...HEAD
[1.0.2]: https://github.com/hiwiseadmin/wise-health-check/releases/tag/v1.0.2
