// First: wraps fetch/XHR so logging out can abort what is still in flight (logout-leave.js).
import { leaveForLogout } from './logout-leave';
import './bootstrap';
import { t } from './i18n.js'; // TC-LOC-001 (2026-12-08): words in the page's language
// TC-PER-002 (2026-12-07): Bootstrap's script (dropdowns, collapse, modals: all through data-bs-* attributes, nothing
// calls it directly) and Alpine are fetched as their own files the moment this one runs. The page no longer waits for
// them to show (DOMContentLoaded does not wait for dynamic imports); together they were ~40 KB of this file.
import('bootstrap/dist/js/bootstrap.bundle.min.js');
// CSP build: no runtime evaluation, so the Content-Security-Policy needs no 'unsafe-eval' (components in alpine-components.js).
import { registerAlpineComponents } from './alpine-components';
// Shared by the Farmer, MAO, and IT Expert/Admin dashboards so risk-map
// rendering logic exists in exactly one place. initBarangayRiskMap() itself
// no-ops on any page without a #barangayRiskMap element.
import { initUiEnhancements } from './ui-enhancements';
import { initUploadSizeGuard } from './upload-size-guard';   // TC-FED-005
import { initTheme, registerChartTheme } from './theme';
import './app-magic';
import './mobile-navigation';
import './signed-out-back';

const deferIdle = (fn) => (window.requestIdleCallback ? window.requestIdleCallback(fn, { timeout: 1500 }) : window.setTimeout(fn, 0));

const wrapChartLabel = (label, maxLineLength = 14, maxLines = 3) => {
    const normalized = String(label ?? '').trim();
    if (!normalized) return [''];

    const words = normalized.split(/\s+/);
    const lines = [];
    let current = '';

    words.forEach((word) => {
        const pieces = word.length > maxLineLength
            ? word.match(new RegExp(`.{1,${maxLineLength}}`, 'g')) ?? [word]
            : [word];

        pieces.forEach((piece) => {
            const next = current ? `${current} ${piece}` : piece;
            if (next.length > maxLineLength && current) {
                lines.push(current);
                current = piece;
            } else {
                current = next;
            }
        });
    });

    if (current) lines.push(current);
    if (lines.length <= maxLines) return lines;

    const visible = lines.slice(0, maxLines);
    visible[maxLines - 1] = `${visible[maxLines - 1].replace(/\.+$/, '')}...`;

    return visible;
};

const horizontalCategoryTicks = (overrides = {}) => ({
    color: '#1F2937',
    maxRotation: 0,
    minRotation: 0,
    autoSkip: false,
    padding: 10,
    font: {
        size: 18,
        weight: 600,
        lineHeight: 1.25,
    },
    ...overrides,
    font: {
        size: 18,
        weight: 600,
        lineHeight: 1.25,
        ...(overrides.font ?? {}),
    },
});

window.iClimateChartLabels = {
    wrap: wrapChartLabel,
    horizontalCategoryTicks,
};

const chartSelector = [
    'canvas[id*="Chart"]',
    'canvas[data-dash-chart]',        // charts drawn by the shared dashboard-overview component (no id)
    '#farmersByOrganizationChart',
    '#farmersByOrganizationChartCompact',
    '#adminFarmersByOrganizationChart',
    '#rainfallChart',
    '#temperatureChart',
    '#humidityChart',
    '#windSpeedChart',
    '#riceYieldTrendChart',
    '#itUsersByRoleChart',
    '#itRecordsByTypeChart',
    '#itSystemActivityTrendChart',
    '#farmerWeatherTrendChart',
].join(',');

const leafletSelector = '#boundaryMap, #farmMap, #staffBoundaryMap, #barangayRiskMap, #farmerRiskMap, #mfdFarmMap, #heatMapCanvas, #heatMapPreviewCanvas';

