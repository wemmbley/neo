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

    /* ------------------------------------------------------------------ исключение как в Sentry */

    const PHP_KW = new Set('abstract and array as break callable case catch class clone const continue declare default do echo else elseif empty enum extends final finally fn for foreach function global if implements include include_once instanceof interface isset list match namespace new null or print private protected public readonly require require_once return self parent static switch throw trait true false try unset use var while xor yield'.split(' '))
    const PHP_TOKEN = /(\/\/[^\n]*|#(?!\[)[^\n]*|\/\*[\s\S]*?(?:\*\/|$))|(#\[[^\]\n]*\]?)|('(?:[^'\\]|\\.)*'?|"(?:[^"\\]|\\.)*"?)|(\$[A-Za-z_]\w*)|(\b\d[\d_]*(?:\.\d+)?\b)|(<\?php|\?>)|(->|::)([A-Za-z_]\w*)(\s*\()?|([A-Za-z_\\][\w\\]*)|([\s\S])/g

    /** Подсветка строки PHP в палитре Darcula (классы lg-k, lg-s ... в Shell.blade.php). */
    function phpHtml(text) {
        let out = '', prev = ''
        text.replace(PHP_TOKEN, (m, com, attr, str, vr, nm, tag, arrow, member, call, id, other) => {
            if (com) out += '<i class="lg-c">' + esc(com) + '</i>'
            else if (attr) out += '<i class="lg-a">' + esc(attr) + '</i>'
            else if (str) out += '<i class="lg-s">' + esc(str) + '</i>'
            else if (vr) out += '<i class="lg-v">' + esc(vr) + '</i>'
            else if (nm) out += '<i class="lg-d">' + esc(nm) + '</i>'
            else if (tag) out += '<i class="lg-k">' + esc(tag) + '</i>'
            else if (arrow) out += esc(arrow) + (call ? esc(member) + esc(call) : '<i class="lg-v">' + esc(member) + '</i>')
            else if (id) out += prev === 'function' ? '<i class="lg-f">' + esc(id) + '</i>' : PHP_KW.has(id) ? '<i class="lg-k">' + esc(id) + '</i>' : esc(id)
            else out += esc(other)
            if (id) prev = id
            else if (other && /\S/.test(other)) prev = ''
            return m
        })
        return out
    }

    /** Трасса Throwable::getTraceAsString() -> кадры. #0 — место броска. */
    function parseTrace(text) {
        const frames = []
        String(text || '').split('\n').forEach(raw => {
            const l = raw.replace(/\r$/, '')
            let m = /^#(\d+) (.*?)\((\d+)\): (.*)$/.exec(l)
            if (m) { frames.push({ n: +m[1], file: m[2], line: +m[3], call: m[4] }); return }
            m = /^#(\d+) \[internal function\]: (.*)$/.exec(l)
            if (m) { frames.push({ n: +m[1], file: '', line: 0, call: m[2] }); return }
            m = /^#(\d+) (\{main\})\s*$/.exec(l)
            if (m) { frames.push({ n: +m[1], file: '', line: 0, call: m[2] }); return }
            if (l.trim() && frames.length) frames[frames.length - 1].call += ' ' + l.trim()
        })
        frames.forEach(f => {
            f.origin = !f.file ? 'internal' : /[\\/]vendor[\\/]/.test(f.file) ? 'vendor' : /[\\/]neo[\\/]/.test(f.file) ? 'framework' : 'app'
            f.rel = shortPath(f.file)
        })
        return frames
    }

    /** Путь от корня проекта: с первой папки neo, modules, app, src или public. */
    function shortPath(file) {
        if (!file) return ''
        const m = /[\\/](neo|modules|app|src|public|vendor)[\\/]/.exec(file)
        const rel = m ? file.slice(m.index + 1) : file.split(/[\\/]/).slice(-3).join('/')
        return rel.replace(/\\/g, '/')
    }

    /** «Класс->метод(аргументы)» -> части для вывода. */
    function splitCall(call) {
        const m = /^(.*?)(->|::)([A-Za-z_]\w*)\((.*)\)$/.exec(call)
        if (m) return { cls: m[1], type: m[2], fn: m[3], args: m[4] }
        const f = /^([A-Za-z_\\][\w\\]*)\((.*)\)$/.exec(call)
        return f ? { cls: '', type: '', fn: f[1], args: f[2] } : { cls: '', type: '', fn: call, args: '' }
    }

    function callHtml(f) {
        const c = splitCall(f.call)
        const i = c.cls.lastIndexOf('\\')
        return (c.cls ? '<span class="lg-ns">' + esc(c.cls.slice(0, i + 1)) + '</span>' + esc(c.cls.slice(i + 1)) + esc(c.type) : '') +
            '<b>' + esc(c.fn) + '</b>' + (c.args ? '<span class="lg-args">(' + esc(c.args.length > 140 ? c.args.slice(0, 140) + '…' : c.args) + ')</span>' : '()')
    }

    function frameKey(e, f) { return e.offset + ':' + f.n }

    function codeHtml(src) {
        if (!src) return '<div class="lg-code is-loading">Загрузка исходника…</div>'
        if (src.error) return '<div class="lg-code is-error">' + esc(src.error) + '</div>'
        return '<div class="lg-code">' + src.lines.map((t, i) => {
            const n = src.start + i
            return '<div class="lg-ln' + (n === src.line ? ' is-hit' : '') + '"><u>' + n + '</u><code>' + (phpHtml(t) || ' ') + '</code></div>'
        }).join('') + '</div>'
    }

    function frameHtml(e, f, ui) {
        const key = frameKey(e, f)
        const open = ui.open.has(key)
        const canOpen = !!f.file && f.line > 0
        const name = f.file ? esc(f.rel.slice(0, f.rel.lastIndexOf('/') + 1)) + '<b>' + esc(f.rel.slice(f.rel.lastIndexOf('/') + 1)) + '</b>' + ':' + f.line : '<span class="muted">[внутренний вызов PHP]</span>'
        return '<div class="lg-fr is-' + f.origin + (open ? ' is-open' : '') + '">' +
            '<div class="lg-fr-h"' + (canOpen ? ' data-lg-frame="' + esc(f.n) + '" tabindex="0" role="button"' : '') + '>' +
            '<span class="lg-no">' + f.n + '</span>' +
            '<span class="lg-fr-b"><span class="lg-fr-p">' + name + '</span><span class="lg-fr-c">' + callHtml(f) + '</span></span>' +
            (f.origin === 'app' ? '<span class="lg-badge">ваш код</span>' : '') +
            (canOpen ? '<i class="fa-solid fa-chevron-' + (open ? 'up' : 'down') + ' lg-chev"></i>' : '') + '</div>' +
            (open ? codeHtml(ui.src[key]) : '') + '</div>'
    }

    /** Кадры: кадр #0 и код приложения всегда видны, подряд идущие кадры фреймворка/vendor схлопнуты в одну строку. */
    function framesHtml(e, frames, ui) {
        const all = ui.all.has(e.offset)
        let html = '', hidden = []
        const flush = () => {
            if (!hidden.length) return
            html += '<button type="button" class="lg-fold" data-lg-fold="' + hidden[0].n + '"><i class="fa-solid fa-angles-down"></i>Ещё ' + hidden.length + ' ' + plural(hidden.length, 'кадр', 'кадра', 'кадров') + ' фреймворка и библиотек</button>'
            hidden = []
        }
        frames.forEach((f, i) => {
            const show = all || i === 0 || f.origin === 'app' || ui.open.has(frameKey(e, f))
            if (show) { flush(); html += frameHtml(e, f, ui) } else hidden.push(f)
        })
        flush()
        return html
    }

    function plural(n, a, b, c) { const m = n % 100, k = n % 10; return m > 10 && m < 15 ? c : k === 1 ? a : k > 1 && k < 5 ? b : c }

    /** Цветной «сырой» вид: то, что записано в логе, но с подсветкой. */
    function rawTrace(text) {
        const ARG = /('(?:[^'\\]|\\.)*'?|\bArray\b|\bObject\([^)]*\)|\bNULL\b|\btrue\b|\bfalse\b|\b\d+\b)/g
        return String(text || '').split('\n').map(l => {
            const m = /^(#\d+) (.*?)\((\d+)\): (.*)$/.exec(l) || /^(#\d+) (\[internal function\])(): (.*)$/.exec(l)
            if (!m) return esc(l)
            const rest = m[4].split(ARG).map((part, i) => i % 2 ? '<i class="' + (part[0] === "'" ? 'lg-s' : /^\d/.test(part) || /^(NULL|true|false)$/.test(part) ? 'lg-d' : 'lg-v') + '">' + esc(part) + '</i>' : esc(part)).join('')
            return '<i class="lg-dim">' + esc(m[1]) + '</i> <i class="lg-path">' + esc(m[2]) + '</i>' + (m[3] ? '<i class="lg-dim">(</i><i class="lg-d">' + m[3] + '</i><i class="lg-dim">)</i>' : '') + '<i class="lg-dim">:</i> ' + rest
        }).join('\n')
    }

    function rawJson(value) {
        return esc(JSON.stringify(value, null, 2)).replace(/(&quot;(?:[^&]|&(?!quot;))*?&quot;)(\s*:)?|\b(-?\d+(?:\.\d+)?)\b|\b(true|false|null)\b/g,
            (m, str, colon, num, kw) => str ? (colon ? '<i class="lg-v">' + str + '</i>' + colon : '<i class="lg-s">' + str + '</i>') : num ? '<i class="lg-d">' + num + '</i>' : '<i class="lg-k">' + kw + '</i>')
    }

    /** Текст записи для ИИ: исключение, запрос и вся трасса. */
    function entryText(e) {
        const x = e.exception || {}, frames = parseTrace(x.trace)
        const out = ['# Log entry', '', '- Time: ' + e.ts, '- Level: ' + e.level, '- Message: ' + String(e.message || '').split('\n')[0]]
        if (e.ip) out.push('- IP: ' + e.ip)
        if (e.method || e.path) out.push('- Request: ' + (e.method || '') + ' ' + (e.path || ''))
        if (x.class) out.push('', '## Exception', '', '- Class: ' + x.class, '- Message: ' + (x.message || ''), '- Thrown at: ' + (x.file || '') + (x.line ? ':' + x.line : ''), '- Code: ' + (x.code == null ? '' : x.code))
        if (frames.length) out.push('', '## Stack trace (#0 is the throw site; origin: app / framework / vendor / internal)', '', '```', frames.map(f => '#' + f.n + ' ' + f.call + '\n    at ' + (f.file ? f.rel + ':' + f.line : '[internal]') + '  [' + f.origin + ']').join('\n'), '```')
        const ctx = Object.assign({}, e.context || {}); delete ctx.exception
        if (Object.keys(ctx).length) out.push('', '## Context', '', '```json', JSON.stringify(ctx, null, 2), '```')
        return out.join('\n')
    }

    function detail(e, ui) {
        ui = ui || { view: 'trace', open: new Set(), src: {}, all: new Set() }
        const x = e.exception
        const ctx = Object.assign({}, e.context || {})
        if (x) delete ctx.exception
        const frames = x ? parseTrace(x.trace) : []
        const raw = ui.view === 'raw'

        let h = '<div class="lg-d" data-lg-detail="' + esc(e.offset) + '">'
        h += '<div class="lg-bar">' +
            (x ? '<div class="lg-seg"><button type="button" data-lg-view="trace" class="' + (!raw ? 'is-on' : '') + '">Трасса</button><button type="button" data-lg-view="raw" class="' + (raw ? 'is-on' : '') + '">Raw</button></div>' : '') +
            '<span class="lg-grow"></span>' +
            '<button type="button" class="ws-btn" data-lg-copy title="Скопировать запись целиком в виде текста для ИИ"><i class="fa-regular fa-copy"></i>Копировать</button></div>'

        if (x && !raw) {
            const cls = String(x.class || 'Exception'), i = cls.lastIndexOf('\\')
            h += '<div class="lg-head"><div class="lg-exc"><span class="lg-ns">' + esc(cls.slice(0, i + 1)) + '</span><b>' + esc(cls.slice(i + 1)) + '</b></div>' +
                '<div class="lg-msg">' + esc(x.message || '') + '</div>' +
                (x.file ? '<div class="lg-where">' + esc(shortPath(x.file)) + (x.line ? ':' + esc(x.line) : '') + '</div>' : '') + '</div>'
            h += '<div class="lg-sec">Стек вызовов <small>последний вызов сверху, ' + frames.length + ' ' + plural(frames.length, 'кадр', 'кадра', 'кадров') + '</small></div>'
            h += frames.length ? '<div class="lg-frames">' + framesHtml(e, frames, ui) + '</div>' : '<div class="muted">Трасса пуста.</div>'

            const rq = [['Время', e.ts], ['Уровень', e.level], ['Метод', e.method], ['Путь', e.path], ['IP', e.ip], ['User-Agent', ctx.user_agent]].filter(r => r[1])
            if (rq.length) h += '<div class="lg-sec">Запрос <small>контекст, с которым упала ошибка</small></div><dl class="lg-kv">' + rq.map(r => '<dt>' + esc(r[0]) + '</dt><dd>' + esc(r[1]) + '</dd>').join('') + '</dl>'
            ;['ip', 'method', 'path', 'user_agent'].forEach(k => delete ctx[k])
        }

        if (raw) {
            h += '<div class="lg-sec">Запись</div><pre class="lg-raw">' + esc('[' + e.ts + '] ' + e.level + ': ') + esc(e.message || '') + '</pre>'
            if (x) h += '<div class="lg-sec">Трасса</div><pre class="lg-raw">' + rawTrace(x.trace) + '</pre>'
            const full = Object.assign({}, e.context || {})
            if (Object.keys(full).length) h += '<div class="lg-sec">Контекст (JSON)</div><pre class="lg-raw">' + rawJson(full) + '</pre>'
        } else {
            if (e.message && e.message.indexOf('\n') !== -1 && !x) h += '<pre class="lg-raw">' + esc(e.message) + '</pre>'
            if (Object.keys(ctx).length) h += '<div class="lg-sec">Контекст</div><pre class="lg-raw">' + rawJson(ctx) + '</pre>'
        }
        if (e.truncated) h += '<div class="muted" style="margin-top:.6rem">Запись обрезана: слишком длинная.</div>'
        return h + '</div>'
    }

    function boot(root, cfg) {
        const ws = global.AdminWorkspace.init(root)
        const state = { file: '', level: '', q: '', ip: '', period: 0, limit: cfg.pageSize, live: false, next: null, entries: [], files: [], open: new Set(), ui: { view: 'trace', open: new Set(), src: {}, all: new Set() } }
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
                        (open ? '<tr class="am-log-detail"><td colspan="5">' + detail(e, state.ui) + '</td></tr>' : '')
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

        function redrawDetail(box) {
            const entry = state.entries.find(en => String(en.offset) === box.dataset.lgDetail)
            if (entry) box.outerHTML = detail(entry, state.ui)
        }

        function loadSource(entry, frame) {
            const key = frameKey(entry, frame)
            if (state.ui.src[key]) return
            M.api(cfg.source + '?file=' + encodeURIComponent(frame.file) + '&line=' + frame.line)
                .then(j => { state.ui.src[key] = j })
                .catch(err => { state.ui.src[key] = { error: err.message || 'Исходник недоступен на этом сервере.' } })
                .then(() => { const box = root.querySelector('[data-lg-detail="' + entry.offset + '"]'); box && redrawDetail(box) })
        }

        root.addEventListener('click', e => {
            const box = e.target.closest('[data-lg-detail]')
            if (box) {
                const entry = state.entries.find(en => String(en.offset) === box.dataset.lgDetail)
                const view = e.target.closest('[data-lg-view]')
                const fr = e.target.closest('[data-lg-frame]')
                const fold = e.target.closest('[data-lg-fold]')
                const cp = e.target.closest('[data-lg-copy]')
                if (!entry) return
                if (view) { state.ui.view = view.dataset.lgView; redrawDetail(box) } else if (fold) { state.ui.all.add(entry.offset); redrawDetail(box) } else if (cp) {
                    const text = entryText(entry)
                    const ok = () => { cp.innerHTML = '<i class="fa-solid fa-check"></i>Скопировано'; setTimeout(() => { cp.innerHTML = '<i class="fa-regular fa-copy"></i>Копировать' }, 1400) }
                    global.NeoProfileExport ? global.NeoProfileExport.copy(text).then(r => r && ok()) : (navigator.clipboard && navigator.clipboard.writeText(text).then(ok))
                } else if (fr) {
                    const frame = parseTrace((entry.exception || {}).trace).find(f => String(f.n) === fr.dataset.lgFrame)
                    if (frame) {
                        const key = frameKey(entry, frame)
                        state.ui.open.has(key) ? state.ui.open.delete(key) : (state.ui.open.add(key), loadSource(entry, frame))
                        redrawDetail(box)
                    }
                }
                return
            }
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
            if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && (e.target.classList.contains('am-log-row') || e.target.classList.contains('lg-fr-h'))) { e.preventDefault(); e.target.click() }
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

    const api = { boot, query, detail, parseTrace, splitCall, shortPath, entryText }
    if (typeof module !== 'undefined' && module.exports) module.exports = api
    global.AdminLogs = api
})(typeof window !== 'undefined' ? window : globalThis)
