<?php
declare(strict_types=1);

/**
 * PHPUnit bootstrap for wise-health-check package tests
 */

$autoloadCandidates = [
    dirname(__DIR__) . '/vendor/autoload.php',
    dirname(__DIR__, 4) . '/vendor/autoload.php',
    dirname(__DIR__, 5) . '/vendor/autoload.php',
];

$autoloadLoaded = false;
foreach ($autoloadCandidates as $autoloadPath) {
    if (is_file($autoloadPath)) {
        require_once $autoloadPath;
        $autoloadLoaded = true;
        break;
    }
}

if (!$autoloadLoaded) {
    throw new \RuntimeException(
        '找不到 composer autoload.php，候选路径：' . implode(', ', $autoloadCandidates)
    );
}

if (!function_exists('env')) {
    function env(?string $name = null, $default = null)
    {
        if ($name === null) {
            return $_ENV;
        }

        $value = $_ENV[$name] ?? getenv($name);
        if ($value === false) {
            return $default;
        }

        return $value;
    }
}

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__, 4) . DIRECTORY_SEPARATOR);
}

if (!function_exists('config')) {
    function config($name = '', $value = null)
    {
        $all = $GLOBALS['wise_hc_test_config'] ?? [];

        if ($name === '' || $name === null) {
            return $all;
        }

        $segments = explode('.', (string) $name);
        $current  = $all;
        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return $value;
            }
            $current = $current[$segment];
        }

        return $current;
    }
}
