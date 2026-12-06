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
        /* Палитра Neo: нейтральный графит и один яркий фиолетовый акцент (как у дебагбара). Синего в интерфейсе нет. */
        :root {
            --bg:#f2f2f4; --panel:#ffffff; --raise:#f6f6f8; --line:#dedee4; --line2:#c9c9d2;
            --text:#16161b; --text2:#3b3b46; --muted:#62626f;
            --accent:#7c3aed; --accent-soft:#eee5fd; --accent-line:#b79af0;
            --err:#c8243c; --err-soft:#fbe9ec; --ok:#17803d;
            --ui:"Inter","Segoe UI",system-ui,-apple-system,sans-serif;
            --mono:"JetBrains Mono","Cascadia Code","SF Mono",ui-monospace,Consolas,"Liberation Mono",monospace;
            color-scheme: light;
        }
        :root[data-theme="dark"], :root[data-theme="auto"].is-dark {
            --bg:#0c0c0f; --panel:#141417; --raise:#1c1c21; --line:#2a2a31; --line2:#3a3a44;
            --text:#f3f3f7; --text2:#d0d0da; --muted:#9b9baa;
            --accent:#a855f7; --accent-soft:rgba(168,85,247,.17); --accent-line:rgba(192,132,252,.55);
            --err:#ff6b7d; --err-soft:rgba(255,107,125,.14); --ok:#4ade80;
            color-scheme: dark;
        }
        /* Darcula: код всегда на тёмном, в любой теме страницы. */
        .code {
            --d-bg:#2b2b2b; --d-gutter:#313335; --d-gutter-fg:#7a7d80; --d-fg:#a9b7c6; --d-kw:#cc7832; --d-str:#6a8759;
            --d-var:#9876aa; --d-num:#6897bb; --d-com:#808080; --d-fn:#ffc66d; --d-attr:#bbb529; --d-line:#323232;
            --d-err-bg:rgba(255,92,92,.16); --d-err-fg:#ff7b7b;
        }
        * { box-sizing:border-box }
        html, body { height:100% }
        body { margin:0; background:var(--bg); color:var(--text); font:14px/1.5 var(--ui); -webkit-font-smoothing:antialiased }
        button { font:inherit; color:inherit }
        :focus-visible { outline:2px solid var(--accent); outline-offset:2px }

        .shell { height:100vh; display:grid; grid-template-rows:auto auto auto minmax(0,1fr); max-width:1560px; margin:0 auto; padding:0 24px }

        /* верхняя строка */
        .top { display:flex; align-items:center; gap:14px; padding:14px 0 12px; border-bottom:1px solid var(--line) }
        .mark { display:grid; place-items:center; width:26px; height:26px; border-radius:7px; background:var(--accent); color:#fff; font-weight:800; font-size:14px }
        .top .brand { font-weight:700; letter-spacing:-.01em }
        .top .req { font:12.5px var(--mono); color:var(--muted); min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap }
        .top .req b { color:var(--text2); font-weight:600 }
        .grow { flex:1 }
        .status { font:700 13px var(--mono); color:var(--err); white-space:nowrap }
        .status span { color:var(--muted); font-weight:500; margin-left:6px }
        .ghost { background:var(--panel); border:1px solid var(--line2); border-radius:8px; padding:5px 11px; cursor:pointer; color:var(--text2); font-size:13px }
        .ghost:hover { color:var(--text); border-color:var(--accent) }

        /* заголовок ошибки: без карточки, сам текст держит иерархию */
        .head { padding:22px 0 6px }
        .chain { display:flex; gap:18px; flex-wrap:wrap; margin:0 0 14px }
        .chain button { background:none; border:0; border-bottom:2px solid transparent; padding:2px 0; cursor:pointer; color:var(--muted); font-size:13px }
        .chain button:hover { color:var(--text) }
        .chain button[aria-pressed="true"] { color:var(--text); font-weight:650; border-bottom-color:var(--accent) }
        h1 { margin:0; font:700 clamp(24px,3vw,34px)/1.15 var(--ui); letter-spacing:-.025em; overflow-wrap:anywhere }
        h1 .ns { display:block; font:500 13px var(--mono); letter-spacing:0; color:var(--muted); margin-bottom:6px }
        .msg { margin:14px 0 0; max-width:110ch; font-size:17px; line-height:1.5; color:var(--text); max-height:6.6em; overflow:auto; white-space:pre-wrap; overflow-wrap:anywhere }
        .msg.open { max-height:40vh }
        .where { display:flex; align-items:center; gap:12px; margin-top:14px; font:13px var(--mono); color:var(--muted); flex-wrap:wrap }
        .where b { color:var(--text); font-weight:650; overflow-wrap:anywhere }
        .chip { background:var(--panel); border:1px solid var(--line2); border-radius:6px; padding:2px 9px; font:12px var(--ui); cursor:pointer; color:var(--text2) }
        .chip:hover { color:var(--text); border-color:var(--accent) }

        .tabs { display:flex; gap:4px; margin-top:16px; border-bottom:1px solid var(--line) }
        .tab { background:none; border:0; border-bottom:2px solid transparent; padding:10px 16px; margin-bottom:-1px; color:var(--muted); cursor:pointer; font-weight:550; display:flex; align-items:center; gap:8px }
        .tab:hover { color:var(--text) }
        .tab[aria-selected="true"] { color:var(--text); border-bottom-color:var(--accent); font-weight:700 }
        .tab .n { font:600 12px var(--mono); color:var(--muted); font-variant-numeric:tabular-nums }
        .tab[aria-selected="true"] .n { color:var(--accent) }
        .tab .n.heat { color:var(--err) }

        .panes { min-height:0; padding:16px 0 20px }
        .pane { height:100%; min-height:0; overflow:auto }

        /* код (Darcula) */
        .code { background:var(--d-bg); border:1px solid #1e1e1e; border-radius:10px; overflow:hidden; color:var(--d-fg) }
        .code-h { display:flex; align-items:center; gap:10px; padding:9px 14px; background:#3c3f41; border-bottom:1px solid #1e1e1e; font:12.5px var(--mono); color:#bbbbbb; flex-wrap:wrap }
        .code-h b { color:#e6e6e6; font-weight:650; overflow-wrap:anywhere }
        .code-h .chip { background:#4b4d50; border-color:#5a5d60; color:#d4d4d4 }
        .code-h .chip:hover { color:#fff; border-color:var(--accent) }
        .code-b { overflow:auto; font:13px/1.7 var(--mono); padding:6px 0 }
        .ln { display:grid; grid-template-columns:62px minmax(0,1fr); min-width:max-content }
        .ln i { text-align:right; padding-right:14px; background:var(--d-gutter); color:var(--d-gutter-fg); font-style:normal; user-select:none }
        .ln span { white-space:pre; padding:0 18px 0 14px }
        .ln.is-focus { background:var(--d-err-bg) }
        .ln.is-focus i { color:var(--d-err-fg); font-weight:700; background:rgba(255,92,92,.12) }
        .k { color:var(--d-kw) } .s { color:var(--d-str) } .v { color:var(--d-var) } .c { color:var(--d-com); font-style:italic }
        .d { color:var(--d-num) } .t { color:var(--d-fg) } .f { color:var(--d-fn) } .a { color:var(--d-attr) } .p { color:var(--d-var) }
        .nosrc { padding:28px; color:#9a9a9a; text-align:center }

        /* стек */
        .st { height:100%; display:grid; grid-template-columns:minmax(340px,460px) minmax(0,1fr); gap:20px; min-height:0 }
        @media(max-width:900px){ .st { grid-template-columns:1fr; grid-template-rows:260px minmax(0,1fr) } }
        .st-l { display:grid; grid-template-rows:auto minmax(0,1fr); min-height:0; background:var(--panel); border:1px solid var(--line2); border-radius:12px; overflow:hidden }
        .st-t { display:flex; gap:10px; padding:10px 12px; border-bottom:1px solid var(--line); align-items:center; flex-wrap:wrap }
        .st-t input[type=search] { flex:1; min-width:110px; background:var(--raise); border:1px solid var(--line2); border-radius:8px; padding:6px 10px; color:var(--text); font:inherit }
        .st-t label { color:var(--text2); font-size:13px; display:flex; gap:6px; align-items:center; cursor:pointer; white-space:nowrap }
        .st-list { overflow:auto; min-height:0; margin:0; padding:6px; list-style:none }
        .fr { display:grid; grid-template-columns:34px minmax(0,1fr); gap:8px; width:100%; text-align:left; background:none; border:0; border-radius:8px; padding:9px 10px; cursor:pointer }
        .fr:hover { background:var(--raise) }
        .fr[aria-current="true"] { background:var(--accent-soft); box-shadow:inset 0 0 0 1px var(--accent-line) }
        .fr .no { font:600 12px/1.6 var(--mono); text-align:right; color:var(--muted); font-variant-numeric:tabular-nums }
        .fr.o-app .no { color:var(--accent); font-weight:800 }
        .fr.thrown .no { color:var(--err); font-weight:800 }
        .fr .cl { font:13px/1.45 var(--mono); overflow-wrap:anywhere; display:block; color:var(--text) }
        .fr .cl .ns { color:var(--muted) }
        .fr .cl b { font-weight:750 }
        .fr .fl { font:12px/1.45 var(--mono); color:var(--muted); display:block; overflow-wrap:anywhere; margin-top:1px }
        .fr .fl b { color:var(--text2); font-weight:650 }
        .fr.o-app .fl b { color:var(--text) }
        .fr.o-framework .cl, .fr.o-vendor .cl, .fr.o-internal .cl { color:var(--text2) }
        .fr.o-framework .cl b, .fr.o-vendor .cl b, .fr.o-internal .cl b { font-weight:650 }
        .fr .tag { font:600 10.5px var(--ui); color:var(--accent); margin-left:6px; vertical-align:1px }
        .st-r { min-height:0; overflow:auto; display:grid; gap:12px; align-content:start }
        .fn-h { padding:2px 2px 0 }
        .fn-h .sig { font:700 15px/1.4 var(--mono); overflow-wrap:anywhere }
        .fn-h .sig .ns { color:var(--muted); font-weight:500 }
        .fn-h .args { margin-top:6px; font:12.5px var(--mono); color:var(--muted); overflow-wrap:anywhere }
        .fn-h .args b { color:var(--text2); font-weight:600 }
        .empty { padding:30px; text-align:center; color:var(--muted) }

        /* запрос: документ из разделов, без карточек */
        .rq { max-width:1180px; display:grid; gap:30px }
        .rq-line { display:flex; align-items:baseline; gap:14px; flex-wrap:wrap; font:15px var(--mono); overflow-wrap:anywhere }
        .rq-line .m { font-weight:800; color:var(--accent) }
        .rq-line .u { color:var(--text) }
        .rq-cols { display:grid; grid-template-columns:repeat(auto-fit,minmax(460px,1fr)); gap:30px 48px; align-items:start }
        @media(max-width:560px){ .rq-cols { grid-template-columns:1fr } }
        .sec h3 { margin:0 0 6px; padding-bottom:8px; font:700 15px var(--ui); border-bottom:2px solid var(--text); display:flex; align-items:baseline; justify-content:space-between }
        .sec h3 small { font:500 12px var(--mono); color:var(--muted) }
        .kv { display:grid; grid-template-columns:minmax(120px,34%) minmax(0,1fr); margin:0 }
        .kv dt, .kv dd { padding:7px 0; border-bottom:1px solid var(--line); margin:0 }
        .kv dt { color:var(--muted); font:12.5px var(--mono); overflow-wrap:anywhere; padding-right:16px }
        .kv dd { font:13px var(--mono); overflow-wrap:anywhere; color:var(--text) }
        .kv dd.sec-v { color:var(--muted); letter-spacing:.1em }
        .none { color:var(--muted); font-size:13px; padding:8px 0 }

        /* профайлер: сам отчёт рисует neo-profile-view.js, здесь только плашки и переключатель */
        .pr { display:grid; gap:16px }
        .note { border:1px solid var(--accent-line); background:var(--accent-soft); color:var(--text); border-radius:10px; padding:14px 16px; line-height:1.55 }
        .note.warn { border-color:var(--err); background:var(--err-soft) }
        .note b { display:block; margin-bottom:4px; font-weight:700; color:var(--text) }
        .note code { font:12.5px var(--mono); background:var(--panel); color:var(--text); border:1px solid var(--line2); padding:1px 7px; border-radius:5px }
        .modes { display:flex; gap:8px; align-items:center; flex-wrap:wrap; color:var(--text2); font-size:13px }
        .modes button { background:var(--panel); border:1px solid var(--line2); border-radius:8px; padding:5px 13px; cursor:pointer; color:var(--text2) }
        .modes button[aria-pressed="true"] { color:var(--text); font-weight:650; border-color:var(--accent); background:var(--accent-soft) }
        .npv { --npv-bg:var(--panel); --npv-soft:var(--raise); --npv-line:var(--line); --npv-text:var(--text); --npv-muted:var(--muted); --npv-accent:var(--accent); --npv-hot:var(--err); --npv-font:var(--ui); --npv-mono:var(--mono) }
        .npv .npv-btn svg { flex:none }
    </style>
@endverbatim
</head>
<body>
<script type="application/json" id="neo-data">{!! $payload !!}</script>
@verbatim
<div class="shell" id="app"></div>
@endverbatim
<script>{!! $exporter !!}</script>
<script>{!! $viewer !!}</script>
@verbatim
<script>
(function () {
    'use strict'

    const D = JSON.parse(document.getElementById('neo-data').textContent)
    const root = document.getElementById('app')
    const state = { tab: 'stack', ex: 0, frame: null, app: false, q: '' }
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
        if (window.NeoProfileExport) NeoProfileExport.copy(text).then((ok) => ok && done())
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

    /* ---------- подсветка PHP (палитра Darcula задана в CSS) */

    const KW = new Set('abstract and array as break callable case catch class clone const continue declare default do echo else elseif empty enddeclare endfor endforeach endif endswitch endwhile enum extends final finally fn for foreach function global goto if implements include include_once instanceof insteadof interface isset list match namespace new null or print private protected public readonly require require_once return self parent static switch throw trait true false try unset use var while xor yield'.split(' '))
    const TOKEN = /(\/\/[^\n]*|#(?!\[)[^\n]*|\/\*[\s\S]*?(?:\*\/|$))|(#\[[^\]\n]*\]?)|('(?:[^'\\]|\\.)*'?|"(?:[^"\\]|\\.)*"?)|(\$[A-Za-z_]\w*)|(\b\d[\d_]*(?:\.\d+)?\b)|(<\?php|\?>)|(->|::)([A-Za-z_]\w*)(\s*\()?|([A-Za-z_\\][\w\\]*)|([\s\S])/g

    function highlight(code) {
        const lines = [[]]
        const push = (cls, text) => {
            text.split('\n').forEach((part, i) => {
                if (i) lines.push([])
                if (part) lines[lines.length - 1].push([cls, part])
            })
        }
        let prev = ''
        code.replace(TOKEN, (m, com, attr, str, vr, nm, tag, arrow, member, call, id, other) => {
            if (com) push('c', com)
            else if (attr) push('a', attr)
            else if (str) push('s', str)
            else if (vr) push('v', vr)
            else if (nm) push('d', nm)
            else if (tag) push('k', tag)
            else if (arrow) { push('', arrow); push(call ? '' : 'p', member); call && push('', call) }
            else if (id) push(prev === 'function' ? 'f' : KW.has(id) ? 'k' : 't', id)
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
    const req = D.request

    /* Имя вызова: пространство имён бледнее, класс и метод жирно. */
    function callNode(f) {
        if (f.thrown) return h('span', { class: 'cl' }, [h('b', { text: state.ex === 0 ? 'Здесь выброшено исключение' : 'Здесь выброшено предыдущее исключение' })])
        if (!f.class) return h('span', { class: 'cl' }, [h('b', { text: f.call })])
        const i = f.class.lastIndexOf('\\')
        return h('span', { class: 'cl' }, [h('span', { class: 'ns', text: f.class.slice(0, i + 1) }), h('b', { text: f.class.slice(i + 1) + f.call.slice(f.class.length) })])
    }

    function pathNode(f) {
        if (!f.file) return h('span', { class: 'fl', text: '[внутренний вызов PHP]' })
        const i = f.rel.lastIndexOf('/')
        return h('span', { class: 'fl' }, [f.rel.slice(0, i + 1), h('b', { text: f.rel.slice(i + 1) }), f.line ? h('span', { style: 'white-space:nowrap', text: ':' + f.line }) : ''])
    }

    function chrome() {
        const e = ex()
        const nsEnd = e.class.lastIndexOf('\\')

        const top = h('header', { class: 'top' }, [
            h('span', { class: 'mark', text: 'N' }), h('span', { class: 'brand', text: 'Neo' }),
            req && h('span', { class: 'req' }, [h('b', { text: req.method }), ' ' + req.path]),
            h('span', { class: 'grow' }),
            h('span', { class: 'status' }, [String(D.status), h('span', { text: D.status_text })]),
            window.NeoProfileExport && NeoProfileExport.buttons(() => NeoProfileExport.exceptionText(D), () => 'neo-exception-' + e.short.toLowerCase(), { cls: 'ghost' }),
            h('button', { class: 'ghost', type: 'button', title: 'Сменить тему', text: isDark() ? 'Светлая' : 'Тёмная', onclick: () => { theme = isDark() ? 'light' : 'dark'; try { localStorage.setItem('neo-theme', theme) } catch (err) { /* ok */ } applyTheme(theme); render() } }),
        ])

        const head = h('section', { class: 'head' }, [
            D.exceptions.length > 1 && h('div', { class: 'chain' }, D.exceptions.map((x, i) => h('button', {
                type: 'button', 'aria-pressed': String(i === state.ex), title: x.class,
                text: x.short + (x.previous ? ' (предыдущее)' : ''),
                onclick: () => { state.ex = i; state.frame = null; render() },
            }))),
            h('h1', null, [nsEnd >= 0 && h('span', { class: 'ns', text: e.class.slice(0, nsEnd + 1) }), e.short]),
            h('p', { class: 'msg', text: e.message || '(без сообщения)', id: 'msg' }),
            h('div', { class: 'where' }, [
                h('b', { text: e.rel + ':' + e.line }),
                h('button', { class: 'chip', type: 'button', text: 'Копировать путь', onclick: (ev) => copy(e.file + ':' + e.line, ev.target) }),
                e.message.length > 260 && h('button', { class: 'chip', type: 'button', text: 'Показать целиком', onclick: (ev) => { const m = document.getElementById('msg'); m.classList.toggle('open'); ev.target.textContent = m.classList.contains('open') ? 'Свернуть' : 'Показать целиком' } }),
            ]),
        ])

        const tabs = [['stack', 'Стек', frameList().length], ['request', 'Запрос']]
        if (D.profile) tabs.push(['profile', 'Профайлер', D.profile.reports && (D.profile.reports.xhprof || D.profile.reports.container) ? NeoProfile.fmt.ms((D.profile.reports.xhprof || D.profile.reports.container).meta.wt) : null, true])

        const nav = h('nav', { class: 'tabs', role: 'tablist' }, tabs.map(([id, title, badge, heat]) => h('button', {
            class: 'tab', type: 'button', role: 'tab', 'aria-selected': String(state.tab === id), 'data-tab': id,
            onclick: () => { state.tab = id; render() },
        }, [title, badge != null && h('span', { class: 'n' + (heat ? ' heat' : ''), text: String(badge) })])))

        const panes = h('main', { class: 'panes' }, h('div', { class: 'pane', id: 'pane' }))
        root.textContent = ''
        ;[top, head, nav, panes].forEach((n) => root.appendChild(n))
        return document.getElementById('pane')
    }

    /* ---------- вкладки */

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
            }, [h('span', { class: 'no', text: f.thrown ? '!' : f.n }), h('span', null, [callNode(f), pathNode(f)])]))))
            if (!vis.length) ul.appendChild(h('li', { class: 'empty', text: 'Ничего не найдено' }))
            const f = list.find((x) => x.id === state.frame)
            right.textContent = ''
            if (f) {
                const sig = h('div', { class: 'sig' })
                if (f.thrown) sig.textContent = (state.ex === 0 ? 'Здесь выброшено исключение' : 'Здесь выброшено предыдущее исключение')
                else if (f.class) { const i = f.class.lastIndexOf('\\'); sig.appendChild(h('span', { class: 'ns', text: f.class.slice(0, i + 1) })); sig.appendChild(document.createTextNode(f.class.slice(i + 1) + f.call.slice(f.class.length))) }
                else sig.textContent = f.call
                right.appendChild(h('div', { class: 'fn-h' }, [
                    sig,
                    f.args && f.args.length ? h('div', { class: 'args' }, ['Аргументы: ', h('b', { text: f.args.join(', ') })]) : null,
                ]))
                right.appendChild(codePanel(f))
            }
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

        window.onkeydown = (e) => {
            if (state.tab !== 'stack' || /INPUT|TEXTAREA/.test(document.activeElement.tagName)) return
            const vis = visible(), i = vis.findIndex((f) => f.id === state.frame)
            if (e.key === 'j' || e.key === 'ArrowDown') { vis[i + 1] && select(vis[i + 1].id); e.preventDefault() }
            if (e.key === 'k' || e.key === 'ArrowUp') { vis[i - 1] && select(vis[i - 1].id); e.preventDefault() }
        }
    }

    function section(title, obj, note) {
        const keys = Object.keys(obj || {}).filter((k) => obj[k] != null && obj[k] !== '')
        return h('section', { class: 'sec' }, [
            h('h3', null, [title, note ? h('small', { text: note }) : keys.length ? h('small', { text: String(keys.length) }) : null]),
            keys.length ? h('dl', { class: 'kv' }, keys.flatMap((k) => {
                const v = obj[k]
                const text = v !== null && typeof v === 'object' ? JSON.stringify(v) : String(v)
                return [h('dt', { text: k }), h('dd', { class: /^•+$/.test(text) ? 'sec-v' : '', text })]
            })) : h('p', { class: 'none', text: 'Пусто' }),
        ])
    }

    function request(pane) {
        const r = req, env = D.env || {}
        const secs = []

        if (r) {
            secs.push(section('Маршрут', r.route
                ? { 'Имя': r.route.name, 'Шаблон': r.route.uri, 'Действие': r.route.action, 'Middleware': (r.route.middleware || []).join(', '), ...Object.fromEntries(Object.entries(r.route.params || {}).map(([k, v]) => ['{' + k + '}', v])) }
                : { '': '' }))
            if (!r.route) secs[0] = h('section', { class: 'sec' }, [h('h3', { text: 'Маршрут' }), h('p', { class: 'none', text: 'Не найден: исключение выброшено до маршрутизации или адрес не совпал ни с одним маршрутом.' })])
            secs.push(section('Клиент', { 'IP': r.ip, 'User-Agent': r.agent }))
            secs.push(section('Заголовки', r.headers))
            secs.push(section('Query', r.query))
            secs.push(section('Тело запроса', r.input))
        }

        const mem = env.memory_peak ? NeoProfile.fmt.bytes(env.memory_peak) : null
        secs.push(section('Окружение', { PHP: env.php, SAPI: env.sapi, 'ОС': env.os, 'APP_ENV': env.app_env, 'Часовой пояс': env.timezone, 'Память сейчас': env.memory_usage ? NeoProfile.fmt.bytes(env.memory_usage) : null, 'Пик памяти': mem, 'Лимит памяти': env.memory_limit, 'Подключено файлов': env.included_files, 'С начала запроса': env.elapsed_ms != null ? env.elapsed_ms + ' мс' : null, 'Время': env.time }))

        pane.appendChild(h('div', { class: 'rq' }, [
            r ? h('div', { class: 'rq-line' }, [h('span', { class: 'm', text: r.method }), h('span', { class: 'u', text: r.url })]) : h('p', { class: 'none', text: 'Контекст запроса недоступен: консоль или воркер.' }),
            h('div', { class: 'rq-cols' }, secs),
        ]))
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
            const ctx = () => ({ Request: req ? req.method + ' ' + req.url : null, Exception: D.class, 'HTTP status': D.status, 'Profile mode': cur, Source: 'exception page' })
            const show = (k) => { cur = k; NeoProfile.mount(holder, reports[k], { context: ctx, filename: 'neo-profile-' + k }); modes.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.k === k))) }
            if (have.length > 1) { modes.appendChild(h('span', { text: 'Режим:' })); have.forEach((k) => modes.appendChild(h('button', { type: 'button', 'data-k': k, 'aria-pressed': String(k === cur), text: names[k], onclick: () => show(k) }))); wrap.appendChild(modes) }
            wrap.appendChild(holder)
            show(cur)
        }
        pane.appendChild(wrap)
    }

    function render() {
        const pane = chrome()
        ;({ stack, request, profile })[state.tab](pane)
    }

    window.addEventListener('keydown', (e) => {
        if (e.ctrlKey || e.metaKey || e.altKey || /INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) return
        const order = ['stack', 'request'].concat(D.profile ? ['profile'] : [])
        const i = parseInt(e.key, 10)
        if (i >= 1 && i <= order.length) { state.tab = order[i - 1]; render() }
    })

    render()
})()
</script>
@endverbatim
</body>
</html>
