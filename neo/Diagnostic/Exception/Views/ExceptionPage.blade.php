<!doctype html>
<html lang="ru" data-theme="auto">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
@verbatim
    <style>
        :root {
            --bg:#f1f3f8; --panel:#ffffff; --raise:#f6f7fb; --line:#e0e4ee; --text:#1a2130; --muted:#667085;
            --accent:#2f5fe3; --accent-soft:#e6ecff; --err:#d92d43; --err-soft:#fdecef; --code:#fbfcfe; --focus-bg:#fde8eb;
            --ui:"Inter","Segoe UI",system-ui,-apple-system,sans-serif;
            --mono:"JetBrains Mono","SF Mono",ui-monospace,Consolas,"Liberation Mono",monospace;
            --t-kw:#a626a4; --t-str:#2f8a3b; --t-var:#0b6bcb; --t-com:#8b93a5; --t-num:#c26a00; --t-cls:#8a5a00;
            color-scheme: light;
        }
        :root[data-theme="dark"], :root[data-theme="auto"].is-dark {
            --bg:#0f1117; --panel:#161922; --raise:#1c202b; --line:#272c3a; --text:#e6e9f1; --muted:#8c93a6;
            --accent:#86a8ff; --accent-soft:#1f2a4d; --err:#ff6678; --err-soft:#2e1a20; --code:#11141c; --focus-bg:#3a1b23;
            --t-kw:#d68cf0; --t-str:#8fd48a; --t-var:#7cb7ff; --t-com:#6c7488; --t-num:#f0b25a; --t-cls:#e6c36a;
            color-scheme: dark;
        }
        * { box-sizing:border-box }
        html, body { height:100% }
        body { margin:0; background:var(--bg); color:var(--text); font:14px/1.5 var(--ui); -webkit-font-smoothing:antialiased }
        button { font:inherit; color:inherit }
        :focus-visible { outline:2px solid var(--accent); outline-offset:2px }

        .shell { height:100vh; display:grid; grid-template-rows:auto auto auto minmax(0,1fr); max-width:1480px; margin:0 auto; padding:0 20px }

        .top { display:flex; align-items:center; gap:12px; padding:14px 0 10px; color:var(--muted); font-size:13px }
        .mark { display:grid; place-items:center; width:26px; height:26px; border-radius:8px; background:var(--text); color:var(--bg); font-weight:800; font-size:14px }
        .top b { color:var(--text); font-weight:650 }
        .grow { flex:1 }
        .status { padding:2px 10px; border-radius:999px; background:var(--err-soft); color:var(--err); font-weight:650; font-size:12.5px }
        .ghost { background:none; border:1px solid var(--line); border-radius:8px; padding:4px 10px; cursor:pointer; color:var(--muted) }
        .ghost:hover { color:var(--text); border-color:var(--muted) }

        .head { background:var(--panel); border:1px solid var(--line); border-radius:14px; padding:18px 22px 16px; border-left:4px solid var(--err) }
        .chain { display:flex; gap:6px; flex-wrap:wrap; margin:0 0 10px }
        .chain button { background:var(--raise); border:1px solid var(--line); border-radius:8px; padding:3px 10px; cursor:pointer; color:var(--muted); font-size:12.5px }
        .chain button[aria-pressed="true"] { color:var(--text); border-color:var(--err); background:var(--err-soft) }
        h1 { margin:0; font-size:clamp(20px,2.6vw,28px); line-height:1.2; letter-spacing:-.02em; font-weight:700; overflow-wrap:anywhere }
        h1 small { font-weight:400; color:var(--muted); font-size:.62em; letter-spacing:0; display:block; margin-bottom:2px; font-family:var(--mono) }
        .msg { margin:8px 0 0; font-size:15px; max-height:5.6em; overflow:auto; white-space:pre-wrap; overflow-wrap:anywhere }
        .msg.open { max-height:40vh }
        .where { display:flex; align-items:center; gap:10px; margin-top:12px; color:var(--muted); font:12.5px var(--mono); flex-wrap:wrap }
        .where code { color:var(--text); overflow-wrap:anywhere }
        .chip { background:var(--raise); border:1px solid var(--line); border-radius:6px; padding:1px 7px; font:11.5px var(--ui); cursor:pointer; color:var(--muted) }
        .chip:hover { color:var(--text) }

        .tabs { display:flex; gap:2px; margin-top:14px; border-bottom:1px solid var(--line) }
        .tab { background:none; border:0; border-bottom:2px solid transparent; padding:9px 16px; margin-bottom:-1px; color:var(--muted); cursor:pointer; font-weight:500; display:flex; align-items:center; gap:8px }
        .tab:hover { color:var(--text) }
        .tab[aria-selected="true"] { color:var(--text); border-bottom-color:var(--accent); font-weight:650 }
        .tab .n { background:var(--raise); border:1px solid var(--line); border-radius:999px; padding:0 8px; font-size:12px; color:var(--muted); font-weight:500; font-variant-numeric:tabular-nums }
        .tab .n.heat { color:var(--err) }

        .panes { min-height:0; padding:14px 0 18px }
        .pane { height:100%; min-height:0; overflow:auto }
        .pane[hidden] { display:none }

        /* код */
        .code { background:var(--code); border:1px solid var(--line); border-radius:10px; overflow:hidden }
        .code-h { display:flex; align-items:center; gap:10px; padding:9px 14px; border-bottom:1px solid var(--line); font:12.5px var(--mono); color:var(--muted); flex-wrap:wrap }
        .code-h b { color:var(--text); font-weight:600; overflow-wrap:anywhere }
        .code-b { overflow:auto; font:12.5px/1.65 var(--mono); padding:6px 0 }
        .ln { display:grid; grid-template-columns:56px minmax(0,1fr); min-width:max-content }
        .ln i { text-align:right; padding-right:14px; color:var(--t-com); font-style:normal; user-select:none }
        .ln span { white-space:pre; padding-right:18px }
        .ln.is-focus { background:var(--focus-bg); box-shadow:inset 3px 0 0 var(--err) }
        .ln.is-focus i { color:var(--err); font-weight:700 }
        .k { color:var(--t-kw) } .s { color:var(--t-str) } .v { color:var(--t-var) } .c { color:var(--t-com); font-style:italic } .d { color:var(--t-num) } .t { color:var(--t-cls) }
        .nosrc { padding:26px; color:var(--muted); text-align:center }

        /* обзор */
        .ov { display:grid; grid-template-columns:minmax(0,1.7fr) minmax(300px,1fr); gap:14px; align-items:start }
        @media(max-width:980px){ .ov { grid-template-columns:1fr } }
        .card { background:var(--panel); border:1px solid var(--line); border-radius:12px; padding:14px 16px; min-width:0 }
        .card h3 { margin:0 0 8px; font-size:13.5px; font-weight:650 }
        .mini { display:grid; gap:2px }
        .mini button { display:grid; grid-template-columns:22px minmax(0,1fr); gap:8px; text-align:left; background:none; border:0; border-radius:8px; padding:6px 8px; cursor:pointer }
        .mini button:hover { background:var(--raise) }
        .mini .no { color:var(--muted); font:12px var(--mono); text-align:right; padding-top:1px }
        .mini .cl { font:12.5px var(--mono); overflow-wrap:anywhere }
        .mini .fl { font:11.5px var(--mono); color:var(--muted); overflow-wrap:anywhere }

        /* стек */
        .st { height:100%; display:grid; grid-template-columns:minmax(300px,400px) minmax(0,1fr); gap:14px; min-height:0 }
        @media(max-width:900px){ .st { grid-template-columns:1fr; grid-template-rows:240px minmax(0,1fr) } }
        .st-l { display:grid; grid-template-rows:auto minmax(0,1fr); min-height:0; background:var(--panel); border:1px solid var(--line); border-radius:12px; overflow:hidden }
        .st-t { display:flex; gap:8px; padding:9px 10px; border-bottom:1px solid var(--line); align-items:center; flex-wrap:wrap }
        .st-t input[type=search] { flex:1; min-width:100px; background:var(--raise); border:1px solid var(--line); border-radius:7px; padding:5px 9px; color:var(--text); font:inherit }
        .st-t label { color:var(--muted); font-size:12.5px; display:flex; gap:6px; align-items:center; cursor:pointer; white-space:nowrap }
        .st-list { overflow:auto; min-height:0; margin:0; padding:4px; list-style:none }
        .fr { display:grid; grid-template-columns:3px minmax(0,1fr); gap:10px; width:100%; text-align:left; background:none; border:0; border-radius:8px; padding:7px 9px; cursor:pointer }
        .fr:hover { background:var(--raise) }
        .fr[aria-current="true"] { background:var(--accent-soft) }
        .fr .bar { border-radius:3px; background:var(--line) }
        .fr.o-app .bar { background:var(--accent) }
        .fr.thrown .bar { background:var(--err) }
        .fr .cl { font:12.5px var(--mono); overflow-wrap:anywhere; display:block }
        .fr.o-framework .cl, .fr.o-internal .cl, .fr.o-vendor .cl { color:var(--muted) }
        .fr .fl { font:11.5px var(--mono); color:var(--muted); display:block; overflow-wrap:anywhere }
        .st-r { min-height:0; overflow:auto }
        .empty { padding:30px; text-align:center; color:var(--muted) }

        /* запрос */
        .rq { display:grid; grid-template-columns:repeat(auto-fill,minmax(420px,1fr)); gap:14px; align-items:start }
        @media(max-width:520px){ .rq { grid-template-columns:1fr } }
        .kv { display:grid; grid-template-columns:minmax(110px,32%) minmax(0,1fr); gap:5px 14px; margin:0; font-size:13px }
        .kv dt { color:var(--muted); overflow-wrap:anywhere; font-family:var(--mono); font-size:12px; padding-top:1px }
        .kv dd { margin:0; font:12.5px var(--mono); overflow-wrap:anywhere }
        .kv dd.sec { color:var(--muted) }
        .none { color:var(--muted); font-size:13px }

        /* профайлер */
        .pr { display:grid; gap:14px }
        .note { border:1px solid var(--line); background:var(--panel); border-radius:12px; padding:14px 16px }
        .note.warn { border-color:var(--err); background:var(--err-soft) }
        .note b { display:block; margin-bottom:3px }
        .note code { font:12.5px var(--mono); background:var(--raise); padding:1px 6px; border-radius:5px }
        .modes { display:flex; gap:6px; align-items:center; flex-wrap:wrap; color:var(--muted); font-size:13px }
        .modes button { background:var(--panel); border:1px solid var(--line); border-radius:8px; padding:4px 12px; cursor:pointer; color:var(--muted) }
        .modes button[aria-pressed="true"] { color:var(--text); border-color:var(--accent); background:var(--accent-soft) }
        .npv { --npv-bg:var(--panel); --npv-soft:var(--raise); --npv-line:var(--line); --npv-text:var(--text); --npv-muted:var(--muted); --npv-accent:var(--accent); --npv-hot:var(--err); --npv-font:var(--ui); --npv-mono:var(--mono) }
    </style>
