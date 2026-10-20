<?php
declare(strict_types=1);

namespace wise\health\checker;

use wise\health\context\HealthContext;
use wise\health\result\CheckResult;
use wise\health\security\contract\SecurityCheckInterface;

/**
 * APP_DEBUG 检测器
 *
 * 生产环境下 APP_DEBUG 必须为 false，否则存在安全风险；
 * 非生产环境下调试模式属正常现象，仅作提示不判为异常。
 *
 * 本检测器同时实现 SecurityCheckInterface，因此既是
 * `wise-health-check.checker` 的环境检测项（默认仅生产环境注册），
 * 也是 `wise-health-check.security.checker` 的安全体检项 —— 单一实现，避免
 * 「同一配置两套判定」的分歧。
 */
class AppDebugChecker implements SecurityCheckInterface
{
    private string $fixSuggestion = '';

    public function code(): string
    {
        return 'app_debug';
    }

    public function name(): string
    {
        return '调试模式';
    }

    public function run(HealthContext $context): CheckResult
    {
        $appDebug = $this->resolveDebugValue($context);

        if (!$this->isTruthy($appDebug)) {
            return CheckResult::ok(
                $this->name(),
                'APP_DEBUG 已关闭，异常信息不会向访问者暴露堆栈、SQL 语句、文件路径等敏感信息。',
                ['app_debug' => false]
            );
        }

        // 非生产环境：调试模式是常态，仅提示，不判为异常
        if (!$context->isProduction()) {
            return CheckResult::ok(
                $this->name(),
                'APP_DEBUG 处于开启状态；当前环境非生产（' . ($context->getEnv() ?: '未设置') . '），调试模式属正常现象，正式上线前请务必关闭。',
                ['app_debug' => true, 'env' => $context->getEnv()]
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
                'env'           => $context->getEnv(),
                'current_value' => $appDebug,
                'fix_lines'     => [
                    '生产环境下 APP_DEBUG 必须为 false；',
                    '编辑 .env，将 APP_DEBUG 设为 false；',
                    '重建配置缓存：php think optimize:config。',
                ],
            ]
        );
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }

    /**
     * 解析调试开关取值
     *
     * 优先取 .env 的 APP_DEBUG，未声明时回退 config('app.debug')
     * （宿主 config/app.php 中 debug 即由 env('APP_DEBUG', false) 派生）。
     *
     * @return mixed
     */
    private function resolveDebugValue(HealthContext $context)
    {
        $value = $context->env('APP_DEBUG');

        if ($value !== null && $value !== '') {
            return $value;
        }

        return $context->config('app.debug', false);
    }

    /**
     * 宽松布尔判定（兼容 true/1/on/yes 等写法）
     *
     * @param mixed $value
     */
    private function isTruthy($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower((string) $value), ['true', '1', 'on', 'yes'], true);
    }
}
