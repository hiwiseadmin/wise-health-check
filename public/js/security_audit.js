/**
 * security_audit.js — 安全体检页交互（ESM）
 *
 * 由框架自动加载：宿主 AdminTrait 注入 wsconfig.js（本包控制器改写为
 * '../plugins/wise-health-check/js/security_audit'）→ wise-bootstrap.js
 * 以 import() 加载，并调用与 wsconfig.action 同名的方法。
 * 框架保证在本模块被调用时 DOM 已就绪。
 */
const Controller = {
    index() {
        initAuditPage();
    }
};

function initAuditPage() {
    // 展开 / 收起「修复建议」
    document.querySelectorAll('[data-audit-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const target = document.getElementById('audit-fix-' + btn.getAttribute('data-audit-toggle'));
            if (!target) {
                return;
            }
            const expanded = target.classList.toggle('show');
            btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        });
    });

    // 重新检测：短暂转圈后整页刷新（服务端渲染结果）
    const rescan = document.getElementById('security-audit-rescan');
    if (rescan) {
        rescan.addEventListener('click', function () {
            rescan.disabled = true;
            const icon = rescan.querySelector('i');
            if (icon) {
                icon.classList.add('audit-spin');
            }
            setTimeout(function () {
                window.location.reload();
            }, 350);
        });
    }
}

export default Controller;
