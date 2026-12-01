<?php
declare(strict_types=1);

namespace wise\health\checker;

use wise\health\context\HealthContext;
use wise\health\contract\CheckerInterface;
use wise\health\result\CheckResult;

/**
 * 目录权限检测器
 *
 * 检测关键目录是否可读可写，并对 `runtime` 额外检查**顶层已存在条目**的属主：
 * 目录本身可写不代表里面的文件可写 —— 状态文件（menu_sync_state.json）、
 * 清理日志（package_cleanup.log）、升级备份（upgrade-backup/）一旦被 root 身份
 * 的 CLI/composer 创建过，Web 进程就再也写不进去，而这类失败在业务侧普遍被吞掉。
 *
 * 注意「root 视角盲区」：`is_writable()` 以当前进程身份判断，以 root 运行时恒为 true。
 * 因此本检查在结论里显式标注当前是否为 root，并建议用站点用户复核。
 */
class DirectoryPermissionChecker implements CheckerInterface
{
    /** 单次最多列出的不可写条目数（避免报告过长） */
    private const MAX_LISTED = 50;

    private string $fixSuggestion = '';

    public function name(): string
    {
        return '目录权限';
    }

    public function run(HealthContext $context): CheckResult
    {
        $directories = $context->getConfig('check_directories', []);
        $rootPath    = $context->getRootPath();
        $rootView    = function_exists('posix_geteuid') && posix_geteuid() === 0;

        $unreadable  = [];
        $unwritable  = [];
        $entryIssues = [];
        $okList      = [];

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

            if ($writable && $this->isRuntimeDir((string) $dir)) {
                $blocked = $this->scanBlockedEntries($fullPath);

                if ($blocked !== []) {
                    $entryIssues[] = [
                        'path'    => $dir,
                        'perms'   => $this->getPerms($fullPath),
                        'reason'  => sprintf(
                            '%d 项已存在条目当前用户不可写（多为 root 身份的 CLI/composer 创建）',
                            count($blocked)
                        ),
                        'entries' => $blocked,
                    ];
                }
            }
        }

        $user     = $this->currentUser();
        $commands = [];

        foreach (array_merge($unwritable, $entryIssues) as $item) {
            if ($user !== '') {
                $commands[] = 'chown -R ' . $user . ':' . $user . ' ' . $rootPath . $item['path'];
            }
            $commands[] = 'chmod -R 775 ' . $rootPath . $item['path'];
        }

        foreach ($unreadable as $item) {
            $commands[] = 'chmod -R 755 ' . $rootPath . $item['path'];
        }

        $totalIssues = count($unreadable) + count($unwritable);

        if ($totalIssues === 0 && $entryIssues === []) {
            return CheckResult::ok(
                $this->name(),
                $rootView
                    ? '所有关键目录权限正常（注意：当前以 root 运行，is_writable 恒为 true，'
                        . '请用站点用户复核：sudo -u <站点用户> php think wise:health:check）'
                    : '所有关键目录权限正常',
                ['directories' => $okList, 'root_view' => $rootView]
            );
        }

        $issues = [];
        foreach (array_merge($unwritable, $entryIssues, $unreadable) as $item) {
            $reason  = trim((string) ($item['reason'] ?? ''));
            $issues[] = $reason === ''
                ? (string) $item['path']
                : $item['path'] . '（' . $reason . '）';
        }

        $suggestion = "以下目录权限异常，请执行：\n" . implode("\n", $commands);

        if ($rootView) {
            $suggestion .= "\n注意：当前以 root 运行，'可写' 仅代表 root 视角；"
                . '请用站点用户复核：sudo -u <站点用户> php think wise:health:check';
        }

        $this->fixSuggestion = $suggestion;

        $status  = $totalIssues === 0 ? CheckResult::STATUS_WARNING : CheckResult::STATUS_ERROR;
        $message = ($totalIssues === 0 ? '运行期文件存在权限问题：' : '以下目录权限异常：')
            . implode('、', $issues);

        return new CheckResult(
            $status,
            $this->name(),
            $message,
            $this->fixSuggestion,
            [
                'unreadable' => $unreadable,
                'unwritable' => $unwritable,
                'entries'    => $entryIssues,
                'ok'         => $okList,
                'commands'   => $commands,
                'root_view'  => $rootView,
            ]
        );
    }

    /**
     * 是否为 runtime 目录（配置里写的是相对项目根的路径）
     */
    private function isRuntimeDir(string $dir): bool
    {
        return trim(str_replace('\\', '/', $dir), '/') === 'runtime';
    }

    /**
     * 扫描 runtime 顶层「当前用户不可写」的条目
     *
     * 只扫顶层：状态文件、清理日志、upgrade-backup 都在这一层，递归扫描在
     * runtime 目录很大时成本不可控。
     *
     * @return array<int, array{name:string, owner:string, perms:string}>
     */
    private function scanBlockedEntries(string $runtimeDir): array
    {
        $entries = @scandir($runtimeDir);

        if (!is_array($entries)) {
            return [];
        }

        $blocked = [];

        foreach ($entries as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $path = $runtimeDir . DIRECTORY_SEPARATOR . $name;

            if (is_writable($path)) {
                continue;
            }

            $blocked[] = [
                'name'  => $name,
                'owner' => $this->getOwner($path),
                'perms' => $this->getPerms($path),
            ];

            if (count($blocked) >= self::MAX_LISTED) {
                break;
            }
        }

        return $blocked;
    }

    /**
     * 当前进程用户名（无 posix 扩展时返回空串）
     */
    private function currentUser(): string
    {
        if (!function_exists('posix_geteuid')) {
            return '';
        }

        $info = posix_getpwuid(posix_geteuid());

        return is_array($info) && !empty($info['name']) ? (string) $info['name'] : '';
    }

    /**
     * 文件属主名（无法解析时返回 uid 或 unknown）
     */
    private function getOwner(string $path): string
    {
        $uid = @fileowner($path);

        if ($uid === false) {
            return 'unknown';
        }

        if (function_exists('posix_getpwuid')) {
            $info = posix_getpwuid((int) $uid);

            if (is_array($info) && !empty($info['name'])) {
                return (string) $info['name'];
            }
        }

        return (string) $uid;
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
