<?php
declare(strict_types=1);

namespace wise\health\checker;

use wise\health\context\HealthContext;
use wise\health\contract\CheckerInterface;
use wise\health\result\CheckResult;

/**
 * 环境变量检测器
 *
 * 检测 .env 文件存在性、APP_ENV 有效性、关键配置项完整性。
 */
class EnvFileChecker implements CheckerInterface
{
    /** @var string[] 关键环境变量 */
    private const REQUIRED_VARS = [
        'APP_DEBUG',
        'DB_HOST',
        'DB_NAME',
        'DB_USER',
    ];

    /** @var string[] 有效的 APP_ENV 值 */
    private const VALID_ENVS = ['local', 'development', 'testing', 'production', 'staging'];

    private string $fixSuggestion = '';

    public function name(): string
    {
        return '环境变量';
    }

    public function run(HealthContext $context): CheckResult
    {
        $rootPath     = $context->getRootPath();
        $envFile      = $rootPath . '.env';
        $envExists    = file_exists($envFile);
        $currentEnv   = $context->getEnv();
        $issues       = [];
        $missingVars  = [];

        // 1. 检测 .env 文件
        if (!$envExists) {
            $this->fixSuggestion = ".env 文件不存在。请在项目根目录创建 .env 文件，可参考 .env.example。";
            return CheckResult::error(
                $this->name(),
                '.env 文件不存在',
                $this->fixSuggestion,
                ['env_file' => false]
            );
        }

        // 2. 检测 APP_ENV 有效性
        if (!empty($currentEnv) && !in_array($currentEnv, self::VALID_ENVS, true)) {
            $issues[] = "APP_ENV 值 \"{$currentEnv}\" 非标准值，建议使用 local/production/testing/development/staging";
        }

        // 3. 检测关键变量
        foreach (self::REQUIRED_VARS as $var) {
            $value = $context->env($var);
            if ($value === null || $value === '') {
                $missingVars[] = $var;
            }
        }

        // 汇总结果
        if (empty($issues) && empty($missingVars)) {
            return CheckResult::ok(
                $this->name(),
                ".env 文件存在，APP_ENV=\"{$currentEnv}\"，关键配置项完整",
                [
                    'env_file' => true,
                    'app_env'  => $currentEnv,
                ]
            );
        }

        $allIssues = array_merge($issues, array_map(fn($v) => "缺少配置项: {$v}", $missingVars));
        $this->fixSuggestion = "请在 .env 文件中补充或修正以下配置：\n"
            . implode("\n", array_map(fn($v) => "{$v}=（请填写值）", $missingVars))
            . (!empty($issues) ? "\n" . implode("\n", $issues) : '');

        return CheckResult::warning(
            $this->name(),
            implode('；', $allIssues),
            $this->fixSuggestion,
            [
                'env_file'     => true,
                'app_env'      => $currentEnv,
                'issues'       => $issues,
                'missing_vars' => $missingVars,
            ]
        );
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }
}
