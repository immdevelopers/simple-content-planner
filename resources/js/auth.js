document.addEventListener('DOMContentLoaded', () => {
    if (!document.body.classList.contains('auth-page')) return;
    if (window.matchMedia('(min-width: 801px)').matches) document.querySelector('[data-auth-focus]')?.focus({preventScroll: true});
    document.querySelectorAll('[data-auth-password]').forEach(button => {
        button.addEventListener('click', () => {
            const field = document.getElementById(button.dataset.authPassword);
            if (!field) return;
            const visible = field.type === 'password';
            field.type = visible ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(visible));
            button.setAttribute('aria-label', visible ? 'Sembunyikan password' : 'Tampilkan password');
        });
    });
});
