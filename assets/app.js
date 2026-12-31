(() => {
    const root = document.documentElement;
    const stored = localStorage.getItem('buchhaltung-theme');
    root.dataset.theme = stored === 'dark' ? 'dark' : 'light';
    const toggle = document.querySelector('.theme-toggle');
    if (toggle) {
        toggle.addEventListener('click', () => {
            root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
            localStorage.setItem('buchhaltung-theme', root.dataset.theme);
        });
    }
    document.querySelectorAll('form[data-confirm]').forEach(form => {
        form.addEventListener('submit', event => {
            if (!window.confirm(form.dataset.confirm)) event.preventDefault();
        });
    });
})();