// Inline dashboard scripts are parsed before this deferred module executes. Give
// every consumer one stable promise instead of making it race dynamic imports.
// TC-PER-002 (2026-12-07): charts and maps load after the first paint, when one is about to come into view (300 px
// ahead), or, for ones that are not on screen (a closed pop-up, a hidden tab), once the page has finished loading.
// Chart.js (69 KB) and Leaflet (43 KB + the boundaries) no longer compete with the page's own files on a slow link.
const whenVisualWanted = (selector) => new Promise((resolve) => {
    const elements = Array.from(document.querySelectorAll(selector));
    if (!elements.length) { resolve(false); return; }
    let done = false;
    let observer = null;
    const go = () => {
        if (done) return;
        done = true;
        observer?.disconnect();
        resolve(true);
    };
    if ('IntersectionObserver' in window) {
        observer = new IntersectionObserver((entries) => { if (entries.some((entry) => entry.isIntersecting)) go(); }, { rootMargin: '300px' });
        elements.forEach((element) => observer.observe(element));
    } else {
        go();
    }
    const afterLoad = () => deferIdle(go);
    if (document.readyState === 'complete') afterLoad();
    else {
        window.addEventListener('load', afterLoad, { once: true });
        // Do not let a slow external image or tile block chart/map loading indefinitely.
        window.setTimeout(go, 1200);
    }
});

window.iClimateVisualsReady = (async () => {
    // Charts and maps load independently so a slow chart never delays the Heat Map preview.
    const loadCharts = async () => {
    if (await whenVisualWanted(chartSelector)) {
        try {
            const {
                Chart,
                ArcElement,
                BarController,
                BarElement,
                CategoryScale,
                DoughnutController,
                Filler,
                Legend,
                LinearScale,
                LineController,
                LineElement,
                PointElement,
                Tooltip,
            } = await import('chart.js');

            Chart.register(
                ArcElement,
                BarController,
                BarElement,
                CategoryScale,
                DoughnutController,
                Filler,
                Legend,
                LinearScale,
                LineController,
                LineElement,
                PointElement,
                Tooltip,
            );
            Chart.defaults.color = '#1F2937';
            Chart.defaults.font.family = 'Inter, system-ui, sans-serif';
            Chart.defaults.font.size = 18;
            Chart.defaults.plugins.legend.labels.font = { size: 18 };
            Chart.defaults.plugins.tooltip.titleFont = { size: 19, weight: '700' };
            Chart.defaults.plugins.tooltip.bodyFont = { size: 18 };
            // "ⓘ Learn More" + click-for-explanation on every chart, present and future.
            await import('../css/chart-explainer.css');
            const { registerChartExplainer } = await import('./chart-explainer');
            registerChartExplainer(Chart);
            // Readable axes, grid and legends in dark mode.
            registerChartTheme(Chart);
            window.Chart = Chart;
        } catch (error) {
            console.error('iClimate could not load Chart.js.', error);
        }
    }
    };
    const loadMaps = async () => {
    if (await whenVisualWanted(leafletSelector)) {
        try {
            const { default: Leaflet } = await import('leaflet');
            window.L = Leaflet;
            keepMapsSized(Leaflet);
            await useBundledMarkerIcons(Leaflet).catch((error) => console.error('iClimate could not load the map marker images.', error));
        } catch (error) {
            console.error('iClimate could not load Leaflet.', error);
        }
    }
    };
    const initPageMaps = async () => {
        const pageModules = [];
        if (document.getElementById('barangayRiskMap')) pageModules.push(import('./barangay-risk-map'));
        if (document.querySelector('[data-heat-map], [data-heat-map-preview]')) pageModules.push(import('./heat-map'));
        const loaded = await Promise.all(pageModules);
        loaded.forEach((module) => {
            if (module.initBarangayRiskMap && document.getElementById('barangayRiskMap') && window.L) module.initBarangayRiskMap();
            if (module.initHeatMap) {
                module.initHeatMap();
                module.initHeatMapPreview();
            }
        });
    };
    window.iClimateInitVisuals = initPageMaps;
    const runMapModules = async () => {
        await loadMaps();
        await initPageMaps();
    };
    await Promise.all([loadCharts(), runMapModules()]);
    window.__icVisualsDone = true;
    window.dispatchEvent(new CustomEvent('iclimate:visuals-ready'));
})();

if (!window.__icDataActions) {
    // Replaces inline on* handlers (strict CSP, script-src-attr none): data-autosubmit, data-print, data-window-close.
    window.__icDataActions = true;
    document.addEventListener("change", (e) => {
        const el = e.target instanceof Element ? e.target.closest("[data-autosubmit]") : null;
        if (el && el.form) (el.form.requestSubmit ? el.form.requestSubmit() : el.form.submit());
    });
    document.addEventListener("click", (e) => {
        const el = e.target instanceof Element ? e.target.closest("[data-print], [data-window-close]") : null;
        if (!el) return;
        e.preventDefault();
        el.hasAttribute("data-print") ? window.print() : window.close();
    });
}

