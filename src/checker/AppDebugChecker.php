<?php
declare(strict_types=1);

namespace wise\health\checker;

use wise\health\context\HealthContext;
use wise\health\contract\CheckerInterface;
use wise\health\result\CheckResult;

/**
 * APP_DEBUG 检测器（仅生产环境）
 *
 * 生产环境下 APP_DEBUG 必须为 false，否则存在安全风险。
 */
class AppDebugChecker implements CheckerInterface
{
    private string $fixSuggestion = '';

    public function name(): string
    {
        return '调试模式';
    }

    public function run(HealthContext $context): CheckResult
    {
        $appDebug = $context->env('APP_DEBUG', 'true');
        $isDebug  = in_array(strtolower((string)$appDebug), ['true', '1', 'on', 'yes'], true);

        if (!$isDebug) {
            return CheckResult::ok(
                $this->name(),
                'APP_DEBUG 已关闭，生产环境安全',
                ['app_debug' => false]
            );
        }

        $this->fixSuggestion = "生产环境下 APP_DEBUG 必须为 false！\n"
            . "  请在 .env 中将 APP_DEBUG 设为 false：\n"
            . "    APP_DEBUG = false\n"
            . "  然后重建配置缓存：\n"
            . "    php think optimize:config";

        return CheckResult::error(
            $this->name(),
            'APP_DEBUG = true！生产环境开启调试模式存在严重安全风险（暴露堆栈信息、配置泄露等）',
            $this->fixSuggestion,
            [
                'app_debug'     => true,
                'current_value' => $appDebug,
            ]
        );
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }
}
