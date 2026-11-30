// Progressive enhancement: the navigation stays visible if JavaScript is unavailable.
(() => {
    if (window.__jurisNavigationReady) return;
    window.__jurisNavigationReady = true;
    const mobile = window.matchMedia('(max-width: 900px)');
    const setOpen = (open) => {
        const app = document.querySelector('.app');
        const button = app?.querySelector('.juris-menu-toggle');
        if (!button) return;
        app.classList.toggle('juris-nav-closed', !open);
        app.classList.add('juris-nav-ready');
        button.setAttribute('aria-expanded', String(open));
        button.setAttribute('aria-label', open ? 'Masquer le menu' : 'Afficher le menu');
    };
    const reset = () => setOpen(!mobile.matches);
    document.addEventListener('click', event => {
        const button = event.target.closest('.juris-menu-toggle');
        if (button) setOpen(button.getAttribute('aria-expanded') !== 'true');
        else if (mobile.matches && event.target.closest('#juris-sidebar a')) setOpen(false);
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const button = document.querySelector('.juris-menu-toggle[aria-expanded="true"]');
        if (button) { setOpen(false); button.focus(); }
    });
    mobile.addEventListener('change', reset);
    document.addEventListener('turbo:load', reset);
    document.addEventListener('turbo:before-cache', reset);
    reset();
})();
