/*
 * NeoProfile: интерфейс отчёта профилировщика (flame-график, граф вызовов, таблица).
 * Общий для страницы исключения (встраивается в неё целиком) и вкладки «Профилировщик» админки.
 * Никаких зависимостей. Отчёт делает PHP: Neo\Diagnostic\Profiler\ProfileAnalyzer
 *   {mode, meta:{wt,cpu,mu,pmu,functions,calls}, flat:[{n,ct,wt,ewt,cpu,ecpu,mu,emu,pct}], tree:{n,v,s,c,m,ch}}
 *
 *   NeoProfile.mount(element, report, { onHot, context, filename })  ->  { update(report) }
 *   context (объект или функция) попадает в шапку выгрузки для ИИ, filename — основа имени файла.
 *
 * Цвета берутся из переменных --npv-* контейнера (см. CSS ниже), поэтому тема хозяина подхватывается сама.
 */
(function (global) {
    'use strict'

    const CSS = `
.npv{grid-template-columns:minmax(0,1fr);--bg:var(--npv-bg,#fff);--soft:var(--npv-soft,#f4f6fa);--line:var(--npv-line,#e3e7ee);--text:var(--npv-text,#1d2733);--muted:var(--npv-muted,#7a8799);--accent:var(--npv-accent,#2d7ff9);--hot:var(--npv-hot,#e5484d);--mono:var(--npv-mono,ui-monospace,SFMono-Regular,Menlo,Consolas,monospace);color:var(--text);font:13px/1.45 var(--npv-font,system-ui,-apple-system,"Segoe UI",sans-serif);display:grid;gap:16px;min-width:0}
.npv *{box-sizing:border-box}
.npv>*{min-width:0}
.npv-empty{padding:40px 16px;text-align:center;color:var(--muted)}
.npv-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:1px;background:var(--line);border:1px solid var(--line);border-radius:10px;overflow:hidden}
.npv-kpi{background:var(--bg);padding:11px 14px;min-width:0}
.npv-kpi b{display:block;font-size:20px;font-weight:650;letter-spacing:-.02em;line-height:1.2;font-variant-numeric:tabular-nums}
.npv-kpi span{color:var(--muted);font-size:12px}
.npv-insight{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(0,1fr);gap:16px}
@media(max-width:860px){.npv-insight{grid-template-columns:1fr}}
.npv-card{border:1px solid var(--line);border-radius:10px;background:var(--bg);padding:14px 16px;min-width:0}
.npv-card h4{margin:0 0 10px;font-size:13px;font-weight:650}
.npv-card h4 small{font-weight:400;color:var(--muted);margin-left:6px}
.npv-lead{font-size:15px;line-height:1.4;margin:0 0 12px;overflow-wrap:anywhere}
.npv-lead code{font:600 13px var(--mono);padding:2px 6px;border-radius:5px;background:var(--soft)}
.npv-lead em{font-style:normal;color:var(--hot);font-weight:650}
.npv-path{display:grid;gap:3px}
.npv-step{display:grid;grid-template-columns:minmax(0,1fr) 54px;align-items:center;gap:10px;padding:3px 6px;border-radius:6px;cursor:pointer;position:relative;isolation:isolate}
.npv-step:hover{background:var(--soft)}
.npv-step i{position:absolute;left:0;top:0;bottom:0;border-radius:6px;opacity:.16;z-index:-1}
.npv-step span{font:12px var(--mono);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.npv-step b{font:600 12px var(--mono);text-align:right;color:var(--muted);font-variant-numeric:tabular-nums}
.npv-top{display:grid;gap:7px}
.npv-top div{display:grid;grid-template-columns:minmax(0,1fr) 70px;gap:10px;align-items:center}
.npv-top span{font:12px var(--mono);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.npv-top em{grid-column:1/-1;height:5px;border-radius:4px;background:var(--soft);overflow:hidden;font-style:normal}
.npv-top em u{display:block;height:100%;border-radius:4px;text-decoration:none}
.npv-top b{font:600 12px var(--mono);text-align:right;font-variant-numeric:tabular-nums}
.npv-bar{display:flex;align-items:center;gap:6px;flex-wrap:wrap;border-bottom:1px solid var(--line)}
.npv-tab{appearance:none;background:none;border:0;border-bottom:2px solid transparent;padding:8px 14px;margin-bottom:-1px;font:inherit;color:var(--muted);cursor:pointer}
.npv-tab:hover{color:var(--text)}
.npv-tab[aria-selected=true]{color:var(--text);font-weight:600;border-bottom-color:var(--accent)}
.npv-tools{margin-left:auto;display:flex;gap:8px;align-items:center;padding-bottom:4px}
.npv-in{font:inherit;color:var(--text);background:var(--bg);border:1px solid var(--line);border-radius:7px;padding:4px 9px;min-width:0}
.npv-in:focus{outline:2px solid color-mix(in srgb,var(--accent) 35%,transparent);border-color:var(--accent)}
.npv-btn{font:inherit;color:var(--text);background:var(--bg);border:1px solid var(--line);border-radius:7px;padding:4px 10px;cursor:pointer}
.npv-btn:hover{border-color:var(--accent);color:var(--accent)}
.npv-crumbs{display:flex;flex-wrap:wrap;gap:4px;align-items:center;margin-bottom:8px;color:var(--muted);font-size:12px}
.npv-crumbs button{font:12px var(--mono);background:var(--soft);border:0;border-radius:5px;padding:2px 7px;color:var(--text);cursor:pointer;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.npv-crumbs button:hover{background:color-mix(in srgb,var(--accent) 18%,var(--soft))}
.npv-flamewrap{overflow:auto;max-height:640px;border:1px solid var(--line);border-radius:10px;background:var(--soft)}
.npv-flame{position:relative;min-width:640px}
.npv-fn{position:absolute;height:21px;border-radius:4px;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;padding:0 6px;font:11.5px/21px var(--mono);cursor:pointer;box-shadow:inset 0 0 0 1px rgba(0,0,0,.14);transition:filter .12s}
.npv-fn:hover{filter:brightness(1.12) saturate(1.1);z-index:2}
.npv-fn.is-ctx{opacity:.55}
.npv-fn.is-hot{box-shadow:inset 0 0 0 2px var(--text)}
.npv-fn.is-hit{box-shadow:inset 0 0 0 2px #fff,0 0 0 2px var(--accent);z-index:3}
.npv-fn.is-dim{opacity:.18}
.npv-fn.is-thin{height:6px;padding:0;font-size:0;border-radius:2px;box-shadow:none}
.npv-fn.is-more{background:repeating-linear-gradient(135deg,var(--line) 0 4px,transparent 4px 8px)!important;color:var(--muted)!important;cursor:default}
.npv-legend{display:flex;align-items:center;gap:8px;margin-top:8px;color:var(--muted);font-size:12px}
.npv-legend i{display:block;width:140px;height:8px;border-radius:5px}
.npv-graph{position:relative;overflow:auto;max-height:640px;border:1px solid var(--line);border-radius:10px;background:var(--soft)}
.npv-gcanvas{position:relative}
.npv-gcanvas svg{position:absolute;inset:0;pointer-events:none;overflow:visible}
.npv-gcanvas path{fill:none;stroke:var(--muted);opacity:.55;transition:opacity .12s}
.npv-elabel{fill:var(--muted);font:11px var(--mono)}
.npv-gcanvas path.is-hot{stroke:var(--hot);opacity:.65}
.npv-gcanvas path.is-back{stroke-dasharray:5 4}
.npv-gcanvas.is-focus path{opacity:.08}
.npv-gcanvas.is-focus path.is-on{opacity:.8;stroke:var(--accent)}
.npv-node{position:absolute;width:212px;height:44px;border-radius:9px;padding:5px 9px;cursor:pointer;overflow:hidden;box-shadow:0 1px 0 rgba(0,0,0,.12),inset 0 0 0 1px rgba(0,0,0,.12);transition:opacity .12s,transform .12s}
.npv-node:hover{transform:translateY(-1px)}
.npv-node.is-hot{box-shadow:0 0 0 2px var(--text)}
.npv-node.is-dim{opacity:.28}
.npv-node b{display:block;font:600 12px/1.25 var(--mono);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.npv-node span{display:block;font:11px/1.3 var(--mono);opacity:.85;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.npv-tablewrap{overflow:auto;max-height:640px;border:1px solid var(--line);border-radius:10px}
.npv-table{width:100%;border-collapse:collapse}
.npv-table th{position:sticky;top:0;background:var(--soft);text-align:right;font-weight:600;font-size:12px;color:var(--muted);padding:8px 12px;border-bottom:1px solid var(--line);white-space:nowrap;cursor:pointer;user-select:none}
.npv-table th:first-child{text-align:left}
.npv-table th[aria-sort]{color:var(--text)}
.npv-table td{padding:6px 12px;border-bottom:1px solid var(--line);text-align:right;font:12px var(--mono);font-variant-numeric:tabular-nums;white-space:nowrap}
.npv-table td:first-child{text-align:left;max-width:520px;overflow:hidden;text-overflow:ellipsis;position:relative;isolation:isolate}
.npv-table tr:last-child td{border-bottom:0}
.npv-table tbody tr:hover td{background:var(--soft)}
.npv-table td i{position:absolute;left:0;top:0;bottom:0;opacity:.17;z-index:-1}
.npv-tag{display:inline-block;margin-right:7px;padding:0 6px;border-radius:4px;background:var(--soft);color:var(--muted);font:11px/17px var(--npv-font,system-ui,sans-serif)}
.npv-tag.app{background:color-mix(in srgb,var(--accent) 16%,transparent);color:var(--accent)}
.npv-more{padding:10px;text-align:center}
.npv-tip{position:fixed;z-index:99999;pointer-events:none;max-width:420px;background:#12151c;color:#e8ebf2;border-radius:8px;padding:8px 11px;font:12px/1.5 var(--mono);box-shadow:0 8px 28px rgba(0,0,0,.35)}
.npv-tip b{display:block;margin-bottom:3px;font-weight:600;overflow-wrap:anywhere;white-space:normal}
.npv-tip div{display:flex;justify-content:space-between;gap:18px;color:#9aa3b5}
.npv-tip div span:last-child{color:#e8ebf2}
`

    const esc = (s) => String(s == null ? '' : s)

    function el(tag, attrs, kids) {
        const n = document.createElement(tag)
        if (attrs) Object.keys(attrs).forEach((k) => {
            const v = attrs[k]
            if (v == null || v === false) return
            if (k === 'class') n.className = v
            else if (k === 'text') n.textContent = v
            else if (k === 'style') n.style.cssText = v
            else if (k.slice(0, 2) === 'on') n.addEventListener(k.slice(2), v)
            else n.setAttribute(k, v === true ? '' : v)
        })
        ;[].concat(kids == null ? [] : kids).forEach((c) => { if (c != null && c !== false) n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c) })
        return n
    }

    const num = (n) => Number(n).toLocaleString('ru-RU')
    const ms = (v) => v == null ? '—' : v >= 1000 ? (v / 1000).toFixed(v >= 10000 ? 1 : 2) + ' с' : v >= 100 ? Math.round(v) + ' мс' : v >= 10 ? v.toFixed(1) + ' мс' : v >= 0.01 ? v.toFixed(2) + ' мс' : '<0,01 мс'
    const bytes = (n) => {
        if (n == null) return '—'
        const a = Math.abs(n), u = ['Б', 'КБ', 'МБ', 'ГБ']
        let i = 0, v = a
        while (v >= 1024 && i < u.length - 1) { v /= 1024; i++ }
        return (n < 0 ? '−' : '') + (v >= 100 || i === 0 ? Math.round(v) : v.toFixed(1)) + ' ' + u[i]
    }
    const pct = (v) => (v >= 10 ? Math.round(v) : v >= 1 ? v.toFixed(1) : v.toFixed(2)).toString().replace('.', ',') + '%'

    /* ------------------------------------------------------------------ имена и цвета */

    function category(n) {
        if (/^(run_init|include|include_once|require|require_once|eval)(::|$)/.test(n)) return 'file'
        if (/^(App|Modules|Src)\\/.test(n)) return 'app'
        if (/^Neo\\/.test(n)) return 'neo'
        return n.indexOf('::') > 0 || n.indexOf('\\') < 0 ? 'php' : 'lib'
    }
    const CAT = { app: 'app', neo: 'neo', php: 'php', file: 'файл', lib: 'lib' }

    function short(n) {
        if (/^(run_init|include|include_once|require|require_once)::/.test(n)) return n
        const m = /^(?:.*\\)?([^\\]+::[^:]+)$/.exec(n)
        if (m) return m[1]
        const i = n.lastIndexOf('\\')
        return i >= 0 ? n.slice(i + 1) : n
    }

    /* Тепло: от спокойного синего через янтарь к красному (смешиваем в RGB, чтобы не проходить через зелёный). */
    const STOPS = [[0, [70, 104, 172]], [0.5, [236, 168, 54]], [1, [226, 52, 66]]]
    function heat(t) {
        t = Math.max(0, Math.min(1, t))
        const i = t < 0.5 ? 0 : 1
        const a = STOPS[i], b = STOPS[i + 1], k = (t - a[0]) / (b[0] - a[0])
        const c = a[1].map((v, j) => Math.round(v + (b[1][j] - v) * k))
        return { bg: 'rgb(' + c.join(',') + ')', fg: t > 0.3 && t < 0.8 ? '#241a05' : '#fff' }
    }

    /* ------------------------------------------------------------------ дерево */

    function prepare(report) {
        const root = report.tree
        const total = Math.max(root.v, 1e-9)
        let maxSelf = 0, id = 0, maxDepth = 0
        ;(function walk(n, parent, depth) {
            n.id = id++
            n.parent = parent
            n.depth = depth
            maxDepth = Math.max(maxDepth, depth)
            if (!n.x) maxSelf = Math.max(maxSelf, n.s)
            n.ch = n.ch || []
            n.ch.forEach((c) => walk(c, n, depth + 1))
        })(root, null, 0)

        /* Горячий путь: от корня всегда в самого тяжёлого потомка, пока он весит заметную долю запроса. */
        const hot = []
        for (let n = root; n; ) {
            hot.push(n)
            let best = null
            n.ch.forEach((c) => { if (!c.x && (!best || c.v > best.v)) best = c })
            n = best && best.v >= total * 0.12 ? best : null
        }
        hot.forEach((n) => { n.hot = true })

        return { root, total, maxSelf: Math.max(maxSelf, total * 0.002), maxDepth, hot }
    }

    /* Обёртка: своего времени почти нет, всё уходит в одного потомка (цепочки middleware, pipeline). */
    const wrapper = (n, m) => !n.x && n.ch.length > 0 && n.s < m.total * 0.02 && Math.max.apply(null, n.ch.map((c) => c.v)) >= n.v * 0.9

    const tone = (n, m) => heat(Math.sqrt(Math.min(1, n.s / m.maxSelf)))

    /* ------------------------------------------------------------------ подсказка */

    let tipEl = null
    function tip(e, node, m, extra) {
        if (!tipEl) { tipEl = el('div', { class: 'npv-tip' }); document.body.appendChild(tipEl) }
        if (!node) { tipEl.style.display = 'none'; return }
        tipEl.textContent = ''
        tipEl.appendChild(el('b', { text: node.n }))
        const row = (k, v) => tipEl.appendChild(el('div', null, [el('span', { text: k }), el('span', { text: v })]))
        row('С вложенными', ms(node.v) + '  ' + pct(node.v / m.total * 100))
        row('Своё время', ms(node.s) + '  ' + pct(node.s / m.total * 100))
        if (node.c) row('Вызовов', num(node.c))
        if (node.m) row('Память', bytes(node.m))
        if (extra) row(extra[0], extra[1])
        tipEl.style.display = 'block'
        const w = tipEl.offsetWidth, h = tipEl.offsetHeight
        let x = e.clientX + 14, y = e.clientY + 16
        if (x + w > innerWidth - 8) x = e.clientX - w - 14
        if (y + h > innerHeight - 8) y = e.clientY - h - 12
        tipEl.style.left = Math.max(8, x) + 'px'
        tipEl.style.top = Math.max(8, y) + 'px'
    }

    /* ------------------------------------------------------------------ flame */

    function flame(host, m, ui) {
        const rowH = 23
        let focus = m.root
        const canvas = el('div', { class: 'npv-flame' })
        const crumbs = el('div', { class: 'npv-crumbs' })
        const wrap = el('div', { class: 'npv-flamewrap' }, canvas)
        const search = ui.search

        function draw() {
            canvas.textContent = ''
            crumbs.textContent = ''

            const chain = []
            for (let n = focus; n; n = n.parent) chain.unshift(n)
            chain.forEach((n, i) => {
                if (i) crumbs.appendChild(document.createTextNode('›'))
                crumbs.appendChild(el('button', { type: 'button', text: short(n.n), title: n.n, onclick: () => { focus = n; draw() } }))
            })

            const q = (search.value || '').trim().toLowerCase()
            const k = chain.length - 1
            const cells = []

            chain.slice(0, -1).forEach((n, i) => cells.push({ n, x: 0, w: 100, level: i, ctx: true }))

            const lay = (n, x, w, level) => {
                if (w < 0.12) return
                cells.push({ n, x, w, level, ctx: false })
                let off = x
                n.ch.forEach((c) => {
                    const cw = focus.v > 0 ? c.v / focus.v * 100 : 0
                    lay(c, off, cw, level + 1)
                    off += cw
                })
            }
            lay(focus, 0, 100, k)

            /* Уровень тонкий, если на нём все широкие узлы лишь обёртки: время целиком уходит в одного потомка. */
            const levels = {}
            cells.forEach((c) => {
                const L = levels[c.level] = levels[c.level] || { wide: 0, wraps: 0 }
                if (c.w >= 5) { L.wide++; if (wrapper(c.n, m)) L.wraps++ }
            })
            const top = {}
            let y = 0
            Object.keys(levels).map(Number).sort((a, b) => a - b).forEach((lv) => {
                const L = levels[lv]
                L.thin = L.wide > 0 && L.wide === L.wraps
                top[lv] = y
                y += L.thin ? 8 : rowH
            })

            cells.forEach(({ n, x, w, level, ctx }) => {
                const thin = levels[level].thin
                const c = n.x ? null : tone(n, m)
                const hit = q && n.n.toLowerCase().indexOf(q) >= 0
                const d = el('div', {
                    class: 'npv-fn' + (thin ? ' is-thin' : '') + (ctx ? ' is-ctx' : '') + (n.x ? ' is-more' : '') + (n.hot && !n.x ? ' is-hot' : '') + (hit ? ' is-hit' : '') + (q && !hit ? ' is-dim' : ''),
                    style: 'left:' + x.toFixed(3) + '%;width:' + w.toFixed(3) + '%;top:' + top[level] + 'px;' + (c ? 'background:' + c.bg + ';color:' + c.fg : ''),
                    text: thin ? '' : n.x ? n.n : short(n.n) + (w > 7 ? '  ' + ms(n.v) : ''),
                })
                d.addEventListener('mousemove', (e) => tip(e, n, m))
                if (!n.x) {
                    d.addEventListener('mouseleave', (e) => tip(e, null, m))
                    d.addEventListener('click', () => { if (n.ch.length) { focus = n; tip({}, null, m); draw() } })
                }
                canvas.appendChild(d)
            })
            canvas.style.height = (y + 6) + 'px'
        }

        search.addEventListener('input', draw)
        host.appendChild(crumbs)
        host.appendChild(wrap)
        host.appendChild(el('div', { class: 'npv-legend' }, [
            el('span', { text: 'меньше своего времени' }),
            el('i', { style: 'background:linear-gradient(90deg,' + heat(0).bg + ',' + heat(0.5).bg + ',' + heat(1).bg + ')' }),
            el('span', { text: 'больше. Ширина блока — время с вложенными вызовами, клик — приблизить. Тонкие полосы — обёртки без своего времени.' }),
        ]))
        draw()
        return { draw, focusOn: (n) => { focus = n; draw() } }
    }

    /* ------------------------------------------------------------------ граф вызовов */

    function graph(host, m, ui) {
        const NW = 212, NH = 44, GX = 120, GY = 14
        const sel = el('select', { class: 'npv-in' }, [12, 24, 48, 96].map((v) => el('option', { value: v, text: 'узлов: ' + v })))
        sel.value = '24'
        const area = el('div', { class: 'npv-graph' })
        ui.tools.appendChild(sel)
        host.appendChild(area)

        /* Граф строится по дереву; обёртки (цепочки middleware) выбрасываются, на ребре остаётся счётчик «⋮ N». */
        const nodes = new Map(), edges = new Map()
        ;(function walk(n, parent, skipped) {
            if (n.x) return
            if (parent && wrapper(n, m)) {
                let big = n.ch[0]
                n.ch.forEach((c) => { if (c.v > big.v) big = c })
                n.ch.forEach((c) => walk(c, parent, c === big ? skipped + 1 : 0))
                return
            }
            let g = nodes.get(n.n)
            if (!g) nodes.set(n.n, g = { n: n.n, v: 0, s: 0, c: 0, hot: false, m: 0 })
            g.v += n.v; g.s += n.s; g.c += n.c; g.m += n.m || 0
            g.hot = g.hot || !!n.hot
            if (parent) {
                const k = parent.n + '\u0000' + n.n
                let e = edges.get(k)
                if (!e) edges.set(k, e = { a: parent.n, b: n.n, v: 0, c: 0, hot: false, skip: 0 })
                e.v += n.v; e.c += n.c
                e.hot = e.hot || (!!n.hot && !!parent.hot)
                e.skip = Math.max(e.skip, skipped)
            }
            n.ch.forEach((c) => walk(c, n, 0))
        })(m.root, null, 0)

        function draw() {
            area.textContent = ''
            const limit = parseInt(sel.value, 10)
            const keep = new Set([m.root.n])
            Array.from(nodes.values()).sort((a, b) => b.v - a.v).slice(0, limit).forEach((g) => keep.add(g.n))

            const E = Array.from(edges.values()).filter((e) => keep.has(e.a) && keep.has(e.b))
            const out = new Map(), inn = new Map()
            E.forEach((e) => {
                if (!out.has(e.a)) out.set(e.a, [])
                if (!inn.has(e.b)) inn.set(e.b, [])
                out.get(e.a).push(e); inn.get(e.b).push(e)
                e.back = false
            })

            /* Слои: самый длинный путь от корня, обратные рёбра (циклы) отбрасываем. */
            const mark = new Map(), order = []
            const dfs = (u) => {
                mark.set(u, 1)
                ;(out.get(u) || []).slice().sort((a, b) => b.v - a.v).forEach((e) => {
                    const s = mark.get(e.b)
                    if (s === 1) e.back = true
                    else if (!s) dfs(e.b)
                })
                mark.set(u, 2); order.push(u)
            }
            dfs(m.root.n)
            keep.forEach((n) => { if (!mark.has(n)) dfs(n) })
            order.reverse()
            const layer = new Map(order.map((n) => [n, 0]))
            order.forEach((u) => (out.get(u) || []).forEach((e) => { if (!e.back) layer.set(e.b, Math.max(layer.get(e.b), layer.get(u) + 1)) }))

            const cols = []
            keep.forEach((n) => { const l = layer.get(n) || 0; (cols[l] = cols[l] || []).push(n) })
            const pos = new Map()
            cols.forEach((c) => c.sort((a, b) => nodes.get(b).v - nodes.get(a).v).forEach((n, i) => pos.set(n, i)))
            for (let pass = 0; pass < 3; pass++) {
                cols.forEach((c, l) => {
                    if (!l) return
                    const bary = (n) => {
                        const ps = (inn.get(n) || []).filter((e) => !e.back)
                        return ps.length ? ps.reduce((s, e) => s + pos.get(e.a), 0) / ps.length : pos.get(n)
                    }
                    c.sort((a, b) => bary(a) - bary(b)).forEach((n, i) => pos.set(n, i))
                })
            }

            const widthPx = cols.length * (NW + GX) - GX + 32
            const heightPx = Math.max.apply(null, cols.map((c) => c.length)) * (NH + GY) + 24
            const canvas = el('div', { class: 'npv-gcanvas', style: 'width:' + widthPx + 'px;height:' + heightPx + 'px' })
            const svgNS = 'http://www.w3.org/2000/svg'
            const svg = document.createElementNS(svgNS, 'svg')
            svg.setAttribute('width', widthPx); svg.setAttribute('height', heightPx)
            const at = (n) => ({ x: 16 + (layer.get(n) || 0) * (NW + GX), y: 12 + pos.get(n) * (NH + GY) })

            const paths = []
            E.forEach((e) => {
                const a = at(e.a), b = at(e.b)
                const x1 = a.x + NW, y1 = a.y + NH / 2, x2 = b.x, y2 = b.y + NH / 2
                const dx = Math.max(30, Math.abs(x2 - x1) * 0.5)
                const p = document.createElementNS(svgNS, 'path')
                p.setAttribute('d', e.back
                    ? 'M' + a.x + ' ' + y1 + ' C' + (a.x - 40) + ' ' + y1 + ' ' + (b.x + NW + 40) + ' ' + y2 + ' ' + (b.x + NW) + ' ' + y2
                    : 'M' + x1 + ' ' + y1 + ' C' + (x1 + dx) + ' ' + y1 + ' ' + (x2 - dx) + ' ' + y2 + ' ' + x2 + ' ' + y2)
                p.setAttribute('stroke-width', (1 + 9 * Math.sqrt(Math.min(1, e.v / m.total))).toFixed(2))
                p.setAttribute('class', (e.hot ? 'is-hot ' : '') + (e.back ? 'is-back' : ''))
                svg.appendChild(p)
                paths.push([e, p])
                if (e.skip > 0 && !e.back) {
                    const t = document.createElementNS(svgNS, 'text')
                    t.setAttribute('x', ((x1 + x2) / 2).toFixed(1)); t.setAttribute('y', ((y1 + y2) / 2 - 7).toFixed(1))
                    t.setAttribute('text-anchor', 'middle'); t.setAttribute('class', 'npv-elabel')
                    t.textContent = '⋮ ' + e.skip
                    const tt = document.createElementNS(svgNS, 'title'); tt.textContent = 'Промежуточных вызовов без своего времени: ' + e.skip; t.appendChild(tt)
                    svg.appendChild(t)
                }
            })
            canvas.appendChild(svg)

            const doms = new Map()
            keep.forEach((n) => {
                const g = nodes.get(n), p = at(n)
                const c = tone({ s: g.s }, m)
                const d = el('div', {
                    class: 'npv-node' + (g.hot ? ' is-hot' : ''),
                    style: 'left:' + p.x + 'px;top:' + p.y + 'px;background:' + c.bg + ';color:' + c.fg,
                }, [el('b', { text: short(n) }), el('span', { text: ms(g.v) + ' · своё ' + ms(g.s) + (g.c > 1 ? ' · ' + num(g.c) + '×' : '') })])
                d.addEventListener('mousemove', (e) => tip(e, { n, v: g.v, s: g.s, c: g.c, m: g.m }, m, ['Вызывает', (out.get(n) || []).length + ' функций']))
                d.addEventListener('mouseleave', (e) => tip(e, null, m))
                d.addEventListener('click', () => focusNode(n))
                canvas.appendChild(d)
                doms.set(n, d)
            })

            let active = null
            function focusNode(n) {
                active = active === n ? null : n
                canvas.classList.toggle('is-focus', !!active)
                const near = new Set([active])
                paths.forEach(([e, p]) => {
                    const on = !!active && (e.a === active || e.b === active)
                    p.classList.toggle('is-on', on)
                    if (on) { near.add(e.a); near.add(e.b) }
                })
                doms.forEach((d, name) => d.classList.toggle('is-dim', !!active && !near.has(name)))
            }

            area.appendChild(canvas)
        }

        sel.addEventListener('change', draw)
        draw()
        return { draw }
    }

    /* ------------------------------------------------------------------ таблица */

    function table(host, report, m, ui) {
        const withCpu = report.meta.cpu != null && report.flat.some((f) => f.ecpu != null)
        const withMem = report.meta.mu != null && report.flat.some((f) => f.emu != null)
        const cols = [
            ['n', 'Функция'], ['ct', 'Вызовов'], ['ewt', 'Своё время'], ['wt', 'С вложенными'],
        ].concat(withCpu ? [['ecpu', 'CPU своё']] : []).concat(withMem ? [['emu', 'Память своя']] : [])

        const state = { key: 'ewt', dir: -1, limit: 60 }
        const body = el('tbody')
        const head = el('tr')
        const wrap = el('div', { class: 'npv-tablewrap' }, el('table', { class: 'npv-table' }, [el('thead', null, head), body]))
        const more = el('div', { class: 'npv-more' })
        const max = Math.max.apply(null, report.flat.map((f) => f.ewt).concat([0.001]))

        function render() {
            const q = (ui.search.value || '').trim().toLowerCase()
            const rows = report.flat.filter((f) => !q || f.n.toLowerCase().indexOf(q) >= 0)
            rows.sort((a, b) => state.key === 'n' ? state.dir * a.n.localeCompare(b.n) : state.dir * ((a[state.key] || 0) - (b[state.key] || 0)))

            head.textContent = ''
            cols.forEach(([k, t]) => head.appendChild(el('th', {
                text: t + (state.key === k ? (state.dir < 0 ? ' ↓' : ' ↑') : ''),
                'aria-sort': state.key === k ? (state.dir < 0 ? 'descending' : 'ascending') : null,
                onclick: () => { state.dir = state.key === k ? -state.dir : (k === 'n' ? 1 : -1); state.key = k; render() },
            })))

            body.textContent = ''
            rows.slice(0, state.limit).forEach((f) => {
                const c = heat(Math.sqrt(f.ewt / max))
                const cat = category(f.n)
                const tr = el('tr', null, [
                    el('td', { title: f.n }, [el('i', { style: 'width:' + Math.max(0.5, f.ewt / max * 100).toFixed(1) + '%;background:' + c.bg }), el('span', { class: 'npv-tag ' + cat, text: CAT[cat] }), short(f.n)]),
                    el('td', { text: num(f.ct) }),
                    el('td', { text: ms(f.ewt) + '  ' + pct(f.pct) }),
                    el('td', { text: ms(f.wt) }),
                ].concat(withCpu ? [el('td', { text: ms(f.ecpu) })] : []).concat(withMem ? [el('td', { text: bytes(f.emu) })] : []))
                body.appendChild(tr)
            })

            more.textContent = ''
            if (rows.length > state.limit) more.appendChild(el('button', { class: 'npv-btn', type: 'button', text: 'Показать ещё (' + (rows.length - state.limit) + ')', onclick: () => { state.limit += 100; render() } }))
            else if (!rows.length) more.appendChild(el('span', { class: 'npv-empty', text: 'Ничего не найдено' }))
        }

        ui.search.addEventListener('input', render)
        host.appendChild(wrap)
        host.appendChild(more)
        render()
    }

    /* ------------------------------------------------------------------ каркас */

    function insight(report, m, goFlame) {
        const topSelf = report.flat[0]
        const lead = el('p', { class: 'npv-lead' })

        if (topSelf && topSelf.ewt > 0) {
            lead.appendChild(document.createTextNode('Дольше всего работает '))
            lead.appendChild(el('code', { text: short(topSelf.n), title: topSelf.n }))
            lead.appendChild(document.createTextNode(': '))
            lead.appendChild(el('em', { text: ms(topSelf.ewt) }))
            lead.appendChild(document.createTextNode(' своего времени, ' + pct(topSelf.pct) + ' запроса' + (topSelf.ct > 1 ? ', ' + num(topSelf.ct) + ' вызовов.' : '.')))
        } else lead.appendChild(document.createTextNode('Время запроса распределено ровно: явного лидера нет.'))

        const path = el('div', { class: 'npv-path' })
        /* Обёртки, где время целиком уходит вглубь, схлопываем: остаются вход, развилки и места со своим временем. */
        let skipped = 0
        m.hot.forEach((n, i) => {
            const next = m.hot[i + 1]
            const keep = i === 0 || !next || n.s / m.total >= 0.02 || next.v < n.v * 0.9
            if (!keep) { skipped++; return }
            if (skipped) {
                path.appendChild(el('div', { class: 'npv-step', style: 'cursor:default;color:var(--muted)' }, [el('span', { text: '  ⋮ ещё ' + skipped + ' промежуточных вызовов' }), el('b', { text: '' })]))
                skipped = 0
            }
            const c = tone(n, m)
            path.appendChild(el('div', { class: 'npv-step', title: n.n, onclick: () => goFlame(n) }, [
                el('i', { style: 'width:' + Math.min(100, n.v / m.total * 100).toFixed(1) + '%;background:' + c.bg }),
                el('span', { text: '  '.repeat(Math.min(i, 3)) + short(n.n) }),
                el('b', { text: pct(n.v / m.total * 100) }),
            ]))
        })

        const top = el('div', { class: 'npv-top' })
        const maxE = Math.max(1e-9, report.flat[0] ? report.flat[0].ewt : 0)
        report.flat.slice(0, 6).forEach((f) => {
            const c = heat(Math.sqrt(f.ewt / maxE))
            top.appendChild(el('div', { title: f.n }, [
                el('span', { text: short(f.n) }),
                el('b', { text: ms(f.ewt) }),
                el('em', null, el('u', { style: 'width:' + Math.max(1.5, f.ewt / maxE * 100).toFixed(1) + '%;background:' + c.bg })),
            ]))
        })

        return el('div', { class: 'npv-insight' }, [
            el('div', { class: 'npv-card' }, [el('h4', { text: 'Горячий путь', title: 'От входа в запрос к самому тяжёлому вызову' }), lead, path]),
            el('div', { class: 'npv-card' }, [el('h4', null, ['Больше всего своего времени']), top]),
        ])
    }

    function kpis(report) {
        const k = report.meta
        const items = report.mode === 'container'
            ? [[ms(k.wt), 'время резолвов'], [num(k.calls), 'операций'], [num(k.functions), 'сервисов'], [bytes(k.mu), 'память резолвов'], [k.failed ? num(k.failed) : '0', 'с ошибкой']]
            : [[ms(k.wt), 'время запроса'], [k.cpu != null ? ms(k.cpu) : '—', 'CPU'], [bytes(k.pmu), 'пик памяти'], [num(k.functions), 'функций'], [num(k.calls), 'вызовов']]
        return el('div', { class: 'npv-kpis' }, items.map(([v, l]) => el('div', { class: 'npv-kpi' }, [el('b', { text: v }), el('span', { text: l })])))
    }

    function mount(host, report, opts) {
        injectCss()
        host.textContent = ''
        host.classList.add('npv')

        if (!report || !report.tree || !report.tree.ch || !report.tree.ch.length) {
            host.appendChild(el('div', { class: 'npv-empty', text: 'Профиль пуст: за время запроса не набралось вызовов.' }))
            return { update: (r) => mount(host, r, opts) }
        }

        const m = prepare(report)
        const views = el('div')
        const search = el('input', { class: 'npv-in', type: 'search', placeholder: 'Найти функцию', style: 'width:180px' })
        const tools = el('div', { class: 'npv-tools' }, search)
        /* Экспорт для ИИ и копирование в буфер: neo-profile-export.js подключается хозяином (админка, страница исключения). */
        if (global.NeoProfileExport) {
            const o = opts || {}
            tools.appendChild(global.NeoProfileExport.buttons(
                () => global.NeoProfileExport.profileText(report, typeof o.context === 'function' ? o.context() : o.context),
                () => o.filename || 'neo-profile',
                { cls: 'npv-btn' },
            ))
        }
        const bar = el('div', { class: 'npv-bar', role: 'tablist' })
        const ui = { search, tools }
        const names = [['flame', 'Flame-график'], ['graph', 'Граф вызовов'], ['table', 'Таблица']]
        const built = {}
        let flameCtl = null

        function show(name) {
            names.forEach(([k]) => { if (built[k]) built[k].hidden = k !== name })
            bar.querySelectorAll('.npv-tab').forEach((b) => b.setAttribute('aria-selected', String(b.dataset.v === name)))
            if (!built[name]) {
                const pane = built[name] = el('div')
                views.appendChild(pane)
                if (name === 'flame') flameCtl = flame(pane, m, ui)
                if (name === 'graph') graph(pane, m, ui)
                if (name === 'table') table(pane, report, m, ui)
                names.forEach(([k]) => { if (built[k]) built[k].hidden = k !== name })
            }
            tools.querySelectorAll('select').forEach((s) => { s.hidden = name !== 'graph' })
        }

        names.forEach(([k, t]) => bar.appendChild(el('button', { class: 'npv-tab', type: 'button', role: 'tab', 'data-v': k, text: t, onclick: () => show(k) })))
        bar.appendChild(tools)

        host.appendChild(kpis(report))
        host.appendChild(insight(report, m, (n) => { show('flame'); flameCtl && flameCtl.focusOn(n.ch.length ? n : n.parent || n) }))
        host.appendChild(el('div', null, [bar, views]))
        show('flame')

        return { update: (r) => mount(host, r, opts) }
    }

    function injectCss() {
        if (document.getElementById('npv-css')) return
        const s = document.createElement('style')
        s.id = 'npv-css'
        s.textContent = CSS
        document.head.appendChild(s)
    }

    global.NeoProfile = { mount, fmt: { ms, bytes, num, pct }, short }
})(window)
