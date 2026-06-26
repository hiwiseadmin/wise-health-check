<?php

/**
 * WiseHealthCheck 配置文件
 *
 * 通过 config('wise-health-check.xxx') 读取配置项
 */
return [
    // ------------------------------------------------------------
    // 检测器配置
    // ------------------------------------------------------------

    /**
     * 检测器列表（按顺序执行）
     * 每个元素为 CheckerInterface 实现类的完全限定名
     */
    'checker' => [
        \wise\health\checker\PhpVersionChecker::class,
        \wise\health\checker\ExtensionChecker::class,
        \wise\health\checker\DirectoryPermissionChecker::class,
        \wise\health\checker\EnvFileChecker::class,
        \wise\health\checker\DatabaseConnectionChecker::class,
        \wise\health\checker\RedisConnectionChecker::class,
        \wise\health\checker\DiskSpaceChecker::class,
    ],

    /**
     * 生产环境额外检测项
     * 在 production 环境下自动追加到检测列表末尾
     */
    'production_extra_checks' => [
        \wise\health\checker\AppDebugChecker::class,
        \wise\health\checker\XdebugChecker::class,
        \wise\health\checker\CacheConfigChecker::class,
    ],

    // ------------------------------------------------------------
    // 阈值配置
    // ------------------------------------------------------------

    'thresholds' => [
        // 磁盘剩余空间低于此百分比告警
        'disk_free_percent' => 20,
        // 磁盘剩余空间低于此 GB 数告警
        'disk_free_gb'      => 5,
        // PHP 最低版本要求
        'php_min_version'   => '8.0.0',
    ],

    // ------------------------------------------------------------
    // 目录权限检测配置
    // ------------------------------------------------------------

    /**
     * 需要检测读写权限的目录列表
     * 路径相对于项目根目录 (root_path)
     */
    'check_directories' => [
        'runtime',
        'public',
        'public/uploads',
        'public/statics',
    ],

    // ------------------------------------------------------------
    // 数据库检测配置
    // ------------------------------------------------------------

    /**
     * 数据库连接名（ThinkPHP 配置中的 connections key）
     */
    'db_connection' => env('ENV_CHECK_DB_CONNECTION', 'mysql'),

    // ------------------------------------------------------------
    // Redis 检测配置
    // ------------------------------------------------------------

    /**
     * Redis 连接名
     */
    'redis_connection' => env('ENV_CHECK_REDIS_CONNECTION', 'default'),

    // ------------------------------------------------------------
    // 告警配置
    // ------------------------------------------------------------

    'alert' => [
        // 是否启用告警
        'enabled' => env('ENV_CHECK_ALERT_ENABLED', false),
        // 告警渠道配置
        'channels' => [
            'http' => [
                'url'     => env('ENV_CHECK_ALERT_HTTP_URL', ''),
                'timeout' => 10,
            ],
            'webhook' => [
                'url'     => env('ENV_CHECK_ALERT_WEBHOOK_URL', ''),
                'secret'  => env('ENV_CHECK_ALERT_WEBHOOK_SECRET', ''),
                'timeout' => 10,
            ],
        ],
    ],

    // ------------------------------------------------------------
    // Web 后台配置
    // ------------------------------------------------------------

    /**
     * 健康检查页面路由路径
     */
    'route_path' => '/admin/health',

    /**
     * 是否启用 Web 健康检查页面
     */
    'web_enabled' => env('ENV_CHECK_WEB_ENABLED', true),

    /**
     * 访问健康页面的权限配置
     * - 'none'  : 无需权限
     * - 'login' : 需要登录
     * - 'auth'  : 需要特定权限节点
     */
    'web_auth' => 'auth',
    'web_auth_node' => 'envcheck.health',

    // ------------------------------------------------------------
    // 环境检测配置（从 wise-environment-check 合并）
    // ------------------------------------------------------------

    /**
     * 环境检测器列表
     */
    'environment_checker' => [
        \wise\health\checker\PhpVersionChecker::class,
        \wise\health\checker\ExtensionChecker::class,
        \wise\health\checker\DirectoryPermissionChecker::class,
        \wise\health\checker\EnvFileChecker::class,
        \wise\health\checker\DatabaseConnectionChecker::class,
        \wise\health\checker\RedisConnectionChecker::class,
        \wise\health\checker\DiskSpaceChecker::class,
    ],

    'environment_production_extra_checks' => [
        \wise\health\checker\AppDebugChecker::class,
        \wise\health\checker\XdebugChecker::class,
        \wise\health\checker\CacheConfigChecker::class,
    ],
];
