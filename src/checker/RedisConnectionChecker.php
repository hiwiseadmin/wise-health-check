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
 *
 * 连接配置解析顺序（任一命中即用）：
 *   1. `wise-health-check.redis_connection`（ENV_CHECK_REDIS_CONNECTION）指定的缓存通道
 *   2. `cache.default` 指向的缓存通道
 *   3. `cache.stores.*` 中第一个 type=redis 的通道
 *   4. 顶层 `redis` / `database.redis`（含 default 分组的旧式写法）
 *
 * 注意：ThinkPHP 8 的 Redis 参数没有独立配置文件，通常写在 `config/cache.php` 的 `stores` 里，
 * 所以不能只认 `cache.stores.default`（它多半是 file 通道），否则会误报“Redis 未配置”。
 *
 * 严重级别：解析到的通道正是 `cache.default`（Redis 是站点实际缓存驱动）时，连接失败记 error；
 * 其余情况（通道已声明/已指定但不是默认缓存）记 warning —— 框架自带 config/cache.php 默认就声明了
 * redis 通道，未使用 Redis 的站点不应因此被判为故障。
 *
 * 备注：Web 健康端点（/admin/health）会同步执行本检测，已设置连接与读超时；
 * 常驻运行时（Swoole/Workerman）建议在低峰期或通过 CLI 巡检调用。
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
        $resolved = $this->resolveRedisConfig($context);

        if ($resolved === null) {
            $this->fixSuggestion = "未在配置中找到 type=redis 的缓存通道，已跳过连接检测。\n"
                . "  如需启用 Redis 检测：\n"
                . "  1. 确认 config/cache.php 的 stores 中存在 type=redis 的通道（如 'redis'）\n"
                . "  2. 在 .env 中指定通道名（与 stores 的键名一致）：\n"
                . "     ENV_CHECK_REDIS_CONNECTION = redis\n"
                . "  3. 在 config/cache.php 中按实际环境填写该通道的 host / port / password / select\n"
                . "  若项目未使用 Redis，本项警告可忽略。";

            return CheckResult::warning(
                $this->name(),
                'Redis 未配置，已跳过检测',
                $this->fixSuggestion,
                ['configured' => false]
            );
        }

        [$source, $redisConfig, $isDefault] = $resolved;

        $host = (string)($redisConfig['host'] ?? '127.0.0.1');
        $port = (int)($redisConfig['port'] ?? 6379);
        $password = (string)($redisConfig['password'] ?? '');
        $database = (int)($redisConfig['select'] ?? $redisConfig['database'] ?? 0);

        if (!extension_loaded('redis')) {
            return $this->fail(
                '未安装 ext-redis 扩展，无法检测 Redis 连接',
                "未检测到 ext-redis 扩展。\n"
                . "  请检查：\n"
                . "  1. 安装 ext-redis 扩展：sudo apt install php" . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . "-redis\n"
                . "  2. 或使用 PECL 安装：sudo pecl install redis\n"
                . "  3. 安装后重启 PHP-FPM / Web 服务",
                ['host' => $host, 'port' => $port, 'source' => $source, 'extension' => 'redis'],
                $isDefault
            );
        }

        $redis = null;
        try {
            $redis = new \Redis();

            $timeout = max(0.1, (float)($redisConfig['timeout'] ?? 2.5));
            if (defined('Redis::OPT_READ_TIMEOUT')) {
                try {
                    $redis->setOption(\Redis::OPT_READ_TIMEOUT, $timeout);
                } catch (\Throwable $e) {
                }
            }

            if (!$redis->connect($host, $port, $timeout)) {
                return $this->fail(
                    "Redis 连接失败 {$host}:{$port}",
                    "无法连接到 Redis {$host}:{$port}（配置来源：{$source}）。\n"
                    . "  请检查：\n"
                    . "  1. Redis 服务是否运行：systemctl status redis\n"
                    . "  2. 防火墙是否放行端口 {$port}\n"
                    . "  3. config/cache.php 中 {$source} 的 host / port 是否正确",
                    ['host' => $host, 'port' => $port, 'source' => $source],
                    $isDefault
                );
            }

            if (!empty($password)) {
                if (!$redis->auth($password)) {
                    return $this->fail(
                        "Redis 认证失败 {$host}:{$port}",
                        "Redis 认证失败，密码错误。请检查 config/cache.php 中 {$source} 的 password 配置。",
                        ['host' => $host, 'port' => $port, 'auth' => false, 'source' => $source],
                        $isDefault
                    );
                }
            }

            if ($database > 0) {
                if (!$redis->select($database)) {
                    return $this->fail(
                        "Redis 选择数据库 DB{$database} 失败",
                        "Redis 选择数据库 {$database} 失败。请确认该数据库存在。",
                        ['host' => $host, 'port' => $port, 'database' => $database, 'source' => $source],
                        $isDefault
                    );
                }
            }

            $info = $redis->info('Server');
            $dbSize = $redis->dbSize();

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
                    'source'     => $source,
                ]
            );
        } catch (\Throwable $e) {
            return $this->fail(
                "Redis 连接异常：{$e->getMessage()}",
                "Redis 连接异常：{$e->getMessage()}\n"
                . "  请检查：\n"
                . "  1. ext-redis 扩展是否安装\n"
                . "  2. Redis 服务是否正常运行\n"
                . "  3. config/cache.php 中 {$source} 的 password / select 是否与服务端一致",
                ['host' => $host, 'port' => $port, 'source' => $source, 'error' => $e->getMessage()],
                $isDefault
            );
        } finally {
            if ($redis instanceof \Redis) {
                try {
                    @$redis->close();
                } catch (\Throwable $e) {
                }
            }
        }
    }

    /**
     * 统一构造失败结果
     *
     * 解析到的通道就是 `cache.default` 时记 error（站点缓存真的坏了）；
     * 其他通道（含 ENV_CHECK_REDIS_CONNECTION 指向的通道）记 warning，提示可忽略。
     */
    private function fail(string $message, string $suggestion, array $data, bool $isDefault): CheckResult
    {
        if (!$isDefault) {
            $this->fixSuggestion = $suggestion
                . "\n  说明：该通道不是默认缓存（cache.default 未指向它），"
                . "若本站不使用 Redis 可忽略本项警告；如需让它参与检测，"
                . "请在 .env 中把 ENV_CHECK_REDIS_CONNECTION 指向实际使用的通道名。";

            return CheckResult::warning(
                $this->name(),
                $message,
                $this->fixSuggestion,
                $data + ['default_store' => false]
            );
        }

        $this->fixSuggestion = $suggestion;

        return CheckResult::error($this->name(), $message, $this->fixSuggestion, $data);
    }

    /**
     * 解析可用的 Redis 连接配置
     *
     * @param HealthContext $context 健康上下文
     * @return array{0: string, 1: array, 2: bool}|null
     *         [配置来源标识, 连接配置, 是否即 cache.default 通道]；null 表示未配置 Redis
     */
    private function resolveRedisConfig(HealthContext $context): ?array
    {
        $defaultStore = $context->config('cache.default');
        $defaultStore = is_string($defaultStore) ? $defaultStore : '';

        $storeName = (string)$context->getConfig('redis_connection', 'redis');
        if ($storeName !== '') {
            $normalized = $this->normalizeConfig($context->config('cache.stores.' . $storeName));
            if ($normalized !== null) {
                return ['cache.stores.' . $storeName, $normalized, $storeName === $defaultStore];
            }
        }

        if ($defaultStore !== '') {
            $normalized = $this->normalizeConfig($context->config('cache.stores.' . $defaultStore));
            if ($normalized !== null) {
                return ['cache.stores.' . $defaultStore, $normalized, true];
            }
        }

        $stores = $context->config('cache.stores');
        if (is_array($stores)) {
            foreach ($stores as $name => $store) {
                $normalized = $this->normalizeConfig($store);
                if ($normalized !== null) {
                    return ['cache.stores.' . $name, $normalized, $name === $defaultStore];
                }
            }
        }

        foreach (['database.redis', 'redis'] as $key) {
            $normalized = $this->normalizeConfig($context->config($key));
            if ($normalized !== null) {
                return [$key, $normalized, false];
            }
        }

        return null;
    }

    /**
     * 归一化单条连接配置
     *
     * - 收拢 `['default' => [...]]` 这类按连接名分组的写法
     * - 只接受 type/driver=redis 或未声明类型但含 host/port 的平铺配置
     *
     * @param mixed $config 原始配置
     * @return array|null 可用配置；不可用返回 null
     */
    private function normalizeConfig($config): ?array
    {
        if (!is_array($config) || $config === []) {
            return null;
        }

        $type = strtolower((string)($config['type'] ?? $config['driver'] ?? ''));

        if ($type === '' && !isset($config['host']) && !isset($config['port'])
            && isset($config['default']) && is_array($config['default'])) {
            return $this->normalizeConfig($config['default']);
        }

        if ($type === 'redis') {
            return $config;
        }

        if ($type === '' && (isset($config['host']) || isset($config['port']))) {
            return $config;
        }

        return null;
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }
}
