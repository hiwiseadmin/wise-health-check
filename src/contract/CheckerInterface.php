<?php
declare(strict_types=1);

namespace wise\health\contract;

use wise\health\context\HealthContext;
use wise\health\result\CheckResult;

/**
 * 检测器接口
 *
 * 所有环境检测器必须实现此接口。
 * CheckManager 通过此接口统一调度所有检测器。
 */
interface CheckerInterface
{
    /**
     * 获取检测项名称（用于表格显示）
     *
     * @return string 检测项中文名称，如 "PHP 版本"、"Redis 连接"
     */
    public function name(): string;

    /**
     * 执行检测
     *
     * @param HealthContext $context 健康上下文（包含 ThinkPHP 应用实例、配置等）
     * @return CheckResult 检测结果
     */
    public function run(HealthContext $context): CheckResult;

    /**
     * 获取修复建议
     *
     * 当检测结果为 warning 或 error 时，返回具体可执行的修复命令或配置指引。
     *
     * @return string 修复建议文本
     */
    public function getFixSuggestion(): string;
}
