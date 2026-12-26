<?php
declare(strict_types=1);

namespace wise\health\security;

/**
 * 后台管理员上下文（宿主适配层）
 *
 * 安全体检属于「后台管理员专属」能力，需要判断当前登录管理员身份。
 * 本包以 WiseAdmin 为宿主，但读取身份时按「宿主门面 → wise-auth 原生 → 配置兜底」
 * 的顺序降级，避免把宿主 facade 变成硬依赖（脱离宿主时判定为「非超管」，功能静默关闭）。
 *
 * 超管 ID 配置顺序：wise-health-check.security.super_admin_ids → wise-auth.super_admin_ids
 * → app.super_admin_ids；三者均未配置时不视为超管（不默认任何 ID）。
 */
class AdminContext
{
    /**
     * 当前登录管理员 ID（未登录 / 不可用时返回 null）
     *
     * @return int|string|null
     */
    public static function id()
    {
        try {
            if (defined('WISEADMIN')) {
                $id = (int) \app\admin\facade\CurrentAdmin::getAdminId();
                return $id > 0 ? $id : null;
            }
        } catch (\Throwable $e) {
        }

        try {
            if (function_exists('auth_id')) {
                $id = auth_id('admin');
                if ($id !== null && $id !== '' && $id !== 0) {
                    return $id;
                }
            }
        } catch (\Throwable $e) {
        }

        return null;
    }

    /**
     * 当前登录管理员是否为超级管理员（任何异常一律视为否）
     */
    public static function isSuperAdmin(): bool
    {
        try {
            if (defined('WISEADMIN')) {
                return (bool) \app\admin\facade\CurrentAdmin::isSuperAdmin();
            }
        } catch (\Throwable $e) {
        }

        $id = self::id();
        if ($id === null) {
            return false;
        }

        try {
            if (class_exists(\wise\auth\service\RbacManager::class)) {
                $rbac = app(\wise\auth\service\RbacManager::class);
                return (bool) $rbac->isSuperAdmin($id, 'admin');
            }
        } catch (\Throwable $e) {
        }

        try {
            $ids = self::superAdminIds();
            return $ids !== [] && in_array((int) $id, $ids, true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 解析超级管理员 ID 列表
     *
     * 依次尝试：包配置 security.super_admin_ids → wise-auth.super_admin_ids → app.super_admin_ids；
     * 均为空时返回空数组（不默认任何 ID）。
     *
     * @return array<int, int>
     */
    public static function superAdminIds(): array
    {
        $sources = [
            config('wise-health-check.security.super_admin_ids', []),
            config('wise-auth.super_admin_ids', []),
            config('app.super_admin_ids', []),
        ];

        foreach ($sources as $value) {
            if (!is_array($value) || $value === []) {
                continue;
            }

            $ids = array_values(array_filter(
                array_map('intval', $value),
                static fn(int $id): bool => $id > 0
            ));
            if ($ids !== []) {
                return $ids;
            }
        }

        return [];
    }
}
