/*
 * NeoProfileExport: выгрузка отчётов диагностики в текст, удобный для ИИ (Markdown), и две кнопки: «Экспорт» (файл) и «Копировать» (буфер).
 * Общий для вкладки «Профилировщик» админки, страницы исключения и дебагбара. Зависимостей нет.
 *
 *   NeoProfileExport.profileText(report, context)     -> string   профиль xhprof/контейнера: сводка, подозрения, топы, полное дерево вызовов
 *   NeoProfileExport.exceptionText(data, options)     -> string   исключение: цепочка, ВСЕ кадры стека с кодом и аргументами, запрос, окружение, профиль
 *   NeoProfileExport.buttons(getText, filename, opts) -> Element  пара кнопок (иконки внутри); opts.cls задаёт класс кнопок хозяина
 *   NeoProfileExport.download(name, text) / .copy(text) -> Promise<boolean>
 *
 * Отчёт профиля: {mode, meta:{wt,cpu,mu,pmu,functions,calls}, flat:[{n,ct,wt,ewt,cpu,ecpu,mu,emu,pct}], tree:{n,v,s,c,m,ch,x}}.
 * Времена в миллисекундах, память в байтах. Профиль — снимок ОДНОГО запроса: утечку (рост от запроса к запросу) он не покажет,
 * поэтому в выгрузке отдельно помечено, что именно проверять и что сравнивать между запусками.
 */
