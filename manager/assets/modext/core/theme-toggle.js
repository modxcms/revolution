/**
 * Manager theme switcher (light/dark/system).
 *
 * header.tpl applies the effective theme inline before any CSS loads, so
 * there is no flash of the wrong theme. This script only wires up the
 * popover, follows OS changes in "system" mode and saves the preference
 * through Security/Profile/UpdateTheme.
 */
(function () {
    const ALLOWED = ['light', 'dark', 'system'];
    const ROOT_SELECTOR = '#modx-theme-toggle';

    let systemChangeHandler = null;
    let systemQuery = null;
    let saveInFlight = false;
    let pendingMode = null;
    /** Last mode confirmed saved (or bootstrapped from server). */
    let lastSavedMode = null;

    function normalizeMode(mode) {
        return ALLOWED.indexOf(mode) !== -1 ? mode : 'light';
    }

    function prefersColorSchemeDark() {
        return !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
    }

    function resolveTheme(mode) {
        return mode === 'system' ? (prefersColorSchemeDark() ? 'dark' : 'light') : mode;
    }

    function getRoot() {
        return document.querySelector(ROOT_SELECTOR);
    }

    function getCurrentMode() {
        const root = getRoot();
        return normalizeMode(root ? root.getAttribute('data-theme-mode') : 'light');
    }

    function applyTheme(mode) {
        const normalized = normalizeMode(mode);
        const resolved = resolveTheme(normalized);
        const html = document.documentElement;
        const root = getRoot();

        html.setAttribute('data-theme', resolved);
        if (root) {
            root.setAttribute('data-theme-mode', normalized);
        }
        if (typeof MODx !== 'undefined' && MODx.config) {
            MODx.config.manager_dark_mode = normalized;
        }

        /* The trigger icon is switched from data-theme-mode in
           _theme-switcher.scss. */
        updateMenuState(normalized);
        watchSystemPreference(normalized);
    }

    function updateMenuState(mode) {
        const root = getRoot();
        if (!root) {
            return;
        }
        const items = root.querySelectorAll('[data-theme-option]');
        items.forEach((item) => {
            const isSelected = item.getAttribute('data-theme-option') === mode;
            item.setAttribute('aria-checked', isSelected ? 'true' : 'false');
            /* Roving tabindex (APG menu pattern): arrows move focus, only the
               selected item stays in the tab order. */
            item.setAttribute('tabindex', isSelected ? '0' : '-1');
            item.classList.toggle('is-selected', isSelected);
        });
    }

    function watchSystemPreference(mode) {
        if (!window.matchMedia) {
            return;
        }
        /* Reuse one MediaQueryList: each matchMedia() call returns a new event
           target, so a fresh instance would never detach the old listener. */
        if (!systemQuery) {
            systemQuery = window.matchMedia('(prefers-color-scheme: dark)');
        }
        const mq = systemQuery;

        if (systemChangeHandler) {
            if (mq.removeEventListener) {
                mq.removeEventListener('change', systemChangeHandler);
            } else if (mq.removeListener) {
                mq.removeListener(systemChangeHandler);
            }
            systemChangeHandler = null;
        }

        if (mode !== 'system') {
            return;
        }

        systemChangeHandler = function () {
            applyTheme('system');
        };
        if (mq.addEventListener) {
            mq.addEventListener('change', systemChangeHandler);
        } else if (mq.addListener) {
            mq.addListener(systemChangeHandler);
        }
    }

    function getConnectorUrl() {
        if (typeof MODx === 'undefined' || !MODx.config) {
            return '';
        }
        return MODx.config.connector_url || MODx.config.connectors_url || '';
    }

    function saveThemePreference(mode, callback, isRetry) {
        const connectorUrl = getConnectorUrl();
        const authToken = (typeof MODx !== 'undefined' && MODx.siteId) ? MODx.siteId : '';

        if (!connectorUrl) {
            callback(false);
            return;
        }

        if (!authToken) {
            /* MODx.siteId is set in Ext.onReady, so a very fast first click
               may run before it. Retry once. */
            if (isRetry) {
                callback(false);
                return;
            }
            window.setTimeout(() => saveThemePreference(mode, callback, true), 150);
            return;
        }

        const params = {
            action: 'Security/Profile/UpdateTheme',
            value: mode,
            HTTP_MODAUTH: authToken
        };
        const body = Object.keys(params).map((key) => {
            return encodeURIComponent(key) + '=' + encodeURIComponent(params[key] || '');
        }).join('&');

        const xhr = new XMLHttpRequest();
        xhr.open('POST', connectorUrl, true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) {
                return;
            }
            let ok = xhr.status >= 200 && xhr.status < 300;
            if (ok) {
                try {
                    const json = JSON.parse(xhr.responseText);
                    if (json && json.success === false) {
                        ok = false;
                    }
                } catch (e) {
                    ok = false;
                }
            }
            callback(ok);
        };
        xhr.onerror = function () {
            callback(false);
        };
        xhr.send(body);
    }

    function notifyError() {
        const message = (typeof MODx !== 'undefined' && MODx.lang && MODx.lang.theme_save_error)
            ? MODx.lang.theme_save_error
            : 'Your theme preference could not be saved. Please try again.';
        if (typeof MODx !== 'undefined' && MODx.msg && MODx.msg.status) {
            MODx.msg.status({ title: '', message, delay: 4000 });
        }
    }

    function selectMode(mode) {
        const normalized = normalizeMode(mode);
        if (lastSavedMode === null) {
            lastSavedMode = getCurrentMode();
        }
        const previousMode = lastSavedMode;

        /* Ignore duplicates against the last confirmed or in-flight target. */
        if (normalized === lastSavedMode && !saveInFlight) {
            closeMenu();
            return;
        }
        if (saveInFlight && normalized === pendingMode) {
            closeMenu();
            return;
        }

        applyTheme(normalized);
        closeMenu();

        if (saveInFlight) {
            pendingMode = normalized;
            return;
        }

        saveInFlight = true;
        pendingMode = null;
        saveThemePreference(normalized, function onSaved(ok) {
            saveInFlight = false;

            if (!ok) {
                lastSavedMode = previousMode;
                /* A newer selection is queued and will be saved next, so skip
                   the rollback and the toast for this intermediate failure. */
                if (pendingMode === null) {
                    applyTheme(previousMode);
                    notifyError();
                }
            } else {
                lastSavedMode = normalized;
            }

            if (pendingMode !== null) {
                const next = pendingMode;
                pendingMode = null;
                if (next !== lastSavedMode) {
                    selectMode(next);
                }
            }
        });
    }

    function isMenuOpen() {
        const root = getRoot();
        return !!(root && root.classList.contains('is-open'));
    }

    function openMenu() {
        const root = getRoot();
        if (!root) {
            return;
        }
        root.classList.add('is-open');
        const trigger = root.querySelector('[data-theme-trigger]');
        if (trigger) {
            trigger.setAttribute('aria-expanded', 'true');
        }
        const selected = root.querySelector('[data-theme-option].is-selected') || root.querySelector('[data-theme-option]');
        if (selected) {
            selected.focus();
        }
        document.addEventListener('click', onOutsideClick, true);
        document.addEventListener('keydown', onKeyDown, true);
    }

    function closeMenu(returnFocus) {
        const root = getRoot();
        if (!root) {
            return;
        }
        root.classList.remove('is-open');
        const trigger = root.querySelector('[data-theme-trigger]');
        if (trigger) {
            trigger.setAttribute('aria-expanded', 'false');
            if (returnFocus) {
                trigger.focus();
            }
        }
        document.removeEventListener('click', onOutsideClick, true);
        document.removeEventListener('keydown', onKeyDown, true);
    }

    function onOutsideClick(e) {
        const root = getRoot();
        if (root && !root.contains(e.target)) {
            closeMenu();
        }
    }

    function onKeyDown(e) {
        const root = getRoot();
        if (!root) {
            return;
        }
        const items = Array.prototype.slice.call(root.querySelectorAll('[data-theme-option]'));
        const activeIndex = items.indexOf(document.activeElement);

        switch (e.key) {
            case 'Escape':
                e.preventDefault();
                closeMenu(true);
                break;
            case 'ArrowDown':
            case 'ArrowUp': {
                e.preventDefault();
                let nextIndex;
                if (activeIndex === -1) {
                    /* Focus is on the trigger: Down goes to the first item,
                       Up to the last. */
                    nextIndex = e.key === 'ArrowDown' ? 0 : items.length - 1;
                } else if (e.key === 'ArrowDown') {
                    nextIndex = (activeIndex + 1) % items.length;
                } else {
                    nextIndex = (activeIndex - 1 + items.length) % items.length;
                }
                items.forEach((item) => item.setAttribute('tabindex', '-1'));
                items[nextIndex].setAttribute('tabindex', '0');
                items[nextIndex].focus();
                break;
            }
            case 'Tab':
                closeMenu();
                break;
            default:
                break;
        }
    }

    function bindMenu() {
        const root = getRoot();
        if (!root) {
            return;
        }

        const trigger = root.querySelector('[data-theme-trigger]');
        if (trigger) {
            trigger.addEventListener('click', function (e) {
                e.preventDefault();
                if (isMenuOpen()) {
                    closeMenu();
                } else {
                    openMenu();
                }
            });
        }

        const items = root.querySelectorAll('[data-theme-option]');
        items.forEach((item) => {
            item.addEventListener('click', function (e) {
                e.preventDefault();
                selectMode(item.getAttribute('data-theme-option'));
            });
            item.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    selectMode(item.getAttribute('data-theme-option'));
                }
            });
        });
    }

    function init() {
        const root = getRoot();
        if (!root) {
            return;
        }

        const initialMode = normalizeMode(root.getAttribute('data-theme-mode'));
        updateMenuState(initialMode);
        watchSystemPreference(initialMode);
        bindMenu();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
