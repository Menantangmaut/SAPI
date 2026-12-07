//
const sidebar = document.querySelector('[data-sidebar-toggle]');
const overlay = document.querySelector('#sidebar-overlay');
const panel = document.querySelector('#app-sidebar');
let sidebarOverlayTimer;

function closeSidebar() {
    panel?.classList.add('-translate-x-full');
    overlay?.classList.remove('opacity-100');
    sidebar?.setAttribute('aria-expanded', 'false');
    window.clearTimeout(sidebarOverlayTimer);
    sidebarOverlayTimer = window.setTimeout(() => overlay?.classList.add('hidden'), 200);
}

sidebar?.addEventListener('click', () => {
    const isOpen = sidebar.getAttribute('aria-expanded') === 'true';
    panel?.classList.toggle('-translate-x-full', isOpen);
    overlay?.classList.toggle('hidden', isOpen);
    overlay?.classList.toggle('opacity-100', !isOpen);
    window.clearTimeout(sidebarOverlayTimer);
    sidebar.setAttribute('aria-expanded', String(!isOpen));
});

overlay?.addEventListener('click', closeSidebar);
document.querySelectorAll('[data-sidebar-close]').forEach((element) => {
    element.addEventListener('click', closeSidebar);
});

const navigationLinks = [...document.querySelectorAll('#app-sidebar [data-nav-link]')];
const currentPath = window.location.pathname.replace(/\/$/, '') || '/';

function markActiveLink(activeLink) {
    navigationLinks.forEach((link) => {
        link.removeAttribute('aria-current');
    });

    activeLink?.setAttribute('aria-current', 'page');
}

const currentLink = navigationLinks
    .filter((link) => {
        const linkPath = new URL(link.href, window.location.origin).pathname.replace(/\/$/, '') || '/';

        return currentPath === linkPath || (linkPath !== '/' && currentPath.startsWith(`${linkPath}/`));
    })
    .sort((left, right) => right.pathname.length - left.pathname.length)[0];

markActiveLink(currentLink);

navigationLinks.forEach((link) => {
    link.addEventListener('click', () => markActiveLink(link));
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && sidebar?.getAttribute('aria-expanded') === 'true') {
        closeSidebar();
        sidebar?.focus();
    }
});

document.querySelectorAll('form:not([data-no-loading])').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (event.defaultPrevented) {
            return;
        }

        const submitter = event.submitter;

        if (!(submitter instanceof HTMLButtonElement) || submitter.disabled || submitter.dataset.loading === 'false') {
            return;
        }

        submitter.disabled = true;
        submitter.setAttribute('aria-busy', 'true');
        submitter.classList.add('cursor-wait', 'opacity-80');

        const spinner = document.createElement('span');
        spinner.className = 'sapi-loading-spinner';
        spinner.setAttribute('aria-hidden', 'true');
        submitter.prepend(spinner);
    });
});
