<?php
declare(strict_types=1);

namespace wise\health\security\contract;

use wise\health\contract\CheckerInterface;

/**
 * 安全体检检查器接口
 *
 * 在通用检测器（CheckerInterface）之上，额外要求提供稳定的检查项标识 code。
 * code 用于前端 DOM 锚点、结果定位与后续持久化，不随文案变化，
 * 由 SecurityAuditManager 汇总为「安全体检」报告时消费。
 *
 * 实现类同时满足 CheckerInterface，因此也可被 CheckManager 注册进
 * `wise-health-check.checker` 列表，供 CLI / 告警复用。
 */
interface SecurityCheckInterface extends CheckerInterface
{
    /**
     * 稳定的检查项标识（如 entry / captcha / app_debug）
     *
     * 仅允许小写字母、数字与下划线，且在同一应用内唯一。
     */
    public function code(): string;
}
