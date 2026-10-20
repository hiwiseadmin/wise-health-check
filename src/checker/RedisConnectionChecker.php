<?php
declare(strict_types=1);

namespace wise\health\checker;

use wise\health\context\HealthContext;
use wise\health\contract\CheckerInterface;
use wise\health\result\CheckResult;

/**
 * Redis 连接检测器
 *
 * 验证 Redis 服务可用性、密码正确性、SELECT 数据库访问权限。
 */
class RedisConnectionChecker implements CheckerInterface
{
    private string $fixSuggestion = '';

    public function name(): string
    {
        return 'Redis 连接';
    }

    public function run(HealthContext $context): CheckResult
    {
        // 检测是否配置了 Redis
        $connectionName = $context->getConfig('redis_connection', 'default');
        $redisConfig = $context->config("cache.stores.{$connectionName}");

        // 如果缓存未配置 Redis，尝试从 database.redis 获取
        if (empty($redisConfig) || ($redisConfig['type'] ?? '') !== 'redis') {
            // 检查独立的 redis 配置
            $redisConfig = $context->config('redis');
            if (empty($redisConfig)) {
                return CheckResult::warning(
                    $this->name(),
                    'Redis 未配置，已跳过检测',
                    '',
                    ['configured' => false]
                );
            }
        }

        $host = $redisConfig['host'] ?? '127.0.0.1';
        $port = (int)($redisConfig['port'] ?? 6379);
        $password = $redisConfig['password'] ?? '';
        $database = (int)($redisConfig['select'] ?? 0);

        try {
            $redis = new \Redis();

            // 连接
            $timeout = (float)($redisConfig['timeout'] ?? 2.5);
            if (!$redis->connect($host, $port, $timeout)) {
                $this->fixSuggestion = "无法连接到 Redis {$host}:{$port}。\n"
                    . "  请检查：\n"
                    . "  1. Redis 服务是否运行：systemctl status redis\n"
                    . "  2. 防火墙是否放行端口 {$port}\n"
                    . "  3. .env 中 Redis 配置是否正确";
                return CheckResult::error(
                    $this->name(),
                    "Redis 连接失败 {$host}:{$port}",
                    $this->fixSuggestion,
                    ['host' => $host, 'port' => $port]
                );
            }

            // 密码认证
            if (!empty($password)) {
                if (!$redis->auth($password)) {
                    $this->fixSuggestion = "Redis 认证失败，密码错误。请检查 .env 中 REDIS_PASSWORD 配置。";
                    return CheckResult::error(
                        $this->name(),
                        "Redis 认证失败 {$host}:{$port}",
                        $this->fixSuggestion,
                        ['host' => $host, 'port' => $port, 'auth' => false]
                    );
                }
            }

            // SELECT 数据库
            if ($database > 0) {
                if (!$redis->select($database)) {
                    $this->fixSuggestion = "Redis 选择数据库 {$database} 失败。请确认该数据库存在。";
                    return CheckResult::error(
                        $this->name(),
                        "Redis 选择数据库 DB{$database} 失败",
                        $this->fixSuggestion,
                        ['host' => $host, 'port' => $port, 'database' => $database]
                    );
                }
            }

            // 获取 Redis 信息
            $info = $redis->info('Server');
            $dbSize = $redis->dbSize();
            $redis->close();

            $redisVersion = $info['redis_version'] ?? 'unknown';
            $memoryUsed = $info['used_memory_human'] ?? 'unknown';

            return CheckResult::ok(
                $this->name(),
                "Redis {$redisVersion} 连接成功（{$host}:{$port}），内存: {$memoryUsed}，键数: {$dbSize}",
                [
                    'host'       => $host,
                    'port'       => $port,
                    'version'    => $redisVersion,
                    'database'   => $database,
                    'memory'     => $memoryUsed,
                    'db_size'    => $dbSize,
                    'configured' => true,
                ]
            );
        } catch (\Throwable $e) {
            $this->fixSuggestion = "Redis 连接异常：{$e->getMessage()}\n"
                . "  请检查：\n"
                . "  1. ext-redis 扩展是否安装\n"
                . "  2. Redis 服务是否正常运行";
            return CheckResult::error(
                $this->name(),
                "Redis 连接异常：{$e->getMessage()}",
                $this->fixSuggestion,
                [
                    'host'  => $host,
                    'port'  => $port,
                    'error' => $e->getMessage(),
                ]
            );
        }
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }
}
