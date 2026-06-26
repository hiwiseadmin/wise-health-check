<?php
declare(strict_types=1);

namespace wise\health\checker;

use wise\health\context\HealthContext;
use wise\health\contract\CheckerInterface;
use wise\health\result\CheckResult;

/**
 * 目录权限检测器
 *
 * 检测关键目录是否可读可写。
 */
class DirectoryPermissionChecker implements CheckerInterface
{
    private string $fixSuggestion = '';

    public function name(): string
    {
        return '目录权限';
    }

    public function run(HealthContext $context): CheckResult
    {
        $directories = $context->getConfig('check_directories', []);
        $rootPath    = $context->getRootPath();

        $unreadable = [];
        $unwritable = [];
        $okList     = [];

        foreach ($directories as $dir) {
            $fullPath = rtrim($rootPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . trim($dir, DIRECTORY_SEPARATOR);

            if (!is_dir($fullPath)) {
                $unreadable[] = [
                    'path'   => $dir,
                    'reason' => '目录不存在',
                ];
                continue;
            }

            $readable = is_readable($fullPath);
            $writable = is_writable($fullPath);

            if ($readable && $writable) {
                $perms = $this->getPerms($fullPath);
                $okList[] = ['path' => $dir, 'perms' => $perms];
            } else {
                if (!$readable) {
                    $unreadable[] = [
                        'path'   => $dir,
                        'perms'  => $this->getPerms($fullPath),
                        'reason' => '不可读',
                    ];
                }
                if (!$writable) {
                    $unwritable[] = [
                        'path'   => $dir,
                        'perms'  => $this->getPerms($fullPath),
                        'reason' => '不可写',
                    ];
                }
            }
        }

        // 构建修复建议
        $commands = [];
        foreach ($unwritable as $item) {
            $commands[] = "chmod -R 775 " . $rootPath . $item['path'];
        }
        foreach ($unreadable as $item) {
            $commands[] = "chmod -R 755 " . $rootPath . $item['path'];
        }

        $totalIssues = count($unreadable) + count($unwritable);

        if ($totalIssues === 0) {
            return CheckResult::ok(
                $this->name(),
                '所有关键目录权限正常',
                ['directories' => $okList]
            );
        }

        $names = array_map(fn($i) => $i['path'], array_merge($unwritable, $unreadable));
        $this->fixSuggestion = "以下目录权限异常，请执行：\n" . implode("\n", $commands);

        // 目录不存在或不可写入均视为 error
        return new CheckResult(
            CheckResult::STATUS_ERROR,
            $this->name(),
            "以下目录权限异常：" . implode('、', $names),
            $this->fixSuggestion,
            [
                'unreadable' => $unreadable,
                'unwritable' => $unwritable,
                'ok'         => $okList,
                'commands'   => $commands,
            ]
        );
    }

    /**
     * 获取目录权限字符串
     */
    private function getPerms(string $path): string
    {
        $perms = @fileperms($path);
        if ($perms === false) {
            return 'unknown';
        }
        return substr(sprintf('%o', $perms), -4);
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }
}