import('@alpinejs/csp').then(({ default: Alpine }) => {
    registerAlpineComponents(Alpine);
    window.Alpine = Alpine;
    Alpine.start();
});

/*
 * iClimate shared front-end helpers.
 * These are safe for Laravel forms: no fake auth redirects, no static .html navigation,
 * and no prevention of server-side validation/submission.
 */
function initApp() {
    deferIdle(() => import('./live-clock').then(({ initLiveClock }) => initLiveClock()));
    initTheme();
    bindNavbarState();
    bindMobileNavigation();
    bindScrollSpy();
    bindPasswordToggles();
    bindRegisterNameSync();
    bindGestureFeedback();
    bindRevealMotion();
    bindLogoutConfirmations();
    bindFastNavigation();
    bindDeleteConfirmations();
    bindResponsiveCollapse();
    bindChartTabs();
    bindStatDrawers();
    initUploadSizeGuard();
    initUiEnhancements(document);
    if (document.querySelector('[data-farmer-dashboard], [data-fmf-activity], [data-forecast-survey]')) {
        import('./farmer-dashboard').then(({ initFarmerDashboard }) => initFarmerDashboard());
    }
    if (document.querySelector('[data-fad-modal], [data-fad-view], [data-fad-refresh]')) {
        import('./farmer-advisories').then(({ initAdvisoryModal }) => initAdvisoryModal());
    }
    if (document.querySelector('[data-ic-view], [data-ic-template], [data-ic-confirm], [data-ic-notifications]')) {
        import('./info-modal').then(({ initInfoModal }) => initInfoModal());
    }
    if (document.querySelector('[data-ic-notifications]')) {
        import('./notifications-popup').then(({ initNotificationsPopup }) => initNotificationsPopup());
    }
    if (document.querySelector('[data-yield-comparison-slot]')) {
        import('./yield-comparison').then(({ initYieldComparison }) => initYieldComparison());
    }
    if (document.querySelector('[data-yield-calculator]')) {
        import('./yield-calculator').then(({ initYieldCalculator }) => initYieldCalculator());
    }
    if (document.querySelector('[data-analytics-run], [data-prediction-status-url]')) {
        import('./prediction-realtime').then(({ initPredictionRealtime }) => initPredictionRealtime());
    }
    const dashboardRoot = document.querySelector('[data-dashboard-realtime]');
    if (dashboardRoot?.__icDashboardRefresh) {
        import('./dashboard-realtime').then(({ initDashboardRealtime }) => initDashboardRealtime({ root: dashboardRoot, refresh: dashboardRoot.__icDashboardRefresh }));
    }
    // List pages whose records others change (data-live-region): refreshed in place, see live-page.js.
    if (document.querySelector('[data-live-region]')) {
        import('./live-page').then(({ initLivePage }) => initLivePage());
    }
    if (document.querySelector('[data-my-farm]')) {
        import('./farm-realtime').then(({ initFarmRealtime }) => initFarmRealtime());
    }
    // Rice Varieties: the Variety Details pop-up and the planting form's variety picker.
    if (document.querySelector('[data-rv-dialog], [data-rv-planting]')) {
        import('./rice-varieties').then(({ initVarietyDetails, initVarietyPicker, initFilterPopover, initRowMenus }) => {
            initVarietyDetails(); initVarietyPicker(); initFilterPopover(); initRowMenus();
        });
    }
    // A live region that was refreshed in place gets the same finishing touches as on page load.
    window.iClimateEnhance = (element) => {
        initUiEnhancements(element);
        bindResponsiveTables();
        bindDeleteConfirmations();
    };
    deferIdle(() => import('./panel-revisions').then(({ watchPanelRevisions }) => watchPanelRevisions()));
    bindSidebarDrawer();
    bindResponsiveTables();
}

// Support cached/back-forward pages where DOMContentLoaded has already fired.
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initApp);
} else {
    initApp();
}

