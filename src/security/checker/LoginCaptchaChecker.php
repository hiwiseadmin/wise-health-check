<?php
declare(strict_types=1);

namespace wise\health\security\checker;

use wise\health\context\HealthContext;
use wise\health\result\CheckResult;
use wise\health\security\contract\SecurityCheckInterface;

/**
 * 安全体检项：后台登录验证码
 *
 * 读取 wise-auth 登录安全配置（wise-auth.login.captcha）中的验证码开关。
 * 该配置属可选能力，缺失时跳过本项（谁拥有配置谁负责检查）。
 */
class LoginCaptchaChecker implements SecurityCheckInterface
{
    private string $fixSuggestion = '';

    public function code(): string
    {
        return 'captcha';
    }

    public function name(): string
    {
        return '后台登录验证码';
    }

    public function run(HealthContext $context): CheckResult
    {
        $loginSecurity = $context->config('wise-auth.login');

        if (!is_array($loginSecurity) || $loginSecurity === []) {
            return CheckResult::ok(
                $this->name(),
                '当前应用未配置登录安全组件（wise-auth.login），本项未纳入判定。',
                ['configured' => false, 'skipped' => true]
            );
        }

        $captcha = (array) ($loginSecurity['captcha'] ?? []);

        if (!empty($captcha['enabled'])) {
            return CheckResult::ok(
                $this->name(),
                '后台登录已启用验证码（' . (string) ($captcha['driver'] ?? 'gd') . '），可有效提高自动化撞库门槛。',
                ['configured' => true, 'enabled' => true, 'driver' => (string) ($captcha['driver'] ?? 'gd')]
            );
        }

        $fixLines = [
            '1. 编辑 config/wise-auth.php 的 login 段，将 captcha.enabled 改为 true；',
            '2. 按需配置 driver（gd / geetest / tencent / hcaptcha）及对应密钥/站点信息；',
            '3. 建议保留 wise-auth.login.middleware.login_guard.require_captcha_after_failures 的默认阈值（登录失败达到次数后强制验证码），并定期查看「登录安全 → 登录尝试记录」。',
        ];

        $this->fixSuggestion = implode("\n", $fixLines);

        return CheckResult::warning(
            $this->name(),
            '登录表单未启用验证码，脚本可高频提交登录请求尝试口令；建议在登录失败达到阈值后强制验证码。',
            $this->fixSuggestion,
            ['configured' => true, 'enabled' => false, 'fix_lines' => $fixLines]
        );
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }
}
