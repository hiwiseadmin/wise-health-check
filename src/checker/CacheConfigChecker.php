<?php
declare(strict_types=1);

namespace wise\health\checker;

use wise\health\context\HealthContext;
use wise\health\contract\CheckerInterface;
use wise\health\result\CheckResult;

/**
 * 配置缓存检测器（仅生产环境）
 *
 * 生产环境下应启用配置缓存、路由缓存与服务发现缓存，以提升性能。
 */
class CacheConfigChecker implements CheckerInterface
{
    private string $fixSuggestion = '';

    public function name(): string
    {
        return '配置缓存';
    }

    public function run(HealthContext $context): CheckResult
    {
        $rootPath = rtrim($context->getRootPath(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        $configCache = is_file($rootPath . 'runtime' . DIRECTORY_SEPARATOR . 'config.php');
        $routeCache  = is_file($rootPath . 'runtime' . DIRECTORY_SEPARATOR . 'route.php');
        $appMapCache = is_file($rootPath . 'vendor' . DIRECTORY_SEPARATOR . 'services.php');

        $issues = [];
        $okList = [];
        $commands = [];

        if ($configCache) {
            $okList[] = 'config';
        } else {
            $issues[] = 'config 缓存未生成';
            $commands[] = 'php think optimize:config';
        }

        if ($routeCache) {
            $okList[] = 'route';
        } else {
            $issues[] = 'route 缓存未生成';
            $commands[] = 'php think optimize:route';
        }

        if ($appMapCache) {
            $okList[] = 'services';
        } else {
            $issues[] = '服务发现缓存未生成（vendor/services.php）';
            $commands[] = 'php think service:discover';
        }

        if (empty($issues)) {
            return CheckResult::ok(
                $this->name(),
                '配置缓存已全部生成（config + route + services）',
                ['caches' => $okList]
            );
        }

        $this->fixSuggestion = "以下缓存未生成，请在部署时执行：\n  " . implode("\n  ", $commands);

        return CheckResult::warning(
            $this->name(),
            implode('；', $issues),
            $this->fixSuggestion,
            [
                'caches'   => $okList,
                'issues'   => $issues,
                'commands' => $commands,
            ]
        );
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }
}
