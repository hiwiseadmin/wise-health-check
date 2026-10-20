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
        // 1. 宿主门面（与改造前行为一致）
        try {
            if (class_exists(\app\admin\facade\CurrentAdmin::class)) {
                $id = (int) \app\admin\facade\CurrentAdmin::getAdminId();
                return $id > 0 ? $id : null;
            }
        } catch (\Throwable $e) {
            // 登录页等场景下 Auth 服务不可用
        }

        // 2. wise-auth 原生守卫
        try {
            if (function_exists('auth_id')) {
                $id = auth_id('admin');
                if ($id !== null && $id !== '' && $id !== 0) {
                    return $id;
                }
            }
        } catch (\Throwable $e) {
            // 忽略
        }

        return null;
    }

    /**
     * 当前登录管理员是否为超级管理员（任何异常一律视为否）
     */
    public static function isSuperAdmin(): bool
    {
        // 1. 宿主门面
        try {
            if (class_exists(\app\admin\facade\CurrentAdmin::class)) {
                return (bool) \app\admin\facade\CurrentAdmin::isSuperAdmin();
            }
        } catch (\Throwable $e) {
            // 降级到包原生判定
        }

        $id = self::id();
        if ($id === null) {
            return false;
        }

        // 2. wise-auth 原生判定
        try {
            if (class_exists(\wise\auth\service\RbacManager::class)) {
                /** @var \wise\auth\service\RbacManager $rbac */
                $rbac = app(\wise\auth\service\RbacManager::class);
                return (bool) $rbac->isSuperAdmin($id, 'admin');
            }
        } catch (\Throwable $e) {
            // 降级到配置兜底
        }

        // 3. 配置兜底
        try {
            $ids = array_map('intval', (array) config('app.super_admin_ids', [1]));
            return in_array((int) $id, $ids, true);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
