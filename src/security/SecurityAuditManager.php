<?php
declare(strict_types=1);

namespace wise\health\security;

use wise\health\context\HealthContext;
use wise\health\result\CheckResult;
use wise\health\security\contract\SecurityCheckInterface;

/**
 * 后台安全体检编排器
 *
 * 将分散的后台安全配置项（安全入口 / 登录验证码 / 调试模式 / 弱口令 / 包配置）
 * 聚合为统一的只读「安全体检」报告，供后台页面与顶栏徽标消费。
 *
 * 设计要点：
 * - 检查项来自配置 `wise-health-check.security.checker`，按顺序执行；
 * - 每个检查项实现 SecurityCheckInterface（复用 CheckerInterface 契约），
 *   同一份逻辑可被本编排器汇总，也可加入 CheckManager 用作 CLI / 告警检测器；
 * - 输出条目固定包含：'code','title','desc','status','level','fix','skipped'，
 *   level ∈ success / warning / danger；
 * - 逐项 try/catch：单个检查项异常不会导致整个报告为空（隔离为一条待处理项）；
 * - 全部检查均为只读探测，不做任何写操作。
 *
 * 宿主适配项（通过配置注入，避免包硬编码宿主资产）：
 * - 管理员表 / 字段名：security.admin_table 等
 * - 超级管理员 ID：security.super_admin_ids → wise-auth.super_admin_ids → app.super_admin_ids
 */
class SecurityAuditManager
{
    /**
     * 体检项状态：通过
     */
    public const STATUS_OK = 'ok';

    /**
     * 体检项状态：存在风险
     */
    public const STATUS_RISK = 'risk';

    /**
     * 体检等级：通过
     */
    public const LEVEL_SUCCESS = 'success';

    /**
     * 体检等级：建议处理
     */
    public const LEVEL_WARNING = 'warning';

    /**
     * 体检等级：尽快处理
     */
    public const LEVEL_DANGER = 'danger';

    /**
     * 执行全部安全体检
     *
     * @return array<int, array{code:string,title:string,desc:string,status:string,level:string,fix:?array<int,string>,skipped:bool}>
     */
    public static function checks(): array
    {
        $checks = [];

        foreach (static::results() as $entry) {
            $checks[] = static::present($entry['code'], $entry['result']);
        }

        return $checks;
    }

    /**
     * 执行全部安全体检，返回原始检测结果（供 CLI / 告警等复用）
     *
     * @return array<int, array{code:string,result:CheckResult}>
     */
    public static function results(): array
    {
        $context = static::context();
        $entries = [];

        foreach (static::checkerClasses() as $class) {
            $checker = static::resolveChecker($class);
            if ($checker === null) {
                continue;
            }

            $code = $checker->code();

            try {
                $result = $checker->run($context);
                $result->name = $checker->name();

                if ($result->hasIssue() && $result->fixSuggestion === '') {
                    $result->fixSuggestion = $checker->getFixSuggestion();
                }
            } catch (\Throwable $e) {
                error_log(sprintf('WiseHealthCheck 安全体检项 %s 执行失败: %s', $code, $e->getMessage()));
                $result = CheckResult::warning(
                    $checker->name(),
                    '检查项执行失败，请检查该项依赖的服务/配置是否可用后重试。',
                    '请检查该项依赖的服务/配置是否可用后重试。'
                );
            }

            $entries[] = ['code' => $code, 'result' => $result];
        }

        return $entries;
    }

    /**
     * 汇总体检结果（供徽标 / 页面统计）
     *
     * @param array $checks checks() 返回值
     * @return array{total:int,ok:int,danger:int,warning:int,skipped:int,pending:int,checked_at:string}
     */
    public static function summarize(array $checks): array
    {
        $ok = $danger = $warning = $skipped = 0;

        foreach ($checks as $item) {
            if (!empty($item['skipped'])) {
                $skipped++;
                continue;
            }

            switch ($item['level'] ?? '') {
                case self::LEVEL_DANGER:
                    $danger++;
                    break;
                case self::LEVEL_WARNING:
                    $warning++;
                    break;
                default:
                    $ok++;
                    break;
            }
        }

        return [
            'total'      => count($checks),
            'ok'         => $ok,
            'danger'     => $danger,
            'warning'    => $warning,
            'skipped'    => $skipped,
            'pending'    => $danger + $warning,
            'checked_at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * 配置的检查器类名列表
     *
     * @return array<int, string>
     */
    protected static function checkerClasses(): array
    {
        $classes = (array) config('wise-health-check.security.checker', []);

        return array_values(array_filter($classes, static fn($class) => is_string($class) && $class !== ''));
    }

    /**
     * 实例化检查器；不存在或未实现契约时返回 null（静默跳过，与 CheckManager 行为一致）
     */
    protected static function resolveChecker(string $class): ?SecurityCheckInterface
    {
        if (!class_exists($class)) {
            return null;
        }

        try {
            $checker = app()->make($class);
        } catch (\Throwable $e) {
            return null;
        }

        return $checker instanceof SecurityCheckInterface ? $checker : null;
    }

    /**
     * 构造检测上下文
     */
    protected static function context(): HealthContext
    {
        return new HealthContext(app(), (array) config('wise-health-check', []));
    }

    /**
     * 将检测结果适配为体检报告条目
     *
     * @return array{code:string,title:string,desc:string,status:string,level:string,fix:?array<int,string>,skipped:bool}
     */
    protected static function present(string $code, CheckResult $result): array
    {
        return [
            'code'    => $code,
            'title'   => $result->name,
            'desc'    => $result->message,
            'status'  => $result->isOk() ? self::STATUS_OK : self::STATUS_RISK,
            'level'   => static::level($result->status),
            'fix'     => static::fixLines($result),
            'skipped' => static::isSkipped($result),
        ];
    }

    /**
     * 是否为「未纳入判定」的跳过项
     */
    protected static function isSkipped(CheckResult $result): bool
    {
        return $result->isOk() && !empty($result->data['skipped']);
    }

    /**
     * 检测状态 → 体检等级
     */
    protected static function level(string $status): string
    {
        return match ($status) {
            CheckResult::STATUS_OK      => self::LEVEL_SUCCESS,
            CheckResult::STATUS_ERROR   => self::LEVEL_DANGER,
            default                     => self::LEVEL_WARNING,
        };
    }

    /**
     * 归一化修复建议为字符串数组
     *
     * 优先取检测结果 data.fix_lines（检查器可显式提供分步建议），
     * 否则按换行拆分 fixSuggestion。
     *
     * @return array<int, string>|null 通过项或空建议返回 null
     */
    protected static function fixLines(CheckResult $result): ?array
    {
        if ($result->isOk()) {
            return null;
        }

        $lines = $result->data['fix_lines'] ?? null;

        if (!is_array($lines)) {
            $lines = preg_split('/\r\n|\r|\n/', (string) $result->fixSuggestion) ?: [];
        }

        $lines = array_values(array_filter(
            array_map(static fn($line) => trim((string) $line), $lines),
            static fn($line) => $line !== ''
        ));

        return $lines === [] ? null : $lines;
    }
}
