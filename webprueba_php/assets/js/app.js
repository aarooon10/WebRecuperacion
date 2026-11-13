// Plan de recuperacion: menu movil y visor de ejercicios de cada fase.
(function () {
    'use strict';

    // Menu en movil ------------------------------------------------------------
    var header = document.querySelector('.site-header');
    var toggle = document.querySelector('.nav-toggle');
    if (header && toggle) {
        toggle.addEventListener('click', function () {
            var open = header.classList.toggle('nav-open');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && header.classList.contains('nav-open')) {
                header.classList.remove('nav-open');
                toggle.setAttribute('aria-expanded', 'false');
                toggle.focus();
            }
        });
    }

    // Visor de ejercicios ------------------------------------------------------
    var player = document.querySelector('[data-player]');
    var dataEl = document.getElementById('phase-videos-data');
    if (!player || !dataEl) return;

    var videos;
    try { videos = JSON.parse(dataEl.textContent); } catch (e) { return; }
    if (!videos.length) return;

    var iframe = player.querySelector('.player-video iframe');
    var titleEl = player.querySelector('[data-ex-title]');
    var counterEl = player.querySelector('[data-ex-counter]');
    var factsEl = player.querySelector('[data-ex-facts]');
    var ytLink = player.querySelector('[data-ex-youtube]');
    var prevBtn = player.querySelector('[data-ex-prev]');
    var nextBtn = player.querySelector('[data-ex-next]');
    var items = Array.prototype.slice.call(player.querySelectorAll('.playlist button[data-index]'));
    var filter = player.querySelector('.playlist-filter input');
    var current = 0;

    var FIELDS = [
        ['objetivo', 'Objetivo', ''],
        ['series', 'Series / repeticiones', ''],
        ['precauciones', 'Precauciones', 'warn']
    ];

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function factsHtml(v) {
        var html = '';
        FIELDS.forEach(function (f) {
            if (v[f[0]]) {
                html += '<div class="exercise-fact ' + f[2] + '"><dt>' + f[1] + '</dt><dd>' + esc(v[f[0]]) + '</dd></div>';
            }
        });
        return html
            ? '<dl class="exercise-facts">' + html + '</dl>'
            : '<p class="exercise-empty">Este ejercicio aún no tiene ficha. Sigue las indicaciones del vídeo y de tu fisioterapeuta.</p>';
    }

    // Desplaza solo la lista (no la pagina) para que se vea el ejercicio actual
    function scrollListTo(b) {
        var list = b.closest('ol');
        if (!list) return;
        var li = b.parentNode;
        if (li.offsetTop < list.scrollTop) {
            list.scrollTop = li.offsetTop - 6;
        } else if (li.offsetTop + li.offsetHeight > list.scrollTop + list.clientHeight) {
            list.scrollTop = li.offsetTop + li.offsetHeight - list.clientHeight + 6;
        }
    }

    function show(index, opts) {
        opts = opts || {};
        current = (index + videos.length) % videos.length;
        var v = videos[current];
        iframe.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(v.id) + (opts.autoplay ? '?autoplay=1' : '');
        iframe.title = v.titulo;
        titleEl.textContent = v.titulo;
        counterEl.textContent = 'Ejercicio ' + (current + 1) + ' de ' + videos.length;
        factsEl.innerHTML = factsHtml(v);
        if (ytLink) ytLink.href = 'https://www.youtube.com/watch?v=' + encodeURIComponent(v.id);
        prevBtn.disabled = videos.length < 2;
        nextBtn.disabled = videos.length < 2;
        items.forEach(function (b, i) {
            if (i === current) {
                b.setAttribute('aria-current', 'true');
                if (opts.scrollList !== false) scrollListTo(b);
            } else {
                b.removeAttribute('aria-current');
            }
        });
        if (opts.updateHash !== false && history.replaceState) {
            history.replaceState(null, '', '#ejercicio-' + (current + 1));
        }
    }

    items.forEach(function (b) {
        b.addEventListener('click', function () {
            show(parseInt(b.getAttribute('data-index'), 10), { autoplay: true, scrollList: false });
            if (window.matchMedia('(max-width: 960px)').matches) {
                player.querySelector('.player-video').scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    });
    prevBtn.addEventListener('click', function () { show(current - 1, { autoplay: true }); });
    nextBtn.addEventListener('click', function () { show(current + 1, { autoplay: true }); });

    if (filter) {
        filter.addEventListener('input', function () {
            var q = filter.value.trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
            items.forEach(function (b, i) {
                var t = videos[i].titulo.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
                b.parentNode.hidden = q !== '' && t.indexOf(q) === -1;
            });
        });
    }

    // Abrir un ejercicio concreto desde el enlace (#ejercicio-3 = tercero de la lista)
    function indexFromHash() {
        var m = /^#ejercicio-(\d+)$/.exec(location.hash);
        var i = m ? parseInt(m[1], 10) - 1 : 0;
        return i >= 0 && i < videos.length ? i : 0;
    }
    window.addEventListener('hashchange', function () {
        show(indexFromHash(), { updateHash: false });
    });
    var start = indexFromHash();
    show(start, { updateHash: false, scrollList: start > 0 });
})();
