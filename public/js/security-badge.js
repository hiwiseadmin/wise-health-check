/**
 * security-badge.js — 后台顶栏「安全体检」入口（ESM 功能模块）
 *
 * 由 wise-health-check 包通过 ExtPoints::ADMIN_FRONTEND_MODULE 注册，
 * 宿主 AdminTrait 注入 window.__WS_FEATURE_MODULES__，wise-bootstrap.js
 * 以 import() 加载本模块并调用 init()。
 *
 * 设计要点：
 * - 自包含：自行创建顶栏 <li>（含风险徽标）并追加到宿主预留的 #top-nav-ext；
 * - 端点可注入：安全体检路由前缀可在宿主配置中改写，包内 ServiceProvider 会把
 *   实际 URL 作为查询参数拼在本模块 URL 上，模块从 import.meta.url 读取，
 *   因此改前缀无需改动本文件（缺省时回退历史 URL）；
 * - 仅超管可见：非超管在服务端根本不会收到本模块地址（回调返回空 url），
 *   此处再做一次 401/403 兜底（服务端判定为准）；
 * - 打开方式：走宿主框架的 data-frame-url 委托，在后台内以 iframe 标签页打开。
 */
const DEFAULTS = {
    index: '/admin/security_audit/index',
    stats: '/admin/security_audit/stats'
};

const REFRESH_INTERVAL = 5 * 60 * 1000;

let state = null;

/** 读取注入的端点（包内 ServiceProvider 生成，缺省回退历史 URL） */
function endpoints() {
    const ep = Object.assign({}, DEFAULTS);

    try {
        const params = new URL(import.meta.url).searchParams;
        ['index', 'stats'].forEach(function (key) {
            const value = params.get(key);
            if (value) {
                ep[key] = value;
            }
        });
    } catch (e) {
        /* import.meta.url 不可解析时使用默认值 */
    }

    return ep;
}

/** 顶栏右侧扩展位（宿主预留节点，回退到右侧导航容器） */
function resolveTopNav() {
    return document.getElementById('top-nav-ext')
        || document.querySelector('.app-header .navbar-nav.ms-auto')
        || null;
}

function mount() {
    if (state || document.getElementById('security-audit-link')) {
        return;
    }

    const nav = resolveTopNav();
    if (!nav) {
        return;
    }

    const ep = endpoints();

    const li = document.createElement('li');
    li.className = 'nav-item';
    li.setAttribute('title', '安全体检');

    const link = document.createElement('a');
    link.className = 'nav-link';
    link.id = 'security-audit-link';
    link.href = ep.index;
    link.setAttribute('data-frame-url', ep.index);
    link.setAttribute('data-frame-title', '安全体检');
    link.setAttribute('data-frame-icon', 'bi bi-shield-check');
    link.innerHTML = '<i class="bi bi-shield-check"></i>'
        + '<span class="navbar-badge badge text-bg-danger d-none" id="security-risk-badge">0</span>';

    li.appendChild(link);
    nav.appendChild(li);

    // 顶栏溢出计算需要重跑（与 wise-agent 顶栏入口一致）
    window.dispatchEvent(new Event('resize'));

    state = {
        li: li,
        badge: link.querySelector('#security-risk-badge'),
        endpoints: ep
    };

    refresh();
    setInterval(refresh, REFRESH_INTERVAL);
}

function remove() {
    if (state && state.li && state.li.parentNode) {
        state.li.parentNode.removeChild(state.li);
    }
    state = null;
}

async function refresh() {
    if (!state) {
        return;
    }

    try {
        const res = await fetch(state.endpoints.stats, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        });

        // 服务端已按超管注入，此处仅作兜底：无权限时连入口一并移除
        if (res.status === 401 || res.status === 403) {
            remove();
            return;
        }

        const body = await res.json();
        const summary = body && body.data ? body.data.summary : null;
        const count = summary ? (parseInt(summary.pending, 10) || 0) : 0;

        if (count > 0) {
            state.badge.textContent = count > 99 ? '99+' : String(count);
            state.badge.classList.remove('d-none');
        } else {
            state.badge.textContent = '0';
            state.badge.classList.add('d-none');
        }
    } catch (e) {
        /* 网络异常保持现状，等待下次轮询 */
    }
}

function init() {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mount, { once: true });
    } else {
        mount();
    }
}

const healthSecurityBadge = { init, mount, refresh, remove };

export { healthSecurityBadge };
export default healthSecurityBadge;
