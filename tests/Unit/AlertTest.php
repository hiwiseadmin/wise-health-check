<?php
declare(strict_types=1);

namespace wise\health\tests\Unit;

use PHPUnit\Framework\TestCase;
use wise\health\alert\HttpAlert;
use wise\health\alert\WebhookAlert;

class AlertTest extends TestCase
{
    public function testAlertsRejectNonHttpSchemes(): void
    {
        $http    = new HttpAlert(['url' => 'file:///etc/passwd', 'timeout' => 1]);
        $webhook = new WebhookAlert(['url' => 'ftp://example.com/hook', 'timeout' => 1]);

        $this->assertFalse($http->send('t', 'c', []));
        $this->assertFalse($webhook->send('t', 'c', []));
    }

    public function testMaskUrlHidesCredentials(): void
    {
        $alert = new HttpAlert([]);
        $method = new \ReflectionMethod(HttpAlert::class, 'maskUrl');
        $method->setAccessible(true);

        $masked = $method->invoke(
            $alert,
            'https://oapi.dingtalk.com/robot/send?access_token=secret-token&timestamp=123&sign=abc&foo=bar'
        );

        $this->assertStringContainsString('access_token=***', $masked);
        $this->assertStringContainsString('sign=***', $masked);
        $this->assertStringContainsString('foo=bar', $masked);
        $this->assertStringNotContainsString('secret-token', $masked);
        $this->assertStringNotContainsString('sign=abc', $masked);
    }

    public function testWebhookMaskUrlHidesSign(): void
    {
        $alert = new WebhookAlert([]);
        $method = new \ReflectionMethod(WebhookAlert::class, 'maskUrl');
        $method->setAccessible(true);

        $masked = $method->invoke($alert, 'https://example.com/hook?token=abc&secret=xyz');

        $this->assertStringNotContainsString('abc', $masked);
        $this->assertStringNotContainsString('xyz', $masked);
    }
}
