<?php
declare(strict_types=1);

namespace wise\health\alert;

/**
 * 告警 HTTP 请求公共能力
 *
 * 统一处理：ext-curl 守卫、仅允许 http/https 协议、限制响应大小、URL 脱敏。
 */
trait HttpRequestTrait
{
    /**
     * 发送 JSON POST 请求
     *
     * @param string $url     目标地址
     * @param array  $payload 请求体数据
     * @param int    $timeout 总超时（秒）
     * @return array{ok:bool,http_code:int,error:string,body:string}
     */
    private function postJson(string $url, array $payload, int $timeout): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'http_code' => 0, 'error' => 'ext-curl 未安装，无法发送告警', 'body' => ''];
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return ['ok' => false, 'http_code' => 0, 'error' => '仅支持 http/https 协议', 'body' => ''];
        }

        $timeout  = max(1, $timeout);
        $body     = '';
        $maxBytes = 65536;
        $ch       = curl_init();
        if ($ch === false) {
            return ['ok' => false, 'http_code' => 0, 'error' => 'curl 初始化失败', 'body' => ''];
        }

        $options = [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'User-Agent: WiseHealthCheck/1.0',
            ],
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS      => 0,
            CURLOPT_WRITEFUNCTION  => static function ($handle, string $chunk) use (&$body, $maxBytes): int {
                $length    = strlen($chunk);
                $remaining = $maxBytes - strlen($body);
                if ($remaining > 0) {
                    $body .= substr($chunk, 0, $remaining);
                }
                return $length;
            },
        ];

        if (defined('CURLOPT_PROTOCOLS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        if (defined('CURLOPT_REDIR_PROTOCOLS')) {
            $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }

        curl_setopt_array($ch, $options);
        $exec     = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($exec === false || $error !== '') {
            return ['ok' => false, 'http_code' => $httpCode, 'error' => $error !== '' ? $error : '请求失败', 'body' => $body];
        }

        return ['ok' => true, 'http_code' => $httpCode, 'error' => '', 'body' => $body];
    }

    /**
     * 脱敏 URL 中的凭证类查询参数（用于日志）
     */
    private function maskUrl(string $url): string
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return (string) preg_replace('/\?.*$/', '?***', $url);
        }

        $query = (string) ($parts['query'] ?? '');
        if ($query !== '') {
            parse_str($query, $params);
            foreach ($params as $key => $value) {
                if (preg_match('/token|sign|secret|key|pass|auth/i', (string) $key)) {
                    $params[$key] = '***';
                }
            }
            $query = '?' . str_replace('%2A%2A%2A', '***', http_build_query($params));
        }

        return ($parts['scheme'] ?? 'http') . '://'
            . ($parts['host'] ?? '')
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . ($parts['path'] ?? '')
            . $query;
    }
}
