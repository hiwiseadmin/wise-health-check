<?php
declare(strict_types=1);

namespace wise\health\alert;

/**
 * Webhook 告警
 *
 * 支持自定义 Webhook 推送（含签名验证），适用于钉钉、企业微信等平台。
 */
class WebhookAlert implements AlertDriverInterface
{
    /** @var array 渠道配置 */
    private array $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    public function getName(): string
    {
        return 'Webhook 推送';
    }

    public function send(string $title, string $content, array $failedItems): bool
    {
        $url = $this->config['url'] ?? '';
        if (empty($url)) {
            return false;
        }

        $timeout = (int)($this->config['timeout'] ?? 10);
        $secret  = $this->config['secret'] ?? '';

        $appEnv      = (string) env('APP_ENV', 'unknown');
        $hostname    = gethostname();
        $currentDate = date('Y-m-d H:i:s');

        $markdown = "## {$title}\n\n";
        $markdown .= "> 环境：**{$appEnv}**  |  主机：**{$hostname}**\n";
        $markdown .= "> 时间：{$currentDate}\n\n";

        $markdown .= "### 异常检测项\n\n";
        foreach ($failedItems as $item) {
            $statusIcon = $item['status'] === 'error' ? '❌' : '⚠️';
            $markdown .= "{$statusIcon} **{$item['name']}**\n";
            $markdown .= "{$item['message']}\n\n";
            if (!empty($item['fix_suggestion'])) {
                $markdown .= "> 修复建议：\n  {$item['fix_suggestion']}\n\n";
            }
            $markdown .= "---\n\n";
        }

        $payload = [
            'msgtype'  => 'markdown',
            'markdown' => [
                'title' => $title,
                'text'  => $markdown,
            ],
        ];

        if (!empty($secret)) {
            $timestamp = (string) (time() * 1000);
            $sign      = urlencode(base64_encode(
                hash_hmac('sha256', $timestamp . "\n" . $secret, $secret, true)
            ));
            $url .= (str_contains($url, '?') ? '&' : '?') . "timestamp={$timestamp}&sign={$sign}";
        }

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
            error_log(sprintf('WiseHealthCheck webhook 发送失败: %s (%s)', $error, $url));

            return false;
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            error_log(sprintf('WiseHealthCheck webhook 返回 %d: %s', $httpCode, (string) $response));
        }

        return $httpCode >= 200 && $httpCode < 300;
    }
}
