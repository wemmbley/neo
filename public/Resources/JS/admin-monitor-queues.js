/*
 * Мониторинг → Очереди. Данные: <api>/overview|jobs|pending|failed|workers (см. QueueInspector).
 * Опрос идёт только для открытой вкладки и только пока страница видима. Повтор и удаление провалившихся задач
 * доступны при праве manage (cfg.canManage), сервер проверяет его отдельно.
 */
(function (global) {
    'use strict'

    const M = global.AdminMon
    const { fmt, esc, COLORS: C } = M

    const STATUS = { processed: ['ok', 'выполнена'], failed: ['bad', 'провалена'], retrying: ['warn', 'повтор'] }
    const STATE = { pending: ['blue', 'ждёт'], delayed: ['grey', 'отложена'], reserved: ['warn', 'в работе'] }
    const WORKER = { busy: ['blue', 'занят'], idle: ['ok', 'свободен'], stale: ['bad', 'не отвечает'] }

    const short = name => String(name || '').split('\\').pop()
    const firstLine = text => String(text || '').split('\n')[0]

    function boot(root, cfg) {
        const ws = global.AdminWorkspace.init(root)
        const state = { status: '', queue: '', q: '', rows: [], next: null, failedPage: 1, ready: true, queues: [] }
        const loaded = {}

        const put = (tab, w, html, flush) => {
            const el = ws.body(tab, w)
            if (!el) return
            el.classList.toggle('is-flush', !!flush)
            el.innerHTML = html
        }
        const err = e => '<div class="ws-alert is-error" style="margin:0">' + esc(e.message || e) + '</div>'
        const notReady = '<div class="ws-alert is-warn" style="margin:0">История очередей не собирается: примените миграции (<code>php cli migrate</code>) и убедитесь, что <code>QUEUE_MONITOR</code> не выключен.</div>'

        /* ---- обзор */

        function overview() {
            return M.api(cfg.api + '/overview').then(o => {
                const w = o.window
                const s = o.sizes
                const bad = n => n > 0 ? 'bad' : 'ok'

                if (o.driver === 'sync') {
                    put('overview', 'kpi', '<div class="ws-alert is-info" style="margin:0">Соединение очереди <code>sync</code> выполняет задачи сразу, в том же запросе: наблюдать нечего. Включите <code>database</code> или <code>broker</code> (<code>QUEUE_CONNECTION</code>) и запустите воркер: <code>' + esc(cfg.daemon) + '</code>.</div>')
                } else {
                    put('overview', 'kpi', (o.ready ? '' : notReady + '<div style="height:.75rem"></div>') + M.kpis([
                        { label: 'Ждут', value: fmt.num(s.pending, 0), sub: 'соединение ' + o.connection },
                        { label: 'Отложено', value: fmt.num(s.delayed, 0) },
                        { label: 'В работе', value: fmt.num(s.reserved, 0) },
                        { label: 'Провалено', value: fmt.num(o.failed_total, 0), tone: bad(o.failed_total), sub: 'всего в failed_jobs' },
                        { label: 'Попыток за час', value: fmt.num(w.runs, 0), sub: w.processed + ' успешных' },
                        { label: 'Ошибок', value: w.fail_rate + '%', tone: w.fail_rate > 5 ? 'bad' : w.fail_rate > 0 ? 'warn' : 'ok' },
                        { label: 'Среднее время', value: w.avg_ms == null ? '—' : fmt.ms(w.avg_ms), sub: w.p95_ms == null ? '' : 'p95: ' + fmt.ms(w.p95_ms) },
                        { label: 'Среднее ожидание', value: w.avg_wait_ms == null ? '—' : fmt.ms(w.avg_wait_ms), tone: w.avg_wait_ms > 30000 ? 'warn' : '' },
                        { label: 'Воркеры', value: String(o.workers_alive), tone: o.workers_alive > 0 ? 'ok' : 'bad', sub: o.workers_alive > 0 ? 'работают' : cfg.daemon },
                    ]))
                }

                put('overview', 'throughput', M.line([
                    { name: 'Выполнено', color: C.green, data: o.throughput.map(m => m.processed), area: true },
                    { name: 'Повторы', color: C.orange, data: o.throughput.map(m => m.retrying) },
                    { name: 'Провалено', color: C.red, data: o.throughput.map(m => m.failed) },
                ], { labels: o.throughput.map(m => m.ago ? m.ago + ' мин назад' : 'сейчас'), unit: 'в мин', empty: 'За последний час задач не было' }))

                state.queues = (s ? s.queues : []).map(q => q.name)
                put('overview', 'queues', s && s.queues.length
                    ? M.bars(s.queues.map(q => ({ label: q.name, value: q.size, text: fmt.num(q.size, 0) })))
                    : '<div class="am-empty">Очередей нет</div>')

                put('overview', 'top', M.table([
                    { title: 'Задача', html: true, get: t => '<b>' + esc(short(t.name)) + '</b><div class="mono muted">' + esc(t.name) + '</div>' },
                    { title: 'Попыток', align: 'right', get: t => fmt.num(t.count, 0) },
                    { title: 'Провалов', align: 'right', html: true, get: t => t.failed ? M.badge(t.failed, 'bad') : '<span class="muted">0</span>' },
                    { title: 'Среднее', align: 'right', get: t => t.avg_ms == null ? '—' : fmt.ms(t.avg_ms) },
                    { title: 'Макс', align: 'right', get: t => t.max_ms ? fmt.ms(t.max_ms) : '—' },
                ], o.top, { empty: 'За последний час задач не выполнялось' }), true)
            }).catch(e => put('overview', 'kpi', err(e)))
        }

        /* ---- задачи */

        function jobsToolbar() {
            return '<div class="am-toolbar" style="padding:1rem 1.25rem 0;margin:0">' +
                '<select class="am-input" data-qj="status"><option value="">Все статусы</option>' + Object.keys(STATUS).map(k => '<option value="' + k + '"' + (state.status === k ? ' selected' : '') + '>' + STATUS[k][1] + '</option>').join('') + '</select>' +
                '<select class="am-input" data-qj="queue"><option value="">Все очереди</option>' + state.queues.map(q => '<option value="' + esc(q) + '"' + (state.queue === q ? ' selected' : '') + '>' + esc(q) + '</option>').join('') + '</select>' +
                '<input class="am-input" data-qj="q" placeholder="Класс задачи" value="' + esc(state.q) + '" style="flex:1;min-width:10rem"></div>'
        }

        function drawJobs() {
            put('jobs', 'jobs', jobsToolbar() + '<div style="margin-top:1rem">' + M.table([
                { title: 'Время', get: r => fmt.time(r.finished_at), cls: 'mono muted' },
                { title: 'Задача', html: true, get: r => '<b>' + esc(short(r.name)) + '</b>' },
                { title: 'Очередь', key: 'queue', cls: 'muted' },
                { title: 'Статус', html: true, get: r => M.badge(STATUS[r.status] ? STATUS[r.status][1] : r.status, STATUS[r.status] ? STATUS[r.status][0] : 'grey') },
                { title: 'Попытка', align: 'right', key: 'attempts' },
                { title: 'Ожидала', align: 'right', get: r => r.wait_ms == null ? '—' : fmt.ms(r.wait_ms) },
                { title: 'Выполнялась', align: 'right', get: r => r.duration_ms == null ? '—' : fmt.ms(r.duration_ms) },
                { title: 'Ошибка', html: true, get: r => r.error ? '<span title="' + esc(r.error) + '">' + esc(firstLine(r.error).slice(0, 90)) + '</span>' : '' , cls: 'mono'},
            ], state.rows, { empty: state.ready ? 'История пуста: задачи ещё не выполнялись' : 'История не собирается' }) + '</div>' +
                (state.next ? '<div style="padding:1rem;text-align:center"><button type="button" class="ws-btn" data-qj-more><i class="fa-solid fa-angles-down"></i>Ещё</button></div>' : ''), true)
        }

        function jobs(append) {
            const p = new URLSearchParams({ limit: String(cfg.pageSize) })
            state.status && p.set('status', state.status)
            state.queue && p.set('queue', state.queue)
            state.q && p.set('q', state.q)
            append && state.next && p.set('before', String(state.next))
            return M.api(cfg.api + '/jobs?' + p).then(j => {
                state.rows = append ? state.rows.concat(j.rows) : j.rows
                state.next = j.next
                drawJobs()
            }).catch(e => put('jobs', 'jobs', err(e)))
        }

        function pending() {
            return M.api(cfg.api + '/pending').then(j => {
                if (!j.supported) return put('jobs', 'pending', '<div class="am-empty">Список ожидающих задач доступен для драйвера database. Для брокера смотрите размеры очередей на вкладке «Обзор».</div>')
                put('jobs', 'pending', M.table([
                    { title: 'ID', key: 'id', cls: 'muted' },
                    { title: 'Задача', html: true, get: r => '<b>' + esc(short(r.name)) + '</b>' },
                    { title: 'Очередь', key: 'queue', cls: 'muted' },
                    { title: 'Состояние', html: true, get: r => M.badge(STATE[r.state][1], STATE[r.state][0]) },
                    { title: 'Попыток', align: 'right', key: 'attempts' },
                    { title: 'Создана', get: r => fmt.ago(r.created_at), cls: 'muted' },
                    { title: 'Доступна', get: r => r.state === 'delayed' ? 'через ' + fmt.dur(r.available_at - Date.now() / 1000) : '—', cls: 'muted' },
                ], j.rows, { empty: 'Очередь пуста' }), true)
            }).catch(e => put('jobs', 'pending', err(e)))
        }

        /* ---- провалившиеся */

        function failed() {
            return M.api(cfg.api + '/failed?page=' + state.failedPage + '&limit=' + cfg.pageSize).then(j => {
                const actions = cfg.canManage && j.total
                    ? '<div class="am-toolbar" style="padding:1rem 1.25rem 0;margin:0"><span class="ws-status">Всего: ' + j.total + '</span><span style="flex:1"></span>' +
                      '<button type="button" class="ws-btn" data-qf="retry-all"><i class="fa-solid fa-rotate-right"></i>Повторить все</button>' +
                      '<button type="button" class="ws-btn" data-qf="flush" style="color:#dc2626"><i class="fa-solid fa-trash"></i>Очистить</button></div>' : ''

                const cols = [
                    { title: 'Когда', get: r => r.failed_at, cls: 'mono muted' },
                    { title: 'Задача', html: true, get: r => '<b>' + esc(short(r.name)) + '</b><div class="mono muted">' + esc(r.connection + ' / ' + r.queue) + '</div>' },
                    { title: 'Исключение', html: true, get: r => '<details><summary>' + esc(firstLine(r.exception).slice(0, 140)) + '</summary><pre class="am-code" style="max-height:16rem;margin-top:.5rem">' + esc(r.exception) + '</pre></details>' },
                ]
                if (cfg.canManage) cols.push({ title: '', align: 'right', html: true, get: r => '<span style="white-space:nowrap"><button type="button" class="ws-btn" data-qf="retry" data-id="' + r.id + '"><i class="fa-solid fa-rotate-right"></i>Повторить</button> <button type="button" class="ws-btn" data-qf="forget" data-id="' + r.id + '" title="Удалить"><i class="fa-solid fa-xmark"></i></button></span>' })

                const pager = (state.failedPage > 1 || j.more)
                    ? '<div class="am-toolbar" style="padding:1rem;justify-content:center;margin:0">' +
                      '<button type="button" class="ws-btn" data-qf="prev"' + (state.failedPage > 1 ? '' : ' disabled') + '><i class="fa-solid fa-angle-left"></i></button><span class="ws-status">Страница ' + state.failedPage + '</span>' +
                      '<button type="button" class="ws-btn" data-qf="next"' + (j.more ? '' : ' disabled') + '><i class="fa-solid fa-angle-right"></i></button></div>' : ''

                put('failed', 'failed', actions + '<div style="margin-top:1rem">' + M.table(cols, j.rows, { empty: 'Провалившихся задач нет' }) + '</div>' + pager, true)
            }).catch(e => put('failed', 'failed', err(e)))
        }

        function act(path, body, confirmText) {
            if (confirmText && !global.confirm(confirmText)) return Promise.resolve()
            return M.api(cfg.api + '/failed/' + path, { method: 'POST', body: body || {} })
                .then(() => Promise.all([failed(), overview()]))
                .catch(e => global.alert(e.message))
        }

        /* ---- воркеры */

        function workers() {
            return M.api(cfg.api + '/workers').then(j => {
                const alive = j.rows.filter(w => w.status !== 'stale').length
                const note = !j.ready ? notReady : !alive
                    ? '<div class="ws-alert is-warn" style="margin:1rem 1.25rem 0">Живых воркеров нет. Запустите: <code>' + esc(cfg.daemon) + '</code></div>' : ''

                put('workers', 'workers', note + '<div style="margin-top:1rem">' + M.table([
                    { title: 'Воркер', html: true, get: w => '<b>' + esc(w.host) + '</b><div class="mono muted">pid ' + w.pid + '</div>' },
                    { title: 'Статус', html: true, get: w => M.badge(WORKER[w.status] ? WORKER[w.status][1] : w.status, WORKER[w.status] ? WORKER[w.status][0] : 'grey') },
                    { title: 'Сейчас', html: true, get: w => w.current ? '<span class="mono">' + esc(short(w.current)) + '</span>' : '<span class="muted">—</span>' },
                    { title: 'Соединение / очереди', get: w => w.connection + ' / ' + w.queues, cls: 'muted' },
                    { title: 'Выполнено', align: 'right', get: w => fmt.num(w.processed, 0) },
                    { title: 'Провалено', align: 'right', html: true, get: w => w.failed ? M.badge(w.failed, 'bad') : '<span class="muted">0</span>' },
                    { title: 'Память', align: 'right', get: w => fmt.bytes(w.memory) },
                    { title: 'Работает', align: 'right', get: w => fmt.dur(w.uptime) },
                    { title: 'Отклик', get: w => fmt.ago(w.last_seen), cls: 'muted' },
                ], j.rows, { empty: 'Воркеры ещё не запускались' }) + '</div>', true)
            }).catch(e => put('workers', 'workers', err(e)))
        }

        /* ---- события */

        let debounce = null
        root.addEventListener('input', e => {
            const f = e.target.closest('[data-qj="q"]')
            if (!f) return
            state.q = f.value.trim()
            clearTimeout(debounce)
            debounce = setTimeout(() => jobs(false), 350)
        })
        root.addEventListener('change', e => {
            const f = e.target.closest('[data-qj]')
            if (!f || f.dataset.qj === 'q') return
            state[f.dataset.qj] = f.value
            jobs(false)
        })
        root.addEventListener('click', e => {
            if (e.target.closest('[data-qj-more]')) return void jobs(true)
            const b = e.target.closest('[data-qf]')
            if (!b || b.disabled) return
            const id = b.dataset.id
            switch (b.dataset.qf) {
                case 'retry': act('retry', { id }); break
                case 'forget': act('forget', { id }, 'Удалить задачу из списка провалившихся? Выполнить её уже не получится.'); break
                case 'retry-all': act('retry', { all: true }, 'Вернуть все провалившиеся задачи в очередь?'); break
                case 'flush': act('flush', {}, 'Удалить ВСЕ провалившиеся задачи без повтора?'); break
                case 'prev': state.failedPage = Math.max(1, state.failedPage - 1); failed(); break
                case 'next': state.failedPage++; failed(); break
            }
        })

        /* ---- какая вкладка что грузит */

        const loaders = { overview: [overview], jobs: [pending, () => jobs(false)], failed: [failed], workers: [workers] }
        let active = ws.active()

        const refresh = first => (loaders[active] || []).forEach(fn => { if (first || fn !== loaders.jobs[1]) fn() })
        root.addEventListener('ws:tab', e => { active = e.detail.id; if (!loaded[active]) { loaded[active] = true; refresh(true) } else refresh(false) })

        // Первая загрузка идёт по событию ws:tab; опрос стартует после первого периода.
        setTimeout(() => M.poll(() => refresh(false), cfg.poll), cfg.poll * 1000)
        if (active !== 'overview') overview()
    }

    const api = { boot, short, firstLine }
    if (typeof module !== 'undefined' && module.exports) module.exports = api
    global.AdminQueues = api
})(typeof window !== 'undefined' ? window : globalThis)
