document.querySelectorAll('[data-catalog-list]').forEach((list) => {
    const section = list.closest('.admin-catalog-section');
    const controls = section?.querySelector('[data-catalog-controls]');
    if (!controls) {
        return;
    }

    const searchInput = controls.querySelector('[data-catalog-search]');
    const categorySelect = controls.querySelector('[data-catalog-category]');
    const statusSelect = controls.querySelector('[data-catalog-status]');
    const countOutput = controls.querySelector('[data-catalog-count]');
    const emptyMessage = section.querySelector(`[data-catalog-empty="${list.dataset.catalogList}"]`);
    const items = [...list.querySelectorAll('[data-catalog-item]')];

    const filterItems = () => {
        const searchTerm = (searchInput?.value ?? '').trim().toLocaleLowerCase();
        const category = categorySelect?.value ?? '';
        const status = statusSelect?.value ?? '';
        let visibleCount = 0;

        items.forEach((item) => {
            const matchesSearch = (item.dataset.search ?? '').toLocaleLowerCase().includes(searchTerm);
            const matchesCategory = category === '' || item.dataset.category === category;
            const matchesStatus = status === '' || item.dataset.active === status;
            item.hidden = !(matchesSearch && matchesCategory && matchesStatus);
            if (!item.hidden) {
                visibleCount += 1;
            }
        });

        if (countOutput) {
            countOutput.textContent = `แสดง ${visibleCount} จาก ${items.length} รายการ`;
        }
        if (emptyMessage) {
            emptyMessage.hidden = visibleCount > 0;
        }
    };

    searchInput?.addEventListener('input', filterItems);
    categorySelect?.addEventListener('change', filterItems);
    statusSelect?.addEventListener('change', filterItems);
    filterItems();
});

document.querySelectorAll('[data-open-details]').forEach((button) => {
    button.addEventListener('click', () => {
        const details = document.getElementById(button.dataset.openDetails);
        if (!(details instanceof HTMLDetailsElement)) {
            return;
        }

        details.open = true;
        details.scrollIntoView({
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
            block: 'center',
        });
        details.querySelector('input:not([type="hidden"])')?.focus({ preventScroll: true });
    });
});
