(() => {
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        const input = document.getElementById(button.getAttribute('aria-controls'));
        const showIcon = button.querySelector('[data-password-icon-show]');
        const hideIcon = button.querySelector('[data-password-icon-hide]');

        if (!(input instanceof HTMLInputElement) || !showIcon || !hideIcon) {
            console.error('Password toggle is missing its input or icons.');
            return;
        }

        button.addEventListener('click', () => {
            const showPassword = input.type === 'password';
            input.type = showPassword ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(showPassword));
            button.setAttribute('aria-label', showPassword ? 'ซ่อนรหัสผ่าน' : 'แสดงรหัสผ่าน');
            button.title = showPassword ? 'ซ่อนรหัสผ่าน' : 'แสดงรหัสผ่าน';
            showIcon.hidden = showPassword;
            hideIcon.hidden = !showPassword;
        });
    });
})();