/*
 * Leaflet finds its default marker images from a CSS url() that must end in "marker-icon.png". Vite renames the
 * bundled file (marker-icon-<hash>.png), so Leaflet found no folder and asked for "marker-icon.png" next to the
 * page (a 404, shown as a broken image with its "Marker" alt text). Point it at the bundled images instead.
 */
async function useBundledMarkerIcons(Leaflet) {
    if (!Leaflet?.Icon?.Default || Leaflet.Icon.Default.__icBundled) return;
    const [icon, icon2x, shadow] = await Promise.all([
        import('leaflet/dist/images/marker-icon.png'),
        import('leaflet/dist/images/marker-icon-2x.png'),
        import('leaflet/dist/images/marker-shadow.png'),
    ]);
    // Otherwise Leaflet still puts its (empty or wrong) detected folder in front of each full URL.
    delete Leaflet.Icon.Default.prototype._getIconUrl;
    Leaflet.Icon.Default.mergeOptions({ iconUrl: icon.default, iconRetinaUrl: icon2x.default, shadowUrl: shadow.default });
    Leaflet.Icon.Default.__icBundled = true;
}

/*
 * Every Leaflet map on any page (Map My Farm, the barangay heat map, MAO maps) is told when its box changes size:
 * a pop-up or a folded section opening, the phone rotating, the window or the sidebar changing width. Without this
 * Leaflet keeps drawing for the old size and leaves grey tiles.
 */
function keepMapsSized(Leaflet) {
    if (!Leaflet?.Map || Leaflet.Map.__icSized) return;
    Leaflet.Map.__icSized = true;
    Leaflet.Map.addInitHook(function () {
        const map = this;
        const box = map.getContainer();
        let frame = null;
        const refresh = () => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() => {
                if (box.isConnected && box.clientWidth > 0 && box.clientHeight > 0) map.invalidateSize({ pan: false });
            });
        };
        const observer = 'ResizeObserver' in window ? new ResizeObserver(refresh) : null;
        observer?.observe(box);
        window.addEventListener('orientationchange', refresh);
        if (!observer) window.addEventListener('resize', refresh);
        map.on('unload', () => {
            observer?.disconnect();
            window.removeEventListener('orientationchange', refresh);
            window.removeEventListener('resize', refresh);
        });
    });
}

/*
 * The phone menu (the Bootstrap offcanvas #mobileSidebar, full screen below 768px): Bootstrap already gives it Escape to
 * close and stops the page behind it from scrolling. Added here: choosing a page closes the drawer at once, the menu
 * button reports open/closed, and the drawer is shut if the screen grows to the fixed-sidebar layout (768px).
 */
function bindSidebarDrawer() {
    const drawer = document.getElementById('mobileSidebar');
    if (!drawer || drawer.dataset.bound === 'true') return;
    drawer.dataset.bound = 'true';
    const toggle = document.querySelector('[data-bs-target="#mobileSidebar"]');
    // Closed through the drawer's own close button, so it works however Bootstrap's script was loaded.
    const hide = () => { if (drawer.classList.contains('show')) drawer.querySelector('[data-bs-dismiss="offcanvas"]')?.click(); };

    drawer.addEventListener('click', (event) => {
        if (event.target.closest('a.sidebar-link, [data-ai-open]')) hide();
    });
    drawer.addEventListener('shown.bs.offcanvas', () => toggle?.setAttribute('aria-expanded', 'true'));
    drawer.addEventListener('hidden.bs.offcanvas', () => toggle?.setAttribute('aria-expanded', 'false'));
    window.matchMedia('(min-width: 768px)').addEventListener('change', (event) => { if (event.matches) hide(); });
    // Coming back with the browser's Back button must not show a drawer left open.
    window.addEventListener('pageshow', (event) => { if (event.persisted) hide(); });
}

/*
 * A wide table that is not already inside a scroll area gets one, so it scrolls on its own instead of pushing the whole
 * page sideways on a phone. Tables that already stack or scroll (their own wrapper) are left alone.
 */
function bindResponsiveTables() {
    const wrapped = '.table-responsive, .ic-table-scroll, [class*="table-wrap"], [class*="-scroll"], [class*="table-shell"], [class*="heat-wrap"]';
    document.querySelectorAll('main.page-shell table').forEach((table) => {
        if (table.closest(wrapped) || table.matches('.mfd-sr-only, .visually-hidden, .sl-table')) return;
        const box = document.createElement('div');
        box.className = 'ic-table-scroll';
        table.parentNode.insertBefore(box, table);
        box.appendChild(table);
    });
}

