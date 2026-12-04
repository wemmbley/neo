/*
 * Мониторинг → Производительность. Данные: GET <data> (прокси к демону serve:monitor), раз в poll секунд.
 * Ряд для графиков запрашивается целиком только при открытии и раз в 30 секунд; между ними к нему дописывается
 * последняя точка из снимка, поэтому обычный опрос лёгкий (один снимок без истории).
 */
(function (global) {
    'use strict'

    const M = global.AdminMon
    const { fmt, esc, COLORS: C } = M

    const tone = (v, warn, bad) => v == null ? '' : v >= bad ? 'bad' : v >= warn ? 'warn' : 'ok'

    /** Добавляет в ряд новые точки из снимка (по метке времени), держит окно в minutes минут. */
    function pushPoint(series, point, minutes) {
        if (!point) return series
        const key = p => p.t != null ? p.t : JSON.stringify(p)
        const last = series.length ? series[series.length - 1] : null
        if (!last || key(last) !== key(point)) series.push(point)
        const max = minutes * 60
        return series.length > max ? series.slice(series.length - max) : series
    }

    function boot(root, cfg) {
        const ws = global.AdminWorkspace.init(root)
        const notice = root.querySelector('[data-perf-notice]')
        const main = root.querySelector('[data-ws-main]')
        const select = root.querySelector('[data-perf-window]')
        let minutes = cfg.window
        let series = []
        let seriesAt = 0
        let snap = null
        let failed = false

        M.hover(root)

        const body = (tab, w) => ws.body(tab, w)
        const put = (tab, w, html, flush) => {
            const el = body(tab, w)
            if (!el) return
            el.classList.toggle('is-flush', !!flush)
            el.innerHTML = html
        }

        const col = key => series.map(p => p[key] == null ? null : p[key])
        const labels = () => series.map(p => p.t ? fmt.time(p.t) : '')

        let strikes = 0

        /**
         * Неудачный опрос. Страница заменяется ошибкой не сразу: демон однопоточный и может ответить с задержкой
         * (на Windows он ещё и раз в секунду ждёт PowerShell), поэтому разовый сбой не должен стирать интерфейс.
         * Ошибка показывается после cfg.tolerance неудач подряд, а если данных ещё нет, то сразу.
         */
        function fail(message, detail) {
            strikes++
            if (snap && strikes < (cfg.tolerance || 3)) return
            failed = true
            notice.querySelector('[data-perf-message]').textContent = message
            const d = notice.querySelector('[data-perf-detail]')
            if (d) d.textContent = detail || ''
            notice.hidden = false
            main.hidden = true
        }

        function recover() {
            strikes = 0
            if (!failed) return
            failed = false
            notice.hidden = true
            main.hidden = false
        }

        function draw() {
            if (!snap) return
            const s = snap
            const sys = s.system || {}
            const pt = s.point || {}
            const mem = sys.mem && sys.mem.total ? sys.mem.used / sys.mem.total * 100 : null

            put('overview', 'kpi', M.kpis([
                { label: 'RPS', value: fmt.num(s.rps), sub: 'ср. 10 с: ' + fmt.num(s.rps10) },
                { label: 'SQL/с', value: fmt.num(s.qps10), sub: 'ср. 10 с' },
                { label: 'p95', value: fmt.ms(pt.p95), sub: 'p99: ' + fmt.ms(pt.p99), tone: tone(pt.p95, 100, 500) },
                { label: '5xx/с', value: fmt.num(pt.err || 0), tone: pt.err > 0 ? 'bad' : 'ok' },
                { label: 'CPU', value: sys.cpu == null ? 'н/д' : fmt.pct(sys.cpu), sub: sys.load ? 'load ' + sys.load.join(' / ') : esc(sys.probe || ''), tone: tone(sys.cpu, 70, 90) },
                { label: 'Память', value: mem == null ? 'н/д' : fmt.pct(mem), sub: sys.mem ? fmt.bytes(sys.mem.used) + ' из ' + fmt.bytes(sys.mem.total) : '', tone: tone(mem, 80, 92) },
                { label: 'Воркеры', value: String((s.workers || []).length), sub: s.mode || '' },
                { label: 'Аптайм', value: fmt.dur(s.uptime), sub: 'пакетов: ' + fmt.num((s.counters || {}).packets || 0) },
            ]))

            put('overview', 'rps', M.line([
                { name: 'RPS', color: C.blue, data: col('rps'), area: true },
                { name: 'SQL/с', color: C.purple, data: col('qps') },
                { name: '5xx', color: C.red, data: col('err') },
            ], { labels: labels() }))

            put('overview', 'latency', M.line([
                { name: 'p50', color: C.green, data: col('p50') },
                { name: 'p95', color: C.orange, data: col('p95') },
                { name: 'p99', color: C.red, data: col('p99') },
            ], { unit: 'мс', labels: labels() }))

            put('overview', 'system', M.line([
                { name: 'CPU %', color: C.blue, data: col('cpu'), area: true },
                { name: 'Память %', color: C.teal, data: col('mem') },
            ], { max: 100, unit: '%', labels: labels(), empty: 'Источник системных метрик недоступен' }))

            const cores = sys.cores || []
            put('overview', 'cores', cores.length
                ? '<div class="am-cores">' + cores.map((v, i) => '<div class="am-core">#' + i + ' ' + Math.round(v) + '%<div><b style="height:' + Math.min(100, v) + '%"></b></div></div>').join('') + '</div>'
                : '<div class="am-empty">Нет данных по ядрам</div>')

            put('routes', 'routes', M.table([
                { title: 'Маршрут', key: 'route', cls: 'mono' },
                { title: 'RPS', key: 'rps', align: 'right', get: r => fmt.num(r.rps) },
                { title: 'p50', align: 'right', get: r => fmt.ms(r.p50) },
                { title: 'p95', align: 'right', get: r => fmt.ms(r.p95) },
                { title: 'p99', align: 'right', get: r => fmt.ms(r.p99) },
                { title: 'max', align: 'right', get: r => fmt.ms(r.max) },
                { title: '5xx', align: 'right', html: true, get: r => r.err > 0 ? M.badge(r.err + '%', 'bad') : '<span class="muted">0</span>' },
                { title: 'SQL/запрос', align: 'right', get: r => fmt.num(r.qpr) },
                { title: 'Где время', html: true, get: r => split(r) },
                { title: 'Подсказки', html: true, get: r => (r.hints || []).map(h => M.badge(typeof h === 'string' ? h : (h.text || h.message || ''), 'warn')).join(' ') },
            ], (s.routes || [])), true)

            put('workers', 'workers', M.table([
                { title: 'PID', key: 'pid' },
                { title: 'Тип', html: true, get: w => M.badge(w.kind || '—', 'blue') },
                { title: 'Запросов', align: 'right', get: w => fmt.num(w.reqs) },
                { title: 'Корутин', align: 'right', get: w => fmt.num(w.coroutines) },
                { title: 'Лаг цикла', align: 'right', get: w => w.lag_us == null ? '—' : fmt.ms(w.lag_us / 1000) },
                { title: 'CPU', align: 'right', get: w => w.cpu == null ? '—' : fmt.pct(w.cpu) },
                { title: 'RSS', align: 'right', get: w => fmt.bytes(w.rss) },
                { title: 'Потоков', align: 'right', get: w => w.threads == null ? '—' : w.threads },
            ], s.workers || [], { empty: 'Воркеры ещё не прислали метрики' }), true)

            put('workers', 'processes', M.table([
                { title: 'PID', key: 'pid' },
                { title: 'Роль', html: true, get: p => M.badge(p.role, p.role === 'worker' ? 'blue' : 'grey') },
                { title: 'CPU', align: 'right', get: p => p.cpu == null ? '—' : fmt.pct(p.cpu) },
                { title: 'RSS', align: 'right', get: p => fmt.bytes(p.rss) },
            ], s.processes || []), true)

            put('workers', 'top', M.table([
                { title: 'PID', key: 'pid' },
                { title: 'Процесс', key: 'name', cls: 'mono' },
                { title: 'CPU', align: 'right', get: t => t.cpu == null ? '—' : t.cpu + '%' },
                { title: 'RSS', align: 'right', get: t => fmt.bytes(t.rss) },
            ], sys.top || []), true)

            put('slow', 'slow', M.table([
                { title: 'Время', get: r => r.t ? fmt.time(r.t) : '—', cls: 'muted' },
                { title: 'Маршрут', key: 'route', cls: 'mono' },
                { title: 'Всего', align: 'right', get: r => fmt.ms(r.ms) },
                { title: 'БД', align: 'right', get: r => fmt.ms(r.db_ms) },
                { title: 'Пул', align: 'right', get: r => fmt.ms(r.pool_ms) },
                { title: 'CPU', align: 'right', get: r => fmt.ms(r.cpu_ms) },
                { title: 'SQL', align: 'right', get: r => r.queries == null ? '—' : r.queries },
                { title: 'Статус', html: true, get: r => M.badge(r.status || '—', r.status >= 500 ? 'bad' : r.status >= 400 ? 'warn' : 'ok') },
                { title: 'Клиент', key: 'client', cls: 'muted' },
            ], s.slow || [], { empty: 'Медленных запросов нет' }), true)

            put('sql', 'sql', M.table([
                { title: 'Запрос', key: 'sql', cls: 'mono' },
                { title: 'Вызовов', align: 'right', get: q => fmt.num(q.count) },
                { title: 'Всего', align: 'right', get: q => fmt.ms(q.total_ms) },
                { title: 'Среднее', align: 'right', get: q => fmt.ms(q.avg_ms) },
                { title: 'Макс', align: 'right', get: q => fmt.ms(q.max_ms) },
            ], s.sql || []), true)
        }

        /** Разложение времени маршрута: db / pool / view / http / cpu / прочее, одной полосой. */
        function split(r) {
            const parts = [['db', 'БД', C.purple], ['pool', 'Пул', C.teal], ['view', 'Шаблон', C.orange], ['http', 'HTTP', C.blue], ['cpu', 'CPU', C.red], ['other', 'Прочее', '#cbd3df']]
            return '<span style="display:flex;width:9rem;height:.5rem;border-radius:999px;overflow:hidden;background:#eef1f6">' +
                parts.map(p => r[p[0]] > 0 ? '<b title="' + p[1] + ' ' + r[p[0]] + '%" style="width:' + r[p[0]] + '%;background:' + p[2] + '"></b>' : '').join('') + '</span>'
        }

        function load(withSeries) {
            const url = cfg.data + (withSeries ? '?series=1&minutes=' + minutes : '')
            return M.api(url).then(j => {
                if (!j.ok) return fail(j.message, j.detail)
                recover()
                snap = j.snapshot
                if (j.series) { series = j.series; seriesAt = Date.now() } else series = pushPoint(series, snap.point, minutes)
                draw()
            }).catch(e => fail(e.message, ''))
        }

        const poller = M.poll(() => load(Date.now() - seriesAt > 30000), cfg.poll)
        // первый тик опроса запрашивает и ряд: seriesAt = 0

        select && select.addEventListener('change', () => { minutes = parseInt(select.value, 10) || 5; seriesAt = 0; poller.now() })
        root.addEventListener('ws:tab', () => draw())
    }

    const api = { boot, pushPoint }
    if (typeof module !== 'undefined' && module.exports) module.exports = api
    global.AdminPerformance = api
})(typeof window !== 'undefined' ? window : globalThis)
