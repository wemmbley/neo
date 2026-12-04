/*
 * AdminMon: общие помощники страниц раздела «Мониторинг» (форматирование, SVG-графики, таблицы, плитки, запросы).
 * Никаких зависимостей. Всё, что рисуется, принимает данные и возвращает HTML-строку: JS плагина кладёт её в виджет.
 * Цвета и скругления совпадают с каркасом Admin (admin-card, #2d7ff9).
 */
(function (global) {
    'use strict'

    const COLORS = { blue: '#2d7ff9', green: '#16a34a', orange: '#f59e0b', red: '#dc2626', purple: '#7c3aed', grey: '#8795a8', teal: '#0d9488' }

    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))

    /* ---------------------------------------------------------------- форматирование */

    const fmt = {
        num(n, digits) {
            if (n == null || isNaN(n)) return '—'
            const d = digits == null ? (Math.abs(n) >= 100 ? 0 : 1) : digits
            return Number(n).toLocaleString('ru-RU', { maximumFractionDigits: d, minimumFractionDigits: 0 })
        },
        bytes(n) {
            if (n == null || isNaN(n)) return '—'
            const u = ['Б', 'КБ', 'МБ', 'ГБ', 'ТБ']
            let i = 0
            let v = Number(n)
            while (v >= 1024 && i < u.length - 1) { v /= 1024; i++ }
            return (v >= 100 || i === 0 ? Math.round(v) : v.toFixed(1)) + ' ' + u[i]
        },
        ms(n) {
            if (n == null || isNaN(n)) return '—'
            if (n >= 1000) return (n / 1000).toFixed(n >= 10000 ? 0 : 1) + ' с'
            return (n >= 100 ? Math.round(n) : Number(n).toFixed(n >= 10 ? 1 : 2)) + ' мс'
        },
        pct(n) { return n == null || isNaN(n) ? '—' : Math.round(n) + '%' },
        dur(sec) {
            if (sec == null || isNaN(sec)) return '—'
            sec = Math.floor(sec)
            const d = Math.floor(sec / 86400), h = Math.floor(sec % 86400 / 3600), m = Math.floor(sec % 3600 / 60), s = sec % 60
            if (d) return d + 'д ' + h + 'ч'
            if (h) return h + 'ч ' + m + 'м'
            if (m) return m + 'м ' + s + 'с'
            return s + 'с'
        },
        ago(ts, now) {
            if (!ts) return '—'
            const diff = Math.max(0, Math.floor((now || Date.now() / 1000) - ts))
            return diff < 5 ? 'только что' : fmt.dur(diff) + ' назад'
        },
        time(ts) {
            if (!ts) return '—'
            const d = new Date(ts * 1000)
            const p = n => String(n).padStart(2, '0')
            return p(d.getDate()) + '.' + p(d.getMonth() + 1) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds())
        },
    }

    /** Красивый верх шкалы: 1, 2, 5 × 10^n. */
    function niceMax(v) {
        if (!(v > 0)) return 1
        const pow = Math.pow(10, Math.floor(Math.log10(v)))
        const f = v / pow
        return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10) * pow
    }

    /** Точки ряда -> атрибут d для path (линия), пропуская null. */
    function linePath(data, w, h, max) {
        let d = ''
        let pen = false
        const n = data.length
        data.forEach((v, i) => {
            if (v == null || isNaN(v)) { pen = false; return }
            const x = n <= 1 ? 0 : i * w / (n - 1)
            const y = h - Math.min(1, v / max) * h
            d += (pen ? 'L' : 'M') + x.toFixed(1) + ' ' + y.toFixed(1)
            pen = true
        })
        return d
    }

    /* ---------------------------------------------------------------- графики */

    /**
     * Линейный график. series: [{name, color, data: [число|null], area?: bool}], opts: {unit, max, format, height, labels}.
     * Подсказка по наведению: подключается через AdminMon.hover(root) (делегирование, один раз на страницу).
     */
    function line(series, opts) {
        opts = opts || {}
        const W = 600, H = opts.height || 150
        const all = [].concat.apply([], series.map(s => s.data.filter(v => v != null && !isNaN(v))))
        const max = opts.max || niceMax(Math.max.apply(null, all.concat([0])))
        const format = opts.format || (v => fmt.num(v))
        const n = Math.max.apply(null, series.map(s => s.data.length).concat([0]))

        if (!all.length) return '<div class="am-empty">' + esc(opts.empty || 'Нет данных') + '</div>'

        let svg = '<svg class="am-chart" viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none" role="img">'
        for (let i = 0; i <= 4; i++) {
            const y = (H - i * H / 4).toFixed(1)
            svg += '<line x1="0" x2="' + W + '" y1="' + y + '" y2="' + y + '" stroke="#eef1f6" stroke-width="1" vector-effect="non-scaling-stroke"/>'
        }
        series.forEach(s => {
            const d = linePath(s.data, W, H, max)
            if (!d) return
            if (s.area) svg += '<path d="' + d + 'L' + W + ' ' + H + 'L0 ' + H + 'Z" fill="' + s.color + '" opacity=".08"/>'
            svg += '<path d="' + d + '" fill="none" stroke="' + s.color + '" stroke-width="1.8" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>'
        })
        svg += '</svg>'

        const legend = series.length > 1 || opts.legend
            ? '<div class="am-legend">' + series.map(s => '<span><i style="background:' + s.color + '"></i>' + esc(s.name) + '</span>').join('') + '</div>' : ''
        const scale = '<div class="am-scale"><span>' + esc(format(max)) + (opts.unit ? ' ' + esc(opts.unit) : '') + '</span><span>0</span></div>'
        const payload = esc(JSON.stringify({ n, labels: opts.labels || null, unit: opts.unit || '', series: series.map(s => ({ name: s.name, color: s.color, data: s.data.map(v => v == null ? null : Math.round(v * 100) / 100) })) }))

        return '<div class="am-chart-wrap" data-chart="' + payload + '">' + scale + svg + '<div class="am-tip" hidden></div></div>' + legend
    }

    /** Одна подсказка на страницу: ловит движение мыши над графиками. */
    function hover(root) {
        root.addEventListener('mousemove', e => {
            const wrap = e.target.closest && e.target.closest('[data-chart]')
            if (!wrap) return
            let cfg
            try { cfg = JSON.parse(wrap.dataset.chart) } catch (_) { return }
            const box = wrap.getBoundingClientRect()
            const rel = Math.min(1, Math.max(0, (e.clientX - box.left) / box.width))
            const i = Math.round(rel * Math.max(1, cfg.n - 1))
            const tip = wrap.querySelector('.am-tip')
            const rows = cfg.series.map(s => '<div><i style="background:' + s.color + '"></i>' + esc(s.name) + ': <b>' + (s.data[i] == null ? '—' : fmt.num(s.data[i])) + (cfg.unit ? ' ' + esc(cfg.unit) : '') + '</b></div>').join('')
            tip.innerHTML = (cfg.labels && cfg.labels[i] ? '<div class="am-tip-t">' + esc(cfg.labels[i]) + '</div>' : '') + rows
            tip.hidden = false
            tip.style.left = Math.min(box.width - 150, Math.max(0, e.clientX - box.left + 12)) + 'px'
        })
        root.addEventListener('mouseleave', () => root.querySelectorAll('.am-tip').forEach(t => { t.hidden = true }), true)
    }

    /** Горизонтальные полосы: items [{label, value, max?, color?, text?}]. */
    function bars(items, opts) {
        opts = opts || {}
        if (!items.length) return '<div class="am-empty">' + esc(opts.empty || 'Нет данных') + '</div>'
        const max = opts.max || Math.max.apply(null, items.map(i => i.value).concat([1]))
        return '<div class="am-bars">' + items.map(i =>
            '<div class="am-bar"><span class="am-bar-l" title="' + esc(i.label) + '">' + esc(i.label) + '</span>' +
            '<span class="am-bar-t"><b style="width:' + Math.max(1, Math.min(100, i.value / (i.max || max) * 100)).toFixed(1) + '%;background:' + (i.color || COLORS.blue) + '"></b></span>' +
            '<span class="am-bar-v">' + esc(i.text != null ? i.text : fmt.num(i.value)) + '</span></div>').join('') + '</div>'
    }

    /* ---------------------------------------------------------------- плитки и таблицы */

    /** Плитки показателей: [{label, value, sub?, tone?: ok|warn|bad}]. */
    function kpis(items) {
        return '<div class="am-kpis">' + items.map(i =>
            '<div class="am-kpi' + (i.tone ? ' is-' + i.tone : '') + '"><div class="am-kpi-l">' + esc(i.label) + '</div><div class="am-kpi-v">' + esc(i.value) + '</div>' +
            (i.sub ? '<div class="am-kpi-s">' + esc(i.sub) + '</div>' : '') + '</div>').join('') + '</div>'
    }

    /**
     * Таблица. cols: [{title, key|get(row), align?: 'right', html?: bool, cls?: string|fn}]. Значения экранируются, кроме html: true.
     */
    function table(cols, rows, opts) {
        opts = opts || {}
        if (!rows.length) return '<div class="am-empty">' + esc(opts.empty || 'Нет данных') + '</div>'
        const head = cols.map(c => '<th class="' + (c.align === 'right' ? 'r' : '') + '">' + esc(c.title) + '</th>').join('')
        const body = rows.map(r => '<tr' + (opts.rowClass ? ' class="' + esc(opts.rowClass(r)) + '"' : '') + (opts.rowAttr ? ' ' + opts.rowAttr(r) : '') + '>' + cols.map(c => {
            const raw = c.get ? c.get(r) : r[c.key]
            const cls = (c.align === 'right' ? 'r ' : '') + (typeof c.cls === 'function' ? c.cls(r) : (c.cls || ''))
            return '<td class="' + esc(cls) + '">' + (c.html ? (raw == null ? '' : raw) : esc(raw == null ? '—' : raw)) + '</td>'
        }).join('') + '</tr>').join('')
        return '<div class="am-table-wrap"><table class="am-table"><thead><tr>' + head + '</tr></thead><tbody>' + body + '</tbody></table></div>'
    }

    const badge = (text, tone) => '<span class="am-badge is-' + (tone || 'grey') + '">' + esc(text) + '</span>'

    /* ---------------------------------------------------------------- запросы */

    const csrf = () => (document.querySelector('meta[name=csrf-token]') || {}).content || ''

    /** JSON-запрос в админку. Бросает Error с сообщением сервера. */
    function api(url, options) {
        options = options || {}
        const init = { method: options.method || 'GET', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() } }
        if (options.body !== undefined) { init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(options.body) }
        return fetch(url, init).then(r => r.json().catch(() => ({})).then(j => {
            if (!r.ok) throw new Error(j.message || ('HTTP ' + r.status))
            return j
        }))
    }

    /** Опрос раз в sec секунд, пока вкладка браузера видима. Возвращает {stop, now}. */
    function poll(fn, sec) {
        let timer = null
        let stopped = false
        const tick = () => {
            if (stopped) return
            if (document.hidden) { timer = setTimeout(tick, 1000); return }
            Promise.resolve().then(fn).catch(() => {}).then(() => { if (!stopped) timer = setTimeout(tick, sec * 1000) })
        }
        tick()
        return { stop() { stopped = true; clearTimeout(timer) }, now: () => { clearTimeout(timer); tick() } }
    }

    const api_ = { COLORS, esc, fmt, niceMax, linePath, line, hover, bars, kpis, table, badge, api, poll }
    if (typeof module !== 'undefined' && module.exports) module.exports = api_
    global.AdminMon = api_
})(typeof window !== 'undefined' ? window : globalThis)
