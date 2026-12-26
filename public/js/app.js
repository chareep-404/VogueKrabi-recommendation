(() => {
    const cards = [...document.querySelectorAll('[data-product-card]')];
    const filterButtons = [...document.querySelectorAll('[data-filter]')];
    const categoryLinks = [...document.querySelectorAll('[data-category-link]')];
    const searchInput = document.querySelector('#product-search');
    const searchClear = document.querySelector('.search-box__clear');
    const sortSelect = document.querySelector('#product-sort');
    const productGrid = document.querySelector('#product-grid');
    const emptyState = document.querySelector('#product-empty');
    const countLabel = document.querySelector('#catalog-count');
    const clearFiltersButton = document.querySelector('#clear-filters');
    let activeCategory = 'ทั้งหมด';

    const updateCatalog = () => {
        const query = searchInput.value.trim().toLocaleLowerCase('th');
        const visibleCards = cards.filter((card) => {
            const matchesCategory = activeCategory === 'ทั้งหมด' || card.dataset.category === activeCategory;
            const searchable = `${card.dataset.name} ${card.dataset.brand} ${card.dataset.category} ${card.dataset.description}`.toLocaleLowerCase('th');
            const matchesQuery = !query || searchable.includes(query);
            card.hidden = !matchesCategory || !matchesQuery;
            return !card.hidden;
        });

        if (sortSelect.value !== 'featured') {
            const sorters = {
                'price-low': (a, b) => Number(a.dataset.price) - Number(b.dataset.price),
                'price-high': (a, b) => Number(b.dataset.price) - Number(a.dataset.price),
                'points-high': (a, b) => Number(b.dataset.points) - Number(a.dataset.points),
            };
            const sorter = sorters[sortSelect.value];
            if (sorter) {
                [...visibleCards].sort(sorter).forEach((card) => productGrid.append(card));
            }
        } else {
            cards.forEach((card) => productGrid.append(card));
        }

        countLabel.textContent = `พบ ${visibleCards.length} รายการ`;
        emptyState.hidden = visibleCards.length > 0;
        searchClear.hidden = searchInput.value.length === 0;
    };

    filterButtons.forEach((button) => {
        button.addEventListener('click', () => {
            activeCategory = button.dataset.filter;
            filterButtons.forEach((item) => {
                const isActive = item === button;
                item.classList.toggle('is-active', isActive);
                item.setAttribute('aria-pressed', String(isActive));
            });
            updateCatalog();
        });
    });

    categoryLinks.forEach((link) => {
        link.addEventListener('click', () => {
            activeCategory = link.dataset.categoryLink;
            const matchingButton = filterButtons.find((button) => button.dataset.filter === activeCategory);
            if (matchingButton) {
                matchingButton.click();
            }
        });
    });

    searchInput.addEventListener('input', updateCatalog);
    searchClear.addEventListener('click', () => {
        searchInput.value = '';
        searchInput.focus();
        updateCatalog();
    });
    sortSelect.addEventListener('change', updateCatalog);
    clearFiltersButton.addEventListener('click', () => {
        searchInput.value = '';
        activeCategory = 'ทั้งหมด';
        filterButtons[0].click();
        searchInput.focus();
    });

    updateCatalog();

    const carousel = document.querySelector('[data-promo-carousel]');
    if (carousel) {
        const slides = [...carousel.querySelectorAll('[data-carousel-slide]')];
        const dots = [...carousel.querySelectorAll('[data-carousel-dot]')];
        let activeSlide = 0;

        const showSlide = (index) => {
            activeSlide = (index + slides.length) % slides.length;
            slides.forEach((slide, slideIndex) => {
                const isActive = slideIndex === activeSlide;
                slide.hidden = !isActive;
                slide.setAttribute('aria-hidden', String(!isActive));
            });
            dots.forEach((dot, dotIndex) => {
                const isActive = dotIndex === activeSlide;
                dot.classList.toggle('is-active', isActive);
                if (isActive) {
                    dot.setAttribute('aria-current', 'true');
                } else {
                    dot.removeAttribute('aria-current');
                }
            });
        };

        carousel.querySelector('[data-carousel-prev]')?.addEventListener('click', () => showSlide(activeSlide - 1));
        carousel.querySelector('[data-carousel-next]')?.addEventListener('click', () => showSlide(activeSlide + 1));
        dots.forEach((dot) => {
            dot.addEventListener('click', () => showSlide(Number(dot.dataset.carouselDot)));
        });

        if (slides.length > 1 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            window.setInterval(() => {
                if (!document.hidden && !carousel.matches(':hover, :focus-within')) {
                    showSlide(activeSlide + 1);
                }
            }, 6000);
        }
    }

    const productDialog = document.querySelector('#product-dialog');
    const detailImage = document.querySelector('#detail-image');
    const detailBrand = document.querySelector('#detail-brand');
    const detailTitle = document.querySelector('#product-dialog-title');
    const detailDescription = document.querySelector('#detail-description');
    const detailPrice = document.querySelector('#detail-price');
    const detailPoints = document.querySelector('#detail-points');
    const productDialogVisit = document.querySelector('#product-dialog-visit');

    document.querySelectorAll('[data-product-detail]').forEach((button) => {
        button.addEventListener('click', () => {
            const card = button.closest('[data-product-card]');
            detailImage.src = button.dataset.image;
            detailImage.alt = button.dataset.alt;
            detailBrand.textContent = card.dataset.brand;
            detailTitle.textContent = card.dataset.name;
            detailDescription.textContent = button.dataset.description;
            detailPrice.textContent = `฿${Number(card.dataset.price).toLocaleString('th-TH')}`;
            detailPoints.textContent = `ได้ ${Number(card.dataset.points).toLocaleString('th-TH')} แต้ม`;
            if (document.body.hasAttribute('data-member-session')) {
                const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
                const payload = new URLSearchParams({
                    csrf_token: csrfToken,
                    product_id: card.dataset.productId,
                });
                fetch('track_view.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: payload,
                    credentials: 'same-origin',
                }).catch((error) => console.error('Unable to record product view:', error));
            }
            productDialogVisit.onclick = () => productDialog.close();
            productDialog.showModal();
        });
    });

    document.querySelectorAll('[data-recommended-product]').forEach((button) => {
        button.addEventListener('click', () => {
            const productId = button.dataset.recommendedProduct;
            const detailButton = document.querySelector(
                `[data-product-card][data-product-id="${CSS.escape(productId)}"] [data-product-detail]`
            );
            if (detailButton) {
                detailButton.click();
            }
        });
    });

    const redemptionDialog = document.querySelector('#redemption-dialog');
    if (redemptionDialog) {
        const redemptionForm = redemptionDialog.querySelector('form[action]');
        const rewardName = document.querySelector('#redemption-dialog-name');
        const rewardPoints = document.querySelector('#reward-dialog-points');
        const rewardId = document.querySelector('#redemption-reward-id');
        const requestToken = redemptionForm.querySelector('[name="request_token"]');
        const randomToken = () => {
            const bytes = new Uint8Array(32);
            crypto.getRandomValues(bytes);
            return [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');
        };

        document.querySelectorAll('[data-open-redemption]').forEach((button) => {
            button.addEventListener('click', () => {
                rewardId.value = button.dataset.rewardId;
                rewardName.textContent = button.dataset.rewardName;
                rewardPoints.textContent = Number(button.dataset.rewardPoints).toLocaleString('th-TH');
                requestToken.value = randomToken();
                redemptionDialog.showModal();
            });
        });

        redemptionDialog.querySelector('[data-close-redemption]').addEventListener('click', () => redemptionDialog.close());
    }

    const menuToggle = document.querySelector('.menu-toggle');
    const mobileNav = document.querySelector('#mobile-nav');

    menuToggle.addEventListener('click', () => {
        const isExpanded = menuToggle.getAttribute('aria-expanded') === 'true';
        menuToggle.setAttribute('aria-expanded', String(!isExpanded));
        menuToggle.setAttribute('aria-label', isExpanded ? 'เปิดเมนู' : 'ปิดเมนู');
        mobileNav.hidden = isExpanded;
    });

    mobileNav.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => {
            mobileNav.hidden = true;
            menuToggle.setAttribute('aria-expanded', 'false');
            menuToggle.setAttribute('aria-label', 'เปิดเมนู');
        });
    });
})();
