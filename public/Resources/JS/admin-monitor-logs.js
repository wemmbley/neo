/*
 * Мониторинг → Логи. Журнал читает сервер с конца файла страницами (см. LogReader): браузер получает только видимые
 * записи и курсор «Ещё». Поиск, фильтр по уровню, IP и периоду выполняются на сервере по тем же страницам.
 */
(function (global) {
    'use strict'

    const M = global.AdminMon
    const { fmt, esc, COLORS: C } = M

    const LEVELS = {
        emergency: 'bad', alert: 'bad', critical: 'bad', error: 'bad', warning: 'warn', notice: 'blue', info: 'blue', debug: 'grey',
    }
    const LEVEL_GROUPS = [
        ['', 'Все уровни'], ['error,critical,alert,emergency', 'Ошибки и выше'], ['warning', 'Предупреждения'], ['info,notice', 'Информация'], ['debug', 'Отладка'],
    ]
    const PERIODS = [['0', 'За всё время'], ['3600', 'Последний час'], ['86400', 'Сутки'], ['604800', 'Неделя']]

    const badge = level => M.badge(level, LEVELS[level] || 'grey')

    /** Параметры запроса страницы журнала. */
    function query(state, extra) {
        const p = new URLSearchParams()
        if (state.file) p.set('file', state.file)
        if (state.level) p.set('level', state.level)
        if (state.q) p.set('q', state.q)
        if (state.ip) p.set('ip', state.ip)
        if (state.period > 0) p.set('from', String(Math.floor(Date.now() / 1000) - state.period))
        p.set('limit', String(state.limit))
        Object.keys(extra || {}).forEach(k => { if (extra[k] != null) p.set(k, String(extra[k])) })
        return p.toString()
    }

    function detail(e) {
        let h = ''
        const x = e.exception
        if (x) {
            h += '<div style="margin-bottom:.6rem"><b>' + esc(x.class || 'Exception') + '</b>: ' + esc(x.message || '') +
                (x.file ? '<div class="mono muted">' + esc(x.file) + (x.line ? ':' + esc(x.line) : '') + '</div>' : '') + '</div>'
            if (x.trace) h += '<pre class="am-code" style="max-height:18rem">' + esc(x.trace) + '</pre>'
        }
        if (e.context) {
            const ctx = Object.assign({}, e.context)
            if (x) delete ctx.exception
            if (Object.keys(ctx).length) h += '<div class="am-ctx-title">Контекст</div><pre class="am-code" style="max-height:14rem">' + esc(JSON.stringify(ctx, null, 2)) + '</pre>'
        }
        if (e.message && e.message.indexOf('\n') !== -1) h = '<pre class="am-code" style="max-height:14rem">' + esc(e.message) + '</pre>' + h
        if (e.truncated) h += '<div class="muted">Запись обрезана: слишком длинная.</div>'
        return h || '<div class="muted">Дополнительных данных нет.</div>'
    }

    function boot(root, cfg) {
        const ws = global.AdminWorkspace.init(root)
        const state = { file: '', level: '', q: '', ip: '', period: 0, limit: cfg.pageSize, live: false, next: null, entries: [], files: [], open: new Set() }
        let timer = null
        let summaryLoaded = false

        const body = (tab, w) => ws.body(tab, w)
        const put = (tab, w, html, flush) => {
            const el = body(tab, w)
            if (!el) return
            el.classList.toggle('is-flush', !!flush)
            el.innerHTML = html
        }

        /* ---- журнал */

        function toolbar() {
            const files = state.files.map(f => '<option value="' + esc(f.name) + '"' + (f.name === state.file ? ' selected' : '') + '>' + esc(f.name) + ' · ' + fmt.bytes(f.size) + '</option>').join('')
            return '<div class="am-toolbar" style="padding:1rem 1.25rem 0;margin:0">' +
                '<select class="am-input" data-lg="file">' + (files || '<option value="">нет файлов</option>') + '</select>' +
                '<select class="am-input" data-lg="level">' + LEVEL_GROUPS.map(l => '<option value="' + esc(l[0]) + '"' + (l[0] === state.level ? ' selected' : '') + '>' + l[1] + '</option>').join('') + '</select>' +
                '<select class="am-input" data-lg="period">' + PERIODS.map(p => '<option value="' + p[0] + '"' + (parseInt(p[0], 10) === state.period ? ' selected' : '') + '>' + p[1] + '</option>').join('') + '</select>' +
                '<input class="am-input" data-lg="q" placeholder="Поиск по тексту" value="' + esc(state.q) + '" style="flex:1;min-width:10rem">' +
                '<input class="am-input" data-lg="ip" placeholder="IP-адрес" value="' + esc(state.ip) + '" style="width:9.5rem">' +
                '<label class="flex items-center gap-2 text-sm text-[#52606d]"><input type="checkbox" data-lg="live"' + (state.live ? ' checked' : '') + '> Следить</label>' +
                '</div>'
        }

        function rows() {
            if (!state.entries.length) return '<div class="am-empty">Записей не найдено</div>'
            return '<div style="margin-top:1rem"><table class="am-table am-log"><thead><tr><th>Время</th><th>Уровень</th><th>Сообщение</th><th>IP</th><th>Запрос</th></tr></thead><tbody>' +
                state.entries.map((e, i) => {
                    const open = state.open.has(e.offset)
                    const first = String(e.message || '').split('\n')[0]
                    return '<tr class="am-log-row' + (open ? ' is-open' : '') + '" data-i="' + i + '" tabindex="0">' +
                        '<td class="mono muted" style="white-space:nowrap">' + esc(e.ts) + '</td><td>' + badge(e.level) + '</td>' +
                        '<td class="am-log-msg">' + (e.exception ? '<span class="muted">' + esc((e.exception.class || '').split('\\').pop()) + '</span> ' : '') + esc(first) + '</td>' +
                        '<td class="mono">' + (e.ip ? '<a href="#" data-ip="' + esc(e.ip) + '" title="Показать записи этого IP">' + esc(e.ip) + '</a>' : '<span class="muted">—</span>') + '</td>' +
                        '<td class="mono muted">' + esc((e.method ? e.method + ' ' : '') + (e.path || '')) + '</td></tr>' +
                        (open ? '<tr class="am-log-detail"><td colspan="5">' + detail(e) + '</td></tr>' : '')
                }).join('') + '</tbody></table></div>' +
                (state.next ? '<div style="padding:1rem;text-align:center"><button type="button" class="ws-btn" data-lg-more><i class="fa-solid fa-angles-down"></i>Ещё записи</button></div>' : '<div class="am-empty">Это начало файла</div>')
        }

        function drawJournal() { put('journal', 'journal', toolbar() + '<div data-lg-rows>' + rows() + '</div>', true); restoreFocus() }

        let focusKey = null
        function restoreFocus() {
            if (!focusKey) return
            const el = root.querySelector('[data-lg="' + focusKey.k + '"]')
            if (el) { el.focus(); try { el.setSelectionRange(focusKey.p, focusKey.p) } catch (_) { /* не текстовое поле */ } }
        }

        function loadJournal(append) {
            const extra = append && state.next ? { before: state.next } : {}
            return M.api(cfg.data + '?' + query(state, extra)).then(j => {
                state.file = j.file || state.file
                state.next = j.next
                state.entries = append ? state.entries.concat(j.entries) : j.entries
                if (!append) state.open = new Set()
                drawJournal()
            }).catch(e => put('journal', 'journal', '<div class="ws-alert is-error" style="margin:1rem">' + esc(e.message) + '</div>'))
        }

        function loadFiles() {
            return M.api(cfg.files).then(j => {
                state.files = j.files
                if (!state.file && j.files.length) state.file = j.files[0].name
                put('files', 'files', M.table([
                    { title: 'Файл', html: true, get: f => '<b>' + esc(f.name) + '</b>', cls: 'mono' },
                    { title: 'Размер', align: 'right', get: f => fmt.bytes(f.size) },
                    { title: 'Изменён', get: f => fmt.time(f.mtime), cls: 'muted' },
                    { title: '', align: 'right', html: true, get: f => '<a class="ws-btn" href="' + cfg.download + '?file=' + encodeURIComponent(f.name) + '"><i class="fa-solid fa-download"></i>Скачать</a>' },
                ], j.files, { empty: 'В папке логов нет файлов .log' }), true)
            })
        }

        /* ---- сводка */

        function loadSummary() {
            return M.api(cfg.summary + (state.file ? '?file=' + encodeURIComponent(state.file) : '')).then(s => {
                summaryLoaded = true
                const order = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug']
                const present = order.filter(l => s.levels[l]).concat(Object.keys(s.levels).filter(l => order.indexOf(l) < 0))
                put('summary', 'levels', (s.partial ? '<div class="ws-alert is-info">Сводка по последним ' + fmt.bytes(s.bytes) + ' файла.</div>' : '') +
                    (present.length ? M.kpis(present.map(l => ({ label: l, value: fmt.num(s.levels[l], 0), tone: LEVELS[l] === 'bad' ? 'bad' : LEVELS[l] === 'warn' ? 'warn' : '' }))) : '<div class="am-empty">Записей нет</div>'))

                put('summary', 'timeline', M.line([{ name: 'Записей в час', color: C.blue, data: s.hours.map(h => h.n), area: true }],
                    { labels: s.hours.map(h => h.hours_ago ? h.hours_ago + ' ч назад' : 'этот час'), empty: 'За последние сутки записей нет' }))

                const bars = (rows, link) => rows.length ? M.bars(rows.map(r => ({ label: r.key, value: r.n }))) : '<div class="am-empty">Нет данных</div>'
                put('summary', 'ips', rows2(s.ips, true))
                put('summary', 'messages', bars(s.messages))
                put('summary', 'paths', bars(s.paths))
            }).catch(e => put('summary', 'levels', '<div class="ws-alert is-error">' + esc(e.message) + '</div>'))
        }

        /** IP-адреса: полосы со ссылками на журнал. */
        function rows2(list) {
            if (!list.length) return '<div class="am-empty">IP в записях не найдено. Адрес клиента пишется для ошибок HTTP-запросов.</div>'
            const max = Math.max.apply(null, list.map(r => r.n).concat([1]))
            return '<div class="am-bars">' + list.map(r => '<div class="am-bar"><span class="am-bar-l mono"><a href="#" data-ip="' + esc(r.key) + '">' + esc(r.key) + '</a></span><span class="am-bar-t"><b style="width:' + Math.max(1, r.n / max * 100) + '%;background:' + C.orange + '"></b></span><span class="am-bar-v">' + r.n + '</span></div>').join('') + '</div>'
        }

        /* ---- события */

        let debounce = null
        root.addEventListener('input', e => {
            const f = e.target.closest('[data-lg]')
            if (!f || (f.dataset.lg !== 'q' && f.dataset.lg !== 'ip')) return
            focusKey = { k: f.dataset.lg, p: f.selectionStart || 0 }
            state[f.dataset.lg] = f.value.trim()
            clearTimeout(debounce)
            debounce = setTimeout(() => loadJournal(false), 350)
        })

        root.addEventListener('change', e => {
            const f = e.target.closest('[data-lg]')
            if (!f) return
            const k = f.dataset.lg
            focusKey = null
            if (k === 'live') { state.live = f.checked; schedule(); return }
            if (k === 'period') state.period = parseInt(f.value, 10) || 0
            else if (k === 'q' || k === 'ip') return
            else state[k] = f.value
            if (k === 'file') { summaryLoaded = false; if (ws.active() === 'summary') loadSummary() }
            loadJournal(false)
        })

        root.addEventListener('click', e => {
            const ipLink = e.target.closest('[data-ip]')
            if (ipLink) { e.preventDefault(); state.ip = ipLink.dataset.ip; ws.select('journal'); loadJournal(false); return }
            if (e.target.closest('[data-lg-more]')) { loadJournal(true); return }
            const row = e.target.closest('.am-log-row')
            if (row) {
                const entry = state.entries[parseInt(row.dataset.i, 10)]
                if (!entry) return
                state.open.has(entry.offset) ? state.open.delete(entry.offset) : state.open.add(entry.offset)
                drawJournal()
            }
        })

        root.addEventListener('keydown', e => {
            if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('am-log-row')) { e.preventDefault(); e.target.click() }
        })

        function schedule() {
            clearInterval(timer)
            if (state.live) timer = setInterval(() => { if (!document.hidden && ws.active() === 'journal') loadJournal(false) }, 3000)
        }

        root.addEventListener('ws:tab', e => {
            if (e.detail.id === 'summary' && !summaryLoaded) loadSummary()
        })

        loadFiles().then(() => loadJournal(false))
    }

    const api = { boot, query, detail }
    if (typeof module !== 'undefined' && module.exports) module.exports = api
    global.AdminLogs = api
})(typeof window !== 'undefined' ? window : globalThis)
