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

        if (config('wise-health-check.web_enabled', null) === false) {
            $config['enable'] = false;
        }
        if (empty($config['prefix'])) {
            $config['prefix'] = trim((string) config('wise-health-check.route_path', '/admin/health'), '/');
        }
        return $config;
    }

    protected function define(array $config): void
    {
        $this->group('health', function () {
            Route::get('', function () {
                if (!\wise\health\security\AdminContext::isSuperAdmin()) {
                    return json(['code' => 403, 'msg' => '仅超级管理员可访问健康检查'], 403);
                }

                $checkManager = app()->make(\wise\health\manager\CheckManager::class);
                $results      = $checkManager->runAll();

                return json([
                    'summary' => $checkManager->getSummary(),
                    'results' => array_map(static fn($r) => $r->toArray(), $results),
                ]);
            });
        });

        if (!class_exists(\app\admin\controller\BaseController::class)) {
            return;
        }

        $this->group('security', static function (): void {
            Route::get('index', 'wise\health\controller\admin\SecurityAudit@index');
            Route::get('stats', 'wise\health\controller\admin\SecurityAudit@stats');
        });
    }
}
