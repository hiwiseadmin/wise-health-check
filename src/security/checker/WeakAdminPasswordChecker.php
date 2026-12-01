<?php
declare(strict_types=1);

namespace wise\health\security\checker;

use think\facade\Db;
use wise\health\context\HealthContext;
use wise\health\result\CheckResult;
use wise\health\security\contract\SecurityCheckInterface;

/**
 * 安全体检项：管理员弱口令
 *
 * 对「默认 admin 账号 + 超级管理员」中启用状态的账号，用一小组常见弱口令做
 * bcrypt 校验（保守收缩，避免对大量账号执行校验拖慢请求）。
 *
 * 表名 / 字段名 / 超管 ID / 候选口令 / 扫描条数均可通过包配置注入，
 * 以适配不同宿主的管理员表结构（表名受 database.prefix 影响）。
 */
class WeakAdminPasswordChecker implements SecurityCheckInterface
{
    /**
     * 默认弱口令候选集
     */
    private const DEFAULT_CANDIDATES = ['123456', 'admin123', 'admin888'];

    private string $fixSuggestion = '';

    public function code(): string
    {
        return 'weak_admin_password';
    }

    public function name(): string
    {
        return '管理员弱口令';
    }

    public function run(HealthContext $context): CheckResult
    {
        $table          = (string) $this->option($context, 'admin_table', 'admins');
        $idField        = (string) $this->option($context, 'admin_id_field', 'id');
        $usernameField  = (string) $this->option($context, 'admin_username_field', 'username');
        $passwordField  = (string) $this->option($context, 'admin_password_field', 'password');
        $statusField    = (string) $this->option($context, 'admin_status_field', 'status');
        $activeStatus   = $this->option($context, 'admin_active_status', 1);
        $defaultAdmin   = (string) $this->option($context, 'default_admin_username', 'admin');
        $limit          = (int) $this->option($context, 'weak_password_scan_limit', 20);
        $candidates     = (array) $this->option($context, 'weak_password_candidates', self::DEFAULT_CANDIDATES);

        $superIds = $this->resolveSuperAdminIds($context);
        $candidates = array_values(array_filter(array_map('strval', $candidates), static fn($v) => $v !== ''));

        if ($limit <= 0) {
            $limit = 20;
        }

        $rows = Db::name($table)
            ->field(implode(',', array_unique([$idField, $usernameField, $passwordField])))
            ->where($statusField, $activeStatus)
            ->where(function ($query) use ($usernameField, $defaultAdmin, $idField, $superIds) {
                $query->where($usernameField, $defaultAdmin)->whereOr($idField, 'in', $superIds);
            })
            ->limit($limit)
            ->select()
            ->toArray();

        $weakUsers = [];

        foreach ($rows as $row) {
            $hash = (string) ($row[$passwordField] ?? '');
            if ($hash === '') {
                continue;
            }

            foreach ($candidates as $candidate) {
                if (password_verify($candidate, $hash)) {
                    $weakUsers[] = (string) ($row[$usernameField] ?? $row[$idField] ?? '');
                    break;
                }
            }
        }

        if (empty($weakUsers)) {
            return CheckResult::ok(
                $this->name(),
                '启用状态的超级管理员 / 默认 admin 账号均未使用常见弱口令，口令强度良好。',
                ['scanned' => count($rows), 'weak' => 0]
            );
        }

        $fixLines = [
            '请为上述账号设置包含大小写字母、数字与符号的长随机密码，并避免多系统复用同一口令；',
            '操作路径：后台「系统管理 → 管理员」中编辑对应账号并重置密码（也可用命令行修改）。',
        ];

        $this->fixSuggestion = implode("\n", $fixLines);

        return CheckResult::error(
            $this->name(),
            '启用状态的管理员账号中，检测到 ' . count($weakUsers) . ' 个使用常见弱口令（' . implode('、', $weakUsers) . '），存在被暴力猜解直接获取后台权限的风险。',
            $this->fixSuggestion,
            ['scanned' => count($rows), 'weak' => count($weakUsers), 'users' => $weakUsers, 'fix_lines' => $fixLines]
        );
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }

    /**
     * 解析超级管理员 ID
     *
     * 依次尝试：包配置 security.super_admin_ids → wise-auth.super_admin_ids → app.super_admin_ids，
     * 均无有效值时回退 [1]（与 WiseAdmin 默认超管一致）。
     *
     * @return array<int, int>
     */
    private function resolveSuperAdminIds(HealthContext $context): array
    {
        $sources = [
            $this->option($context, 'super_admin_ids', null),
            $context->config('wise-auth.super_admin_ids', null),
            $context->config('app.super_admin_ids', null),
        ];

        foreach ($sources as $value) {
            if (!is_array($value) || $value === []) {
                continue;
            }

            $ids = array_values(array_filter(array_map('intval', $value)));
            if ($ids !== []) {
                return $ids;
            }
        }

        return [1];
    }

    /**
     * 读取 security 配置项
     *
     * HealthContext::getConfig 不支持点号路径，故先取 security 节，再回退全局配置。
     */
    private function option(HealthContext $context, string $key, $default = null)
    {
        $security = $context->getConfig('security', []);

        if (is_array($security) && array_key_exists($key, $security)) {
            return $security[$key];
        }

        return $context->config('wise-health-check.security.' . $key, $default);
    }
}
