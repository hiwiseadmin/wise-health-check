<?php
declare(strict_types=1);

namespace wise\health\checker;

use wise\health\context\HealthContext;
use wise\health\contract\CheckerInterface;
use wise\health\result\CheckResult;

/**
 * PHP 版本检测器
 *
 * 检测当前 PHP 版本是否满足最低要求。
 */
class PhpVersionChecker implements CheckerInterface
{
    private string $fixSuggestion = '';

    public function name(): string
    {
        return 'PHP 版本';
    }

    public function run(HealthContext $context): CheckResult
    {
        $minVersion = $context->getConfig('thresholds.php_min_version', '8.0.0');
        $currentVersion = PHP_VERSION;

        if (version_compare($currentVersion, $minVersion, '>=')) {
            return CheckResult::ok(
                $this->name(),
                "PHP {$currentVersion}，满足最低版本要求（≥ {$minVersion}）",
                [
                    'current'  => $currentVersion,
                    'required' => $minVersion,
                    'sapi'     => PHP_SAPI,
                ]
            );
        }

        $this->fixSuggestion = "当前 PHP 版本 {$currentVersion}，不满足最低要求（≥ {$minVersion}）。请升级 PHP 版本。";
        return CheckResult::error(
            $this->name(),
            "当前 PHP 版本 {$currentVersion}，不满足最低要求（≥ {$minVersion}）",
            $this->fixSuggestion,
            [
                'current'  => $currentVersion,
                'required' => $minVersion,
            ]
        );
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }
}
