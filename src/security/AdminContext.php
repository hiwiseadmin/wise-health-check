<?php
declare(strict_types=1);

namespace wise\health\security;

/**
 * 后台管理员上下文（宿主适配层）
 *
 * 安全体检属于「后台管理员专属」能力，需要判断当前登录管理员身份。
 * 本包以 WiseAdmin 为宿主，但读取身份时按「宿主门面 → wise-auth 原生 → 配置兜底」
 * 的顺序降级，避免把宿主 facade 变成硬依赖（脱离宿主时判定为「非超管」，功能静默关闭）。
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
            if (class_exists(\app\admin\facade\CurrentAdmin::class)) {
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
            if (class_exists(\app\admin\facade\CurrentAdmin::class)) {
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
            $ids = array_map('intval', (array) config('app.super_admin_ids', [1]));
            return in_array((int) $id, $ids, true);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
