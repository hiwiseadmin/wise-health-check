<?php
declare(strict_types=1);

namespace wise\health\security\checker;

use wise\health\context\HealthContext;
use wise\health\result\CheckResult;
use wise\health\security\contract\SecurityCheckInterface;

/**
 * 安全体检项：后台安全入口
 *
 * 读取宿主 config/entry.php：
 * - enabled + entry_list 均就绪 → 通过；
 * - 否则判为高风险，并给出开启指引。
 *
 * 宿主未提供 entry 配置（例如非 WiseAdmin 宿主）时跳过本项，不做判定。
 */
class AdminEntryChecker implements SecurityCheckInterface
{
    private string $fixSuggestion = '';

    public function code(): string
    {
        return 'entry';
    }

    public function name(): string
    {
        return '后台安全入口';
    }

    public function run(HealthContext $context): CheckResult
    {
        $entryConfig = $context->config('entry');

        // 宿主未提供安全入口配置：跳过，避免对无此能力的应用误报风险
        if (!is_array($entryConfig) || $entryConfig === []) {
            return CheckResult::ok(
                $this->name(),
                '当前应用未提供后台安全入口配置（config/entry.php），本项未纳入判定。',
                ['configured' => false]
            );
        }

        $enabled   = (bool) ($entryConfig['enabled'] ?? false);
        $entryList = array_values(array_filter((array) ($entryConfig['entry_list'] ?? [])));

        if ($enabled && !empty($entryList)) {
            return CheckResult::ok(
                $this->name(),
                '访问 /admin 下的任意地址前，须先访问一次安全入口（.env 中的 ADMIN_ENTRY），未命中入口统一返回 404 并计入探测封禁。',
                ['configured' => true, 'enabled' => true]
            );
        }

        $reason = empty($entryList)
            ? '当前 .env 中尚未生成 ADMIN_ENTRY 入口'
            : 'config/entry.php 中 enabled 尚未置为 true';

        $fixLines = [
            '1. 确认 .env 已包含 24 位随机 ADMIN_ENTRY（全新安装会自动生成；也可手动追加一行 ADMIN_ENTRY=<随机字符串>，该值属机密信息，切勿外泄）；',
            '2. 编辑 config/entry.php，将 enabled 改为 true；',
            '3. 保存并清理配置缓存。此后访问后台前需先访问入口地址（形如 ' . $this->domain() . '/{ADMIN_ENTRY}），并支持在同一 IP 探测达到阈值后临时封禁；',
            '若怀疑入口泄露：修改 .env 中的 ADMIN_ENTRY 并清理缓存即可立即生效。',
        ];

        $this->fixSuggestion = implode("\n", $fixLines);

        return CheckResult::error(
            $this->name(),
            '访问 /admin 后台无需经过安全入口校验，后台真实地址固定，存在被扫描、暴力破解与直接探测的风险。（' . $reason . '）',
            $this->fixSuggestion,
            ['configured' => true, 'enabled' => false, 'fix_lines' => $fixLines]
        );
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }

    /**
     * 当前站点域名（CLI 环境下无请求上下文时降级为空串）
     */
    private function domain(): string
    {
        try {
            return (string) request()->domain();
        } catch (\Throwable $e) {
            return '';
        }
    }
}
