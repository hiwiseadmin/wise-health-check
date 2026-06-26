<?php
declare(strict_types=1);

namespace wise\health;

use wise\auth\trait\ServiceTrait;

/**
 * WiseHealthCheck 服务提供者
 *
 * 通过 composer.json 的 extra.think.services 自动注册。
 *
 * 职责：
 * 1. 合并配置文件（通过 ServiceTrait）
 * 2. 注册控制台命令（wise:health:check、wise:health:publish）
 * 3. 注册 Web 路由
 */
class Service extends \think\Service
{
    use ServiceTrait;

    /**
     * 注册服务
     */
    public function register(): void
    {
        // 合并包默认配置到全局配置
        $this->mergeConfig('wise-health-check');
    }

    /**
     * 启动服务
     */
    public function boot(): void
    {
        // 注册 Web 健康检查路由
        $webEnabled = config('wise-health-check.web_enabled', false);
        if ($webEnabled && !$this->app->runningInConsole()) {
            $routePath = config('wise-health-check.route_path', '/admin/health');
            $this->app->route->get($routePath, function () {
                $checkManager = $this->app->make(\wise\health\manager\CheckManager::class);
                return json($checkManager->runAll());
            });
        }

        // 注册控制台命令（仅 CLI 模式）
        if ($this->app->runningInConsole()) {
            $this->commands([
                command\Check::class,
                command\Publish::class,
                command\EnvCheck::class,
                command\EnvPublish::class,
            ]);
        }
    }
}