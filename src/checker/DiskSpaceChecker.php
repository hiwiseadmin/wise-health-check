<?php
declare(strict_types=1);

namespace wise\health\checker;

use wise\health\context\HealthContext;
use wise\health\contract\CheckerInterface;
use wise\health\result\CheckResult;

/**
 * 磁盘空间检测器
 *
 * 检测项目所在分区剩余空间，低于阈值告警。
 */
class DiskSpaceChecker implements CheckerInterface
{
    private string $fixSuggestion = '';

    public function name(): string
    {
        return '磁盘空间';
    }

    public function run(HealthContext $context): CheckResult
    {
        $rootPath       = $context->getRootPath();
        $thresholdPercent = (int)$context->getConfig('thresholds.disk_free_percent', 20);
        $thresholdGb    = (int)$context->getConfig('thresholds.disk_free_gb', 5);
        $thresholdBytes = $thresholdGb * 1024 * 1024 * 1024;

        // 获取磁盘空间信息
        $freeBytes  = (float)@disk_free_space($rootPath);
        $totalBytes = (float)@disk_total_space($rootPath);

        // 如果获取失败（Windows 某些情况下）
        if ($totalBytes <= 0) {
            return CheckResult::warning(
                $this->name(),
                '无法获取磁盘空间信息',
                '',
                ['available' => false]
            );
        }

        $freePercent = round(($freeBytes / $totalBytes) * 100, 2);
        $freeGb      = round($freeBytes / (1024 * 1024 * 1024), 2);
        $totalGb     = round($totalBytes / (1024 * 1024 * 1024), 2);

        $usedPercent = round(100 - $freePercent, 2);

        // 检查阈值
        $isLowPercent = $freePercent < $thresholdPercent;
        $isLowSpace   = $freeBytes < $thresholdBytes;

        if ($isLowPercent || $isLowSpace) {
            $this->fixSuggestion = "磁盘空间不足！\n"
                . "  当前容量：{$totalGb} GB\n"
                . "  已用空间：{$usedPercent}%\n"
                . "  剩余空间：{$freeGb} GB（{$freePercent}%）\n"
                . "  建议清理日志、缓存文件或扩容磁盘。\n"
                . "  清理命令示例：\n"
                . "    php think clear         # 清除缓存\n"
                . "    rm -rf runtime/cache/*  # 清理运行时缓存\n"
                . "    find runtime/logs -mtime +30 -delete  # 删除30天前的日志";

            return CheckResult::warning(
                $this->name(),
                "磁盘剩余空间不足！已用 {$usedPercent}%，剩余 {$freeGb}GB（{$freePercent}%）",
                $this->fixSuggestion,
                [
                    'total_gb'     => $totalGb,
                    'free_gb'      => $freeGb,
                    'free_percent' => $freePercent,
                    'threshold_percent' => $thresholdPercent,
                    'threshold_gb' => $thresholdGb,
                ]
            );
        }

        return CheckResult::ok(
            $this->name(),
            "磁盘空间充足，总计 {$totalGb}GB，剩余 {$freeGb}GB（{$freePercent}%）",
            [
                'total_gb'     => $totalGb,
                'free_gb'      => $freeGb,
                'free_percent' => $freePercent,
            ]
        );
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }
}
