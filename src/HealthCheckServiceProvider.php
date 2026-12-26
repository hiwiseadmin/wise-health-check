<?php
declare(strict_types=1);

namespace wise\health;

use wise\support\contracts\EnvSeedProvider;

use wise\support\traits\RegistersMigrations;

use wise\support\traits\ServiceTrait;

/**
 * WiseHealthCheck 服务提供者
 *
 * 通过 composer.json 的 extra.think.services 自动注册。
 *
 * 职责：
 * 1. 合并配置文件（通过 ServiceTrait）
 * 2. 注册控制台命令（wise:health:check）
 * 3. 注册 Web 路由
 * 4. 注册后台顶栏「安全体检」入口（仅超管）
 * 5. 声明 .env 播种契约（EnvSeedProvider）
 */
class HealthCheckServiceProvider extends \think\Service implements EnvSeedProvider
{
    use ServiceTrait;
    use RegistersMigrations;

    /**
     * 声明需要播种到 .env 的检测开关与告警回调凭证
     *
     * - 告警 HTTP/Webhook 地址与签名密钥为可选外部配置，留空占位由用户填写
     * - ENV_CHECK_REDIS_CONNECTION 为静态默认值：与 config/cache.php 自带的 redis 通道同名，
     *   装完即可检测 Redis；改用自己的通道名时直接改这一行即可（播种幂等，不会覆盖既有值）
     */
    public static function envSeeds(): array
    {
        return [
            'ENV_CHECK_REDIS_CONNECTION' => [
                'type'    => 'static',
                'default' => 'redis',
                'comment' => '环境检查 Redis 缓存通道名（config/cache.php 的 stores 键名）',
            ],
            'ENV_CHECK_DB_CONNECTION' => [
                'type'    => 'static',
                'default' => 'mysql',
                'comment' => '环境检查数据库连接名（config/database.php 的 connections 键名）',
            ],
            'ENV_CHECK_ALERT_ENABLED' => [
                'type'    => 'static',
                'default' => 'false',
                'comment' => '环境检查异常时是否允许告警推送（true/false）',
            ],
            'ENV_CHECK_WEB_ENABLED' => [
                'type'    => 'static',
                'default' => 'true',
                'comment' => '是否注册环境检查 Web 端点（true/false）',
            ],
            'ENV_CHECK_ALERT_HTTP_URL' => [
                'type'    => 'external',
                'default' => '',
                'comment' => '环境检查告警 HTTP 回调地址',
            ],
            'ENV_CHECK_ALERT_WEBHOOK_URL' => [
                'type'    => 'external',
                'default' => '',
                'comment' => '环境检查告警 Webhook 地址',
            ],
            'ENV_CHECK_ALERT_WEBHOOK_SECRET' => [
                'type'    => 'external',
                'default' => '',
                'comment' => '环境检查告警 Webhook 签名密钥',
            ],
        ];
    }

    public function register(): void
    {
        $this->app->bind(manager\CheckManager::class, function (\think\App $app) {
            return new manager\CheckManager($app, (array) config('wise-health-check', []));
        });

        $this->commands([
            command\Check::class,
        ]);
    }

    /**
     * 启动服务
     */
    public function boot(): void
    {
        $this->registerMigrations();
        $this->mergeConfig('wise-health-check');

        RouteRegistrar::register();

        $this->registerAdminFrontendModule();
    }

    /**
     * 注册后台顶栏「安全体检」入口到框架扩展点 admin.frontend.module
     *
     * 框架通过 ExtPoint 通用发现并注入前端，不感知具体实现；
     * 卸载本包即自动移除该入口（不落 menus 表）。
     *
     * 非超管：回调返回空 url，宿主直接跳过注入，
     * 因此非超管页面上既无元素、也无请求、无闪烁。
     *
     * priority=100（框架默认值）：顶栏图标排在扩展区靠前位置；
     * 该值同时决定前端挂载次序，见 ExtPoints::ADMIN_FRONTEND_MODULE。
     */
    protected function registerAdminFrontendModule(): void
    {
        if (!defined('WISEADMIN')) {
            return;
        }

        try {
            if (!class_exists(\wise\support\ExtPoint::class) || !class_exists(\wise\support\ExtPoints::class)) {
                return;
            }

            if (!(bool) config('wise-health-check.frontend.enable', true)) {
                return;
            }

            \wise\support\ExtPoint::register(
                \wise\support\ExtPoints::ADMIN_FRONTEND_MODULE,
                'wise-health-check',
                static function (): array {
                    $key = (string) config('wise-health-check.frontend.key', 'healthSecurityBadge');

                    if (!\wise\health\security\AdminContext::isSuperAdmin()) {
                        return ['key' => $key, 'url' => ''];
                    }

                    return ['key' => $key, 'url' => self::frontendEntryUrl()];
                },
                100
            );
        } catch (\Throwable $e) {
        }
    }

    /**
     * 顶栏模块入口 URL
     *
     * 把安全体检的实际端点作为查询参数拼在模块 URL 上：
     * 宿主改写 web.groups.security.prefix 后，前端无需改动即可跟随。
     */
    protected static function frontendEntryUrl(): string
    {
        $version = (string) config('wise-health-check.version', '1.0.4');
        $base    = self::securityBaseUrl();

        return '/statics/plugins/wise-health-check/js/security-badge.js?' . http_build_query([
            'v'     => $version,
            'index' => $base . '/index',
            'stats' => $base . '/stats',
        ]);
    }

    /**
     * 安全体检页面 URL 前缀（与 RouteRegistrar 的 security 分组前缀保持一致）
     */
    protected static function securityBaseUrl(): string
    {
        $prefix = trim((string) config('wise-health-check.web.groups.security.prefix', ''), '/');

        return '/' . ($prefix !== '' ? $prefix : 'admin/security_audit');
    }
}