function bindNavbarState() {
    const navbar = document.getElementById('navbar');
    if (!navbar) return;

    const update = () => navbar.classList.toggle('scrolled', window.scrollY > 10);
    update();
    window.addEventListener('scroll', update, { passive: true });
}

function bindRevealMotion() {
    // Major content blocks that fade/rise into view once. Rows are never
    // listed: tables animate as one container (.table-responsive).
    const selectors = [
        '.page-hero',
        '.alert',
        '.card:not(.no-reveal)',
        '.glass-card:not(.no-reveal)',
        '.module-tile:not(.no-reveal)',
        '.climate-chip:not(.no-reveal)',
        '.risk-card:not(.no-reveal)',
        '.stat-card:not(.no-reveal)',
        '.soft-section:not(.no-reveal)',
        '.filter-panel:not(.no-reveal)',
        '.table-responsive:not(.no-reveal)',
        // Dashboards
        '.mao-hero', '.mao-panel', '.mao-card', '.live-weather-card', '.schedule-monitor-card', '.chart-box',
        '.it-hero', '.it-panel', '.it-card',
        '.farmer-org-card', '.farmer-org-chart-shell', '.dashboard-group',
        // Predictions, forms, tables, calendar, feeds, messages
        '.wp-panel', '.wp-metric', '.wp-result-card', '.wp-input-card',
        '.ic-table-card', '.form-card', '.calendar-card', '.upcoming-card', '.manage-panel',
        '.me-panel', '.ai-result-card', '.feed-card', '.feed-post-card', '.msg-panel', '.side-panel',
        '.advisory-card', '.advisory-safety-card', '.notice-card', '.perk-card',
    ].join(',');

    const skip = '.modal, .offcanvas, .ic-ai-panel, .ic-drawer, .ic-drawer-panel, .farmer-console, .leaflet-container, .table-responsive .card';
    const mapSelector = '.leaflet-container, #barangayRiskMap, #boundaryMap, #staffBoundaryMap';

    const elements = [...document.querySelectorAll(selectors)]
        .filter((element) => !element.closest(skip));

    // Stagger only siblings that appear together: delay follows the position
    // among matched siblings of the same parent, capped so long lists never wait.
    const perParent = new Map();
    elements.forEach((element) => {
        const index = perParent.get(element.parentElement) ?? 0;
        perParent.set(element.parentElement, index + 1);

        if (!element.dataset.reveal) {
            element.dataset.reveal = element.querySelector(mapSelector) ? 'fade' : 'fade-up';
        }
        if (!element.dataset.revealDelay) element.dataset.revealDelay = String(Math.min(index * 20, 100));
    });

    deferIdle(() => import('./scroll-animations').then(({ initScrollAnimations }) => initScrollAnimations(document)));
}

function bindGestureFeedback() {
    const selectors = [
        '.btn',
        '.ai-chip',
        '.ic-ai-chip',
        '.quick-action',
        '.priority-card',
    ].join(',');

    document.querySelectorAll(selectors).forEach((element) => {
        if (element.dataset.gestureBound === 'true') return;
        element.dataset.gestureBound = 'true';

        element.addEventListener('pointerdown', (event) => {
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            if (element.classList.contains('disabled') || element.hasAttribute('disabled')) return;

            const rect = element.getBoundingClientRect();
            const ripple = document.createElement('span');
            ripple.className = 'ic-ripple';
            ripple.style.left = `${event.clientX - rect.left}px`;
            ripple.style.top = `${event.clientY - rect.top}px`;
            element.appendChild(ripple);
            ripple.addEventListener('animationend', () => ripple.remove(), { once: true });
        }, { passive: true });
    });
}

function bindMobileNavigation() {
    const hamburger = document.getElementById('hamburger');
    const navLinks = document.getElementById('navLinks');
    if (!hamburger || !navLinks) return;

    hamburger.addEventListener('click', () => {
        navLinks.classList.toggle('open');
        hamburger.classList.toggle('active');
    });

    navLinks.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => {
            navLinks.classList.remove('open');
            hamburger.classList.remove('active');
        });
    });
}

