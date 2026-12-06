/* Neo DebugBar: панель внизу страницы. Чистый JS без зависимостей, рисуется в Shadow DOM. */
(function () {
    'use strict';

    var host = document.getElementById('neo-debugbar');
    var dataEl = document.getElementById('neo-debugbar-data');
    if (!host || !dataEl || window.__neoDebugbar) return;
    window.__neoDebugbar = true;

    var main;
    try { main = JSON.parse(dataEl.textContent); } catch (e) { return; }

    var ROUTE = host.getAttribute('data-route') || '/_neo/debugbar';
    var root = host.attachShadow({ mode: 'open' });

    // ------------------------------------------------------------------ утилиты

    function ls(k, v) {
        try {
            if (v === undefined) return localStorage.getItem('neo.dbg.' + k);
            localStorage.setItem('neo.dbg.' + k, v);
        } catch (e) { /* хранилище недоступно */ }
        return null;
    }

    function h(tag, attrs) {
        var el = document.createElement(tag);
        if (attrs) for (var k in attrs) {
            if (attrs[k] == null || attrs[k] === false) continue;
            if (k === 'class') el.className = attrs[k];
            else if (k === 'html') el.innerHTML = attrs[k];
            else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), attrs[k]);
            else el.setAttribute(k, attrs[k]);
        }
        for (var i = 2; i < arguments.length; i++) add(el, arguments[i]);
        return el;
    }

    function add(el, c) {
        if (c == null || c === false) return;
        if (Array.isArray(c)) { c.forEach(function (x) { add(el, x); }); return; }
        el.appendChild(typeof c === 'object' ? c : document.createTextNode(String(c)));
    }

    function t(s) { return document.createTextNode(s); }

    var ICONS = {
        user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
        clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        mem: '<rect x="3" y="7" width="18" height="10" rx="2"/><path d="M7 7V4M12 7V4M17 7V4M7 17v3M12 17v3M17 17v3"/>',
        views: '<path d="M12 3l9 5-9 5-9-5z"/><path d="M3 13l9 5 9-5"/>',
        db: '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 1.7 3.6 3 8 3s8-1.300 8-3V6M4 12v6c0 1.700 3.600 3 8 3s8-1.300 8-3v-6"/>',
        mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        cache: '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
        cube: '<path d="M12 3l8 4.500v9L12 21l-8-4.500v-9z"/><path d="M12 12l8-4.500M12 12v9M12 12L4 7.500"/>',
        gate: '<path d="M12 3l8 3v6c0 5-3.500 8-8 9-4.500-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        msg: '<path d="M4 5h16v11H9l-5 4z"/>',
        download: '<path d="M12 3v12"/><path d="M7 11l5 5 5-5"/><path d="M5 20h14"/>',
        copy: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/>',
        refresh: '<path d="M20 11a8 8 0 0 0-14-4L4 9"/><path d="M4 4v5h5"/><path d="M4 13a8 8 0 0 0 14 4l2-2"/><path d="M20 20v-5h-5"/>',
        close: '<path d="M6 6l12 12M18 6L6 18"/>',
        route: '<circle cx="6" cy="18" r="2.500"/><circle cx="18" cy="6" r="2.500"/><path d="M8.500 18H15a3 3 0 0 0 0-6H9a3 3 0 0 1 0-6h6.500"/>',
        bolt: '<path d="M4 12h4l3-8 3 16 3-8h3"/>',
        prof: '<circle cx="12" cy="13" r="8"/><path d="M12 13l3-4M9 2h6"/>',
        cfg: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M5 19l2-2M17 7l2-2"/>',
        req: '<path d="M5 12h14M13 6l6 6-6 6"/>',
        res: '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        sess: '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        tl: '<path d="M3 6h10M7 12h12M5 18h8"/>',
        copy: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h8"/>'
    };

    function ico(n) {
        var s = h('span', { class: 'ic' });
        s.innerHTML = '<svg viewBox="0 0 24 24">' + (ICONS[n] || '') + '</svg>';
        return s;
    }

    function fmtMs(n) {
        n = +n || 0;
        if (n >= 1000) return (n / 1000).toFixed(2) + ' s';
        if (n >= 100) return n.toFixed(0) + ' ms';
        if (n >= 10) return n.toFixed(1) + ' ms';
        return n.toFixed(2) + ' ms';
    }

    function fmtBytes(n) {
        n = +n || 0;
        if (n < 1024) return n + ' B';
        if (n < 1048576) return (n / 1024).toFixed(1) + ' KB';
        return (n / 1048576).toFixed(1) + ' MB';
    }

    function pill(text, cls) { return h('span', { class: 'pill ' + (cls || '') }, text); }

    function empty(title, text) { return h('div', { class: 'empty' }, h('b', 0, title), text || ''); }

    function isObj(v) { return v !== null && typeof v === 'object'; }

    // JSON-дерево
    function jtree(v, open, depthLeft) {
        if (depthLeft === undefined) depthLeft = 1;
        var box = h('span', { class: 'jt' });
        box.appendChild(jnode(v, depthLeft > 0));
        return box;
    }

    function jscalar(v) {
        if (v === null) return h('span', { class: 'nl' }, 'null');
        if (typeof v === 'string') return h('span', { class: v === '••• скрыто' ? 'nl' : 's' }, v === '••• скрыто' ? v : '"' + v + '"');
        if (typeof v === 'number') return h('span', { class: 'nm' }, String(v));
        if (typeof v === 'boolean') return h('span', { class: 'b' }, String(v));
        return t(String(v));
    }

    function jnode(v, open) {
        if (!isObj(v)) return jscalar(v);
        var isArr = Array.isArray(v);
        var keys = Object.keys(v);
        if (!keys.length) return h('span', { class: 'nl' }, isArr ? '[]' : '{}');
        var cls = v.__class;
        var wrap = h('span', { class: open ? '' : 'closed' });
        var tg = h('span', { class: 'tg' }, open ? '▾' : '▸');
        var sum = h('span', { class: 'sum' }, (isArr ? 'array(' : '{') + keys.length + (isArr ? ')' : '}'));
        var ch = h('div', { class: 'ch' });
        keys.forEach(function (k) {
            if (k === '__class') return;
            ch.appendChild(h('span', { class: 'row' }, h('span', { class: 'k' }, k), t(': '), jnode(v[k], false)));
        });
        tg.addEventListener('click', function () {
            var closed = wrap.classList.toggle('closed');
            tg.textContent = closed ? '▸' : '▾';
        });
        wrap.appendChild(tg);
        if (cls) wrap.appendChild(h('span', { class: 'cls' }, cls + ' '));
        wrap.appendChild(t(isArr ? '[' : '{'));
        wrap.appendChild(sum);
        wrap.appendChild(ch);
        wrap.appendChild(h('span', { class: 'cl' }, isArr ? ']' : '}'));
        return wrap;
    }

    function kv(obj, openDepth) {
        var keys = Object.keys(obj || {});
        if (!keys.length) return h('div', { class: 'mut' }, '— пусто —');
        var tb = h('table', { class: 'kv' });
        keys.forEach(function (k) {
            var v = obj[k];
            var td = h('td');
            if (isObj(v)) td.appendChild(jtree(v, true, openDepth === undefined ? 1 : openDepth)); else td.appendChild(jscalar(v));
            tb.appendChild(h('tr', 0, h('th', 0, k), td));
        });
        return tb;
    }

    function section(title, body, open, count) {
        var d = h('details', { class: 'sec' });
        if (open) d.setAttribute('open', '');
        d.appendChild(h('summary', 0, title, count != null ? pill(String(count), 'mut') : null));
        d.appendChild(h('div', { class: 'sb' }, body));
        return d;
    }

    function srcText(s) { return s ? s.file + ':' + s.line : ''; }

    function copyBtn(text) {
        return h('button', {
            class: 'btn copy', onclick: function (e) {
                e.stopPropagation();
                var done = function () { toast('Скопировано'); };
                if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, done); else done();
            }
        }, ico('copy'), 'copy');
    }

    // ------------------------------------------------------------------ состояние

    var S = {
        tab: ls('tab') || 'messages',
        open: ls('open') === '1',
        min: ls('min') === '1',
        h: parseInt(ls('h') || '380', 10) || 380,
        ctx: null,                    // показываемый запрос; null = страница
        pages: [],                    // дополнительные запросы: редиректы, чужие XHR
        xhr: [],                      // перехваченные fetch/XHR: {id,method,url,status,ms,data,state}
        since: Math.floor(Date.now() / 1000) - 1,
        filters: { msg: 'all', sql: '', sqlMode: 'list', sqlType: 'all' },
        mailOpen: {}
    };

    function cur() { return S.ctx || main; }

    // ------------------------------------------------------------------ каркас

    var ui = {};
    var wrap = h('div', { class: 'ndb' + (S.open ? ' open' : '') + (S.min ? ' min' : '') });
    ui.wrap = wrap;
    ui.panel = h('div', { class: 'ndb-panel' });
    ui.bar = h('div', { class: 'ndb-bar' });
    ui.mini = h('button', { class: 'ndb-mini', onclick: function () { setMin(false); } }, h('i'), 'Neo');
    ui.toast = h('div', { class: 'toast' });
    wrap.appendChild(ui.panel);
    wrap.appendChild(ui.bar);
    wrap.appendChild(ui.mini);
    wrap.appendChild(ui.toast);

    var css = h('link', { rel: 'stylesheet', href: host.getAttribute('data-css') });
    root.appendChild(css);
    root.appendChild(wrap);

    var spacer = 36;

    function applySpace() {
        document.body && (document.body.style.marginBottom = (S.min ? 0 : spacer + (S.open ? 0 : 0)) + 'px');
    }

    function setOpen(v, tab) {
        S.open = v; if (tab) S.tab = tab;
        ls('open', v ? '1' : '0'); ls('tab', S.tab);
        wrap.classList.toggle('open', v);
        renderAll();
    }

    function setMin(v) {
        S.min = v; ls('min', v ? '1' : '0');
        wrap.classList.toggle('min', v);
        applySpace();
    }

    var toastTimer;
    function toast(msg) {
        ui.toast.textContent = msg; ui.toast.classList.add('show');
        clearTimeout(toastTimer); toastTimer = setTimeout(function () { ui.toast.classList.remove('show'); }, 1800);
    }

    // перетаскивание высоты
    function grip() {
        var g = h('div', { class: 'ndb-grip' });
        g.addEventListener('mousedown', function (e) {
            e.preventDefault();
            var startY = e.clientY, startH = S.h;
            function move(ev) {
                S.h = Math.max(160, Math.min(window.innerHeight - 60, startH + (startY - ev.clientY)));
                ui.panel.style.setProperty('--h', S.h + 'px');
            }
            function up() {
                document.removeEventListener('mousemove', move); document.removeEventListener('mouseup', up);
                ls('h', String(Math.round(S.h)));
            }
            document.addEventListener('mousemove', move); document.addEventListener('mouseup', up);
        });
        return g;
    }

    // ------------------------------------------------------------------ данные запроса: сводки

    function allPayloads() {
        var out = [{ p: main, label: null }];
        S.pages.forEach(function (x) { out.push({ p: x.data, label: x.label }); });
        S.xhr.forEach(function (x) { if (x.data) out.push({ p: x.data, label: 'XHR ' + x.method + ' ' + shortUrl(x.url) + ' → ' + x.status }); });
        return out;
    }

    function shortUrl(u) { try { var a = new URL(u, location.href); return a.pathname + a.search; } catch (e) { return u; } }

    function msgCount() {
        var n = 0; allPayloads().forEach(function (x) { n += (x.p.messages || []).length; }); return n;
    }

    function statusClass(s) { return 's' + String(s || 0).charAt(0); }

    function userLabel(u) {
        if (!u || !u.authenticated) return 'гость';
        var a = u.attributes || {};
        return a.name || a.username || a.login || a.email || ('#' + u.id);
    }

    // ------------------------------------------------------------------ панель сверху (полоса)

    function item(opts) {
        var b = h('div', { class: 'ndb-item' + (opts.cls ? ' ' + opts.cls : '') + (S.open && S.tab === opts.tab ? ' on' : ''), role: 'button', tabindex: '0' });
        if (opts.icon) b.appendChild(ico(opts.icon));
        add(b, opts.content);
        if (opts.tip) {
            var tip = h('div', { class: 'ndb-tip' }, opts.tip);
            b.appendChild(tip);
            b.addEventListener('mouseenter', function () {
                tip.style.left = '0'; tip.style.right = 'auto';
                var r = tip.getBoundingClientRect();
                if (r.right > window.innerWidth - 6) { tip.style.left = 'auto'; tip.style.right = '0'; var r2 = tip.getBoundingClientRect(); if (r2.left < 6) { tip.style.right = 'auto'; tip.style.left = (6 - b.getBoundingClientRect().left) + 'px'; } }
            });
        }
        b.addEventListener('click', function (e) {
            if (e.target.closest && e.target.closest('.ndb-tip') && opts.tip) return;
            if (opts.tab) { if (S.open && S.tab === opts.tab) setOpen(false); else setOpen(true, opts.tab); }
        });
        return b;
    }

    function tipTable(obj) {
        var tb = h('table', { class: 'kv' });
        Object.keys(obj || {}).forEach(function (k) {
            var v = obj[k];
            tb.appendChild(h('tr', 0, h('th', 0, k), h('td', 0, isObj(v) ? jtree(v, true, 0) : h('b', 0, v === null || v === undefined ? '—' : String(v)))));
        });
        return tb;
    }

    function renderBar() {
        var p = cur(), m = p.meta || {}, r = p.request || {}, rs = p.response || {}, rt = p.route || {}, u = p.user, q = p.queries || {};
        var bar = ui.bar; bar.textContent = '';

        // Neo
        var exts = h('div', { class: 'exts' }, (m.extensions || []).map(function (e) { return h('span', { title: e.v }, e.n); }));
        var logoTip = h('div', 0,
            h('h4', 0, 'Neo'),
            tipTable({ 'Neo': m.neo, 'PHP': m.php, 'Zend': m.zend, 'SAPI': m.sapi, 'Runtime': m.runtime, 'OS': m.os, 'OPcache': m.opcache ? 'включён' : 'выключен' }),
            h('h4', 0, 'PHP extensions · ' + (m.extensions || []).length), exts);
        var logo = h('div', { class: 'ndb-item ndb-logo', role: 'button', tabindex: '0' }, h('i'), h('b', 0, 'Neo'), h('span', { class: 'u lo' }, 'v' + (m.neo || '')), h('div', { class: 'ndb-tip' }, logoTip));
        logo.addEventListener('click', function (e) { if (e.target.closest('.ndb-tip')) return; if (S.open && S.tab === 'config') setOpen(false); else setOpen(true, 'config'); });
        logo.addEventListener('mouseenter', function () { var tip = logo.querySelector('.ndb-tip'); tip.style.left = '0'; });
        bar.appendChild(logo);

        // статус
        bar.appendChild(item({
            tab: 'request', content: [h('span', { class: 'st ' + statusClass(rs.status) }, String(rs.status || '—')), h('span', { class: 'v' }, r.method || '')],
            tip: [h('h4', 0, 'Запрос'), tipTable({ URL: r.url, Статус: (rs.status || '') + ' ' + (rs.text || ''), 'Content-Type': rs.type, 'Размер ответа': fmtBytes(rs.size), IP: r.ip, AJAX: r.ajax ? 'да' : 'нет' })]
        }));

        // роут / контроллер
        var ctrlLabel = rt.matched ? (rt.controller ? shortClass(rt.controller.class) + '@' + rt.controller.method : (rt.name || rt.uri)) : 'нет маршрута';
        bar.appendChild(item({
            tab: 'route', icon: 'route', cls: 'hide-sm', content: [h('span', { class: 'v' }, ctrlLabel), rt.matched && rt.name && rt.controller ? h('span', { class: 'u lo' }, rt.name) : null],
            tip: rt.matched ? [h('h4', 0, 'Маршрут'), tipTable({ Имя: rt.name, URI: rt.uri, Методы: (rt.methods || []).join(', '), Контроллер: rt.controller ? rt.controller.class + '::' + rt.controller.method + '()' : rt.action, Файл: rt.file ? rt.file + ':' + rt.line : null, Middleware: (rt.middleware || []).length })] : h('div', { class: 'mut' }, 'Маршрут не найден')
        }));

        // пользователь
        var logged = u && u.authenticated;
        var utip;
        if (logged) {
            utip = [h('h4', 0, 'Вошёл · guard ' + u.guard), tipTable(Object.assign({ Модель: u.class, ID: u.id }, u.roles && u.roles.length ? { Роли: u.roles.join(', ') } : {}, u.attributes || {}))];
        } else {
            utip = h('div', { class: 'mut' }, 'Гость' + (p.session && p.session.reason ? ' · ' + p.session.reason : ''));
        }
        var av = h('span', { class: 'av' }); av.innerHTML = '<svg viewBox="0 0 24 24">' + ICONS.user + '</svg>';
        bar.appendChild(item({ tab: 'user', cls: 'ndb-user' + (logged ? '' : ' guest'), content: [av, h('span', { class: 'v hide-sm lo' }, userLabel(u))], tip: utip }));

        // время, память
        var tlTip = [h('h4', 0, 'Время'), tipTable(timeBreakdown(p))];
        bar.appendChild(item({ tab: 'timeline', icon: 'clock', content: [h('span', { class: 'v' }, fmtMs(p.duration))], tip: tlTip }));
        bar.appendChild(item({
            tab: 'config', icon: 'mem', cls: 'hide-sm', content: [h('span', { class: 'v' }, fmtBytes((p.memory || {}).peak))],
            tip: [h('h4', 0, 'Память'), tipTable({ 'Пик': fmtBytes((p.memory || {}).peak), 'Сейчас': fmtBytes((p.memory || {}).now), Лимит: (p.config || {}).memory_limit })]
        }));

        // views
        var v = p.views || {};
        bar.appendChild(item({
            tab: 'views', icon: 'views', content: [h('span', { class: 'v' }, String(v.count || 0)), h('span', { class: 'u' }, fmtMs(v.ms))],
            tip: [h('h4', 0, 'Views'), tipTable({ Шаблонов: v.count, 'Макс. вложенность': v.depth, 'Время рендера': fmtMs(v.ms) })]
        }));

        // sql
        var warn = (q.duplicates || 0) > 0 || (q.errors || 0) > 0;
        bar.appendChild(item({
            tab: 'queries', icon: 'db', content: [h('span', { class: 'v' }, String(q.count || 0)), h('span', { class: 'u' }, fmtMs(q.ms)), q.errors ? pill(q.errors + ' err', 'err') : (q.duplicates ? pill(q.duplicates + ' dup', 'warn') : null)],
            tip: [h('h4', 0, 'SQL'), tipTable({ Запросов: q.count, Время: fmtMs(q.ms), Дублей: q.duplicates, Ошибок: q.errors, 'Порог медленного': (q.slow_ms || 0) + ' ms' })]
        }));

        // mail (только при MAIL_MAILER=log)
        var mailer = (p.config || {}).MAIL_MAILER;
        if (mailer === 'log' || (p.mails && p.mails.count)) {
            bar.appendChild(item({
                tab: 'mail', icon: 'mail', cls: 'hide-sm', content: [h('span', { class: 'v' }, String((p.mails || {}).count || 0))],
                tip: [h('h4', 0, 'Mail · ' + (mailer || '')), ((p.mails || {}).items || []).length ? tipTable(mailTipRows(p.mails.items)) : h('div', { class: 'mut' }, 'Писем в этом запросе нет')]
            }));
        }

        // cache
        var c = p.cache || {};
        bar.appendChild(item({
            tab: 'cache', icon: 'cache', cls: 'hide-sm', content: [h('span', { class: 'v' }, 'R' + (c.reads || 0)), h('span', { class: 'v' }, 'W' + (c.writes || 0))],
            tip: [h('h4', 0, 'Cache'), tipTable({ 'Чтений': c.reads, 'Записей': c.writes, 'Удалений': c.deletes, Попаданий: c.hits, Промахов: c.misses, Store: (p.config || {}).CACHE_STORE, Включён: (p.config || {}).CACHE_ENABLED ? 'да' : 'нет' })]
        }));

        // models
        var md = p.models || {};
        bar.appendChild(item({
            tab: 'models', icon: 'cube', cls: 'hide-sm', content: [h('span', { class: 'v' }, String(md.total || 0)), h('span', { class: 'u' }, (md.classes || 0) + ' кл.')],
            tip: [h('h4', 0, 'Models'), (md.items || []).length ? tipTable(modelTipRows(md.items)) : h('div', { class: 'mut' }, 'Модели не задействованы')]
        }));

        // gates
        var g = p.gates || {};
        bar.appendChild(item({
            tab: 'gates', icon: 'gate', cls: 'hide-sm', content: [h('span', { class: 'v' }, String(g.count || 0)), g.denied ? pill(g.denied + ' ✕', 'err') : null],
            tip: [h('h4', 0, 'Gates'), tipTable({ Проверок: g.count, Разрешено: g.allowed, Отказано: g.denied })]
        }));

        // профайлер
        if (p.profiler && !p.profiler.error) {
            var rep = p.profiler.report || {}, meta = rep.meta || {};
            bar.appendChild(item({
                tab: 'profiler', icon: 'prof', cls: 'hide-sm', content: [h('span', { class: 'v' }, p.profiler.mode || 'prof')],
                tip: [h('h4', 0, 'Profiler'), tipTable({ Режим: p.profiler.mode, Глубокий: p.profiler.deep ? 'да' : 'нет', Время: meta.total_ms != null ? fmtMs(meta.total_ms) : null })]
            }));
        }

        // XHR
        bar.appendChild(item({
            tab: 'xhr', icon: 'bolt', cls: 'hide-sm', content: [h('span', { class: 'v' }, String(S.xhr.length) + ' xhr')],
            tip: [h('h4', 0, 'XHR / fetch'), S.xhr.length ? tipTable(xhrTipRows()) : h('div', { class: 'mut' }, 'Пока ни одного. Запросы страницы ловятся автоматически.')]
        }));

        bar.appendChild(h('div', { class: 'ndb-spacer' }));

        // messages
        var mc = msgCount();
        bar.appendChild(item({ tab: 'messages', icon: 'msg', content: [h('span', { class: 'v lo' }, 'Messages'), pill(String(mc), mc ? 'acc' : 'mut')] }));

        // окружение
        var cfg = p.config || {};
        bar.appendChild(item({
            tab: 'config', cls: 'hide-sm', content: [h('span', { class: 'env ' + String(m.env || '').toLowerCase() }, m.env || ''), h('span', { class: m.debug ? 'env dbg-on' : 'env dbg-off' }, 'debug ' + (m.debug ? 'on' : 'off'))],
            tip: [h('h4', 0, 'Окружение'), tipTable({ APP_ENV: cfg.APP_ENV, APP_DEBUG: cfg.APP_DEBUG, APP_DEBUGBAR: true, APP_PROFILER: cfg.APP_PROFILER })]
        }));

        // refresh + свернуть
        var rf = h('div', { class: 'ndb-item', role: 'button', title: 'Обновить: подтянуть новые XHR и дампы' }, ico('refresh'));
        rf.addEventListener('click', function () { refresh(rf); });
        ui.refresh = rf;
        bar.appendChild(rf);
        bar.appendChild(h('div', { class: 'ndb-item', role: 'button', title: 'Свернуть', onclick: function () { setMin(true); } }, ico('close')));
    }

    function shortClass(c) { return String(c || '').split('\\').pop(); }

    function timeBreakdown(p) {
        var o = { Всего: fmtMs(p.duration) };
        (p.timeline || []).forEach(function (x) { o[x.n] = fmtMs(x.d); });
        o.SQL = fmtMs((p.queries || {}).ms);
        o.Views = fmtMs((p.views || {}).ms);
        return o;
    }

    function mailTipRows(items) {
        var o = {}; items.forEach(function (m, i) { o[(i + 1) + '. ' + m.subject] = (m.to || []).join(', '); }); return o;
    }

    function modelTipRows(items) {
        var o = {}; items.slice(0, 12).forEach(function (m) { o[shortClass(m.class)] = m.retrieved + ' загр.' + (m.created ? ' · ' + m.created + ' созд.' : '') + (m.updated ? ' · ' + m.updated + ' обн.' : '') + (m.deleted ? ' · ' + m.deleted + ' удал.' : ''); }); return o;
    }

    function xhrTipRows() {
        var o = {}; S.xhr.slice(-8).forEach(function (x, i) { o[x.method + ' ' + shortUrl(x.url)] = x.status + ' · ' + fmtMs(x.ms); }); return o;
    }

    // ------------------------------------------------------------------ вкладки

    function tabDefs() {
        var p = cur();
        var defs = [
            ['messages', 'Messages', 'msg', msgCount()],
            ['request', 'Request', 'req', null],
            ['response', 'Response', 'res', null],
            ['route', 'Route', 'route', null],
            ['session', 'Session', 'sess', null],
            ['user', 'User', 'user', null],
            ['views', 'Views', 'views', (p.views || {}).count],
            ['queries', 'SQL', 'db', (p.queries || {}).count],
        ];
        if (((p.config || {}).MAIL_MAILER === 'log') || (p.mails && p.mails.count)) defs.push(['mail', 'Mail', 'mail', (p.mails || {}).count]);
        defs.push(['cache', 'Cache', 'cache', ((p.cache || {}).reads || 0) + ((p.cache || {}).writes || 0)]);
        defs.push(['models', 'Models', 'cube', (p.models || {}).total]);
        defs.push(['gates', 'Gates', 'gate', (p.gates || {}).count]);
        defs.push(['timeline', 'Timeline', 'tl', null]);
        if (p.profiler && !p.profiler.error) defs.push(['profiler', 'Profiler', 'prof', null]);
        defs.push(['xhr', 'XHR', 'bolt', S.xhr.length]);
        defs.push(['config', 'Environment', 'cfg', null]);
        return defs;
    }

    function renderPanel() {
        var pn = ui.panel; pn.textContent = '';
        pn.style.setProperty('--h', S.h + 'px');
        if (!S.open) return;
        pn.appendChild(grip());
        var defs = tabDefs();
        if (!defs.some(function (d) { return d[0] === S.tab; })) S.tab = 'messages';

        var nav = h('div', { class: 'ndb-nav' });
        defs.forEach(function (d) {
            var b = h('button', { class: (S.tab === d[0] ? 'on ' : '') + (d[3] ? 'has' : ''), title: d[1], onclick: function () { S.tab = d[0]; ls('tab', d[0]); renderAll(); } },
                ico(d[2]), h('span', { class: 't' }, d[1]), d[3] ? pill(String(d[3]), d[0] === 'messages' ? 'acc' : 'mut') : null);
            nav.appendChild(b);
        });

        var main_ = h('div', { class: 'ndb-main' });
        if (S.ctx) {
            main_.appendChild(h('div', { class: 'ctx' }, 'Показан другой запрос: ' + (S.ctx.request || {}).method + ' ' + shortUrl((S.ctx.request || {}).url || '') + ' → ' + (S.ctx.response || {}).status,
                h('button', { onclick: function () { S.ctx = null; renderAll(); } }, 'вернуться к странице')));
        }
        var head = h('div', { class: 'ndb-head' });
        var body = h('div', { class: 'ndb-body' });
        var r = RENDER[S.tab];
        try { r(head, body, cur()); } catch (e) { body.appendChild(h('div', { class: 'note err' }, 'Ошибка отрисовки вкладки: ' + e.message)); }
        head.appendChild(h('span', { class: 'grow' }));
        head.appendChild(h('button', { class: 'btn', onclick: function () { setOpen(false); } }, ico('close'), 'закрыть'));
        main_.appendChild(head);
        main_.appendChild(body);
        pn.appendChild(nav);
        pn.appendChild(main_);
    }

    var RENDER = {};

    // Экспорт отчёта для ИИ (Markdown): файл и буфер. Код выгрузки (neo-profile-export.js) подгружается при первом клике.
    function exportButtons(getText, name) {
        function load(cb) {
            if (window.NeoProfileExport) { cb(); return; }
            var s = document.createElement('script'), ref = document.querySelector('script[src*="assets/bar.js"]');
            s.src = ROUTE + '/assets/export.js';
            if (ref && (ref.nonce || ref.getAttribute('nonce'))) s.setAttribute('nonce', ref.nonce || ref.getAttribute('nonce'));
            s.onload = cb;
            document.head.appendChild(s);
        }
        function stamp() { var d = new Date(), z = function (n) { return (n < 10 ? '0' : '') + n; }; return d.getFullYear() + z(d.getMonth() + 1) + z(d.getDate()) + '-' + z(d.getHours()) + z(d.getMinutes()) + z(d.getSeconds()); }
        var lbl = h('span', 0, 'Копировать');
        return h('span', { style: 'display:inline-flex;gap:6px;margin-left:12px' },
            h('button', { class: 'btn', title: 'Скачать .md для ИИ: полный стек вызовов, время, CPU и память', onclick: function () { load(function () { NeoProfileExport.download(name + '-' + stamp() + '.md', getText()); }); } }, ico('download'), 'Экспорт'),
            h('button', { class: 'btn', title: 'Скопировать тот же отчёт в буфер обмена', onclick: function () {
                load(function () { NeoProfileExport.copy(getText()).then(function (ok) { lbl.textContent = ok ? 'Скопировано' : 'Не удалось'; setTimeout(function () { lbl.textContent = 'Копировать'; }, 1400); }); });
            } }, ico('copy'), lbl));
    }

    function title(head, text, sub) { head.appendChild(h('h3', 0, text)); if (sub) head.appendChild(h('span', { class: 'sub' }, sub)); }

    // ---- Messages
    RENDER.messages = function (head, body) {
        title(head, 'Messages', 'dump() / dd() при APP_DEBUG=false и ваши сообщения');
        var levels = ['all', 'dump', 'info', 'warning', 'error', 'log'];
        levels.forEach(function (l) {
            head.appendChild(h('button', { class: 'btn' + (S.filters.msg === l ? ' on' : ''), onclick: function () { S.filters.msg = l; renderPanel(); } }, l));
        });
        var n = 0;
        allPayloads().forEach(function (x) {
            (x.p.messages || []).forEach(function (m) {
                if (S.filters.msg !== 'all' && m.level !== S.filters.msg) return;
                n++;
                var box = h('div', { class: 'msg ' + m.level }, h('div', { class: 'mh' },
                    pill(m.level, m.level === 'error' ? 'err' : m.level === 'warning' ? 'warn' : m.level === 'info' ? 'info' : 'acc'),
                    m.label ? h('b', 0, m.label) : null,
                    h('span', { class: 'src' }, m.source || ''),
                    x.label ? pill(x.label, 'mut') : null,
                    h('span', 0, '+' + fmtMs(m.t))));
                var mb = h('div', { class: 'mb' });
                if (m.kind === 'html') mb.innerHTML = m.body; else mb.appendChild(jtree(m.body, true, 2));
                box.appendChild(mb);
                body.appendChild(box);
            });
        });
        if (!n) body.appendChild(empty('Сообщений нет', 'dump() и dd() при APP_DEBUG=false попадают сюда, а не в страницу. Дампы из XHR подтягиваются сами, остальное — кнопкой обновления в правом углу полосы.'));
    };

    // ---- Request
    RENDER.request = function (head, body, p) {
        var r = p.request || {};
        title(head, r.method + ' ' + (r.path || ''), r.url);
        body.appendChild(section('Общее', kv({ URL: r.url, Метод: r.method, IP: r.ip, Схема: r.scheme, Хост: r.host, AJAX: r.ajax, JSON: r.json, 'User-Agent': r.user_agent, Locale: r.locale }), true));
        body.appendChild(section('Query', kv(r.query), !isEmpty(r.query), count(r.query)));
        body.appendChild(section('POST', kv(r.post), !isEmpty(r.post), count(r.post)));
        if (r.body != null) body.appendChild(section('Тело запроса', isObj(r.body) ? jtree(r.body, true, 2) : h('pre', { class: 'mono' }, String(r.body)), true));
        body.appendChild(section('Файлы', kv(r.files), !isEmpty(r.files), count(r.files)));
        body.appendChild(section('Заголовки', kv(r.headers), false, count(r.headers)));
        body.appendChild(section('Cookies', kv(r.cookies), false, count(r.cookies)));
        body.appendChild(section('Server', kv(r.server), false, count(r.server)));
    };

    function isEmpty(o) { return !o || (isObj(o) && !Object.keys(o).length); }
    function count(o) { return o ? Object.keys(o).length : 0; }

    // ---- Response
    RENDER.response = function (head, body, p) {
        var r = p.response || {};
        title(head, 'Response', (r.status || '') + ' ' + (r.text || ''));
        body.appendChild(section('Общее', kv({ Статус: r.status + ' ' + r.text, 'Content-Type': r.type, Размер: fmtBytes(r.size), Класс: r.class, Streamed: r.streamed }), true));
        body.appendChild(section('Заголовки', kv(r.headers), true, count(r.headers)));
        var ck = {};
        (r.cookies || []).forEach(function (c) { ck[c.name] = { value: c.value, expires: c.expires, path: c.path, domain: c.domain, secure: c.secure, http_only: c.http_only, same_site: c.same_site }; });
        body.appendChild(section('Set-Cookie', kv(ck), !isEmpty(ck), count(ck)));
    };

    // ---- Route
    RENDER.route = function (head, body, p) {
        var r = p.route || {};
        title(head, 'Route', r.matched ? (r.name || r.uri) : 'не найден');
        if (!r.matched) { body.appendChild(empty('Маршрут не сопоставлен', 'Запрос не дошёл до роутера или завершился 404.')); return; }
        body.appendChild(kv({
            Имя: r.name, URI: r.uri, Методы: (r.methods || []).join(' | '), Домен: r.domain,
            Контроллер: r.controller ? r.controller.class : null, Метод: r.controller ? r.controller.method + '()' : null,
            Действие: r.controller ? null : r.action, Файл: r.file ? r.file + ':' + r.line : null
        }));
        body.appendChild(h('div', { style: 'height:12px' }));
        body.appendChild(section('Параметры', kv(r.parameters), true, count(r.parameters)));
        body.appendChild(section('Middleware (по порядку)', h('ol', { class: 'mono', style: 'margin:0;padding-left:20px;line-height:1.8' }, (r.middleware || []).map(function (m) { return h('li', 0, m); })), true, (r.middleware || []).length));
        body.appendChild(section('Ограничения (where)', kv(r.wheres), false));
    };

    // ---- Session
    RENDER.session = function (head, body, p) {
        var s = p.session || {};
        title(head, 'Session', s.started ? s.driver : 'не открыта');
        if (s.error) { body.appendChild(h('div', { class: 'note err' }, s.error)); return; }
        if (!s.started) { body.appendChild(empty('Сессия не открывалась', s.reason)); return; }
        body.appendChild(section('Общее', kv({ ID: s.id, Драйвер: s.driver }), true));
        body.appendChild(section('Данные', kv(s.data), true, count(s.data)));
    };

    // ---- User
    RENDER.user = function (head, body, p) {
        var u = p.user || {};
        title(head, 'User', u.authenticated ? userLabel(u) : 'гость');
        if (!u.authenticated) { body.appendChild(empty('Пользователь не вошёл', 'Guard: ' + (u.guard || '—'))); return; }
        body.appendChild(section('Аутентификация', kv({ Guard: u.guard, Модель: u.class, ID: u.id, Роли: (u.roles || []).join(', ') }), true));
        body.appendChild(section('Атрибуты модели', kv(u.attributes), true, count(u.attributes)));
    };

    // ---- Views: AST-дерево
    var KIND_TITLES = { root: 'корневой шаблон', extends: 'родитель (@extends)', include: '@include', component: 'компонент', view: 'шаблон', section: '@section', slot: '@slot', push: '@push', fragment: '@fragment', cache: '@cache' };

    RENDER.views = function (head, body, p) {
        var v = p.views || {};
        title(head, 'Views', v.count + ' шаблонов · вложенность ' + v.depth + ' · ' + fmtMs(v.ms));
        var tree = v.tree || [];
        if (!tree.length) { body.appendChild(empty('Шаблоны не рендерились', 'В этом запросе не было ни одного View.')); return; }

        // сводка
        var flat = []; (function walk(ns) { ns.forEach(function (n) { flat.push(n); walk(n.ch || []); }); })(tree);
        var tpl = flat.filter(function (n) { return ['root', 'view', 'include', 'component', 'extends'].indexOf(n.k) >= 0; });
        var slow = tpl.slice().sort(function (a, b) { return b.self - a.self; }).slice(0, 3);
        var compiled = tpl.reduce(function (s, n) { return s + (n.cm || 0); }, 0);
        var sum = h('div', { class: 'vt-sum' },
            stat(v.count, 'шаблонов'), stat(v.depth, 'уровней'), stat(fmtMs(v.ms), 'рендер'), stat(fmtMs(compiled), 'поиск + компиляция'),
            slow.length ? h('div', { class: 'stat warn' }, h('b', 0, fmtMs(slow[0].self)), h('span', 0, 'самый тяжёлый сам по себе: ' + slow[0].n)) : null);
        body.appendChild(sum);
        if (v.dropped) body.appendChild(h('div', { class: 'note warn' }, 'Лимит узлов: не показано ещё ' + v.dropped + '.'));

        var tools = h('div', { style: 'display:flex;gap:6px;margin-bottom:10px;flex-wrap:wrap;align-items:center' });
        var treeEl = h('div', { class: 'vt' });
        tools.appendChild(h('button', { class: 'btn', onclick: function () { setAll(treeEl, false); } }, 'развернуть всё'));
        tools.appendChild(h('button', { class: 'btn', onclick: function () { setAll(treeEl, true); } }, 'свернуть всё'));
        tools.appendChild(h('button', { class: 'btn', onclick: function () { var min = treeEl.querySelectorAll('.node'); min.forEach(function (n) { var k = n.getAttribute('data-k'); n.classList.toggle('collapsed', ['section', 'slot', 'push', 'fragment', 'cache'].indexOf(k) >= 0 && n.querySelector('.kids')); }); } }, 'только шаблоны'));
        body.appendChild(tools);

        var legend = h('div', { class: 'vt-legend' });
        Object.keys(KIND_TITLES).forEach(function (k) { legend.appendChild(h('span', 0, h('span', { class: 'kd ' + k }, k), ' ' + KIND_TITLES[k])); });
        body.appendChild(legend);

        // шкала по времени: от начала первого корня до конца последнего
        var t0 = Infinity, t1 = 0;
        tree.forEach(function (n) { t0 = Math.min(t0, n.s); t1 = Math.max(t1, n.s + n.d); });
        var span = Math.max(0.001, t1 - t0);

        treeEl.appendChild(h('div', { class: 'hd' }, h('span', 0, 'Дерево вложенности'), h('span', 0, 'Водопад: фиолетовый — всего, розовый — само по себе')));
        tree.forEach(function (n) { treeEl.appendChild(vnode(n, t0, span, v.ms || span, true)); });
        body.appendChild(treeEl);
    };

    function stat(v, label, cls) { return h('div', { class: 'stat ' + (cls || '') }, h('b', 0, String(v)), h('span', 0, label)); }

    function setAll(el, collapsed) { el.querySelectorAll('.node').forEach(function (n) { if (n.querySelector('.kids')) n.classList.toggle('collapsed', collapsed); }); }

    function vnode(n, t0, span, total, top) {
        var hasKids = n.ch && n.ch.length;
        var node = h('div', { class: 'node', 'data-k': n.k });
        var tg = h('span', { class: 'tg' + (hasKids ? '' : ' leaf') }, hasKids ? '▾' : '•');
        if (hasKids) tg.addEventListener('click', function () { var c = node.classList.toggle('collapsed'); tg.textContent = c ? '▸' : '▾'; });
        var vars = (n.v || []).length ? h('span', { class: 'vars' }, '(', (n.v || []).map(function (x, i) { return [i ? ', ' : '', h('i', 0, '$' + x)]; }), ')') : null;
        var lbl = h('div', { class: 'lbl' }, tg, h('span', { class: 'kd ' + n.k }, n.k), h('span', { class: 'nm' }, n.n),
            n.x ? pill(n.x, n.x === 'hit' ? 'ok' : 'warn') : null,
            n.cm > 0.5 ? pill('compile ' + fmtMs(n.cm), 'warn') : null,
            vars, n.f ? h('span', { class: 'fl' }, n.f) : null);
        var left = ((n.s - t0) / span) * 100, width = Math.max(0.4, (n.d / span) * 100);
        var selfW = Math.max(0.3, (n.self / span) * 100);
        var hot = total > 0 && n.self / total > 0.35 && n.self > 5;
        var bar = h('div', { class: 'bar' + (hot ? ' hot' : '') });
        var i1 = h('i'); i1.style.left = left + '%'; i1.style.width = Math.min(width, 100 - left) + '%'; bar.appendChild(i1);
        if (hasKids) { var i2 = h('i', { class: 'self' }); i2.style.left = left + '%'; i2.style.width = Math.min(selfW, 100 - left) + '%'; i2.style.height = '4px'; i2.style.top = 'auto'; bar.appendChild(i2); }
        bar.appendChild(h('span', { class: 'tm' }, fmtMs(n.d) + (hasKids && n.self !== n.d ? ' · own ' + fmtMs(n.self) : '')));
        node.appendChild(h('div', { class: 'row', title: n.f || '' }, lbl, bar));
        if (hasKids) {
            var kids = h('div', { class: 'kids' });
            n.ch.forEach(function (c) { kids.appendChild(vnode(c, t0, span, total, false)); });
            node.appendChild(kids);
        }
        return node;
    }

    // ---- SQL
    var SQL_KW = /^(select|from|where|and|or|not|in|is|null|as|on|join|left|right|inner|outer|cross|full|group|by|order|having|limit|offset|insert|into|values|update|set|delete|create|alter|drop|table|index|union|all|distinct|exists|between|like|ilike|case|when|then|else|end|asc|desc|returning|begin|commit|rollback|savepoint|release|to|with|using|primary|key|default|if|count|sum|avg|min|max|coalesce|true|false|replace|truncate|pragma|explain)$/i;

    function sqlEl(sql) {
        var out = h('span');
        var re = /(--[^\n]*)|('(?:[^']|'')*')|(`[^`]*`|"[^"]*")|(\b\d+(?:\.\d+)?\b)|(\?)|([A-Za-z_][A-Za-z0-9_]*)|(\s+|[^\sA-Za-z0-9_'"`?]+)/g, m;
        while ((m = re.exec(sql)) !== null) {
            if (m[1]) out.appendChild(h('span', { class: 'cm' }, m[1]));
            else if (m[2]) out.appendChild(h('span', { class: 'sq' }, m[2]));
            else if (m[3]) out.appendChild(h('span', { class: 'id' }, m[3]));
            else if (m[4]) out.appendChild(h('span', { class: 'nu' }, m[4]));
            else if (m[5]) out.appendChild(h('span', { class: 'ph' }, m[5]));
            else if (m[6]) out.appendChild(SQL_KW.test(m[6]) ? h('span', { class: 'kw' }, m[6]) : t(m[6]));
            else out.appendChild(t(m[7]));
        }
        return out;
    }

    function frames(list) {
        var box = h('div', { class: 'frames' });
        (list || []).forEach(function (f) { box.appendChild(h('div', { class: f.app ? 'app' : 'core' }, h('span', { class: 'f' }, f.file + ':' + f.line), h('span', { class: 'c' }, f.call))); });
        return box;
    }

    RENDER.queries = function (head, body, p) {
        var q = p.queries || {};
        title(head, 'SQL', q.count + ' запросов · ' + fmtMs(q.ms));
        var search = h('input', { class: 'search', placeholder: 'фильтр по SQL / файлу…', value: S.filters.sql });
        search.addEventListener('input', function () { S.filters.sql = search.value; fill(); });
        head.appendChild(search);
        [['list', 'список'], ['source', 'по местам вызова']].forEach(function (m) { head.appendChild(h('button', { class: 'btn' + (S.filters.sqlMode === m[0] ? ' on' : ''), onclick: function () { S.filters.sqlMode = m[0]; renderPanel(); } }, m[1])); });
        ['all', 'SELECT', 'INSERT', 'UPDATE', 'DELETE', 'slow', 'dup'].forEach(function (f) { head.appendChild(h('button', { class: 'btn' + (S.filters.sqlType === f ? ' on' : ''), onclick: function () { S.filters.sqlType = f; renderPanel(); } }, f)); });

        body.appendChild(h('div', { class: 'stats' }, stat(q.count, 'запросов'), stat(fmtMs(q.ms), 'суммарно'), stat(q.duplicates, 'дублей', q.duplicates ? 'warn' : ''), stat((q.items || []).filter(function (x) { return x.slow; }).length, 'медленных (≥ ' + q.slow_ms + ' ms)', 'warn'), stat(q.errors, 'ошибок', q.errors ? 'err' : '')));
        if (q.dropped) body.appendChild(h('div', { class: 'note warn' }, 'Лимит: ещё ' + q.dropped + ' запросов не записано.'));
        var list = h('div');
        body.appendChild(list);
        var total = Math.max(1, p.duration || 1);

        function ok(x) {
            var f = S.filters;
            if (f.sqlType === 'slow' && !x.slow) return false;
            if (f.sqlType === 'dup' && !(x.dup || x.n1)) return false;
            if (['SELECT', 'INSERT', 'UPDATE', 'DELETE'].indexOf(f.sqlType) >= 0 && x.type !== f.sqlType) return false;
            if (f.sql) { var hay = (x.sql + ' ' + (x.source ? srcText(x.source) : '')).toLowerCase(); if (hay.indexOf(f.sql.toLowerCase()) < 0) return false; }
            return true;
        }

        function fill() {
            list.textContent = '';
            var items = (q.items || []);
            if (!items.length) { list.appendChild(empty('SQL-запросов нет', 'Страница не обращалась к базе данных.')); return; }
            if (S.filters.sqlMode === 'source') { groupBySource(list, items.filter(ok)); return; }
            var events = (q.events || []).slice(), ei = 0, shown = 0;
            items.forEach(function (x, i) {
                while (ei < events.length && events[ei].t <= x.t) { list.appendChild(h('div', { class: 'txr' }, events[ei].event + ' · ' + events[ei].conn)); ei++; }
                if (!ok(x)) return;
                shown++;
                var card = h('div', { class: 'q' + (x.error ? ' bad' : x.slow ? ' slow' : (x.dup || x.n1) ? ' dup' : '') });
                var sqlLine = h('div', { class: 'sql c' }, sqlEl(x.sql));
                var tick = h('div', { class: 'tick' + (x.slow ? ' slow' : '') }); var ti = h('i'); ti.style.left = Math.min(99, (x.t / total) * 100) + '%'; ti.style.width = Math.max(0.3, (x.ms / total) * 100) + '%'; tick.appendChild(ti);
                var meta = h('div', { class: 'meta' },
                    x.dup ? pill('DUP ×' + x.dup, 'warn') : null, x.n1 ? pill('N+1?', 'warn') : null, x.slow ? pill('SLOW', 'err') : null, x.error ? pill('ERROR', 'err') : null,
                    h('span', { class: 'mono ' + (x.slow ? 'err' : 'mut') }, fmtMs(x.ms)), pill(x.conn, 'mut'));
                var hd = h('div', { class: 'qh' }, h('span', { class: 'qi' }, '#' + (i + 1)), pill(x.type, x.type === 'SELECT' ? 'info' : 'acc'), h('div', 0, sqlLine, x.source ? h('div', { class: 'src', style: 'margin-top:3px' }, '↳ ', h('b', 0, srcText(x.source)), ' ', x.source.call) : null), meta, tick);
                var bd = h('div', { class: 'qb' });
                bd.appendChild(h('h5', 0, 'Запрос с подставленными значениями', copyBtn(x.run)));
                bd.appendChild(h('div', { class: 'sql' }, sqlEl(x.run)));
                if (x.error) { bd.appendChild(h('h5', 0, 'Ошибка')); bd.appendChild(h('div', { class: 'err mono' }, x.error)); }
                if ((x.bindings || []).length) { bd.appendChild(h('h5', 0, 'Bindings (' + x.bindings.length + ')')); bd.appendChild(jtree(x.bindings, true, 1)); }
                if (x.view) { bd.appendChild(h('h5', 0, 'Во время рендера шаблона')); bd.appendChild(h('code', 0, x.view)); }
                bd.appendChild(h('h5', 0, 'Откуда запрос (' + (x.trace || []).length + ' кадров, свои выделены)'));
                bd.appendChild(frames(x.trace));
                card.appendChild(hd); card.appendChild(bd);
                hd.addEventListener('click', function (e) { if (e.target.closest('.btn')) return; var o = card.classList.toggle('open'); sqlLine.classList.toggle('c', !o); });
                list.appendChild(card);
            });
            if (!shown) list.appendChild(empty('Ничего не найдено', 'Измените фильтр.'));
        }
        fill();
    };

    function groupBySource(list, items) {
        var g = {};
        items.forEach(function (x) {
            var k = x.source ? srcText(x.source) : 'неизвестно';
            (g[k] = g[k] || { key: k, call: x.source && x.source.call, n: 0, ms: 0, sqls: {} });
            g[k].n++; g[k].ms += x.ms; g[k].sqls[x.sql] = (g[k].sqls[x.sql] || 0) + 1;
        });
        var rows = Object.keys(g).map(function (k) { return g[k]; }).sort(function (a, b) { return b.n - a.n || b.ms - a.ms; });
        if (!rows.length) { list.appendChild(empty('Ничего не найдено')); return; }
        var tb = h('table', { class: 'tbl' }, h('tr', 0, h('th', 0, 'Место вызова'), h('th', { class: 'r' }, 'Запросов'), h('th', { class: 'r' }, 'Время'), h('th', 0, 'Разных SQL')));
        rows.forEach(function (r) {
            tb.appendChild(h('tr', 0, h('td', 0, h('div', { class: 'src' }, h('b', 0, r.key)), h('div', { class: 'mut mono' }, r.call || '')),
                h('td', { class: 'n' }, r.n > 3 ? pill(String(r.n), 'warn') : String(r.n)), h('td', { class: 'n' }, fmtMs(r.ms)), h('td', { class: 'n' }, String(Object.keys(r.sqls).length))));
        });
        list.appendChild(tb);
    }

    // ---- Mail
    RENDER.mail = function (head, body, p) {
        var m = p.mails || {};
        title(head, 'Mail', 'писем: ' + (m.count || 0) + ' · MAIL_MAILER=' + ((p.config || {}).MAIL_MAILER || ''));
        if (!(m.items || []).length) { body.appendChild(empty('Писем в этом запросе нет', 'При MAIL_MAILER=log письма пишутся в лог, а здесь отображаются те, что были отправлены во время запроса.')); return; }
        m.items.forEach(function (x, i) {
            var key = p.id + ':' + i;
            var card = h('div', { class: 'mail' + (S.mailOpen[key] ? ' open' : '') });
            var hd = h('div', { class: 'mh2' }, h('b', 0, x.subject || '(без темы)'), h('span', { class: 'mut' }, '→ ' + (x.to || []).join(', ')), h('span', { class: 'grow' }), x.attachments && x.attachments.length ? pill('📎 ' + x.attachments.length, 'mut') : null, pill(fmtBytes(x.size), 'mut'), h('span', { class: 'src' }, x.source || ''));
            hd.addEventListener('click', function () { S.mailOpen[key] = card.classList.toggle('open'); });
            var bd = h('div', { class: 'mbody' });
            bd.appendChild(kv({ From: x.from, To: (x.to || []).join(', '), Cc: (x.cc || []).join(', ') || null, Bcc: (x.bcc || []).join(', ') || null, 'Reply-To': (x.reply_to || []).join(', ') || null, Subject: x.subject, Mailer: x.mailer, 'Лог-файл': x.path, Вложения: (x.attachments || []).map(function (a) { return a.name + ' (' + a.mime + ')'; }).join(', ') || null }));
            var view = h('div');
            var mode = x.html ? 'html' : 'text';
            function draw() {
                view.textContent = '';
                if (mode === 'html' && x.html) { var f = h('iframe', { sandbox: '' }); f.srcdoc = x.html; view.appendChild(f); }
                else if (mode === 'text') view.appendChild(h('pre', 0, x.text || '(нет текстовой версии)'));
                else view.appendChild(h('pre', 0, x.html || ''));
            }
            var tabs = h('div', { class: 'tabs' });
            [['html', 'HTML'], ['text', 'Текст'], ['src', 'Исходник']].forEach(function (mm) { tabs.appendChild(h('button', { class: 'btn', onclick: function () { mode = mm[0]; draw(); } }, mm[1])); });
            bd.appendChild(tabs); bd.appendChild(view); draw();
            card.appendChild(hd); card.appendChild(bd); body.appendChild(card);
        });
    };

    // ---- Cache
    RENDER.cache = function (head, body, p) {
        var c = p.cache || {};
        title(head, 'Cache', (c.reads || 0) + ' чтений · ' + (c.writes || 0) + ' записей');
        var ratio = c.hits + c.misses > 0 ? Math.round(c.hits / (c.hits + c.misses) * 100) + '%' : '—';
        body.appendChild(h('div', { class: 'stats' }, stat(c.reads, 'чтений'), stat(c.writes, 'записей'), stat(c.deletes, 'удалений'), stat(c.hits, 'попаданий', 'ok'), stat(c.misses, 'промахов', c.misses ? 'warn' : ''), stat(ratio, 'hit ratio')));
        if (!(c.ops || []).length) { body.appendChild(empty('Обращений к кэшу нет', 'Учитываются вызовы через фасад Cache и менеджер.' + ((p.config || {}).CACHE_ENABLED ? '' : ' CACHE_ENABLED выключен.'))); return; }
        var tb = h('table', { class: 'tbl' }, h('tr', 0, h('th', 0, 'Операция'), h('th', 0, 'Ключ'), h('th', 0, 'Результат'), h('th', { class: 'r' }, 'Время'), h('th', 0, 'Store'), h('th', 0, 'Откуда')));
        c.ops.forEach(function (o) {
            var write = ['put', 'putMany', 'forever', 'add', 'increment', 'decrement'].indexOf(o.op) >= 0;
            tb.appendChild(h('tr', 0, h('td', 0, pill(o.op, write ? 'acc' : (o.op === 'forget' || o.op === 'flush') ? 'err' : 'info')),
                h('td', { class: 'mono' }, Array.isArray(o.key) ? o.key.join(', ') : (o.key == null ? '*' : o.key)),
                h('td', 0, o.hit === true ? pill('hit', 'ok') : o.hit === false ? pill('miss', 'warn') : h('span', { class: 'mut' }, '—')),
                h('td', { class: 'n' }, fmtMs(o.ms)), h('td', { class: 'mut' }, o.store), h('td', { class: 'src' }, o.source || '')));
        });
        body.appendChild(tb);
        if (c.dropped) body.appendChild(h('div', { class: 'note warn' }, 'Ещё ' + c.dropped + ' операций не записано (лимит).'));
    };

    // ---- Models
    RENDER.models = function (head, body, p) {
        var m = p.models || {};
        title(head, 'Models', m.classes + ' классов · ' + m.total + ' событий');
        if (!(m.items || []).length) { body.appendChild(empty('Модели не использовались')); return; }
        var tb = h('table', { class: 'tbl' }, h('tr', 0, h('th', 0, 'Модель'), h('th', { class: 'r' }, 'Загружено'), h('th', { class: 'r' }, 'Создано'), h('th', { class: 'r' }, 'Обновлено'), h('th', { class: 'r' }, 'Удалено'), h('th', 0, 'ID')));
        m.items.forEach(function (x) {
            tb.appendChild(h('tr', 0, h('td', { class: 'mono' }, x.class), h('td', { class: 'n' }, x.retrieved > 20 ? pill(String(x.retrieved), 'warn') : String(x.retrieved)), h('td', { class: 'n' }, String(x.created)), h('td', { class: 'n' }, String(x.updated)), h('td', { class: 'n' }, String(x.deleted)),
                h('td', 0, h('div', { class: 'chips' }, (x.keys || []).slice(0, 30).map(function (k) { return h('span', { class: 'chip' }, String(k)); })))));
        });
        body.appendChild(tb);
    };

    // ---- Gates
    RENDER.gates = function (head, body, p) {
        var g = p.gates || {};
        title(head, 'Gates', g.count + ' проверок · ' + g.allowed + ' разрешено · ' + g.denied + ' отказано');
        if (!(g.items || []).length) { body.appendChild(empty('Проверок прав не было', 'Gate::allows / can / authorize в этом запросе не вызывались.')); return; }
        var tb = h('table', { class: 'tbl' }, h('tr', 0, h('th', 0, 'Результат'), h('th', 0, 'Ability'), h('th', 0, 'Аргументы'), h('th', 0, 'Пользователь'), h('th', 0, 'Решил'), h('th', { class: 'r' }, 'Время'), h('th', 0, 'Откуда')));
        g.items.forEach(function (x) {
            tb.appendChild(h('tr', 0, h('td', 0, pill(x.allowed ? 'allowed' : 'denied', x.allowed ? 'ok' : 'err')), h('td', { class: 'mono' }, x.ability),
                h('td', { class: 'mono' }, (x.args || []).join(', ') || '—'), h('td', { class: 'mono' }, x.user || 'гость'),
                h('td', { class: 'mono mut' }, x.via || (x.allowed ? '—' : 'нет правила (по умолчанию запрет)')),
                h('td', { class: 'n' }, fmtMs(x.ms)), h('td', 0, h('div', { class: 'src' }, x.source || ''), x.message ? h('div', { class: 'warn' }, x.message) : null)));
        });
        body.appendChild(tb);
    };

    // ---- Timeline
    RENDER.timeline = function (head, body, p) {
        var total = Math.max(1, p.duration || 1);
        title(head, 'Timeline', fmtMs(total) + ' · пик памяти ' + fmtBytes((p.memory || {}).peak));
        var tl = h('div', { class: 'tl' });
        var axis = h('div', { class: 'axis' });
        for (var i = 0; i <= 4; i++) { var s = h('span', 0, fmtMs(total * i / 4)); s.style.left = (i * 25) + '%'; axis.appendChild(s); }
        tl.appendChild(axis);
        function row(name, start, dur, kind) {
            var track = h('div', { class: 'track' }), bar = h('i', { class: kind });
            bar.style.left = Math.min(99.5, start / total * 100) + '%'; bar.style.width = Math.min(100 - Math.min(99.5, start / total * 100), Math.max(0.3, dur / total * 100)) + '%'; track.appendChild(bar);
            tl.appendChild(h('div', { class: 'tr' }, h('span', { class: 'nm', title: name }, name), track, h('span', { class: 'd' }, fmtMs(dur))));
        }
        row('Запрос целиком', 0, total, '');
        (p.timeline || []).forEach(function (x) { row(x.n, x.t, x.d, x.k); });
        var qs = (p.queries || {}).items || [];
        if (qs.length) {
            var track = h('div', { class: 'track' });
            qs.forEach(function (x) { var b = h('i', { class: 'sql' }); b.style.left = Math.min(99.7, x.t / total * 100) + '%'; b.style.width = Math.min(100 - Math.min(99.7, x.t / total * 100), Math.max(0.25, x.ms / total * 100)) + '%'; track.appendChild(b); });
            tl.appendChild(h('div', { class: 'tr' }, h('span', { class: 'nm' }, 'SQL × ' + qs.length), track, h('span', { class: 'd' }, fmtMs((p.queries || {}).ms))));
        }
        body.appendChild(tl);
    };

    // ---- Profiler
    RENDER.profiler = function (head, body, p) {
        var pr = p.profiler;
        title(head, 'Profiler', pr.mode + (pr.deep ? ' · deep' : ''));
        var rep = pr.report;
        if (!rep) { body.appendChild(empty('Отчёта нет', 'Профилировщик включён (APP_PROFILER), но данные этого запроса не собраны.')); return; }
        var meta = rep.meta || {};
        head.appendChild(exportButtons(function () {
            var rq = p.request || {}, mm = p.meta || {};
            return NeoProfileExport.profileText(rep, {
                'Request': (rq.method || '') + ' ' + (rq.url || rq.path || ''), 'Debugbar request id': p.id, 'Time': p.at,
                'Request duration': fmtMs(p.duration), 'Peak memory (request)': fmtBytes((p.memory || {}).peak),
                'SQL queries': (p.queries || {}).count, 'PHP': mm.php, 'Neo': mm.neo, 'Profile mode': pr.mode + (pr.deep ? ' (deep)' : ''),
                'Source': 'debugbar',
                'Note': 'The debugbar keeps the heaviest part of the profile (top functions and the heaviest call-tree branches). For the complete tree use the exception page or the admin Profiler.'
            });
        }, 'neo-profile-' + pr.mode));
        body.appendChild(section('Сводка', kv(meta), true));
        var flat = rep.flat || [];
        if (flat.length) {
            var keys = Object.keys(flat[0]);
            var tb = h('table', { class: 'tbl' }, h('tr', 0, keys.map(function (k) { return h('th', 0, k); })));
            flat.forEach(function (r) { tb.appendChild(h('tr', 0, keys.map(function (k) { var v = r[k]; return h('td', { class: typeof v === 'number' ? 'n' : 'mono' }, typeof v === 'number' ? String(Math.round(v * 1000) / 1000) : String(v)); }))); });
            body.appendChild(section('Топ функций', tb, true, flat.length));
        }
        if (rep.tree) {
            var total = Math.max(0.0001, rep.tree.v || 1);
            var wrap = h('div', { class: 'vt' });
            wrap.appendChild(ptree(rep.tree, total));
            body.appendChild(section('Дерево вызовов (самые тяжёлые ветки)', wrap, true));
        }
    };

    function ptree(n, total) {
        var kids = n.ch || [];
        var node = h('div', { class: 'node' });
        var tg = h('span', { class: 'tg' + (kids.length ? '' : ' leaf') }, kids.length ? '▾' : '•');
        if (kids.length) tg.addEventListener('click', function () { var c = node.classList.toggle('collapsed'); tg.textContent = c ? '▸' : '▾'; });
        var bar = h('div', { class: 'bar' }), i1 = h('i'); i1.style.left = '0'; i1.style.width = Math.max(0.4, (n.v || 0) / total * 100) + '%'; bar.appendChild(i1);
        bar.appendChild(h('span', { class: 'tm' }, fmtMs(n.v) + (n.c > 1 ? ' · ×' + n.c : '')));
        node.appendChild(h('div', { class: 'row' }, h('div', { class: 'lbl' }, tg, h('span', { class: 'nm' }, n.n), h('span', { class: 'fl' }, 'own ' + fmtMs(n.s))), bar));
        if (kids.length) { var k = h('div', { class: 'kids' }); kids.forEach(function (c) { k.appendChild(ptree(c, total)); }); node.appendChild(k); }
        return node;
    }

    // ---- XHR
    RENDER.xhr = function (head, body) {
        title(head, 'XHR / fetch', S.xhr.length + ' запросов');
        if (!S.xhr.length) { body.appendChild(empty('XHR пока нет', 'fetch и XMLHttpRequest страницы перехватываются, а данные забираются по заголовку X-Neo-Debug-Id.')); return; }
        var tb = h('table', { class: 'tbl' }, h('tr', 0, h('th', 0, 'Метод'), h('th', 0, 'URL'), h('th', 0, 'Статус'), h('th', { class: 'r' }, 'Время'), h('th', 0, 'Дебагбар'), h('th', 0, '')));
        S.xhr.slice().reverse().forEach(function (x) {
            var d = x.data;
            tb.appendChild(h('tr', 0, h('td', 0, pill(x.method, 'acc')), h('td', { class: 'mono' }, shortUrl(x.url)), h('td', 0, h('span', { class: 'st ' + statusClass(x.status) }, String(x.status || 'ERR'))), h('td', { class: 'n' }, fmtMs(x.ms)),
                h('td', { class: 'mut' }, d ? (d.queries.count + ' SQL · ' + (d.messages || []).length + ' msg · ' + fmtMs(d.duration)) : x.id ? (x.state === 'error' ? 'не загрузился' : 'загрузка…') : 'нет данных'),
                h('td', 0, d ? h('button', { class: 'btn', onclick: function () { S.ctx = d; renderAll(); } }, 'открыть запрос') : null)));
        });
        body.appendChild(tb);
    };

    // ---- Environment
    RENDER.config = function (head, body, p) {
        var m = p.meta || {};
        title(head, 'Environment', 'Neo ' + m.neo + ' · PHP ' + m.php);
        body.appendChild(h('div', { class: 'stats' },
            stat(m.env, 'APP_ENV', m.env === 'production' ? 'err' : 'ok'), stat(m.debug ? 'on' : 'off', 'APP_DEBUG', m.debug ? 'warn' : ''), stat('on', 'APP_DEBUGBAR'),
            stat(m.php, 'PHP'), stat(m.neo, 'Neo'), stat(m.runtime, 'runtime')));
        if (!m.debug) body.appendChild(h('div', { class: 'note' }, 'APP_DEBUG=false: dump() и dd() уходят во вкладку Messages, секретные значения в cookies и сессии скрыты.'));
        body.appendChild(section('Конфигурация', kv(p.config), true));
        body.appendChild(section('PHP', kv({ Версия: m.php, Zend: m.zend, SAPI: m.sapi, OS: m.os, OPcache: m.opcache, Память: (p.config || {}).memory_limit, 'max_execution_time': (p.config || {}).max_execution_time }), true));
        body.appendChild(section('Расширения', h('div', { class: 'chips' }, (m.extensions || []).map(function (e) { return h('span', { class: 'chip' }, h('b', 0, e.n), e.v); })), false, (m.extensions || []).length));
        body.appendChild(section('Запрос', kv({ ID: p.id, Время: p.at, Длительность: fmtMs(p.duration), Память: fmtBytes((p.memory || {}).peak) }), false));
    };

    // ------------------------------------------------------------------ перерисовка

    function renderAll() { renderBar(); renderPanel(); applySpace(); }

    // Сворачивание дампов (как в Dumper)
    root.addEventListener('click', function (e) {
        var tg = e.target.closest ? e.target.closest('.sf-dump-toggle') : null;
        if (!tg) return;
        e.preventDefault();
        var node = tg.parentNode;
        if (!node) return;
        var willCompact = !node.classList.contains('sf-dump-compact');
        node.classList.toggle('sf-dump-compact', willCompact);
        if (e.ctrlKey || e.metaKey || e.altKey) node.querySelectorAll('.sf-dump-node').forEach(function (n) { n.classList.toggle('sf-dump-compact', willCompact); });
    });

    // ------------------------------------------------------------------ XHR: перехват и загрузка данных

    function fetchPayload(id) {
        return fetch(ROUTE + '/' + id, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store', __ndb: 1 }).then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); });
    }

    function track(method, url, status, ms, id) {
        if (String(url).indexOf(ROUTE) >= 0) return;
        var rec = { id: id || null, method: String(method || 'GET').toUpperCase(), url: String(url), status: status, ms: ms, data: null, state: id ? 'loading' : 'none' };
        S.xhr.push(rec);
        if (id) fetchPayload(id).then(function (d) { rec.data = d; rec.state = 'ok'; renderAll(); }, function () { rec.state = 'error'; renderAll(); });
        renderAll();
    }

    if (window.fetch) {
        var origFetch = window.fetch;
        window.fetch = function (input, init) {
            if (init && init.__ndb) { delete init.__ndb; return origFetch.call(this, input, init); }
            var t0 = performance.now();
            var method = (init && init.method) || (input && input.method) || 'GET';
            var url = typeof input === 'string' ? input : (input && input.url) || String(input);
            return origFetch.apply(this, arguments).then(function (res) {
                try { track(method, url, res.status, performance.now() - t0, res.headers.get('X-Neo-Debug-Id')); } catch (e) { }
                return res;
            }, function (err) { try { track(method, url, 0, performance.now() - t0, null); } catch (e) { } throw err; });
        };
    }

    if (window.XMLHttpRequest) {
        var xo = XMLHttpRequest.prototype.open, xs = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) { this.__ndb = { method: method, url: url }; return xo.apply(this, arguments); };
        XMLHttpRequest.prototype.send = function () {
            var x = this, t0 = performance.now();
            x.addEventListener('loadend', function () {
                try { if (x.__ndb) track(x.__ndb.method, x.__ndb.url, x.status, performance.now() - t0, x.getResponseHeader('X-Neo-Debug-Id')); } catch (e) { }
            });
            return xs.apply(this, arguments);
        };
    }

    // ------------------------------------------------------------------ refresh: новые XHR, воркеры, редиректы

    function known(id) {
        if (main.id === id) return true;
        return S.xhr.some(function (x) { return x.id === id; }) || S.pages.some(function (x) { return x.id === id; });
    }

    function readHintCookie() {
        var m = document.cookie.match(/(?:^|;\s*)neo_debug_last=([a-f0-9]{24})/);
        if (!m) return null;
        document.cookie = 'neo_debug_last=; Max-Age=0; Path=/';
        return m[1];
    }

    function refresh(btn) {
        if (btn) btn.classList.add('spin');
        var added = 0, jobs = [];
        var hint = readHintCookie();
        if (hint && !known(hint)) jobs.push(fetchPayload(hint).then(function (d) { S.pages.push({ id: hint, data: d, label: 'редирект ' + (d.request || {}).method + ' ' + shortUrl((d.request || {}).url || '') + ' → ' + (d.response || {}).status }); added++; }, function () { }));
        // догружаем XHR, у которых данные не пришли
        S.xhr.forEach(function (x) { if (x.id && !x.data) jobs.push(fetchPayload(x.id).then(function (d) { x.data = d; x.state = 'ok'; added++; }, function () { x.state = 'error'; })); });
        jobs.push(fetch(ROUTE + '/latest?after=' + S.since, { credentials: 'same-origin', cache: 'no-store', __ndb: 1 }).then(function (r) { return r.json(); }).then(function (j) {
            S.since = Math.max(S.since, (j.now || S.since) - 1);
            return Promise.all((j.items || []).filter(function (it) { return !known(it.id); }).map(function (it) {
                return fetchPayload(it.id).then(function (d) {
                    var r = d.request || {};
                    S.xhr.push({ id: it.id, method: r.method, url: r.url, status: (d.response || {}).status, ms: d.duration, data: d, state: 'ok' }); added++;
                }, function () { });
            }));
        }, function () { }));
        Promise.all(jobs).then(function () {
            if (btn) btn.classList.remove('spin');
            renderAll();
            toast(added ? 'Обновлено: +' + added + ' запрос(ов)' : 'Новых данных нет');
        });
    }

    // ------------------------------------------------------------------ старт

    renderAll();
    var first = readHintCookie();
    if (first && !known(first)) {
        fetchPayload(first).then(function (d) {
            S.pages.push({ id: first, data: d, label: 'редирект ' + (d.request || {}).method + ' ' + shortUrl((d.request || {}).url || '') + ' → ' + (d.response || {}).status });
            renderAll();
        }, function () { });
    }
    window.NeoDebugbar = { refresh: function () { refresh(ui.refresh); }, open: function (tab) { setOpen(true, tab || 'messages'); }, data: function () { return main; } };
})();