(function (global) {
    'use strict'

    var MAX_TREE_LINES = 6000

    /* ------------------------------------------------------------------ форматирование */

    function ms(v) {
        if (v == null || isNaN(v)) return 'n/a'
        if (v >= 1000) return (v / 1000).toFixed(2) + ' s'
        if (v >= 100) return Math.round(v) + ' ms'
        if (v >= 1) return v.toFixed(2) + ' ms'
        return v.toFixed(3) + ' ms'
    }

    function bytes(n) {
        if (n == null || isNaN(n)) return 'n/a'
        var a = Math.abs(n), u = ['B', 'KB', 'MB', 'GB'], i = 0, v = a
        while (v >= 1024 && i < u.length - 1) { v /= 1024; i++ }
        return (n < 0 ? '-' : '') + (i === 0 ? Math.round(v) : v.toFixed(v >= 100 ? 0 : 2)) + ' ' + u[i]
    }

    function pct(v) { return (v == null || isNaN(v)) ? 'n/a' : (v >= 10 ? v.toFixed(1) : v.toFixed(2)) + '%' }

    function pad(s, n) { s = String(s); return s.length >= n ? s : s + new Array(n - s.length + 1).join(' ') }

    function fence(text, lang) { return '```' + (lang || '') + '\n' + text + '\n```' }

    function row(cells) { return '| ' + cells.map(function (c) { return String(c == null ? '' : c).replace(/\|/g, '\\|') }).join(' | ') + ' |' }

    function table(head, rows) {
        return [row(head), row(head.map(function () { return '---' }))].concat(rows.map(row)).join('\n')
    }

    function kvLines(obj) {
        return Object.keys(obj || {}).filter(function (k) { return obj[k] != null && obj[k] !== '' }).map(function (k) {
            var v = obj[k]
            return '- ' + k + ': ' + (typeof v === 'object' ? JSON.stringify(v) : String(v))
        }).join('\n')
    }

    function topBy(list, key, n, filter) {
        return list.filter(function (f) { return f[key] != null && (!filter || filter(f)) })
            .slice().sort(function (a, b) { return b[key] - a[key] }).slice(0, n)
    }

    /* ------------------------------------------------------------------ профиль */

    function walk(node, fn, depth, parent) {
        fn(node, depth || 0, parent || null)
        ;(node.ch || []).forEach(function (c) { walk(c, fn, (depth || 0) + 1, node) })
    }

    function treeLines(root) {
        var lines = [], cut = 0
        walk(root, function (n, depth) {
            if (lines.length >= MAX_TREE_LINES) { cut++; return }
            var head = n.x
                ? '… ' + n.n + ' (collapsed small calls)'
                : n.n
            var stat = [ms(n.v) + ' incl', ms(n.s) + ' self']
            if (n.c > 1) stat.push('x' + n.c)
            if (n.m) stat.push(bytes(n.m))
            lines.push(new Array(depth + 1).join('  ') + head + '  [' + stat.join(' | ') + ']')
        })
        if (cut) lines.push('… ' + cut + ' more nodes omitted (limit ' + MAX_TREE_LINES + ' lines)')
        return lines.join('\n')
    }

    function hotPath(root) {
        var path = [], total = Math.max(root.v || 0, 1e-9)
        for (var n = root; n; ) {
            path.push(n)
            var best = null
            ;(n.ch || []).forEach(function (c) { if (!c.x && (!best || c.v > best.v)) best = c })
            n = best && best.v >= total * 0.05 ? best : null
        }
        return path
    }

    function findings(report) {
        var meta = report.meta || {}, flat = report.flat || [], out = []
        var total = meta.wt || (report.tree && report.tree.v) || 0

        var topSelf = topBy(flat, 'ewt', 1)[0]
        if (topSelf && topSelf.ewt > 0) {
            out.push('Slowest by own time: `' + topSelf.n + '` ' + ms(topSelf.ewt) + ' (' + pct(topSelf.pct != null ? topSelf.pct : topSelf.ewt / Math.max(total, 1e-9) * 100) + ' of request), ' + topSelf.ct + ' call(s).')
        }

        /* CPU: свои мс CPU против своих мс стены. Стена сильно больше CPU = ожидание (диск, сеть, БД, sleep). */
        if (meta.cpu != null && total > 0) {
            var ratio = meta.cpu / total
            out.push('CPU time ' + ms(meta.cpu) + ' of wall time ' + ms(total) + ' (' + pct(ratio * 100) + '). ' +
                (ratio < 0.5 ? 'Most of the request is WAITING (I/O, database, network, locks, sleep), not computing.' : ratio > 0.9 ? 'The request is CPU-bound: optimise computation, not I/O.' : 'Mixed CPU and waiting.'))
            var waits = flat.filter(function (f) { return f.ecpu != null && f.ewt > 5 && f.ecpu < f.ewt * 0.3 }).sort(function (a, b) { return (b.ewt - b.ecpu) - (a.ewt - a.ecpu) }).slice(0, 5)
            waits.forEach(function (f) { out.push('Waiting, not computing: `' + f.n + '` own wall ' + ms(f.ewt) + ' vs own CPU ' + ms(f.ecpu) + '. Likely I/O or lock.') })
            var spikes = topBy(flat, 'ecpu', 3, function (f) { return f.ecpu > 5 })
            spikes.forEach(function (f) { out.push('CPU spike: `' + f.n + '` own CPU ' + ms(f.ecpu) + ' over ' + f.ct + ' call(s) (' + ms(f.ecpu / Math.max(f.ct, 1)) + ' per call).') })
        }

        /* Память: проверяем итог, пик и функции, которые оставили больше всего. */
        if (meta.mu != null) {
            out.push('Memory: net allocation by the request ' + bytes(meta.mu) + (meta.pmu != null ? ', peak ' + bytes(meta.pmu) : '') + '.')
            if (meta.pmu != null && meta.mu > 0 && meta.pmu > meta.mu * 4) {
                out.push('Peak memory is much larger than the net allocation: there is a short-lived spike (large array, file, query result or view loaded at once and freed later).')
            }
        }

        topBy(flat, 'emu', 5, function (f) { return f.emu > 256 * 1024 }).forEach(function (f) {
            out.push('Memory hog (own, not nested): `' + f.n + '` +' + bytes(f.emu) + ' over ' + f.ct + ' call(s) (' + bytes(f.emu / Math.max(f.ct, 1)) + ' per call).' +
                (f.ct > 20 && f.emu / Math.max(f.ct, 1) > 4096 ? ' LEAK SUSPECT: allocates on every call and the memory is not given back.' : ''))
        })

        topBy(flat, 'ct', 3, function (f) { return f.ct >= 1000 }).forEach(function (f) {
            out.push('Call explosion: `' + f.n + '` called ' + f.ct + ' times (own time ' + ms(f.ewt) + '). Look for a loop, N+1 or missing cache.')
        })

        if (!out.length) out.push('No obvious hotspot: time and memory are spread evenly.')
        return out
    }

    function profileText(report, context) {
        if (!report) return '# Profile\n\nNo profile data.'
        var meta = report.meta || {}, flat = report.flat || [], lines = []

        lines.push('# Neo profile report', '')
        lines.push('Mode: ' + (report.mode || 'n/a') + (report.mode === 'container' ? ' (DI-container resolves and service calls only, NOT every PHP function)' : ' (xhprof: every PHP function)'))
        lines.push('Times are milliseconds, memory in bytes (shown human-readable). "incl" = with nested calls, "self" = own time only.', '')

        var ctx = Object.assign({}, context || {})
        if (Object.keys(ctx).length) { lines.push('## Context', '', kvLines(ctx), '') }

        lines.push('## Summary', '')
        lines.push(kvLines({
            'Wall time': ms(meta.wt), 'CPU time': meta.cpu != null ? ms(meta.cpu) : null,
            'Net memory': meta.mu != null ? bytes(meta.mu) : null, 'Peak memory': meta.pmu != null ? bytes(meta.pmu) : null,
            'Functions': meta.functions, 'Calls': meta.calls, 'Driver': meta.driver, 'Driver version': meta.version, 'Failed': meta.failed,
        }), '')

        lines.push('## Findings (automatic analysis)', '')
        findings(report).forEach(function (f) { lines.push('- ' + f) })
        lines.push('')
        lines.push('Limits of this report: it is a snapshot of ONE request. A memory leak (growth from request to request in a long-running Swoole worker) and CPU drift ' +
            'show up only by comparing several exports of the same route: if "net memory" or the "Memory hog" functions grow between runs, that is the leak.', '')

        if (flat.length) {
            var cols = ['Function', 'Calls', 'Incl', 'Self', 'Self %', 'CPU self', 'Mem net', 'Mem self']
            var line = function (f) {
                return [f.n, f.ct, ms(f.wt), ms(f.ewt), f.pct != null ? pct(f.pct) : 'n/a', f.ecpu != null ? ms(f.ecpu) : 'n/a', f.mu != null ? bytes(f.mu) : 'n/a', f.emu != null ? bytes(f.emu) : 'n/a']
            }
            var section = function (title, list) { if (list.length) { lines.push('## ' + title, '', table(cols, list.map(line)), '') } }

            section('Top 25 by own time', topBy(flat, 'ewt', 25))
            section('Top 15 by inclusive time', topBy(flat, 'wt', 15))
            section('Top 15 by own CPU', topBy(flat, 'ecpu', 15, function (f) { return f.ecpu > 0 }))
            section('Top 15 by own memory (allocated by the function itself)', topBy(flat, 'emu', 15, function (f) { return f.emu > 0 }))
            section('Top 15 by call count', topBy(flat, 'ct', 15))
        }

        if (report.tree) {
            var path = hotPath(report.tree)
            lines.push('## Hot path (entry point to the heaviest call)', '')
            path.forEach(function (n, i) { lines.push((i + 1) + '. ' + n.n + '  [' + ms(n.v) + ' incl | ' + ms(n.s) + ' self' + (n.m ? ' | ' + bytes(n.m) : '') + ']') })
            lines.push('')
            lines.push('## Full call tree', '')
            lines.push('Indentation = call depth. Format: name [incl | self | xCalls | memory].', '')
            lines.push(fence(treeLines(report.tree)), '')
        }

        if (flat.length) {
            lines.push('## All functions (flat, sorted by own time)', '')
            lines.push(fence(flat.map(function (f) {
                return pad(ms(f.ewt), 11) + pad('x' + f.ct, 8) + pad(ms(f.wt), 11) + pad(f.emu != null ? bytes(f.emu) : '', 10) + f.n
            }).join('\n')), '')
        }

        return lines.join('\n')
    }

    /* ------------------------------------------------------------------ исключение */

    function frameLine(f) {
        var where = f.file ? f.rel + (f.line ? ':' + f.line : '') : '[internal function]'
        var call = f.thrown ? 'THROWN HERE' : f.call
        var args = f.args && f.args.length ? '\n    args: (' + f.args.join(', ') + ')' : ''
        return '#' + f.n + ' ' + call + '\n    at ' + where + '  [' + f.origin + ']' + args
    }

    function codeExcerpt(f, around) {
        if (!f.has_source) return ''
        var src = String(f.code).split('\n'), out = []
        src.forEach(function (text, i) {
            var n = f.start + i
            if (around != null && Math.abs(n - f.line) > around) return
            out.push((n === f.line ? '>' : ' ') + pad(n, 6) + ' ' + text)
        })
        return fence(out.join('\n'), 'php')
    }

    function exceptionText(D, options) {
        options = options || {}
        var out = []
        var first = (D.exceptions || [])[0] || {}

        out.push('# Exception report', '')
        out.push(kvLines({
            Exception: D.class, Message: D.message, Location: D.rel ? D.rel + ':' + D.line : null,
            'HTTP status': D.status ? D.status + ' ' + (D.status_text || '') : null,
            'Exceptions in chain': (D.exceptions || []).length, 'Total frames': D.frame_count,
        }), '')
        out.push('Frame origin: `app` = project code, `framework` = neo/, `vendor` = third-party, `internal` = PHP built-in. ' +
            'Frame args show only types and sizes (values are never exported, they can hold secrets).', '')

        var r = D.request
        if (r) {
            out.push('## Request', '')
            out.push(kvLines({ Method: r.method, URL: r.url, IP: r.ip, 'User-Agent': r.agent }), '')
            if (r.route) out.push('Route:', kvLines({ name: r.route.name, uri: r.route.uri, action: r.route.action, middleware: (r.route.middleware || []).join(', '), params: r.route.params }), '')
            ;[['Headers', r.headers], ['Query', r.query], ['Body', r.input]].forEach(function (p) {
                if (p[1] && Object.keys(p[1]).length) out.push('### ' + p[0], '', fence(JSON.stringify(p[1], null, 2), 'json'), '')
            })
        } else out.push('## Request', '', 'No request context (console or worker).', '')

        var env = D.env || {}
        out.push('## Environment', '')
        out.push(kvLines({
            PHP: env.php, SAPI: env.sapi, OS: env.os, APP_ENV: env.app_env, Timezone: env.timezone,
            'Memory in use': env.memory_usage != null ? bytes(env.memory_usage) : null,
            'Memory peak': env.memory_peak != null ? bytes(env.memory_peak) : null, 'Memory limit': env.memory_limit,
            'Included files': env.included_files, 'Elapsed since request start': env.elapsed_ms != null ? env.elapsed_ms + ' ms' : null, Time: env.time,
        }), '')
        if (env.memory_peak && env.memory_limit) {
            var limit = parseLimit(env.memory_limit)
            if (limit > 0) out.push('Memory peak is ' + pct(env.memory_peak / limit * 100) + ' of memory_limit.' + (env.memory_peak / limit > 0.8 ? ' CLOSE TO THE LIMIT: a memory problem is a likely cause or contributor.' : ''), '')
        }

        ;(D.exceptions || []).forEach(function (e, i) {
            out.push('## ' + (i === 0 ? 'Exception' : 'Previous exception #' + i) + ': ' + e.class, '')
            out.push(kvLines({ Message: e.message, Code: e.code, Location: e.rel + ':' + e.line }), '')
            var focus = (e.frames || [])[e.focus]
            if (focus && focus.has_source) {
                out.push('First frame of project code (usually where to start): `' + focus.rel + ':' + focus.line + '`', '', codeExcerpt(focus, 10), '')
            }
            out.push('### Full stack trace (' + (e.frames || []).length + ' frames, #0 is the throw site)', '')
            out.push(fence((e.frames || []).map(frameLine).join('\n')), '')

            var withCode = (e.frames || []).filter(function (f) { return f.has_source })
            if (withCode.length) {
                out.push('### Source around every frame', '')
                withCode.forEach(function (f) {
                    out.push('#### #' + f.n + ' ' + (f.thrown ? 'throw site' : f.call) + ' — ' + f.rel + ':' + f.line + ' [' + f.origin + ']', '')
                    out.push(codeExcerpt(f, f.origin === 'app' || f.thrown ? 10 : 4), '')
                })
            }
        })

        if (options.includeProfile !== false && D.profile && D.profile.reports) {
            var reports = D.profile.reports
            var rep = reports.xhprof || reports.container
            if (rep) {
                out.push('---', '')
                out.push(profileText(rep, { 'Captured at': 'moment of the exception', Request: r ? r.method + ' ' + r.path : null }))
                if (reports.xhprof && reports.container) out.push('', '(A DI-container profile also exists for this request; open the Profiler tab in the page to export it.)')
            } else out.push('## Profile', '', 'The profiler is enabled but no report was collected for this request.', '')
        } else if (options.includeProfile !== false) {
            out.push('## Profile', '', 'Profiler is off (APP_PROFILER=false): no CPU/memory call profile. Enable it for performance analysis.', '')
        }

        return out.join('\n')
    }

    function parseLimit(v) {
        v = String(v).trim().toUpperCase()
        if (v === '-1') return 0
        var n = parseFloat(v), u = v.slice(-1)
        return u === 'G' ? n * 1073741824 : u === 'M' ? n * 1048576 : u === 'K' ? n * 1024 : n
    }

    /* ------------------------------------------------------------------ файл, буфер, кнопки */

    function download(name, text) {
        var blob = new Blob([text], { type: 'text/markdown;charset=utf-8' })
        var a = document.createElement('a')
        a.href = URL.createObjectURL(blob)
        a.download = name
        document.body.appendChild(a)
        a.click()
        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove() }, 500)
        return Promise.resolve(true)
    }

    function copy(text) {
        if (navigator.clipboard && global.isSecureContext) {
            return navigator.clipboard.writeText(text).then(function () { return true }, function () { return legacyCopy(text) })
        }
        return Promise.resolve(legacyCopy(text))
    }

    function legacyCopy(text) {
        var t = document.createElement('textarea')
        t.value = text
        t.style.cssText = 'position:fixed;opacity:0;top:0;left:0'
        document.body.appendChild(t)
        t.select()
        var ok = false
        try { ok = document.execCommand('copy') } catch (e) { ok = false }
        t.remove()
        return ok
    }

    var SVG = {
        download: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="M7 11l5 5 5-5"/><path d="M5 20h14"/></svg>',
        copy: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/></svg>',
        check: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5 9-10"/></svg>',
    }

    /**
     * Пара кнопок. getText() вызывается в момент клика (отчёт собирается только по запросу).
     * opts: cls (класс кнопок хозяина), labels {export, copy, copied}, wrapCls.
     */
    function buttons(getText, filename, opts) {
        opts = opts || {}
        var labels = Object.assign({ export: 'Экспорт', copy: 'Копировать', copied: 'Скопировано' }, opts.labels || {})
        var wrap = document.createElement('span')
        wrap.className = opts.wrapCls || ''
        wrap.style.cssText = 'display:inline-flex;gap:6px;align-items:center'

        function make(kind, label, title) {
            var b = document.createElement('button')
            b.type = 'button'
            b.className = opts.cls || ''
            b.title = title
            b.style.cssText = 'display:inline-flex;align-items:center;gap:6px'
            b.innerHTML = SVG[kind] + '<span>' + label + '</span>'
            return b
        }

        var exp = make('download', labels.export, 'Скачать .md для ИИ: полный стек вызовов, время, CPU и память')
        var cp = make('copy', labels.copy, 'Скопировать тот же отчёт в буфер обмена')

        function name() {
            var d = new Date(), z = function (n) { return (n < 10 ? '0' : '') + n }
            return (typeof filename === 'function' ? filename() : filename) + '-' + d.getFullYear() + z(d.getMonth() + 1) + z(d.getDate()) + '-' + z(d.getHours()) + z(d.getMinutes()) + z(d.getSeconds()) + '.md'
        }

        exp.addEventListener('click', function () { download(name(), getText()) })
        cp.addEventListener('click', function () {
            Promise.resolve(copy(getText())).then(function (ok) {
                var span = cp.querySelector('span'), icon = cp.firstChild, old = span.textContent, oldIcon = cp.innerHTML
                span.textContent = ok ? labels.copied : 'Не удалось'
                if (ok) cp.innerHTML = SVG.check + '<span>' + labels.copied + '</span>'
                setTimeout(function () { cp.innerHTML = oldIcon }, 1400)
            })
        })

        wrap.appendChild(exp)
        wrap.appendChild(cp)
        return wrap
    }

    var api = { profileText: profileText, exceptionText: exceptionText, buttons: buttons, download: download, copy: copy, findings: findings }
    if (typeof module !== 'undefined' && module.exports) module.exports = api
    global.NeoProfileExport = api
})(typeof window !== 'undefined' ? window : globalThis)