function bindScrollSpy() {
    const sections = [...document.querySelectorAll('section[id]')];
    const navAnchors = [...document.querySelectorAll('.nav-link')];
    if (!sections.length || !navAnchors.length) return;

    const update = () => {
        let current = sections[0].id;
        sections.forEach((section) => {
            if (window.scrollY >= section.offsetTop - 120) current = section.id;
        });

        navAnchors.forEach((link) => {
            link.classList.toggle('active', link.getAttribute('href') === `#${current}`);
        });
    };

    update();
    window.addEventListener('scroll', update, { passive: true });
}

function bindPasswordToggles() {
    const pairs = [
        ['pwdToggle', 'password'],
        ['confirmPwdToggle', 'confirmPassword'],
        ['confirmPasswordToggle', 'password_confirmation'],
    ];

    pairs.forEach(([toggleId, inputId]) => {
        const toggle = document.getElementById(toggleId);
        const input = document.getElementById(inputId);
        if (!toggle || !input || toggle.dataset.bound === 'true') return;

        toggle.dataset.bound = 'true';
        toggle.addEventListener('click', () => {
            const hidden = input.type === 'password';
            input.type = hidden ? 'text' : 'password';
            toggle.setAttribute('aria-label', hidden ? t('hide_password', 'Hide password') : t('show_password', 'Show password'));
        });
    });
}

function bindRegisterNameSync() {
    const form = document.querySelector('.register-form');
    const firstName = document.getElementById('firstName');
    const lastName = document.getElementById('lastName');
    const name = document.getElementById('name');
    if (!form || !firstName || !lastName || !name || form.dataset.nameSyncBound === 'true') return;

    form.dataset.nameSyncBound = 'true';
    const sync = () => {
        name.value = `${firstName.value.trim()} ${lastName.value.trim()}`.trim();
    };

    firstName.addEventListener('input', sync);
    lastName.addEventListener('input', sync);
    form.addEventListener('submit', sync);
    sync();
}

function bindLogoutConfirmations() {
    const modal = document.getElementById('icLogoutConfirm');
    const cancelButton = modal?.querySelector('[data-logout-cancel]');
    const confirmButton = modal?.querySelector('[data-logout-confirm-submit]');
    let pendingForm = null;

    const close = () => {
        modal?.classList.remove('show');
        document.body.classList.remove('ic-modal-open');
        pendingForm = null;
    };

    const open = (form) => {
        pendingForm = form;
        form.classList.remove('is-loading-action');
        delete form.dataset.submitting;
        window.iClimateLoader?.reset();
        modal?.classList.add('show');
        document.body.classList.add('ic-modal-open');
        cancelButton?.focus();
    };

    cancelButton?.addEventListener('click', close);
    modal?.addEventListener('click', (event) => {
        if (event.target === modal) close();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && modal?.classList.contains('show')) close();
    });
    confirmButton?.addEventListener('click', () => {
        if (!pendingForm) return;

        const form = pendingForm;
        pendingForm = null;
        form.dataset.logoutConfirmed = 'true';
        modal?.classList.remove('show');
        confirmButton.disabled = true;
        confirmButton.textContent = t('logging_out', 'Logging out...');
        // form.submit() is covered by the global loader ("Logging out...").
        leaveForLogout();
        HTMLFormElement.prototype.submit.call(form);
    });

    document.querySelectorAll('form[data-logout-confirm]').forEach((form) => {
        if (form.dataset.logoutConfirmBound === 'true') return;
        form.dataset.logoutConfirmBound = 'true';

        form.addEventListener('submit', (event) => {
            if (form.dataset.logoutConfirmed === 'true') {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();

            if (modal) {
                open(form);
            } else if (window.confirm(form.dataset.logoutConfirm || t('logout_confirm', 'Are you sure you want to log out?'))) {
                form.dataset.logoutConfirmed = 'true';
                leaveForLogout();
                HTMLFormElement.prototype.submit.call(form);
            }
        });
    });
}

function openDrawer(drawer) {
    if (!drawer) return;
    drawer.classList.add('show');
    drawer.setAttribute('aria-hidden', 'false');
    document.body.classList.add('ic-modal-open');
}

function closeDrawer(drawer) {
    if (!drawer) return;
    drawer.classList.remove('show');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('ic-modal-open');
}

