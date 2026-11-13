(function () {
    document.addEventListener('DOMContentLoaded', function () {
        var menu = document.getElementById('menu');

        if (!menu) {
            return;
        }

        if (!menu.querySelector('.close')) {
            var close = document.createElement('a');
            close.className = 'close';
            close.href = '#menu';
            close.textContent = 'Cerrar';
            menu.appendChild(close);
        }

        document.addEventListener('click', function (event) {
            var trigger = event.target.closest('a[href="#menu"]');

            if (!trigger) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            document.body.classList.toggle('is-menu-visible');
        }, true);

        menu.addEventListener('click', function (event) {
            if (event.target === menu || event.target.classList.contains('close')) {
                event.preventDefault();
                document.body.classList.remove('is-menu-visible');
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                document.body.classList.remove('is-menu-visible');
            }
        });
    });
})();
