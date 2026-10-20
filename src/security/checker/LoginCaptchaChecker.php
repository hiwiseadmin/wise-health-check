<?php
declare(strict_types=1);

namespace wise\health\security\checker;

use wise\health\context\HealthContext;
use wise\health\result\CheckResult;
use wise\health\security\contract\SecurityCheckInterface;

/**
 * 安全体检项：后台登录验证码
 *
 * 读取 wise-login-security 包的 captcha 配置。
 * 该配置属另一个可选包，缺失时跳过本项（谁拥有配置谁负责检查）。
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
        $loginSecurity = $context->config('wise-login-security');

        // 未安装 / 未启用 wise-login-security：跳过，不做判定
        if (!is_array($loginSecurity) || $loginSecurity === []) {
            return CheckResult::ok(
                $this->name(),
                '当前应用未安装或未启用登录安全组件（wise-login-security），本项未纳入判定。',
                ['configured' => false]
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
            '1. 编辑 config/wise-login-security.php，将 captcha.enabled 改为 true；',
            '2. 按需配置驱动（gd / geetest / tencent / hcaptcha）及对应密钥/站点信息；',
            '3. 建议保留 require_captcha_after_failures 的默认阈值（登录失败达到次数后强制验证码），并定期查看「登录安全 → 登录尝试记录」。',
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