function bindStatDrawers() {
    document.querySelectorAll('[data-drawer-open]').forEach((trigger) => {
        if (trigger.dataset.drawerTriggerBound === 'true') return;
        trigger.dataset.drawerTriggerBound = 'true';

        trigger.addEventListener('click', () => {
            openDrawer(document.querySelector(trigger.dataset.drawerOpen));
        });
    });

    document.querySelectorAll('.ic-drawer').forEach((drawer) => {
        if (drawer.dataset.drawerBound === 'true') return;
        drawer.dataset.drawerBound = 'true';

        drawer.querySelectorAll('[data-drawer-close]').forEach((button) => {
            button.addEventListener('click', () => closeDrawer(drawer));
        });

        drawer.addEventListener('click', (event) => {
            if (event.target === drawer) closeDrawer(drawer);
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        document.querySelectorAll('.ic-drawer.show').forEach((drawer) => closeDrawer(drawer));
    });
}

// The centered overlay itself comes from the global iClimate loader
// (public/js/iclimate-loader.js); this only dims the page while navigation submits.
function bindFastNavigation() {
    const samePage = (link) => {
        const url = new URL(link.href, window.location.href);

        return url.origin === window.location.origin
            && url.pathname === window.location.pathname
            && url.search === window.location.search
            && url.hash !== '';
    };
    const canWarm = (link) => {
        if (link.target && link.target !== '_self') return false;
        if (link.hasAttribute('download') || link.href.startsWith('mailto:') || link.href.startsWith('tel:')) return false;
        if (samePage(link)) return false;

        const url = new URL(link.href, window.location.href);

        return url.origin === window.location.origin;
    };
    const prefetched = new Set();
    const warmLink = (link) => {
        if (prefetched.size >= 12 || !canWarm(link)) return;
        if (link.matches('[data-confirm], [data-fad-view], [data-ic-view], [data-logout-confirm]')) return;
        const href = link.href;
        if (!href || prefetched.has(href)) return;
        const url = new URL(href, window.location.href);
        if (url.pathname.includes('logout') || url.pathname.includes('export') || url.searchParams.has('export')) return;
        prefetched.add(href);
        const hint = document.createElement('link');
        hint.rel = 'prefetch';
        hint.as = 'document';
        hint.href = href;
        document.head.appendChild(hint);
    };
    document.querySelectorAll('a[href]').forEach((link) => {
        if (link.dataset.fastNavBound === 'true') return;
        link.dataset.fastNavBound = 'true';

        link.addEventListener('pointerenter', () => warmLink(link), { passive: true, once: true });
        link.addEventListener('touchstart', () => warmLink(link), { passive: true, once: true });
        link.addEventListener('click', () => {
            if (!canWarm(link)) return;

            document.body.classList.add('ic-page-leaving');
            link.classList.add('is-loading-action');
        });
    });

    document.querySelectorAll('form').forEach((form) => {
        if (form.dataset.fastSubmitBound === 'true') return;
        form.dataset.fastSubmitBound = 'true';

        form.addEventListener('submit', (event) => {
            if (form.matches('[data-logout-confirm]') && form.dataset.logoutConfirmed !== 'true') {
                return;
            }

            setTimeout(() => {
                if (event.defaultPrevented || form.dataset.submitting === 'true') return;
                form.dataset.submitting = 'true';

                const method = (form.getAttribute('method') || 'GET').toUpperCase();
                lockSubmitButtons(form);

                if (method !== 'GET') {
                    document.body.classList.add('ic-page-leaving');
                    form.classList.add('is-loading-action');
                }
            }, 0);
        });
    });

    window.addEventListener('pageshow', () => {
        document.body.classList.remove('ic-page-leaving');
        document.querySelectorAll('.is-loading-action').forEach((element) => element.classList.remove('is-loading-action'));
        document.querySelectorAll('form[data-submitting="true"]').forEach((form) => delete form.dataset.submitting);
        document.querySelectorAll('button[disabled]').forEach((button) => {
            if (button.dataset.loadingOriginalText) {
                button.textContent = button.dataset.loadingOriginalText;
                delete button.dataset.loadingOriginalText;
            }
            button.disabled = false;
        });
    });
}

function lockSubmitButtons(form) {
    // Deferred: the browser builds the form data after the submit event, and a disabled
    // submitter is left out, so locking synchronously dropped the clicked button's name/value.
    setTimeout(() => form.querySelectorAll('button[type="submit"]').forEach((button) => {
        button.disabled = true;
        if (button.dataset.loadingText) {
            if (!button.dataset.loadingOriginalText) button.dataset.loadingOriginalText = button.textContent;
            button.textContent = button.dataset.loadingText;
        }
    }), 0);
}

function bindDeleteConfirmations() {
    document.querySelectorAll('[data-confirm]').forEach((element) => {
        if (element.dataset.confirmBound === 'true') return;
        element.dataset.confirmBound = 'true';

        element.addEventListener('click', (event) => {
            const message = element.dataset.confirm || t('continue_confirm', 'Are you sure you want to continue?');
            if (!window.confirm(message)) event.preventDefault();
        });
    });
}

/*
 * Shared "expand for details" primitive: a native <details class="ic-collapse">
 * opens by default on desktop widths (today's behavior for any content moved
 * behind it) and starts collapsed on mobile so secondary content doesn't force
 * long scrolling. `data-force-collapsed`/`data-force-open` override the default
 * in both directions. Once a person manually toggles one, we stop overriding it.
 */
function bindResponsiveCollapse() {
    const desktopQuery = window.matchMedia('(min-width: 768px)');

    const defaultOpenState = (details) => {
        if (details.dataset.forceOpen === 'true') return true;
        if (details.dataset.forceCollapsed === 'true') return false;
        return desktopQuery.matches;
    };

    const applyDefaults = () => {
        document.querySelectorAll('.ic-collapse').forEach((details) => {
            if (details.dataset.userToggled === 'true') return;
            details.open = defaultOpenState(details);
        });
    };

    applyDefaults();

    if (bindResponsiveCollapse.bound) return;
    bindResponsiveCollapse.bound = true;

    desktopQuery.addEventListener('change', applyDefaults);

    document.addEventListener('toggle', (event) => {
        const target = event.target;
        if (target instanceof HTMLDetailsElement && target.classList.contains('ic-collapse')) {
            target.dataset.userToggled = 'true';
        }
    }, true);
}

/*
 * Shows one chart at a time on narrow screens for any container marked
 * [data-chart-tabs] with an `.ic-chart-tabs` button row and matching
 * [data-chart-pane] elements. Desktop keeps every chart visible (today's grid).
 */
function bindChartTabs() {
    const mobileQuery = window.matchMedia('(max-width: 767.98px)');

    document.querySelectorAll('[data-chart-tabs]').forEach((container) => {
        const tabsRow = container.querySelector('.ic-chart-tabs');
        const panes = [...container.querySelectorAll('[data-chart-pane]')];
        if (!tabsRow || !panes.length) return;

        const activate = (key) => {
            panes.forEach((pane) => {
                pane.hidden = mobileQuery.matches && pane.dataset.chartPane !== key;
            });
            tabsRow.querySelectorAll('.ic-chart-tab').forEach((tab) => {
                tab.classList.toggle('active', tab.dataset.chartTab === key);
            });
            // Chart.js canvases created while hidden (or made visible again after
            // being hidden) need a nudge to pick up their real size.
            window.dispatchEvent(new Event('resize'));
        };

        const applyMode = () => {
            if (mobileQuery.matches) {
                const activeTab = tabsRow.querySelector('.ic-chart-tab.active') || tabsRow.querySelector('.ic-chart-tab');
                activate(activeTab?.dataset.chartTab);
            } else {
                panes.forEach((pane) => { pane.hidden = false; });
            }
        };

        if (container.dataset.chartTabsBound !== 'true') {
            container.dataset.chartTabsBound = 'true';

            tabsRow.querySelectorAll('.ic-chart-tab').forEach((tab) => {
                tab.addEventListener('click', () => activate(tab.dataset.chartTab));
            });

            mobileQuery.addEventListener('change', applyMode);
        }

        applyMode();
    });
}

document.querySelectorAll('[data-privacy-agree-form]').forEach((form) => {
    const checkbox = form.querySelector('[data-privacy-agree-checkbox]');
    const submit = form.querySelector('[data-privacy-agree-submit]');
    if (!checkbox || !submit) return;
    const sync = () => { submit.disabled = !checkbox.checked; };
    checkbox.addEventListener('change', sync);
    sync();
});
