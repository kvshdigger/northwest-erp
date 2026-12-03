(function () {
    'use strict';
    const trigger = document.getElementById('accountTrigger');
    const menu = document.getElementById('accountMenu');
    if (!trigger || !menu) return;
    const preferenceKey = 'northwest-appearance';
    const system = window.matchMedia('(prefers-color-scheme: dark)');
    let preference = 'system';
    try {
        const saved = localStorage.getItem(preferenceKey);
        if (['light', 'dark', 'system'].includes(saved)) preference = saved;
    } catch (_) { /* Appearance still works when browser storage is unavailable. */ }
    const applyAppearance = () => {
        document.documentElement.dataset.theme = preference === 'system' ? (system.matches ? 'dark' : 'light') : preference;
        menu.querySelectorAll('[data-appearance]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.appearance === preference)));
    };
    menu.querySelectorAll('[data-appearance]').forEach(button => {
        button.onclick = () => {
            preference = button.dataset.appearance;
            try { localStorage.setItem(preferenceKey, preference); } catch (_) { /* Keep the selection for this page. */ }
            applyAppearance();
        };
    });
    system.addEventListener('change', applyAppearance);
    window.addEventListener('storage', event => {
        if (event.key === preferenceKey) {
            preference = ['light', 'dark', 'system'].includes(event.newValue) ? event.newValue : 'system';
            applyAppearance();
        }
    });
    applyAppearance();
    const close = (restoreFocus = false) => {
        menu.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        if (restoreFocus) trigger.focus();
    };
    trigger.onclick = () => {
        const open = menu.hidden;
        menu.hidden = !open;
        trigger.setAttribute('aria-expanded', String(open));
        if (open) menu.querySelector('[aria-pressed=true]').focus();
    };
    document.addEventListener('click', event => {
        if (!event.target.closest('.account-area')) close();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !menu.hidden) { event.preventDefault(); close(true); }
    });
    document.addEventListener('focusin', event => {
        if (!event.target.closest('.account-area')) close();
    });
    let account = null;
    try { account = JSON.parse(document.querySelector('meta[name=workspace-account]')?.content || 'null'); } catch (_) { /* Static preview has no signed-in account. */ }
    const form = document.getElementById('accountLogout');
    const csrf = document.querySelector('meta[name=csrf-token]')?.content;
    const logout = account?.logout_url ? new URL(account.logout_url, location.href) : null;
    if (account?.name) {
        document.querySelectorAll('[data-account-name]').forEach(node => { node.textContent = account.name; });
        const initials = String(account.name).trim().split(/\s+/).filter(Boolean).slice(0,2).map(word => Array.from(word)[0]).join('').toLocaleUpperCase();
        document.querySelector('[data-account-initials]').textContent = initials || 'NW';
    }
    if (logout?.origin === location.origin && csrf) {
        form.action = logout.href;
        form.elements._token.value = csrf;
        form.onsubmit = () => { form.querySelector('button').disabled = true; form.querySelector('button').textContent = 'Signing Out…'; };
    } else {
        form.querySelector('button').disabled = true;
        form.querySelector('button').title = 'Sign out is available in the connected ERP workspace.';
        form.onsubmit = event => event.preventDefault();
    }
})();
