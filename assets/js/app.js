// Plan de recuperacion: codigo del navegador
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

    // Ejercicios hechos -----------------------------------------------------------
    // Sin cuenta se guardan en este navegador (localStorage). Con una cuenta activa,
    // la pagina trae los ids en #progress-data y cada cambio se envia a POST /progreso.
    var DONE_KEY = 'lca-ejercicios-hechos';
    var local = (function () {
        try {
            localStorage.setItem(DONE_KEY + '-test', '1');
            localStorage.removeItem(DONE_KEY + '-test');
        } catch (e) { return null; }
        return {
            all: function () {
                try { return JSON.parse(localStorage.getItem(DONE_KEY) || '[]') || []; } catch (e) { return []; }
            },
            save: function (list) {
                try { localStorage.setItem(DONE_KEY, JSON.stringify(list)); } catch (e) {}
            },
            remove: function () {
                try { localStorage.removeItem(DONE_KEY); } catch (e) {}
            }
        };
    })();

    var account = null;
    var accountEl = document.getElementById('progress-data');
    if (accountEl) {
        try { account = JSON.parse(accountEl.textContent); } catch (e) { account = null; }
    }

    function send(accion, ids) {
        var body = new URLSearchParams();
        body.append('_csrf', account.csrf);
        body.append('accion', accion);
        body.append('ids', ids.join(','));
        return fetch('/progreso', {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        }).then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        });
    }

    var store = null;
    if (account && Array.isArray(account.ids)) {
        // Progreso en la cuenta: la lista en memoria es la referencia y se guarda en segundo plano
        var list = account.ids.slice();
        store = {
            all: function () { return list.slice(); },
            has: function (id) { return list.indexOf(id) !== -1; },
            set: function (id, on) {
                list = list.filter(function (x) { return x !== id; });
                if (on) list.push(id);
                send(on ? 'marcar' : 'desmarcar', [id]).catch(function () { saveFailed(); });
            },
            clear: function (ids) {
                list = list.filter(function (x) { return ids.indexOf(x) === -1; });
                send('desmarcar', ids).catch(function () { saveFailed(); });
            }
        };
        // Lo marcado en este navegador antes de entrar pasa a la cuenta (una sola vez)
        var pending = local ? local.all().filter(function (id) { return list.indexOf(id) === -1; }) : [];
        if (pending.length) {
            list = list.concat(pending);
            send('importar', pending).then(function (res) {
                if (res && res.ok) local.remove();
            }).catch(function () {});
        } else if (local && local.all().length) {
            local.remove();
        }
    } else if (local) {
        store = {
            all: function () { return local.all(); },
            has: function (id) { return local.all().indexOf(id) !== -1; },
            set: function (id, on) {
                var l = local.all().filter(function (x) { return x !== id; });
                if (on) l.push(id);
                local.save(l);
            },
            clear: function (ids) {
                local.save(local.all().filter(function (x) { return ids.indexOf(x) === -1; }));
            }
        };
    }

    function saveFailed() {
        var note = document.querySelector('[data-save-note]');
        if (note) {
            note.classList.add('is-error');
            note.lastElementChild.textContent = 'No se pudo guardar el último cambio. Revisa tu conexión y recarga la página.';
        }
    }

    // Progreso en la lista de fases y en el mapa de la portada
    if (store) {
        Array.prototype.forEach.call(document.querySelectorAll('.timeline-item[data-video-ids], .route-step[data-video-ids]'), function (a) {
            var ids = a.getAttribute('data-video-ids').split(',').filter(Boolean);
            if (!ids.length) return;
            var done = ids.filter(function (id) { return store.has(id); }).length;
            if (!done) return;
            var text = done === ids.length ? 'Completada' : done + ' de ' + ids.length + ' hechos';
            var count = a.querySelector('.timeline-count, .route-status');
            if (count) count.textContent = text;
            a.classList.add(done === ids.length ? 'is-complete' : 'in-progress');
        });
    }

    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Visor de ejercicios ------------------------------------------------------
    var player = document.querySelector('[data-player]');
    var dataEl = document.getElementById('phase-videos-data');
    if (!player || !dataEl) return;

    var videos;
    try { videos = JSON.parse(dataEl.textContent); } catch (e) { return; }
    if (!videos.length) return;

    var stage = player.querySelector('.player-stage');
    var picker = player.querySelector('[data-ex-select]');
    var iframe = player.querySelector('.player-video iframe');
    var titleEl = player.querySelector('[data-ex-title]');
    var counterEl = player.querySelector('[data-ex-counter]');
    var factsEl = player.querySelector('[data-ex-facts]');
    var ytLink = player.querySelector('[data-ex-youtube]');
    var prevBtn = player.querySelector('[data-ex-prev]');
    var nextBtn = player.querySelector('[data-ex-next]');
    var items = Array.prototype.slice.call(player.querySelectorAll('.playlist button[data-index]'));
    var filter = player.querySelector('.playlist-filter input');
    var doneBtn = player.querySelector('[data-ex-done]');
    var progressText = player.querySelector('[data-progress]');
    var progressBar = player.querySelector('[data-progress-bar]');
    var resetBox = player.querySelector('[data-progress-reset]');
    var current = 0;
    var ids = videos.map(function (v) { return v.id; });

    function renderProgress() {
        if (!store) return;
        var done = 0;
        items.forEach(function (b, i) {
            var isDone = store.has(videos[i].id);
            b.classList.toggle('is-done', isDone);
            if (picker && picker.options[i]) {
                picker.options[i].textContent = (i + 1) + '. ' + videos[i].titulo + (isDone ? ' · hecho' : '');
            }
            if (isDone) done++;
        });
        progressText.textContent = done + ' de ' + videos.length + ' hechos';
        progressBar.hidden = false;
        progressBar.firstElementChild.style.width = Math.round(done / videos.length * 100) + '%';
        resetBox.hidden = done === 0;
        var on = store.has(videos[current].id);
        doneBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
        doneBtn.lastElementChild.textContent = on ? 'Hecho' : 'Marcar como hecho';
    }

    if (store && doneBtn) {
        doneBtn.hidden = false;
        var saveNote = player.querySelector('[data-save-note]');
        if (saveNote) saveNote.hidden = false;
        doneBtn.addEventListener('click', function () {
            store.set(videos[current].id, !store.has(videos[current].id));
            renderProgress();
        });
        resetBox.querySelector('button').addEventListener('click', function () {
            if (window.confirm('¿Desmarcar todos los ejercicios de esta fase?')) {
                store.clear(ids);
                renderProgress();
            }
        });
    }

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
        // Sin dar la vuelta: en el primero no hay "Anterior" y en el ultimo no hay "Siguiente"
        current = Math.max(0, Math.min(videos.length - 1, index));
        var v = videos[current];
        if (stage) stage.classList.toggle('is-horizontal', !!v.horizontal);
        if (picker) picker.value = String(current);
        iframe.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(v.id) + (opts.autoplay ? '?autoplay=1' : '');
        iframe.title = v.titulo;
        titleEl.textContent = v.titulo;
        counterEl.textContent = 'Ejercicio ' + (current + 1) + ' de ' + videos.length;
        factsEl.innerHTML = factsHtml(v);
        if (ytLink) ytLink.href = 'https://www.youtube.com/watch?v=' + encodeURIComponent(v.id);
        var focused = document.activeElement;
        prevBtn.disabled = current === 0;
        nextBtn.disabled = current === videos.length - 1;
        // Si el boton pulsado se desactiva, el foco pasa al otro para no perderse
        if (focused === prevBtn && prevBtn.disabled && !nextBtn.disabled) nextBtn.focus();
        if (focused === nextBtn && nextBtn.disabled && !prevBtn.disabled) prevBtn.focus();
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
        renderProgress();
    }

    items.forEach(function (b) {
        b.addEventListener('click', function () {
            show(parseInt(b.getAttribute('data-index'), 10), { autoplay: true, scrollList: false });
            if (window.matchMedia('(max-width: 960px)').matches) {
                player.querySelector('.player-video').scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
            }
        });
    });
    if (picker) {
        picker.addEventListener('change', function () {
            show(parseInt(picker.value, 10), { autoplay: true });
        });
    }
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
