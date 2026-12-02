document.addEventListener('DOMContentLoaded', () => {
    const menu = document.querySelector('[data-menu-toggle]');
    const sidebar = document.getElementById('sidebar');
    if (menu && sidebar) {
        const closeMenu = () => { sidebar.classList.remove('open'); menu.setAttribute('aria-expanded', 'false'); };
        menu.addEventListener('click', () => menu.setAttribute('aria-expanded', String(sidebar.classList.toggle('open'))));
        document.addEventListener('keydown', (event) => { if (event.key === 'Escape') closeMenu(); });
        document.addEventListener('click', (event) => { if (!sidebar.contains(event.target) && !menu.contains(event.target)) closeMenu(); });
    }
});
