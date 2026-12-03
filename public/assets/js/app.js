document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-sidebar-toggle]');
    if (toggle) document.getElementById('sidebar')?.classList.toggle('sidebar-open');
    if (event.target.closest('[data-theme-toggle]')) {
        const enabled = document.body.classList.toggle('dark-mode');
        localStorage.setItem('peopledesk-theme', enabled ? 'dark' : 'light');
    }
});

if (localStorage.getItem('peopledesk-theme') === 'dark') {
    document.body.classList.add('dark-mode');
}

document.addEventListener('submit', (event) => {
    const form = event.target.closest('form[data-confirm]');
    if (form && !window.confirm(form.dataset.confirm || 'Bạn có chắc muốn tiếp tục?')) {
        event.preventDefault();
    }
});

window.setTimeout(() => {
    document.querySelectorAll('.toast[role="status"]').forEach((item) => {
        item.classList.add('toast-dismissed');
        window.setTimeout(() => item.remove(), 300);
    });
}, 5000);
