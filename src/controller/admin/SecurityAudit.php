<?php
declare(strict_types=1);

namespace wise\health\controller\admin;

use think\facade\View;
use wise\health\security\AdminContext;
use wise\health\security\SecurityAuditManager;

/**
 * 后台安全体检（页面 + 徽标取数）
 *
 * 视图与静态资源随包发布（不再依赖宿主 app/admin/view、public/statics/admin）：
 *  - 视图：{包根}/view/security_audit/index.html（经 ViewScope 兜底解析）；
 *  - 资源：{包根}/public/ 经 composer extra.think.publish 发布到
 *          /statics/plugins/wise-health-check。
 * 宿主仍可在 app/admin/view/security_audit/index.html 放同名文件覆盖本包视图。
 *
 * 入口仅存在于后台顶栏（由 ExtPoints::ADMIN_FRONTEND_MODULE 注入，不进 menus），
 * 控制层再次校验超管身份，普通角色即使直连 URL 也会被拒绝。
 */
class SecurityAudit extends \app\admin\controller\BaseController
{
    /**
     * 视图 scope（视图驱动据此把相对模板名兜底到本包 view/ 目录）
     */
    protected const VIEW_SCOPE = 'wise-health-check';

    /**
     * 静态资源前缀（与 composer.json extra.think.publish 的 target 一致）
     */
    protected const ASSET_PREFIX = '/statics/plugins/wise-health-check';

    /**
     * 前端控制器模块路径
     *
     * 相对 wise-bootstrap.js 解析（其位于 /statics/modules/），故 '../plugins/...'
     * 即 /statics/plugins/...。约定：默认导出对象含与 wsconfig.action 同名的方法。
     */
    protected const JS_MODULE = '../plugins/wise-health-check/js/security_audit';

    /**
     * 初始化：绑定包内视图与前端资源
     */
    protected function initialize()
    {
        parent::initialize();

        try {
            if (class_exists(\app\common\view\ViewScope::class)) {
                \app\common\view\ViewScope::activate(self::VIEW_SCOPE);
            } else {
                $this->request->view_scope = self::VIEW_SCOPE;
            }
        } catch (\Throwable $e) {
        }

        $wsconfig = [];
        try {
            $wsconfig = (array) View::__get('wsconfig');
        } catch (\Throwable $e) {
            $wsconfig = [];
        }

        View::assign('wsconfig', array_merge($wsconfig, ['js' => self::JS_MODULE]));

        View::assign('assetPrefix', self::ASSET_PREFIX);
    }

    /**
     * 体检报告页
     */
    public function index()
    {
        if (!AdminContext::isSuperAdmin()) {
            return $this->error('仅超级管理员可访问安全体检', [], 403);
        }

        $error = '';
        try {
            $items = SecurityAuditManager::checks();
        } catch (\Throwable $e) {
            $items = [];
            $error = $e->getMessage();
        }

        return $this->assign([
            'securityItems'   => $items,
            'securitySummary' => SecurityAuditManager::summarize($items),
            'securityError'   => $error,
        ])->fetch('security_audit/index');
    }

    /**
     * 轻量汇总（顶栏徽标）
     */
    public function stats()
    {
        if (!AdminContext::isSuperAdmin()) {
            return $this->error('仅超级管理员可访问安全体检', [], 403);
        }

        try {
            $summary = \think\facade\Cache::remember(
                'wise_health_security_summary',
                static fn(): array => SecurityAuditManager::summarize(SecurityAuditManager::checks()),
                60
            );
        } catch (\Throwable $e) {
            return $this->error('安全体检执行失败：' . $e->getMessage());
        }

        return $this->success('ok', ['summary' => $summary]);
    }
}
