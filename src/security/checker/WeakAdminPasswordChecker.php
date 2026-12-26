<?php
declare(strict_types=1);

namespace wise\health\security\checker;

use think\facade\Db;
use wise\health\context\HealthContext;
use wise\health\result\CheckResult;
use wise\health\security\AdminContext;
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
        $table          = $this->identifier($this->option($context, 'admin_table', 'admins'), 'admins');
        $idField        = $this->identifier($this->option($context, 'admin_id_field', 'id'), 'id');
        $usernameField  = $this->identifier($this->option($context, 'admin_username_field', 'username'), 'username');
        $passwordField  = $this->identifier($this->option($context, 'admin_password_field', 'password'), 'password');
        $statusField    = $this->identifier($this->option($context, 'admin_status_field', 'status'), 'status');
        $activeStatus   = $this->option($context, 'admin_active_status', 1);
        $defaultAdmin   = (string) $this->option($context, 'default_admin_username', 'admin');
        $limit          = (int) $this->option($context, 'weak_password_scan_limit', 20);
        $candidates     = (array) $this->option($context, 'weak_password_candidates', self::DEFAULT_CANDIDATES);

        $superIds = AdminContext::superAdminIds();
        $candidates = array_values(array_filter(array_map('strval', $candidates), static fn($v) => $v !== ''));

        if ($limit <= 0) {
            $limit = 20;
        }

        $rows = Db::name($table)
            ->field(implode(',', array_unique([$idField, $usernameField, $passwordField])))
            ->where($statusField, $activeStatus)
            ->where(function ($query) use ($usernameField, $defaultAdmin, $idField, $superIds) {
                $query->where($usernameField, $defaultAdmin);
                if ($superIds !== []) {
                    $query->whereOr($idField, 'in', $superIds);
                }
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
     * 校验 SQL 标识符（表名 / 字段名来自配置，非用户输入，仍做白名单保护）
     *
     * @param mixed  $value   配置值
     * @param string $default 非法时回退值
     */
    private function identifier($value, string $default): string
    {
        $value = (string) $value;

        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $value) === 1 ? $value : $default;
    }

    /**
     * 读取 security 配置项
     *
     * 先取健康上下文的 security 节，未命中时回退全局点号配置。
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
