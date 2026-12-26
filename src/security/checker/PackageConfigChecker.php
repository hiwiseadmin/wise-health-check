<?php
declare(strict_types=1);

namespace wise\health\security\checker;

use wise\health\context\HealthContext;
use wise\health\result\CheckResult;
use wise\health\security\contract\SecurityCheckInterface;
use wise\support\config\ConfigCheckCollector;

/**
 * 安全体检项：wise-* 包配置 / 环境检查
 *
 * 复用 wise-support 的 ConfigCheckCollector 获取各包配置/环境检查的真实执行结果，
 * 全程只读，不写日志、不受冷却影响；未通过的包配置聚合为一条提示，修复建议逐条给出。
 */
class PackageConfigChecker implements SecurityCheckInterface
{
    /**
     * 级别中文名
     */
    private const LEVEL_NAMES = ['warning' => '警告', 'error' => '错误', 'fatal' => '致命'];

    /**
     * 级别严重程度排序
     */
    private const LEVEL_RANK = ['warning' => 1, 'error' => 2, 'fatal' => 3];

    private string $fixSuggestion = '';

    public function code(): string
    {
        return 'package_configs';
    }

    public function name(): string
    {
        return 'wise-* 包配置 / 环境检查';
    }

    public function run(HealthContext $context): CheckResult
    {
        if (!class_exists(ConfigCheckCollector::class)) {
            return CheckResult::ok(
                $this->name(),
                '当前环境未安装 wise-support 配置检查组件，本项未纳入判定。',
                ['available' => false, 'skipped' => true]
            );
        }

        try {
            $details = app(ConfigCheckCollector::class)->detail();
        } catch (\Throwable $e) {
            error_log(sprintf('WiseHealthCheck 包配置检查失败: %s', $e->getMessage()));
            return CheckResult::warning(
                $this->name(),
                '读取包配置检查结果时发生异常，请检查 wise-support 配置检查组件是否可用。',
                '请检查 wise-* 包的配置检查项是否可用，或执行 php think env:seed 后重试。',
                ['available' => false]
            );
        }

        if (empty($details)) {
            return CheckResult::ok(
                $this->name(),
                '当前未加载任何注册了配置检查项的 wise-* 包，本项未纳入判定。',
                ['available' => true, 'total' => 0, 'skipped' => true]
            );
        }

        $fixLines = [];
        $failed   = 0;
        $maxRank  = 0;

        foreach ($details as $item) {
            if (!empty($item['passed'])) {
                continue;
            }

            $failed++;
            $level   = (string) ($item['level'] ?? 'warning');
            $maxRank = max($maxRank, self::LEVEL_RANK[$level] ?? 1);

            $hint = (!empty($item['fix']))
                ? (string) $item['fix']
                : '请核对对应 .env 配置项或服务运行状态';

            $fixLines[] = '【' . ($item['id'] ?? '') . '（' . ($item['package'] ?? '') . '｜'
                . (self::LEVEL_NAMES[$level] ?? '警告') . '）】'
                . ($item['message'] ?? '') . '；修复建议：' . $hint;
        }

        if ($failed === 0) {
            return CheckResult::ok(
                $this->name(),
                '已注册的 ' . count($details) . ' 项包配置/环境检查全部通过。',
                ['available' => true, 'total' => count($details), 'failed' => 0]
            );
        }

        $this->fixSuggestion = implode("\n", $fixLines);

        $status = $maxRank >= 2
            ? CheckResult::error(
                $this->name(),
                '检测到 ' . $failed . ' 项 wise-* 包配置/环境检查未通过：API / JWT / OAuth / 登录安全等基础包的密钥、服务连接等配置存在问题，可能影响对应功能甚至整体可用性。',
                $this->fixSuggestion,
                ['available' => true, 'total' => count($details), 'failed' => $failed, 'fix_lines' => $fixLines]
            )
            : CheckResult::warning(
                $this->name(),
                '检测到 ' . $failed . ' 项 wise-* 包配置/环境检查未通过：API / JWT / OAuth / 登录安全等基础包的密钥、服务连接等配置存在问题，可能影响对应功能甚至整体可用性。',
                $this->fixSuggestion,
                ['available' => true, 'total' => count($details), 'failed' => $failed, 'fix_lines' => $fixLines]
            );

        return $status;
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }
}
