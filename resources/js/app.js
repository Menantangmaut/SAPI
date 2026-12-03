//
const sidebar = document.querySelector('[data-sidebar-toggle]');
const overlay = document.querySelector('#sidebar-overlay');
const panel = document.querySelector('#app-sidebar');

function closeSidebar() {
    panel?.classList.add('-translate-x-full');
    overlay?.classList.add('hidden');
    sidebar?.setAttribute('aria-expanded', 'false');
}

sidebar?.addEventListener('click', () => {
    const isOpen = sidebar.getAttribute('aria-expanded') === 'true';
    panel?.classList.toggle('-translate-x-full', isOpen);
    overlay?.classList.toggle('hidden', isOpen);
    sidebar.setAttribute('aria-expanded', String(!isOpen));
});

overlay?.addEventListener('click', closeSidebar);
document.querySelectorAll('[data-sidebar-close]').forEach((element) => {
    element.addEventListener('click', closeSidebar);
});
