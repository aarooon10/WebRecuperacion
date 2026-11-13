document.querySelectorAll('.carousel-container').forEach((container) => {
    if (container.dataset.carouselReady === 'true') {
        return;
    }
    container.dataset.carouselReady = 'true';

    const carouselPrev = container.querySelector('.carousel .prev');
    const carouselNext = container.querySelector('.carousel .next');
    const carouselItems = container.querySelectorAll('.carousel-item');
    const carouselTitle = container.querySelector('.carousel-title, #carousel-title');
    const carouselDesc = container.querySelector('.carousel-desc, #carousel-desc');
    const carouselCounter = container.querySelector('.carousel-counter');

    if (!carouselPrev || !carouselNext || !carouselItems.length || !carouselTitle || !carouselDesc) {
        return;
    }

    let current = 0;

    function updateIframe(item, isActive) {
        const iframe = item.querySelector('iframe');
        if (!iframe) {
            return;
        }

        if (isActive && !iframe.src && iframe.dataset.src) {
            iframe.src = iframe.dataset.src;
        }
        if (!isActive && iframe.dataset.src) {
            iframe.removeAttribute('src');
        }
    }

    function showItem(index) {
        carouselItems.forEach((item, i) => {
            const isActive = i === index;
            item.classList.toggle('active', isActive);
            updateIframe(item, isActive);
        });
        const activeItem = carouselItems[index];
        carouselTitle.textContent = activeItem.dataset.title || '';
        carouselDesc.textContent = activeItem.dataset.desc || '';
        if (carouselCounter) {
            carouselCounter.textContent = `${index + 1} / ${carouselItems.length}`;
        }
    }

    carouselPrev.addEventListener('click', () => {
        current = (current - 1 + carouselItems.length) % carouselItems.length;
        showItem(current);
    });

    carouselNext.addEventListener('click', () => {
        current = (current + 1) % carouselItems.length;
        showItem(current);
    });

    showItem(current);
});
