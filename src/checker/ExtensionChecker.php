<?php
declare(strict_types=1);

namespace wise\health\checker;

use wise\health\context\HealthContext;
use wise\health\contract\CheckerInterface;
use wise\health\result\CheckResult;

/**
 * PHP 扩展检测器
 *
 * 检测 composer.json 中声明的 PHP 扩展是否已加载。
 */
class ExtensionChecker implements CheckerInterface
{
    /** @var string[] 必需扩展列表 */
    private const REQUIRED_EXTENSIONS = [
        'json',
        'mbstring',
        'openssl',
        'pdo',
        'curl',
        'fileinfo',
        'tokenizer',
    ];

    /** @var string[] 推荐扩展列表 */
    private const RECOMMENDED_EXTENSIONS = [
        'redis',
        'gd',
        'bcmath',
        'intl',
        'zip',
        'xml',
    ];

    private string $fixSuggestion = '';

    public function name(): string
    {
        return 'PHP 扩展';
    }

    public function run(HealthContext $context): CheckResult
    {
        $missing = [];
        $recommendMissing = [];
        $loaded = [];

        // 检测必需扩展
        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            if (extension_loaded($ext)) {
                $loaded[] = $ext;
            } else {
                $missing[] = $ext;
            }
        }

        // 检测推荐扩展
        foreach (self::RECOMMENDED_EXTENSIONS as $ext) {
            if (!extension_loaded($ext)) {
                $recommendMissing[] = $ext;
            }
        }

        if (!empty($missing)) {
            $list = implode('、', $missing);
            $cmds = $this->buildInstallCommands($missing);
            $this->fixSuggestion = "缺失必需扩展：{$list}。\n安装命令：\n" . implode("\n", $cmds);

            return CheckResult::error(
                $this->name(),
                "缺失 " . count($missing) . " 个必需扩展：{$list}",
                $this->fixSuggestion,
                [
                    'missing'           => $missing,
                    'recommend_missing' => $recommendMissing,
                    'loaded'            => $loaded,
                    'install_commands'  => $cmds,
                ]
            );
        }

        $message = '所有必需扩展已加载';
        $status  = CheckResult::STATUS_OK;

        if (!empty($recommendMissing)) {
            $list = implode('、', $recommendMissing);
            $cmds = $this->buildInstallCommands($recommendMissing);
            $this->fixSuggestion = "建议安装推荐扩展：{$list}。\n安装命令：\n" . implode("\n", $cmds);

            return CheckResult::warning(
                $this->name(),
                "必需扩展已加载，但建议安装以下扩展：{$list}",
                $this->fixSuggestion,
                [
                    'loaded'            => $loaded,
                    'recommend_missing' => $recommendMissing,
                    'install_commands'  => $cmds,
                ]
            );
        }

        return CheckResult::ok(
            $this->name(),
            '所有必需及推荐扩展均已加载',
            [
                'loaded' => array_merge($loaded, self::RECOMMENDED_EXTENSIONS),
            ]
        );
    }

    /**
     * 根据缺失扩展生成安装命令
     */
    private function buildInstallCommands(array $extensions): array
    {
        $phpVersion = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        $commands = [];

        foreach ($extensions as $ext) {
            // 通用命令：使用 pecl 或 apt
            if (in_array($ext, ['redis', 'gd', 'intl', 'zip', 'xml', 'bcmath'])) {
                $commands[] = "# 安装 {$ext} 扩展（Debian/Ubuntu）";
                $commands[] = "sudo apt install php{$phpVersion}-{$ext}";
            } elseif ($ext === 'fileinfo' || $ext === 'tokenizer' || $ext === 'json') {
                $commands[] = "# {$ext} 通常为 PHP 内置扩展，请检查 php.ini 配置";
                $commands[] = "# 取消注释: extension={$ext}";
            } else {
                $commands[] = "# 安装 {$ext} 扩展";
                $commands[] = "sudo apt install php{$phpVersion}-{$ext}";
                $commands[] = "# 或使用 PECL";
                $commands[] = "sudo pecl install {$ext}";
            }
            $commands[] = '';
        }

        return $commands;
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }
}
