<?php
declare(strict_types=1);

namespace wise\health\context;

use think\App;

/**
 * 健康上下文
 *
 * 封装 ThinkPHP 8 的应用实例、配置和运行时信息，
 * 提供给所有检测器使用。检测器通过此对象访问框架能力。
 */
class HealthContext
{
    /**
     * ThinkPHP 应用实例
     * @var App
     */
    private App $app;

    /**
     * 当前环境标识（local / production / testing 等）
     * @var string
     */
    private string $env;

    /**
     * 项目根目录
     * @var string
     */
    private string $rootPath;

    /**
     * 配置数组
     * @var array
     */
    private array $config;

    /**
     * @param App   $app    ThinkPHP 应用实例
     * @param array $config 包配置
     */
    public function __construct(App $app, array $config = [])
    {
        $this->app      = $app;
        $this->config   = $config;
        $this->env      = $app->env->get('APP_ENV', 'local');
        $this->rootPath = $app->getRootPath();
    }

    /**
     * 获取 ThinkPHP 应用实例
     */
    public function getApp(): App
    {
        return $this->app;
    }

    /**
     * 获取当前环境（local / production / testing）
     */
    public function getEnv(): string
    {
        return $this->env;
    }

    /**
     * 是否为生产环境
     */
    public function isProduction(): bool
    {
        return $this->env === 'production' || $this->env === 'prod';
    }

    /**
     * 获取项目根目录
     */
    public function getRootPath(): string
    {
        return $this->rootPath;
    }

    /**
     * 获取包配置
     */
    public function getConfig(string $key = '', $default = null)
    {
        if ($key === '') {
            return $this->config;
        }

        if (array_key_exists($key, $this->config)) {
            return $this->config[$key];
        }

        $value = $this->config;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * 获取 ThinkPHP 环境变量
     */
    public function env(string $key, $default = null)
    {
        return $this->app->env->get($key, $default);
    }

    /**
     * 获取 ThinkPHP 系统配置
     * 等价于 config($key)
     */
    public function config(string $key, $default = null)
    {
        return $this->app->config->get($key, $default);
    }
}
