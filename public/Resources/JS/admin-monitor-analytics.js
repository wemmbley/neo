/*
 * Мониторинг → Аналитика. Данные: NDJSON с сервера админки (EventStore), разбор и подсчёт делает analyze из вьюера Wex
 * (WexMonitoringViewer.analyze), тот же код, что в оригинальном вьюере: цифры совпадают с ним.
 *
 * Обзор, формы, проблемы и события рисуются родными виджетами Admin (перетаскиваются и прячутся, как всё остальное).
 * Карта кликов и воронки интерактивны (iframe страницы, редактор воронок), поэтому там встроен сам вьюер Wex
 * с выключенной шапкой и вкладками: переключением вкладок управляет Admin.
 */
(function (global) {
    'use strict'

    const M = global.AdminMon
    const { fmt, esc, COLORS: C } = M

    const DEV = { desktop: 'Десктоп', tablet: 'Планшет', mobile: 'Мобильные' }
    const dur = ms => !ms || ms < 0 ? '0с' : ms < 1000 ? Math.round(ms) + 'мс' : fmt.dur(ms / 1000)
    const shortSel = s => { s = String(s || ''); return s.length > 56 ? '…' + s.slice(-55) : s }

    /** Событие отбирается по устройству. */
    const byDevice = (ev, dev) => dev === 'all' ? ev : ev.filter(e => e.dev === dev)

    /** Custom events: имя, число, сессий, топ свойств. Считается тут: во вьюере это часть шаблона, не analyze. */
    function customEvents(ev) {
        const map = new Map()
        ev.filter(e => e.type === 'event').forEach(e => {
            let r = map.get(e.name)
            if (!r) map.set(e.name, r = { name: e.name, count: 0, sids: new Set(), props: {} })
            r.count++
            r.sids.add(e.sid)
            Object.keys(e.props || {}).forEach(k => { const key = k + '=' + e.props[k]; r.props[key] = (r.props[key] || 0) + 1 })
        })
        return Array.from(map.values()).map(r => ({
            name: r.name, count: r.count, sessions: r.sids.size,
            props: Object.keys(r.props).sort((a, b) => r.props[b] - r.props[a]).slice(0, 4).join(', '),
        })).sort((a, b) => b.count - a.count)
    }

    function summary(e) {
        const skip = { type: 1, ts: 1, pid: 1, path: 1, sid: 1, vid: 1, env: 1, ua: 1, site: 1, dev: 1, fields: 1, pts: 1, uid: 1, stack: 1 }
        return Object.keys(e).filter(k => !skip[k] && e[k] != null).slice(0, 8)
            .map(k => k + '=' + (typeof e[k] === 'object' ? JSON.stringify(e[k]).slice(0, 60) : String(e[k]).slice(0, 60))).join(' ')
    }

    function boot(root, cfg) {
        const V = global.WexMonitoringViewer
        const ws = global.AdminWorkspace.init(root)
        const A = V.analyze
        const selRange = root.querySelector('[data-an-range]')
        const selDevice = root.querySelector('[data-an-device]')
        let raw = []
        let ev = []
        let days = cfg.days
        let device = 'all'
        let loaded = false
        let formName = null
        let streamType = ''
        const embeds = {}

        const put = (tab, w, html, flush) => {
            const el = ws.body(tab, w)
            if (!el) return
            el.classList.toggle('is-flush', !!flush)
            el.innerHTML = html
        }
        const empty = text => '<div class="am-empty">' + esc(text) + '</div>'

        function snippet() {
            const tag = '<script src="' + cfg.trackerSrc.split('?')[0] + '" data-endpoint="' + cfg.collect + '" data-site="' + cfg.site + '" defer></script>'
            return '<p class="mb-3 text-sm text-[#52606d]">Вставьте код перед закрывающим <code>&lt;/head&gt;</code> каждой страницы сайта. Админка принимает события сама, отдельный сервер не нужен.</p>' +
                '<pre class="am-code" data-copy>' + esc(tag) + '</pre>' +
                '<div class="am-toolbar" style="margin-top:.75rem"><button type="button" class="ws-btn" data-an-copy><i class="fa-regular fa-copy"></i>Копировать</button>' +
                '<span class="ws-status">Адрес приёма: <code>' + esc(cfg.collect) + '</code> · сайт: <code>' + esc(cfg.site) + '</code></span></div>' +
                '<p class="mt-3 text-sm text-[#8795a8]">Значения полей форм трекер не читает. IP в хранилище сокращается. Подробности и все атрибуты: <code>PROTOCOL.MD</code> плагина Wex.</p>'
        }

        function drawOverview() {
            const e = byDevice(ev, device)
            if (!e.length) {
                const msg = loaded ? 'Событий за период нет. Подключите трекер на вкладке «Подключение» и откройте сайт.' : 'Загрузка…'
                ;['kpi', 'daily', 'sources', 'pages', 'devices', 'cart'].forEach(w => put('overview', w, empty(msg)))
                return
            }

            const o = A.overview(e, cfg.goals)

            put('overview', 'kpi', M.kpis([
                { label: 'Сессий', value: fmt.num(o.sessions, 0) },
                { label: 'Посетителей', value: fmt.num(o.visitors, 0) },
                { label: 'Просмотров', value: fmt.num(o.pageviews, 0) },
                { label: 'Активное время', value: dur(o.avgEng), sub: 'на странице' },
                { label: 'Отказы', value: o.bounce + '%', tone: o.bounce > 70 ? 'bad' : o.bounce > 50 ? 'warn' : 'ok' },
            ].concat(o.goals.slice(0, 3).map(g => ({ label: g.name, value: g.rate + '%', sub: g.sessions + ' сессий', tone: 'ok' })))))

            put('overview', 'daily', M.line([{ name: 'Сессии', color: C.blue, data: o.daily.map(d => d.n), area: true }], { labels: o.daily.map(d => d.day), unit: '' }))

            const smax = Math.max.apply(null, o.sources.map(s => s.n).concat([1]))
            put('overview', 'sources', M.bars(o.sources.slice(0, 8).map(s => ({ label: s.name || 'прямой заход', value: s.n, max: smax }))))

            put('overview', 'pages', M.table([
                { title: 'Путь', key: 'path', cls: 'mono' },
                { title: 'Просм.', align: 'right', get: p => fmt.num(p.views, 0) },
                { title: 'Входы', align: 'right', get: p => fmt.num(p.entry, 0) },
                { title: 'Время', align: 'right', get: p => dur(p.avgEng) },
                { title: 'Скролл', align: 'right', get: p => Math.round(p.avgScroll) + '%' },
            ], o.pages.slice(0, 12)), true)

            const total = Math.max(1, o.sessions)
            put('overview', 'devices', M.bars(['desktop', 'tablet', 'mobile'].map(d => ({
                label: DEV[d], value: o.devices[d] || 0, max: total, text: (o.devices[d] || 0) + ' · ' + Math.round((o.devices[d] || 0) / total * 100) + '%',
                color: d === 'desktop' ? C.blue : d === 'tablet' ? C.purple : C.teal,
            }))))

            if (o.cart) {
                const c = o.cart
                put('overview', 'cart', M.kpis([
                    { label: 'Сессий с корзиной', value: fmt.num(c.sessions, 0) },
                    { label: 'Оформили', value: fmt.num(c.ordered, 0), tone: 'ok' },
                    { label: 'Бросили', value: c.abandonRate + '%', sub: c.abandoned + ' сессий', tone: c.abandonRate > 70 ? 'bad' : 'warn' },
                    { label: 'Сумма брошенных', value: fmt.num(Math.round(c.abandonedValue), 0) },
                    { label: 'Добавлений', value: fmt.num(c.adds, 0) },
                ]) + (c.topItems.length ? '<p class="mt-3 text-sm text-[#8795a8]">Чаще остаются в брошенных: ' + c.topItems.map(i => '<code>' + esc(i.name) + '</code> ×' + i.n).join(', ') + '</p>' : ''))
            } else put('overview', 'cart', empty('Данных о корзине нет: подключите <view.cart(...)> или watchStorage в трекере.'))
        }

        function drawForms() {
            const e = byDevice(ev, device)
            const fs = e.length ? A.forms(e) : []

            if (!fs.length) {
                put('forms', 'summary', empty('Нет данных по формам. Добавьте data-wexm-form="checkout" на форму или контейнер степпера.'))
                put('forms', 'steps', empty('—'))
                return
            }

            if (!formName || !fs.some(f => f.name === formName)) formName = fs[0].name
            const F = fs.find(f => f.name === formName)

            const select = '<div class="am-toolbar"><select class="am-input" data-an-form>' + fs.map(f => '<option value="' + esc(f.name) + '"' + (f.name === formName ? ' selected' : '') + '>' + esc(f.name) + ' (' + f.starts + ' стартов)</option>').join('') + '</select></div>'
            const hints = (F.worstField ? '<div class="ws-alert is-error" style="margin-top:.75rem">Чаще всего бросают на поле <b>' + esc(F.worstField.label || F.worstField.field) + '</b> (<code>' + esc(F.worstField.field) + '</code>)' + (F.steps.length > 1 ? ', шаг ' + esc(F.worstField.step) + (F.worstField.stepName ? ' «' + esc(F.worstField.stepName) + '»' : '') : '') + '</div>'
                : F.worstStep && F.worstStep.dropped ? '<div class="ws-alert is-error" style="margin-top:.75rem">Больше всего теряем на шаге <b>' + esc(F.worstStep.n) + '</b>: ' + F.worstStep.dropped + ' брошено.</div>' : '') +
                (!F.doneMode ? '<div class="ws-alert is-info" style="margin-top:.75rem">Успех считается по событию <code>submit</code>. Вызовите <code>WexMonitoring.formDone("' + esc(F.name) + '")</code> после ответа сервера: статистика станет точной.</div>' : '')

            put('forms', 'summary', select + M.kpis([
                { label: 'Открыли форму', value: fmt.num(F.views, 0) },
                { label: 'Начали заполнять', value: fmt.num(F.starts, 0) },
                { label: 'Завершили', value: fmt.num(F.done, 0), tone: 'ok', sub: F.doneMode ? '' : 'по submit' },
                { label: 'Бросили', value: F.abandonRate + '%', sub: F.abandoned + ' раз', tone: F.abandonRate > 50 ? 'bad' : 'warn' },
                { label: 'Время до конца', value: dur(F.avgDur) },
                { label: 'Ошибок валидации', value: fmt.num(F.errors, 0) },
            ]) + hints)

            const maxR = Math.max.apply(null, F.steps.map(s => s.reached).concat([1]))
            put('forms', 'steps', F.steps.map((s, i) => {
                const next = F.steps[i + 1]
                return '<div style="margin-bottom:1.25rem"><div class="flex items-center gap-3"><span class="am-badge is-blue">' + esc(s.n) + '</span><b>' + (s.name ? esc(s.name) : 'Шаг ' + esc(s.n)) + '</b>' +
                    '<span class="text-sm text-[#8795a8]">дошли ' + s.reached + ' · дальше ' + s.passed + ' · бросили ' + s.dropped + '</span></div>' +
                    M.bars([{ label: 'дошли', value: s.reached, max: maxR }], {}) +
                    (s.fields.length ? '<div style="margin-top:.6rem;position:relative">' + M.table([
                        { title: 'Поле', html: true, get: f => '<b>' + esc(f.l || f.k) + '</b>' + (f.rq ? ' ' + M.badge('обяз.', 'warn') : '') + '<div class="mono muted">' + esc(f.k) + ' · ' + esc(f.t) + '</div>' },
                        { title: 'Трогали', align: 'right', get: f => f.touchedRate + '%' },
                        { title: 'Заполнено', align: 'right', get: f => f.filledRate + '%' },
                        { title: 'Пропустили', align: 'right', html: true, get: f => f.blankPassed && f.rq ? M.badge(f.blankPassed, 'bad') : f.blankPassed },
                        { title: 'Бросили пустым', align: 'right', html: true, get: f => f.blankLeftRate > 40 ? M.badge(f.blankLeft, 'bad') : f.blankLeft },
                        { title: 'Бросили на нём', align: 'right', html: true, get: f => f.lastHere ? M.badge(f.lastHere, 'bad') : f.lastHere },
                        { title: 'Время', align: 'right', get: f => dur(f.avgMs) },
                        { title: 'Правок', align: 'right', get: f => Math.round(f.avgChg * 10) / 10 },
                        { title: 'Ошибок', align: 'right', html: true, get: f => f.inv ? M.badge(f.inv, 'warn') : f.inv },
                    ], s.fields) + '</div>' : '<p class="text-sm text-[#8795a8]" style="margin-top:.5rem">Полей на этом шаге не зафиксировано.</p>') +
                    (next ? '<div class="text-center text-sm text-[#8795a8]" style="margin-top:.4rem">↓ ' + Math.round(next.reached / Math.max(1, s.reached) * 100) + '% дошли до следующего шага</div>' : '') + '</div>'
            }).join(''))
        }

        function drawIssues() {
            const e = byDevice(ev, device)
            const I = e.length ? A.issues(e) : { rage: [], dead: [], errors: [], vitals: [] }
            const sel = rows => M.table([
                { title: 'Элемент', html: true, get: r => '<span title="' + esc(r.sel) + '">' + esc(shortSel(r.sel)) + '</span>', cls: 'mono' },
                { title: 'Раз', align: 'right', key: 'n' },
                { title: 'Сессий', align: 'right', key: 'sessions' },
                { title: 'Страницы', get: r => (r.paths || []).join(', '), cls: 'muted' },
            ], rows.slice(0, 12), { empty: 'Не найдено' })

            put('issues', 'rage', sel(I.rage), true)
            put('issues', 'dead', sel(I.dead), true)
            put('issues', 'errors', M.table([
                { title: 'Ошибка', html: true, get: r => M.badge(r.kind || 'error', 'bad') + ' ' + esc(r.message) + (r.stack ? '<details><summary class="muted">stack</summary><pre class="mono muted" style="white-space:pre-wrap">' + esc(r.stack) + '</pre></details>' : '') },
                { title: 'Раз', align: 'right', key: 'n' },
                { title: 'Сессий', align: 'right', key: 'sessions' },
                { title: 'Где', get: r => [r.src ? r.src + ':' + (r.line || '') : '', (r.paths || []).join(', ')].filter(Boolean).join(' · '), cls: 'mono muted' },
                { title: 'Когда', get: r => fmt.time(Math.round(r.last / 1000)), cls: 'muted' },
            ], I.errors.slice(0, 15), { empty: 'JS-ошибок нет' }), true)

            const v = (x, good, poor) => x == null ? '—' : '<span class="am-badge is-' + (x <= good ? 'ok' : x <= poor ? 'warn' : 'bad') + '">' + (x < 10 ? Math.round(x * 1000) / 1000 : Math.round(x)) + '</span>'
            put('issues', 'vitals', M.table([
                { title: 'Страница', key: 'path', cls: 'mono' },
                { title: 'Замеров', align: 'right', key: 'n' },
                { title: 'LCP, мс', align: 'right', html: true, get: r => v(r.lcp, 2500, 4000) },
                { title: 'FCP, мс', align: 'right', html: true, get: r => v(r.fcp, 1800, 3000) },
                { title: 'CLS', align: 'right', html: true, get: r => v(r.cls, 0.1, 0.25) },
                { title: 'INP, мс', align: 'right', html: true, get: r => v(r.inp, 200, 500) },
                { title: 'TTFB, мс', align: 'right', html: true, get: r => v(r.ttfb, 800, 1800) },
            ], I.vitals.slice(0, 12), { empty: 'Замеров скорости пока нет' }), true)
        }

        function drawEvents() {
            const e = byDevice(ev, device)
            put('events', 'custom', M.table([
                { title: 'Событие', html: true, get: r => '<b>' + esc(r.name) + '</b>' },
                { title: 'Раз', align: 'right', key: 'count' },
                { title: 'Сессий', align: 'right', key: 'sessions' },
                { title: 'Топ свойств', key: 'props', cls: 'mono muted' },
            ], customEvents(e), { empty: 'Своих событий нет (track / data-track)' }), true)

            const types = {}
            e.forEach(x => { types[x.type] = (types[x.type] || 0) + 1 })
            const log = e.filter(x => !streamType || x.type === streamType).slice(-150).reverse()

            put('events', 'stream', '<div class="am-toolbar" style="padding:1rem 1.25rem 0;margin:0"><select class="am-input" data-an-type><option value="">все типы</option>' +
                Object.keys(types).sort().map(t => '<option value="' + esc(t) + '"' + (streamType === t ? ' selected' : '') + '>' + esc(t) + ' (' + types[t] + ')</option>').join('') + '</select></div>' +
                '<div style="position:relative;margin-top:1rem;padding-top:1px"><div style="margin:0 0 -1.25rem">' + M.table([
                    { title: 'Время', get: x => new Date(x.ts).toLocaleTimeString(), cls: 'mono muted' },
                    { title: 'Тип', html: true, get: x => M.badge(x.type, 'grey') },
                    { title: 'Путь', key: 'path', cls: 'mono' },
                    { title: 'Детали', get: summary, cls: 'mono muted' },
                ], log, { empty: 'Событий нет' }) + '</div></div>', true)
        }

        /** Встроенный вьюер Wex для интерактивных вкладок: один экземпляр на вкладку, шапка и вкладки скрыты стилями. */
        function embed(tab) {
            const host = ws.body(tab, tab)
            if (!host) return
            if (!embeds[tab]) {
                host.classList.add('is-flush')
                host.innerHTML = '<div class="am-embed" style="padding:1.25rem"></div>'
                const box = host.firstChild
                const inst = V.mount(box, { events: raw, goals: cfg.goals, pageUrl: p => cfg.siteUrl + p })
                inst.state.tab = tab
                inst.state.dev = device
                inst.render()
                embeds[tab] = inst
            } else {
                embeds[tab].state.dev = device
                embeds[tab].setEvents(raw)
            }
        }

        function draw() {
            drawOverview(); drawForms(); drawIssues(); drawEvents()
            put('setup', 'snippet', snippet())
            if (loaded && raw.length) ['heat', 'funnels'].forEach(t => { if (ws.active() === t || embeds[t]) embed(t) })
            else ['heat', 'funnels'].forEach(t => put(t, t, empty(loaded ? 'Нет данных: подключите трекер (вкладка «Подключение»).' : 'Загрузка…')))
        }

        function load() {
            return fetch(cfg.events + '?days=' + days, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-CSRF-TOKEN': (document.querySelector('meta[name=csrf-token]') || {}).content || '' } })
                .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.text() })
                .then(text => { raw = A.parseText(text); ev = A.prepare(raw.slice()); loaded = true; draw() })
                .catch(e => { loaded = true; ;['kpi'].forEach(w => put('overview', w, '<div class="ws-alert is-error">Не удалось загрузить события: ' + esc(e.message) + '</div>')) })
        }

        M.hover(root)

        if (cfg.profiler && global.AdminProfiler && global.NeoProfile) global.AdminProfiler.boot(root, ws, cfg.profiler)

        root.addEventListener('change', e => {
            if (e.target.matches('[data-an-range]')) { days = parseInt(e.target.value, 10) || 0; loaded = false; Object.keys(embeds).forEach(k => delete embeds[k]); load() }
            else if (e.target.matches('[data-an-device]')) { device = e.target.value; draw() }
            else if (e.target.matches('[data-an-form]')) { formName = e.target.value; drawForms() }
            else if (e.target.matches('[data-an-type]')) { streamType = e.target.value; drawEvents() }
        })

        root.addEventListener('click', e => {
            if (e.target.closest('[data-an-reload]')) load()
            const copy = e.target.closest('[data-an-copy]')
            if (copy) {
                const pre = root.querySelector('[data-copy]')
                navigator.clipboard && navigator.clipboard.writeText(pre.textContent).then(() => { copy.lastChild.textContent = ' Скопировано'; setTimeout(() => { copy.lastChild.textContent = ' Копировать' }, 1500) })
            }
        })

        root.addEventListener('ws:tab', e => { if (loaded && raw.length && (e.detail.id === 'heat' || e.detail.id === 'funnels')) embed(e.detail.id) })

        load()
        cfg.refresh > 0 && M.poll(() => document.hidden ? null : load(), cfg.refresh)
    }

    const api = { boot, customEvents, byDevice }
    if (typeof module !== 'undefined' && module.exports) module.exports = api
    global.AdminAnalytics = api
})(typeof window !== 'undefined' ? window : globalThis)
