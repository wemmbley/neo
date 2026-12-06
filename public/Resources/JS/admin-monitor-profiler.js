/*
 * Аналитика → Профилировщик: профили конкретного роута (xhprof) в виде графа.
 * Сервер: Modules\Admin\Plugins\Analytics\ProfilerController. Рисует граф общий компонент NeoProfile (neo-profile-view.js).
 *
 * Как снять профиль: выбрать роут из списка приложения и нажать «Снять профиль». Роут «взводится» на N запросов,
 * дальше нужно открыть страницу роута (кнопка открывает её в новой вкладке): запись появится здесь сама.
 */
(function (global) {
    'use strict'

    const M = global.AdminMon
    const { esc, fmt } = M

    const ms = (v) => global.NeoProfile.fmt.ms(v)
    const when = (t) => new Date(t * 1000).toLocaleString('ru-RU', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' })
    const tone = (s) => s >= 500 ? 'red' : s >= 400 ? 'amber' : s >= 200 ? 'green' : 'grey'

    function boot(root, ws, cfg) {
        const st = { stored: [], registered: [], armed: [], deep: null, slug: null, runs: [], id: null, report: null, armKey: '', error: '', loaded: false }
        let pollTimer = null

        const put = (w, html) => { const el = ws.body('profiler', w); if (el) { el.innerHTML = html; return el } return null }
        const q = (url, params) => M.api(url + (params ? '?' + new URLSearchParams(params) : ''))
        const post = (url, body) => M.api(url, { method: 'POST', body })

        /* ------------------------------------------------------------ данные */

        function loadRoutes(keepSelection) {
            return q(cfg.routes).then((d) => {
                Object.assign(st, { stored: d.stored, registered: d.registered, armed: d.armed, deep: d.deep, loaded: true, error: '' })
                if (!keepSelection || !st.stored.some((r) => r.slug === st.slug)) st.slug = st.stored[0] ? st.stored[0].slug : null
                drawRoute()
                return st.slug ? loadRuns(true) : (st.runs = [], st.report = null, st.id = null, drawGraph(), drawHistory())
            }).catch((e) => { st.loaded = true; st.error = e.message; drawRoute() })
        }

        function loadRuns(autoSelect) {
            return q(cfg.runs, { slug: st.slug }).then((d) => {
                const fresh = d.runs.length && (!st.id || !d.runs.some((r) => r.id === st.id))
                const newer = d.runs.length && st.runs.length && d.runs[0].id !== st.runs[0].id
                st.runs = d.runs
                drawHistory()
                if (autoSelect && (fresh || newer || !st.report)) return pick(d.runs[0] ? d.runs[0].id : null)
            }).catch((e) => { st.error = e.message; drawRoute() })
        }

        function pick(id) {
            st.id = id
            drawHistory()
            if (!id) { st.report = null; return drawGraph() }
            put('graph', '<div class="am-empty">Загрузка…</div>')
            return q(cfg.run, { slug: st.slug, id }).then((d) => { st.report = d.report; drawGraph() })
                .catch((e) => put('graph', '<div class="ws-alert is-error">' + esc(e.message) + '</div>'))
        }

        /* ------------------------------------------------------------ виджеты */

        function drawRoute() {
            const d = st.deep || {}
            const warn = st.error
                ? '<div class="ws-alert is-error">' + esc(st.error) + '</div>'
                : (d.available === false ? '<div class="ws-alert is-error"><b>xhprof недоступен.</b> ' + esc(d.problem || '') + '</div>' : '')

            const storedOpts = st.stored.map((r) => '<option value="' + esc(r.slug) + '"' + (r.slug === st.slug ? ' selected' : '') + '>' + esc(r.key) + '  (' + r.runs + ', среднее ' + esc(ms(r.avg_wt)) + ')</option>').join('')
            const list = st.registered.map((r) => '<option value="' + esc(r.key) + '">' + esc(r.name || r.action) + '</option>').join('')

            const armed = st.armed.map((a) => '<span class="am-badge is-amber" title="Осталось запросов: ' + a.left + '">' + esc(a.key) + ' · ' + a.left + ' <a href="#" data-pf-disarm="' + esc(a.key) + '" style="margin-left:.35rem" title="Снять взвод">✕</a></span>').join(' ')

            const el = put('route', warn +
                '<div class="am-toolbar" style="flex-wrap:wrap;gap:.75rem;align-items:flex-end">' +
                '<label style="display:grid;gap:.25rem;min-width:260px;flex:1"><span class="ws-status">Роут с профилями</span>' +
                (st.stored.length ? '<select class="ws-btn" data-pf-slug>' + storedOpts + '</select>' : '<span class="ws-status">Профилей пока нет. Снимите первый справа.</span>') + '</label>' +
                '<label style="display:grid;gap:.25rem;min-width:260px;flex:1.4"><span class="ws-status">Снять профиль роута</span>' +
                '<input class="ws-btn" list="pf-routes" data-pf-key placeholder="GET /posts/{id}" value="' + esc(st.armKey) + '" autocomplete="off"><datalist id="pf-routes">' + list + '</datalist></label>' +
                '<label style="display:grid;gap:.25rem"><span class="ws-status">Запросов</span><select class="ws-btn" data-pf-count><option>1</option><option>3</option><option>5</option><option>10</option></select></label>' +
                '<button type="button" class="ws-btn" data-pf-arm' + (d.available === false ? ' disabled' : '') + '><i class="fa-solid fa-crosshairs"></i> Снять профиль</button>' +
                '<span data-pf-open></span>' +
                '</div>' +
                (armed ? '<div style="margin-top:.75rem">' + armed + '</div>' : '') +
                '<p class="ws-status" style="margin-top:.75rem">Режим xhprof: <code>' + esc(d.configured || '—') + '</code>' + (d.driver ? ' · ' + esc(d.driver) + (d.version ? ' ' + esc(d.version) : '') : '') +
                '. Профиль пишется для запросов взведённого роута, пока не наберётся нужное число.</p>')
            return el
        }

        function drawGraph() {
            const el = put('graph', '')
            if (!el) return
            const run = st.runs.find((r) => r.id === st.id)
            const route = st.stored.find((r) => r.slug === st.slug)

            if (!st.report) {
                el.innerHTML = '<div class="am-empty">' + (st.stored.length ? 'Выберите запуск в истории.' : 'Взведите роут и откройте его страницу: профиль появится здесь.') + '</div>'
                return
            }

            el.innerHTML = '<div class="am-toolbar" style="margin-bottom:.75rem"><b>' + esc(route ? route.key : '') + '</b>' +
                (run ? '<span class="ws-status">' + esc(when(run.at)) + ' · ' + esc(run.url) + (run.status ? ' · ' + run.status : '') + '</span>' : '') + '</div><div data-pf-view></div>'
            global.NeoProfile.mount(el.querySelector('[data-pf-view]'), st.report, {
                filename: 'neo-profile-' + String(route ? route.key : 'route').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, ''),
                context: () => ({ Route: route ? route.key : null, 'Run time': run ? when(run.at) : null, URL: run ? run.url : null, 'HTTP status': run ? run.status : null, Source: 'admin profiler (stored run)' }),
            })
        }

        function drawHistory() {
            if (!st.runs.length) { put('history', '<div class="am-empty">Запусков нет.</div>'); return }
            const max = Math.max.apply(null, st.runs.map((r) => r.wt).concat([0.001]))
            const rows = st.runs.map((r) => '<tr data-pf-run="' + esc(r.id) + '"' + (r.id === st.id ? ' class="is-active" style="background:#eef4ff"' : '') + ' style="cursor:pointer">' +
                '<td>' + esc(when(r.at)) + '</td>' +
                '<td class="r"><span style="display:inline-block;height:6px;border-radius:3px;background:#2d7ff9;width:' + Math.max(3, r.wt / max * 80).toFixed(0) + 'px;margin-right:.5rem;vertical-align:middle"></span>' + esc(ms(r.wt)) + '</td>' +
                '<td class="r">' + (r.cpu != null ? esc(ms(r.cpu)) : '—') + '</td>' +
                '<td class="r">' + (r.pmu != null ? esc(global.NeoProfile.fmt.bytes(r.pmu)) : '—') + '</td>' +
                '<td class="r">' + esc(global.NeoProfile.fmt.num(r.calls)) + '</td>' +
                '<td>' + (r.status ? M.badge(r.status, tone(r.status)) : '') + '</td>' +
                '<td><code>' + esc(r.url) + '</code></td>' +
                '<td class="r"><a href="#" data-pf-del="' + esc(r.id) + '" title="Удалить запуск">✕</a></td></tr>').join('')
            put('history', '<div class="am-table-wrap"><table class="am-table"><thead><tr><th>Время</th><th class="r">Длительность</th><th class="r">CPU</th><th class="r">Пик памяти</th><th class="r">Вызовов</th><th>Статус</th><th>Адрес</th><th></th></tr></thead><tbody>' + rows + '</tbody></table></div>' +
                '<div class="am-toolbar" style="margin-top:.75rem"><button type="button" class="ws-btn" data-pf-clear><i class="fa-regular fa-trash-can"></i> Удалить все запуски роута</button></div>')
        }

        /* ------------------------------------------------------------ действия */

        function openHint(route) {
            const holder = root.querySelector('[data-pf-open]')
            if (!holder) return
            holder.innerHTML = '<input class="ws-btn" data-pf-path value="' + esc(route.url) + '" style="min-width:220px" title="Подставьте реальные значения параметров"> ' +
                '<a class="ws-btn" data-pf-go target="_blank" rel="noopener" href="' + esc(route.url) + '"><i class="fa-solid fa-arrow-up-right-from-square"></i> Открыть</a>'
        }

        root.addEventListener('input', (e) => {
            if (e.target.matches('[data-pf-key]')) st.armKey = e.target.value
            if (e.target.matches('[data-pf-path]')) { const a = root.querySelector('[data-pf-go]'); a && a.setAttribute('href', e.target.value) }
        })

        root.addEventListener('change', (e) => {
            if (e.target.matches('[data-pf-slug]')) { st.slug = e.target.value; st.id = null; st.report = null; loadRuns(true) }
        })

        root.addEventListener('click', (e) => {
            const t = e.target

            const arm = t.closest('[data-pf-arm]')
            if (arm) {
                const key = (root.querySelector('[data-pf-key]') || {}).value || ''
                const count = parseInt((root.querySelector('[data-pf-count]') || {}).value, 10) || 1
                st.error = ''
                post(cfg.arm, { key, count }).then((r) => loadRoutes(true).then(() => {
                    openHint({ url: r.url })
                    startPolling()
                })).catch((err) => { st.error = err.message; drawRoute() })
                return
            }

            const off = t.closest('[data-pf-disarm]')
            if (off) { e.preventDefault(); post(cfg.disarm, { key: off.dataset.pfDisarm }).then(() => loadRoutes(true)); return }

            const del = t.closest('[data-pf-del]')
            if (del) {
                e.preventDefault(); e.stopPropagation()
                post(cfg.forget, { slug: st.slug, id: del.dataset.pfDel }).then(() => { if (st.id === del.dataset.pfDel) { st.id = null; st.report = null } return loadRoutes(true) })
                return
            }

            if (t.closest('[data-pf-clear]')) {
                if (!confirm('Удалить все профили этого роута?')) return
                post(cfg.forget, { slug: st.slug }).then(() => { st.id = null; st.report = null; return loadRoutes(false) })
                return
            }

            const run = t.closest('[data-pf-run]')
            if (run) pick(run.dataset.pfRun)
        })

        /* Пока есть взведённые роуты, ждём новых запусков. */
        function startPolling() {
            if (pollTimer) return
            pollTimer = M.poll(() => {
                if (!st.armed.length) { pollTimer.stop(); pollTimer = null; return }
                const before = st.stored.map((r) => r.slug + ':' + r.last_at).join()
                return loadRoutes(true).then(() => {
                    const after = st.stored.map((r) => r.slug + ':' + r.last_at).join()
                    if (before !== after) { const changed = st.stored.find((r) => !before.includes(r.slug + ':' + r.last_at)); if (changed) { st.slug = changed.slug; st.id = null; drawRoute(); return loadRuns(true) } }
                })
            }, 3)
        }

        root.addEventListener('ws:tab', (e) => {
            if (e.detail.id !== 'profiler') return
            loadRoutes(true).then(() => st.armed.length && startPolling())
        })

        drawRoute(); drawGraph(); drawHistory()
    }

    global.AdminProfiler = { boot }
})(typeof window !== 'undefined' ? window : globalThis)
