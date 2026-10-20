<?php

declare(strict_types=1);

namespace wise\health;

use think\facade\Route;
use wise\support\router\RouteRegistrar as BaseRouteRegistrar;

/**
 * WiseHealthCheck 路由注册器（配置驱动）
 *
 * 由 HealthCheckServiceProvider::boot() 调用 RouteRegistrar::register() 注册。
 * 路由路径 / 中间件通过 config('wise-health-check.web') 配置：
 *
 * ```php
 * 'web' => [
 *     'enable' => true,             // 总开关（兼容旧配置 web_enabled）
 *     'prefix' => 'admin/health',   // 兼容旧配置 route_path
 *     'groups' => [
 *         'health' => [
 *             'enable'     => true,
 *             'middleware' => [ \wise\auth\middleware\RbacMiddleware::class ],
 *         ],
 *     ],
 * ],
 * ```
 *
 * @package wise\health
 */
class RouteRegistrar extends BaseRouteRegistrar
{
    protected string $configKey = 'wise-health-check';

    /**
     * 读取 web 配置节，兼容旧版 web_enabled / route_path
     */
    protected function webConfig(): array
    {
        $config = parent::webConfig();

        // 兼容旧配置 web_enabled：宿主显式关闭（false）时覆盖 web.enable
        if (config('wise-health-check.web_enabled', null) === false) {
            $config['enable'] = false;
        }
        // 兼容旧配置 route_path
        if (empty($config['prefix'])) {
            $config['prefix'] = trim((string) config('wise-health-check.route_path', '/admin/health'), '/');
        }
        return $config;
    }

    protected function define(array $config): void
    {
        $this->group('health', function () {
            Route::get('', function () {
                $checkManager = app()->make(\wise\health\manager\CheckManager::class);
                return json($checkManager->runAll());
            });
        });

        // 后台安全体检页面（默认 /admin/security_audit/*）
        //
        // 依赖 WiseAdmin 宿主提供的 admin 控制器基类（视图壳层与响应helper）；
        // 脱离该宿主时跳过注册，避免路由命中后 500。
        if (!class_exists(\app\admin\controller\BaseController::class)) {
            return;
        }

        $this->group('security', static function (): void {
            Route::get('index', 'wise\health\controller\admin\SecurityAudit@index');
            Route::get('stats', 'wise\health\controller\admin\SecurityAudit@stats');
        });
    }
}
