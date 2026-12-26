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
    use HttpRequestTrait;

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
        $url = (string) ($this->config['url'] ?? '');
        if ($url === '') {
            return false;
        }

        $timeout = max(1, (int) ($this->config['timeout'] ?? 10));
        $secret  = (string) ($this->config['secret'] ?? '');

        $appEnv      = (string) env('APP_ENV', 'local');
        $hostname    = gethostname();
        $currentDate = date('Y-m-d H:i:s');

        $markdown = "## {$title}\n\n";
        $markdown .= "> 环境：**{$appEnv}**  |  主机：**{$hostname}**\n";
        $markdown .= "> 时间：{$currentDate}\n\n";

        $markdown .= "### 异常检测项\n\n";
        foreach ($failedItems as $item) {
            $statusIcon = ($item['status'] ?? '') === 'error' ? '❌' : '⚠️';
            $markdown .= "{$statusIcon} **" . ($item['name'] ?? '') . "**\n";
            $markdown .= ($item['message'] ?? '') . "\n\n";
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

        if ($secret !== '') {
            $timestamp = (string) (time() * 1000);
            $sign      = urlencode(base64_encode(
                hash_hmac('sha256', $timestamp . "\n" . $secret, $secret, true)
            ));
            $url .= (str_contains($url, '?') ? '&' : '?') . "timestamp={$timestamp}&sign={$sign}";
        }

        $result = $this->postJson($url, $payload, $timeout);

        if (!$result['ok']) {
            error_log(sprintf(
                'WiseHealthCheck webhook 发送失败: %s (%s)',
                $result['error'],
                $this->maskUrl($url)
            ));
            return false;
        }

        $httpCode = $result['http_code'];
        if ($httpCode < 200 || $httpCode >= 300) {
            error_log(sprintf(
                'WiseHealthCheck webhook 返回 %d: %s',
                $httpCode,
                mb_substr($result['body'], 0, 300)
            ));
            return false;
        }

        $decoded = json_decode($result['body'], true);
        if (is_array($decoded) && array_key_exists('errcode', $decoded) && (int) $decoded['errcode'] !== 0) {
            error_log(sprintf(
                'WiseHealthCheck webhook 业务返回错误 errcode=%s: %s',
                (string) $decoded['errcode'],
                mb_substr((string) ($decoded['errmsg'] ?? $result['body']), 0, 300)
            ));
            return false;
        }

        return true;
    }
}
