<?php
declare(strict_types=1);

namespace wise\health\checker;

use PDOException;
use think\db\ConnectionInterface;
use wise\health\context\HealthContext;
use wise\health\contract\CheckerInterface;
use wise\health\result\CheckResult;

/**
 * 数据库连接检测器
 *
 * 根据 .env 配置检测 MySQL/PostgreSQL/SQLite 连通性。
 */
class DatabaseConnectionChecker implements CheckerInterface
{
    private string $fixSuggestion = '';

    public function name(): string
    {
        return '数据库连接';
    }

    public function run(HealthContext $context): CheckResult
    {
        $connectionName = $context->getConfig('db_connection', 'mysql');

        // 检测数据库配置是否存在
        $dbConfig = $context->config("database.connections.{$connectionName}");
        if (empty($dbConfig)) {
            $this->fixSuggestion = '数据库连接配置缺失。请在 .env 文件中配置 DB_HOST、DB_NAME、DB_USER、DB_PASS 等数据库连接信息。';
            return CheckResult::error(
                $this->name(),
                "数据库连接 \"{$connectionName}\" 配置缺失",
                $this->fixSuggestion,
                ['connection' => $connectionName]
            );
        }

        $type = $dbConfig['type'] ?? 'unknown';
        $host = $dbConfig['hostname'] ?? ($dbConfig['host'] ?? 'unknown');
        $port = $dbConfig['hostport'] ?? ($dbConfig['port'] ?? 'unknown');
        $dbName = $dbConfig['database'] ?? 'unknown';

        // 尝试连接
        try {
            /** @var ConnectionInterface $connection */
            $connection = $context->getApp()->db->connect($connectionName);
            $connection->query('SELECT 1');

            return CheckResult::ok(
                $this->name(),
                "{$type} 连接成功（{$host}:{$port}/{$dbName}）",
                [
                    'type'       => $type,
                    'host'       => $host,
                    'port'       => $port,
                    'database'   => $dbName,
                    'connection' => $connectionName,
                    'driver'     => $connection->getConfig('driver') ?? $type,
                ]
            );
        } catch (\Throwable $e) {
            $errorMsg = $e->getMessage();

            // 生成针对性修复建议
            $this->fixSuggestion = $this->buildFixSuggestion($e, $type, $host, $port, $dbName);

            return CheckResult::error(
                $this->name(),
                "{$type} 连接失败（{$host}:{$port}/{$dbName}）：{$errorMsg}",
                $this->fixSuggestion,
                [
                    'type'       => $type,
                    'host'       => $host,
                    'port'       => $port,
                    'database'   => $dbName,
                    'connection' => $connectionName,
                    'error'      => $errorMsg,
                ]
            );
        }
    }

    private function buildFixSuggestion(\Throwable $e, string $type, string $host, string $port, string $dbName): string
    {
        $msg = $e->getMessage();

        if ($type === 'sqlite') {
            return '请检查 SQLite 数据库文件是否存在且可读写。';
        }

        $suggestions = [];

        if (stripos($msg, 'Access denied') !== false) {
            $suggestions[] = '数据库用户名或密码错误，请检查 .env 中的 DB_USER 和 DB_PASS 配置。';
        } elseif (stripos($msg, 'Unknown database') !== false) {
            $suggestions[] = "数据库 \"{$dbName}\" 不存在，请创建数据库：";
            $suggestions[] = "  CREATE DATABASE `{$dbName}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;";
        } elseif (stripos($msg, 'Connection refused') !== false || stripos($msg, 'timed out') !== false) {
            $suggestions[] = "无法连接到数据库服务器 {$host}:{$port}，请检查：";
            $suggestions[] = "  1. 数据库服务是否运行：systemctl status mysqld";
            $suggestions[] = "  2. 防火墙是否放行端口：ufw status";
            $suggestions[] = "  3. .env 中 DB_HOST/DB_PORT 配置是否正确";
        } elseif (stripos($msg, 'could not find driver') !== false) {
            $suggestions[] = "缺少 {$type} 扩展，请安装：";
            if ($type === 'mysql') {
                $suggestions[] = "  sudo apt install php" . PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION . "-mysql";
            } elseif ($type === 'pgsql') {
                $suggestions[] = "  sudo apt install php" . PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION . "-pgsql";
            }
        } else {
            $suggestions[] = "数据库连接异常：{$msg}";
            $suggestions[] = '请检查 .env 数据库配置和服务器网络连通性。';
        }

        return implode("\n", $suggestions);
    }

    public function getFixSuggestion(): string
    {
        return $this->fixSuggestion;
    }
}