@endverbatim
</head>
<body>
<script type="application/json" id="neo-data">{!! $payload !!}</script>
@verbatim
<div class="shell" id="app"></div>
@endverbatim
<script>{!! $viewer !!}</script>
@verbatim
<script>
(function () {
    'use strict'

    const D = JSON.parse(document.getElementById('neo-data').textContent)
    const root = document.getElementById('app')
    const state = { tab: 'overview', ex: 0, frame: null, app: false, q: '' }
    const rootEl = document.documentElement

    /* ---------- помощники */

    function h(tag, attrs, kids) {
        const n = document.createElement(tag)
        for (const k in attrs || {}) {
            const v = attrs[k]
            if (v == null || v === false) continue
            if (k === 'class') n.className = v
            else if (k === 'text') n.textContent = v
            else if (k.slice(0, 2) === 'on') n.addEventListener(k.slice(2), v)
            else n.setAttribute(k, v === true ? '' : v)
        }
        ;[].concat(kids == null ? [] : kids).forEach((c) => { if (c != null && c !== false) n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c) })
        return n
    }

    function copy(text, button) {
        const done = () => { const old = button.textContent; button.textContent = 'Скопировано'; setTimeout(() => { button.textContent = old }, 1200) }
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, () => {})
        else {
            const t = h('textarea', { style: 'position:fixed;opacity:0' })
            t.value = text
            document.body.appendChild(t); t.select()
            try { document.execCommand('copy'); done() } catch (e) { /* без буфера */ }
            t.remove()
        }
    }

    /* ---------- тема */

    function applyTheme(mode) {
        rootEl.setAttribute('data-theme', mode === 'light' ? 'light' : mode === 'dark' ? 'dark' : 'auto')
        const dark = mode === 'dark' || (mode !== 'light' && matchMedia('(prefers-color-scheme: dark)').matches)
        rootEl.classList.toggle('is-dark', dark && mode === 'auto')
    }
    let theme = 'auto'
    try { theme = localStorage.getItem('neo-theme') || 'auto' } catch (e) { /* хранилище недоступно */ }
    applyTheme(theme)
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => applyTheme(theme))
    const isDark = () => rootEl.classList.contains('is-dark') || rootEl.getAttribute('data-theme') === 'dark'

    /* ---------- подсветка PHP */

    const KW = new Set('abstract and array as break callable case catch class clone const continue declare default do echo else elseif empty enddeclare endfor endforeach endif endswitch endwhile enum extends final finally fn for foreach function global goto if implements include include_once instanceof insteadof interface isset list match namespace new null or print private protected public readonly require require_once return self parent static switch throw trait true false try unset use var while xor yield'.split(' '))
    const TOKEN = /(\/\/[^\n]*|#(?!\[)[^\n]*|\/\*[\s\S]*?(?:\*\/|$))|('(?:[^'\\]|\\.)*'?|"(?:[^"\\]|\\.)*"?)|(\$[A-Za-z_]\w*)|(\b\d[\d_]*(?:\.\d+)?\b)|([A-Za-z_\\][\w\\]*)|([\s\S])/g

    function highlight(code) {
        const lines = [[]]
        const push = (cls, text) => {
            text.split('\n').forEach((part, i) => {
                if (i) lines.push([])
                if (part) lines[lines.length - 1].push([cls, part])
            })
        }
        let prev = ''
        code.replace(TOKEN, (m, com, str, vr, nm, id, other) => {
            if (com) push('c', com)
            else if (str) push('s', str)
            else if (vr) push('v', vr)
            else if (nm) push('d', nm)
            else if (id) push(KW.has(id) ? 'k' : (/^[A-Z]/.test(id.replace(/^.*\\/, '')) || /^(new|extends|implements|instanceof|use|catch)$/.test(prev)) ? 't' : '', id)
            else push('', other)
            if (id) prev = id
            else if (other && /\S/.test(other)) prev = ''
            return m
        })
        return lines
    }

    function codeBlock(frame) {
        if (!frame.has_source) return h('div', { class: 'nosrc', text: 'Исходник недоступен: внутренний вызов PHP или файл нельзя прочитать.' })
        const lines = highlight(frame.code)
        return h('div', { class: 'code-b' }, lines.map((parts, i) => {
            const n = frame.start + i
            return h('div', { class: 'ln' + (n === frame.line ? ' is-focus' : '') }, [
                h('i', { text: n }),
                h('span', null, parts.length ? parts.map(([c, t]) => h('span', { class: c, text: t, style: 'padding:0' })) : ' '),
            ])
        }))
    }

    function codePanel(frame) {
        return h('div', { class: 'code' }, [
            h('div', { class: 'code-h' }, [
                h('b', { text: frame.rel + (frame.line ? ':' + frame.line : '') }),
                h('span', { class: 'grow' }),
                h('button', { class: 'chip', type: 'button', text: 'Копировать путь', onclick: (e) => copy(frame.file + (frame.line ? ':' + frame.line : ''), e.target) }),
            ]),
            codeBlock(frame),
        ])
    }

    /* ---------- каркас */

    const ex = () => D.exceptions[state.ex]
    const frameList = () => ex().frames

    function chrome() {
        const e = ex()
        const head = h('section', { class: 'head' }, [
            D.exceptions.length > 1 && h('div', { class: 'chain' }, D.exceptions.map((x, i) => h('button', {
                type: 'button', 'aria-pressed': String(i === state.ex), title: x.class,
                text: (i + 1) + '. ' + x.short + (x.previous ? ' (предыдущее)' : ''),
                onclick: () => { state.ex = i; state.frame = null; render() },
            }))),
            h('h1', null, [e.namespace && h('small', { text: e.namespace }), e.short]),
            h('p', { class: 'msg', text: e.message || '(без сообщения)', id: 'msg' }),
            h('div', { class: 'where' }, [
                h('code', { text: e.rel + ':' + e.line }),
                e.message.length > 260 && h('button', { class: 'chip', type: 'button', text: 'Показать целиком', onclick: (ev) => { const m = document.getElementById('msg'); m.classList.toggle('open'); ev.target.textContent = m.classList.contains('open') ? 'Свернуть' : 'Показать целиком' } }),
            ]),
        ])

        const tabs = [['overview', 'Обзор'], ['stack', 'Стек', frameList().length], ['request', 'Запрос']]
        if (D.profile) tabs.push(['profile', 'Профайлер', D.profile.reports && (D.profile.reports.xhprof || D.profile.reports.container) ? NeoProfile.fmt.ms((D.profile.reports.xhprof || D.profile.reports.container).meta.wt) : null, true])

        const nav = h('nav', { class: 'tabs', role: 'tablist' }, tabs.map(([id, title, badge, heat]) => h('button', {
            class: 'tab', type: 'button', role: 'tab', 'aria-selected': String(state.tab === id), 'data-tab': id,
            onclick: () => { state.tab = id; render() },
        }, [title, badge != null && h('span', { class: 'n' + (heat ? ' heat' : ''), text: String(badge) })])))

        const top = h('header', { class: 'top' }, [
            h('span', { class: 'mark', text: 'N' }), h('b', { text: 'Neo Diagnostic' }),
            h('span', { class: 'grow' }),
            h('span', { class: 'status', text: D.status + ' ' + D.status_text }),
            h('button', { class: 'ghost', type: 'button', title: 'Сменить тему', text: isDark() ? 'Светлая' : 'Тёмная', onclick: () => { theme = isDark() ? 'light' : 'dark'; try { localStorage.setItem('neo-theme', theme) } catch (e) { /* ok */ } applyTheme(theme); render() } }),
        ])

        const panes = h('main', { class: 'panes' }, h('div', { class: 'pane', id: 'pane' }))
        root.textContent = ''
        ;[top, head, nav, panes].forEach((n) => root.appendChild(n))
        return document.getElementById('pane')
    }

    /* ---------- вкладки */

    function overview(pane) {
        const list = frameList()
        const focus = list[ex().focus] || list[0]
        const thrown = list[0]
        const side = h('div', { class: 'card' }, [
            h('h3', { text: 'Цепочка вызовов' }),
            h('div', { class: 'mini' }, list.slice(0, 9).map((f, i) => h('button', { type: 'button', onclick: () => { state.tab = 'stack'; state.frame = f.id; render() } }, [
                h('span', { class: 'no', text: f.thrown ? '!' : f.n }),
                h('span', null, [h('span', { class: 'cl', text: f.call }), h('span', { class: 'fl', style: 'display:block', text: f.rel + (f.line ? ':' + f.line : '') })]),
            ]))),
            list.length > 9 && h('p', { class: 'none', text: 'и ещё ' + (list.length - 9) + ' кадров на вкладке «Стек»' }),
        ])
        pane.appendChild(h('div', { class: 'ov' }, [
            h('div', { style: 'display:grid;gap:14px;min-width:0' }, [
                focus !== thrown && h('div', { class: 'none', text: 'Первый кадр вашего кода (исключение выброшено в ' + thrown.rel + ':' + thrown.line + ')' }),
                codePanel(focus),
            ]),
            side,
        ]))
    }

    function stack(pane) {
        const list = frameList()
        if (state.frame == null || !list.some((f) => f.id === state.frame)) state.frame = (list[ex().focus] || list[0]).id

        const visible = () => list.filter((f) => (!state.app || f.origin === 'app' || f.thrown) && (!state.q || (f.call + f.rel).toLowerCase().indexOf(state.q) >= 0))
        const right = h('div', { class: 'st-r' })
        const ul = h('ul', { class: 'st-list' })

        const select = (id) => { state.frame = id; paint() }
        function paint() {
            const vis = visible()
            ul.textContent = ''
            vis.forEach((f) => ul.appendChild(h('li', null, h('button', {
                class: 'fr o-' + f.origin + (f.thrown ? ' thrown' : ''), type: 'button', 'data-id': f.id, 'aria-current': String(f.id === state.frame),
                onclick: () => select(f.id),
            }, [h('span', { class: 'bar' }), h('span', null, [h('span', { class: 'cl', text: (f.thrown ? '! ' : '#' + f.n + ' ') + f.call }), h('span', { class: 'fl', text: f.rel + (f.line ? ':' + f.line : '') })])]))))
            if (!vis.length) ul.appendChild(h('li', { class: 'empty', text: 'Ничего не найдено' }))
            const f = list.find((x) => x.id === state.frame)
            right.textContent = ''
            if (f) right.appendChild(h('div', { style: 'display:grid;gap:10px' }, [h('div', { style: 'font:13px var(--mono);overflow-wrap:anywhere;padding:0 2px', text: f.call }), codePanel(f)]))
            const cur = ul.querySelector('[aria-current="true"]')
            cur && cur.scrollIntoView({ block: 'nearest' })
        }

        const search = h('input', { type: 'search', placeholder: 'Фильтр по кадрам', value: state.q, oninput: (e) => { state.q = e.target.value.trim().toLowerCase(); paint() } })
        const only = h('input', { type: 'checkbox', onchange: (e) => { state.app = e.target.checked; paint() } })
        only.checked = state.app

        pane.appendChild(h('div', { class: 'st' }, [
            h('div', { class: 'st-l' }, [h('div', { class: 'st-t' }, [search, h('label', null, [only, 'Только мой код'])]), ul]),
            right,
        ]))
        paint()

        pane.onkeydown = null
        window.onkeydown = (e) => {
            if (state.tab !== 'stack' || /INPUT|TEXTAREA/.test(document.activeElement.tagName)) return
            const vis = visible(), i = vis.findIndex((f) => f.id === state.frame)
            if (e.key === 'j' || e.key === 'ArrowDown') { vis[i + 1] && select(vis[i + 1].id); e.preventDefault() }
            if (e.key === 'k' || e.key === 'ArrowUp') { vis[i - 1] && select(vis[i - 1].id); e.preventDefault() }
        }
    }

    function kv(obj, title) {
        const keys = Object.keys(obj || {})
        return h('div', { class: 'card' }, [
            h('h3', { text: title }),
            keys.length ? h('dl', { class: 'kv' }, keys.flatMap((k) => {
                const v = obj[k]
                const text = v !== null && typeof v === 'object' ? JSON.stringify(v) : String(v)
                return [h('dt', { text: k }), h('dd', { class: /^•+$/.test(text) ? 'sec' : '', text: text === '' ? '—' : text })]
            })) : h('p', { class: 'none', text: 'Пусто' }),
        ])
    }

    function request(pane) {
        const r = D.request, env = D.env || {}
        const cards = []
        if (r) {
            cards.push(kv({ 'Метод': r.method, 'Адрес': r.url, 'IP': r.ip, 'User-Agent': r.agent }, 'Запрос'))
            cards.push(r.route
                ? kv({ 'Имя': r.route.name || '—', 'Шаблон': r.route.uri, 'Действие': r.route.action, 'Middleware': (r.route.middleware || []).join(', ') || '—', ...Object.fromEntries(Object.entries(r.route.params || {}).map(([k, v]) => ['{' + k + '}', v])) }, 'Роут')
                : h('div', { class: 'card' }, [h('h3', { text: 'Роут' }), h('p', { class: 'none', text: 'Роут не найден или исключение выброшено до маршрутизации.' })]))
            cards.push(kv(r.headers, 'Заголовки'))
            cards.push(kv(r.query, 'Query'))
            cards.push(kv(r.input, 'Тело запроса'))
        } else cards.push(h('div', { class: 'card' }, [h('h3', { text: 'Запрос' }), h('p', { class: 'none', text: 'Контекст запроса недоступен (консоль или воркер).' })]))

        const mem = env.memory_peak ? NeoProfile.fmt.bytes(env.memory_peak) : null
        cards.push(kv({ PHP: env.php, SAPI: env.sapi, 'ОС': env.os, 'APP_ENV': env.app_env, 'Часовой пояс': env.timezone, 'Пик памяти': mem, 'Лимит памяти': env.memory_limit, 'С начала запроса': env.elapsed_ms != null ? env.elapsed_ms + ' мс' : null, 'Время': env.time }, 'Окружение'))
        pane.appendChild(h('div', { class: 'rq' }, cards))
    }

    function profile(pane) {
        const p = D.profile, d = p.deep || {}
        const wrap = h('div', { class: 'pr' })
        const reports = p.reports || {}
        const have = Object.keys(reports)

        const info = []
        if (d.error) info.push(h('div', { class: 'note warn' }, [h('b', { text: 'Глубокий режим не запустился' }), d.error]))
        else if (!have.includes('xhprof') && d.configured !== 'off' && !d.available && d.problem) info.push(h('div', { class: 'note warn' }, [h('b', { text: 'xhprof недоступен' }), d.problem]))
        if (p.failure) info.push(h('div', { class: 'note warn' }, [h('b', { text: 'Профилировщик не собрал отчёт' }), p.failure]))

        if (!have.length) {
            info.push(h('div', { class: 'note' }, [
                h('b', { text: 'Пока нет данных профиля' }),
                'Профилировщик включён, но в этом запросе ничего не собралось. Глубокий режим (граф вызовов всех функций) запускается так: ',
                h('code', { text: 'PROFILER_DEEP=always' }), ' в .env, либо ', h('code', { text: 'profiler()->deep()' }), ' в коде, либо во вкладке «Профилировщик» админки (режим armed, режим по умолчанию).',
            ]))
        } else if (!have.includes('xhprof') && d.available) {
            info.push(h('div', { class: 'note' }, [h('b', { text: 'Показан профиль контейнера' }), 'Для графа вызовов всех функций включите глубокий режим: ', h('code', { text: 'profiler()->deep()' }), ' в начале запроса или ', h('code', { text: 'PROFILER_DEEP=always' }), '.']))
        }
        info.forEach((n) => wrap.appendChild(n))

        if (have.length) {
            const holder = h('div')
            const names = { xhprof: 'xhprof: все функции', container: 'Контейнер: сервисы' }
            let cur = have[0]
            const modes = h('div', { class: 'modes' })
            const show = (k) => { cur = k; NeoProfile.mount(holder, reports[k]); modes.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.k === k))) }
            if (have.length > 1) { modes.appendChild(h('span', { text: 'Режим:' })); have.forEach((k) => modes.appendChild(h('button', { type: 'button', 'data-k': k, 'aria-pressed': String(k === cur), text: names[k], onclick: () => show(k) }))); wrap.appendChild(modes) }
            wrap.appendChild(holder)
            show(cur)
        }
        pane.appendChild(wrap)
    }

    function render() {
        const pane = chrome()
        ;({ overview, stack, request, profile })[state.tab](pane)
    }

    window.addEventListener('keydown', (e) => {
        if (e.ctrlKey || e.metaKey || e.altKey || /INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) return
        const order = ['overview', 'stack', 'request'].concat(D.profile ? ['profile'] : [])
        const i = parseInt(e.key, 10)
        if (i >= 1 && i <= order.length) { state.tab = order[i - 1]; render() }
    })

    render()
})()
</script>
@endverbatim
</body>
</html>
