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
        $url = $this->config['url'] ?? '';
        if (empty($url)) {
            return false;
        }

        $timeout = (int)($this->config['timeout'] ?? 10);

        $payload = [
            'title'        => $title,
            'content'      => $content,
            'failed_items' => $failedItems,
            'env'          => config('app.app_env', env('APP_ENV', 'unknown')),
            'hostname'     => gethostname(),
            'timestamp'    => date('Y-m-d H:i:s'),
        ];

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'User-Agent: WiseHealthCheck/1.0',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($response === false || $error !== '') {
            error_log(sprintf('WiseHealthCheck http 告警发送失败: %s (%s)', $error, $url));

            return false;
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            error_log(sprintf('WiseHealthCheck http 告警返回 %d: %s', $httpCode, (string) $response));
        }

        return $httpCode >= 200 && $httpCode < 300;
    }
}
