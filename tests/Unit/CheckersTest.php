<?php
declare(strict_types=1);

namespace wise\health\tests\Unit;

use PHPUnit\Framework\TestCase;
use think\App;
use wise\health\checker\CacheConfigChecker;
use wise\health\checker\DirectoryPermissionChecker;
use wise\health\context\HealthContext;
use wise\health\result\CheckResult;
use wise\health\security\AdminContext;
use wise\health\security\SecurityAuditManager;
use wise\health\security\checker\AdminEntryChecker;
use wise\health\security\checker\LoginCaptchaChecker;

class CheckersTest extends TestCase
{
    private string $tmpRoot;

    protected function setUp(): void
    {
        $this->tmpRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wise_hc_test_' . uniqid();
        mkdir($this->tmpRoot, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmpRoot);
        unset($GLOBALS['wise_hc_test_config']);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($dir);
    }

    private function context(array $config = []): HealthContext
    {
        return new HealthContext(new App($this->tmpRoot), $config);
    }

    public function testCacheConfigCheckerChecksConfigRouteAndServiceDiscover(): void
    {
        $checker = new CacheConfigChecker();
        $result  = $checker->run($this->context());

        $this->assertSame(CheckResult::STATUS_WARNING, $result->status);
        $this->assertStringContainsString('config 缓存未生成', $result->message);
        $this->assertStringContainsString('route 缓存未生成', $result->message);
        $this->assertStringContainsString('vendor/services.php', $result->message);
        $this->assertStringNotContainsString('event', $result->message);
        $this->assertStringNotContainsString('optimize:event', $result->fixSuggestion);
        $this->assertStringContainsString('optimize:config', $result->fixSuggestion);
        $this->assertStringContainsString('optimize:route', $result->fixSuggestion);
        $this->assertStringContainsString('service:discover', $result->fixSuggestion);

        mkdir($this->tmpRoot . '/runtime', 0777, true);
        mkdir($this->tmpRoot . '/vendor', 0777, true);
        file_put_contents($this->tmpRoot . '/runtime/config.php', '<?php return [];');
        file_put_contents($this->tmpRoot . '/runtime/route.php', '<?php return [];');
        file_put_contents($this->tmpRoot . '/vendor/services.php', '<?php return [];');

        $ok = $checker->run($this->context());
        $this->assertSame(CheckResult::STATUS_OK, $ok->status);
        $this->assertSame(['config', 'route', 'services'], $ok->data['caches']);
    }

    public function testDirectoryPermissionCheckerSkipsMissingOptionalDirectory(): void
    {
        mkdir($this->tmpRoot . '/runtime', 0777, true);
        mkdir($this->tmpRoot . '/public', 0777, true);

        $result = (new DirectoryPermissionChecker())->run($this->context([
            'check_directories' => ['runtime', 'public', 'public/uploads'],
        ]));

        $this->assertSame(CheckResult::STATUS_OK, $result->status);
        $this->assertSame(['public/uploads'], $result->data['missing']);
        $this->assertCount(2, $result->data['directories']);
    }

    public function testDirectoryPermissionCheckerReportsMissingCoreDirectory(): void
    {
        $result = (new DirectoryPermissionChecker())->run($this->context([
            'check_directories' => ['runtime', 'public'],
        ]));

        $this->assertSame(CheckResult::STATUS_ERROR, $result->status);
        $this->assertStringContainsString('目录不存在', $result->message);
    }

    public function testLoginCaptchaCheckerPointsToWiseAuthConfig(): void
    {
        $app = new App($this->tmpRoot);
        $app->config->set(['login' => ['captcha' => ['enabled' => false]]], 'wise-auth');

        $result = (new LoginCaptchaChecker())->run(new HealthContext($app, []));

        $this->assertSame(CheckResult::STATUS_WARNING, $result->status);
        $this->assertStringContainsString('config/wise-auth.php', $result->fixSuggestion);
        $this->assertStringNotContainsString('wise-login-security.php', $result->fixSuggestion);
    }

    public function testAdminEntryCheckerMarksSkippedWhenConfigMissing(): void
    {
        $result = (new AdminEntryChecker())->run($this->context());

        $this->assertSame(CheckResult::STATUS_OK, $result->status);
        $this->assertTrue($result->data['skipped']);
        $this->assertFalse($result->data['configured']);
    }

    public function testSummarizeSeparatesSkippedItems(): void
    {
        $summary = SecurityAuditManager::summarize([
            ['level' => 'success', 'skipped' => true],
            ['level' => 'success', 'skipped' => false],
            ['level' => 'danger'],
            ['level' => 'warning'],
        ]);

        $this->assertSame(4, $summary['total']);
        $this->assertSame(1, $summary['ok']);
        $this->assertSame(1, $summary['danger']);
        $this->assertSame(1, $summary['warning']);
        $this->assertSame(1, $summary['skipped']);
        $this->assertSame(2, $summary['pending']);
    }

    public function testAdminContextResolvesSuperAdminIdsInDocumentedOrder(): void
    {
        $GLOBALS['wise_hc_test_config'] = [
            'wise-health-check' => ['security' => ['super_admin_ids' => []]],
            'wise-auth'         => ['super_admin_ids' => [2, 0, '3']],
            'app'               => ['super_admin_ids' => [1]],
        ];
        $this->assertSame([2, 3], AdminContext::superAdminIds());

        $GLOBALS['wise_hc_test_config']['wise-auth']['super_admin_ids'] = [];
        $this->assertSame([1], AdminContext::superAdminIds());

        $GLOBALS['wise_hc_test_config']['app']['super_admin_ids'] = [];
        $this->assertSame([], AdminContext::superAdminIds());

        $GLOBALS['wise_hc_test_config']['wise-health-check']['security']['super_admin_ids'] = [9];
        $this->assertSame([9], AdminContext::superAdminIds());
    }
}
