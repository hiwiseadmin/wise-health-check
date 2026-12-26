<?php
declare(strict_types=1);

namespace wise\health\alert;

/**
 * 告警驱动接口
 *
 * 所有告警渠道必须实现此接口。
 */
interface AlertDriverInterface
{
    /**
     * 发送告警通知
     *
     * @param string $title       告警标题
     * @param string $content     告警内容
     * @param array  $failedItems 失败检测项列表（CheckResult::toArray() 数组）
     * @return bool 发送是否成功
     */
    public function send(string $title, string $content, array $failedItems): bool;

    /**
     * 获取驱动名称
     */
    public function getName(): string;
}
