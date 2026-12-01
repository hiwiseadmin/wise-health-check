<?php
declare(strict_types=1);

namespace wise\health\manager;

use think\App;
use wise\health\context\HealthContext;
use wise\health\contract\CheckerInterface;
use wise\health\result\CheckResult;

/**
 * 检测器管理器
 *
 * 负责：
 * - 根据配置加载检测器
 * - 按顺序执行所有检测器
 * - 收集检测结果
 * - 生成汇总报告
 */
class CheckManager
{
    /**
     * ThinkPHP 应用实例
     * @var App
     */
    private App $app;

    /**
     * 包配置
     * @var array
     */
    private array $config;

    /**
     * 配置键前缀（空字符串表示默认 'checker'/'production_extra_checks'；
     * 'environment_' 表示 'environment_checker'/'environment_production_extra_checks'）
     * @var string
     */
    private string $configPrefix = '';

    /**
     * 检测器实例列表
     * @var CheckerInterface[]
     */
    private array $checkers = [];

    /**
     * 检测结果列表
     * @var CheckResult[]
     */
    private array $results = [];

    /**
     * 健康上下文
     * @var HealthContext|null
     */
    private ?HealthContext $context = null;

    public function __construct(App $app, array $config = [])
    {
        $this->app    = $app;
        $this->config = $config;
    }

    /**
     * 设置配置键前缀
     *
     * @param string $prefix 如 ''（默认）或 'environment_'
     */
    public function setConfigPrefix(string $prefix): void
    {
        $this->configPrefix = $prefix;
    }

    /**
     * 加载检测器
     *
     * 从配置读取检测器列表并实例化，生产环境自动追加额外检测项。
     */
    public function loadCheckers(): void
    {
        $context = $this->getContext();

        $checkerKey = $this->configPrefix . 'checker';
        $checkerClasses = $this->config[$checkerKey] ?? [];

        if ($context->isProduction()) {
            $extraKey = $this->configPrefix . 'production_extra_checks';
            $extraChecks = $this->config[$extraKey] ?? [];
            $checkerClasses = array_merge($checkerClasses, $extraChecks);
        }

        $this->checkers = [];
        foreach ($checkerClasses as $class) {
            if (class_exists($class)) {
                $checker = $this->app->make($class);
                if ($checker instanceof CheckerInterface) {
                    $this->checkers[] = $checker;
                }
            }
        }
    }

    /**
     * 执行所有检测器
     */
    public function runAll(): array
    {
        $context = $this->getContext();

        if (empty($this->checkers)) {
            $this->loadCheckers();
        }

        $this->results = [];
        foreach ($this->checkers as $checker) {
            try {
                $result = $checker->run($context);
            } catch (\Throwable $e) {
                $result = CheckResult::error(
                    $checker->name(),
                    '检测项执行失败：' . $e->getMessage(),
                    '请检查该检测项依赖的服务/配置是否可用后重试。'
                );
            }

            $result->name = $checker->name();

            if ($result->hasIssue() && empty($result->fixSuggestion)) {
                $result->fixSuggestion = $checker->getFixSuggestion();
            }

            $this->results[] = $result;
        }

        return $this->results;
    }

    /**
     * 获取检测结果列表
     *
     * @return CheckResult[]
     */
    public function getResults(): array
    {
        return $this->results;
    }

    /**
     * 获取失败项列表（status != ok）
     *
     * @return CheckResult[]
     */
    public function getFailedItems(): array
    {
        return array_filter($this->results, fn(CheckResult $r) => $r->hasIssue());
    }

    /**
     * 获取错误项列表
     *
     * @return CheckResult[]
     */
    public function getErrorItems(): array
    {
        return array_filter($this->results, fn(CheckResult $r) => $r->isError());
    }

    /**
     * 是否全部正常
     */
    public function isAllOk(): bool
    {
        foreach ($this->results as $result) {
            if (!$result->isOk()) {
                return false;
            }
        }
        return true;
    }

    /**
     * 汇总结果统计
     */
    public function getSummary(): array
    {
        $total   = count($this->results);
        $ok      = 0;
        $warning = 0;
        $error   = 0;

        foreach ($this->results as $result) {
            switch ($result->status) {
                case CheckResult::STATUS_OK:
                    $ok++;
                    break;
                case CheckResult::STATUS_WARNING:
                    $warning++;
                    break;
                case CheckResult::STATUS_ERROR:
                    $error++;
                    break;
            }
        }

        return [
            'total'   => $total,
            'ok'      => $ok,
            'warning' => $warning,
            'error'   => $error,
            'all_ok'  => ($error === 0 && $warning === 0),
        ];
    }

    /**
     * 获取健康上下文（懒加载单例）
     */
    public function getContext(): HealthContext
    {
        if ($this->context === null) {
            $this->context = new HealthContext($this->app, $this->config);
        }
        return $this->context;
    }

    /**
     * 获取包配置
     */
    public function getConfig(): array
    {
        return $this->config;
    }
}
