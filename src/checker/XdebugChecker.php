<?php
declare(strict_types=1);

namespace wise\health\checker;

use wise\health\context\HealthContext;
use wise\health\contract\CheckerInterface;
use wise\health\result\CheckResult;

/**
 * Xdebug 检测器（仅生产环境）
 *
 * 生产环境下 Xdebug 应禁用，否则严重影响性能。
 */
class XdebugChecker implements CheckerInterface
{
    private string $fixSuggestion = '';

    public function name(): string
    {
        return 'Xdebug 扩展';
    }

    public function run(HealthContext $context): CheckResult
    {
        $xdebugLoaded = extension_loaded('xdebug');

        if (!$xdebugLoaded) {
            return CheckResult::ok(
                $this->name(),
                'Xdebug 未加载，生产环境性能正常',
                ['xdebug_loaded' => false]
            );
        }

        // 检查 xdebug 模式
        $mode = ini_get('xdebug.mode') ?: 'unknown';

        $this->fixSuggestion = "生产环境下应禁用 Xdebug 扩展！\n"
            . "  Xdebug 会显著降低 PHP 性能（30%-70%），生产环境不应加载。\n"
            . "  禁用方法：\n"
            . "  1. 编辑 php.ini，注释掉 xdebug 相关配置：\n"
            . "     ;zend_extension=xdebug.so\n"
            . "  2. 或设置 xdebug.mode = off：\n"
            . "     xdebug.mode = off\n"
            . "  3. 重启 PHP-FPM：\n"
            . "     sudo systemctl restart php-fpm";

        return CheckResult::warning(
            $this->name(),
            "Xdebug 已加载（模式: {$mode}），生产环境建议禁用",
            $this->fixSuggestion,
            [
                'xdebug_loaded' => true,
                'xdebug_mode'   => $mode,
            ]
        );
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }
}
