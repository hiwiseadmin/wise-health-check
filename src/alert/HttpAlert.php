<?php
declare(strict_types=1);

namespace wise\health\alert;

/**
 * HTTP 推送告警
 *
 * 向指定 URL 发送 POST 请求，推送健康检查告警。
 */
class HttpAlert implements AlertDriverInterface
{
    use HttpRequestTrait;

    /** @var array 渠道配置 */
    private array $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    public function getName(): string
    {
        return 'HTTP 推送';
    }

    public function send(string $title, string $content, array $failedItems): bool
    {
        $url = (string) ($this->config['url'] ?? '');
        if ($url === '') {
            return false;
        }

        $timeout = max(1, (int) ($this->config['timeout'] ?? 10));

        $payload = [
            'title'        => $title,
            'content'      => $content,
            'failed_items' => $failedItems,
            'env'          => (string) env('APP_ENV', 'local'),
            'hostname'     => gethostname(),
            'timestamp'    => date('Y-m-d H:i:s'),
        ];

        $result = $this->postJson($url, $payload, $timeout);

        if (!$result['ok']) {
            error_log(sprintf(
                'WiseHealthCheck http 告警发送失败: %s (%s)',
                $result['error'],
                $this->maskUrl($url)
            ));
            return false;
        }

        $httpCode = $result['http_code'];
        if ($httpCode < 200 || $httpCode >= 300) {
            error_log(sprintf(
                'WiseHealthCheck http 告警返回 %d: %s',
                $httpCode,
                mb_substr($result['body'], 0, 300)
            ));
            return false;
        }

        return true;
    }
}
