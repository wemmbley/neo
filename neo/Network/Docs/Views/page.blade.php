<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@if($page){{ $page->title }} — @endif{{ $siteTitle }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 232 219%22%3E%3Cpath fill=%22%23f426ff%22 d=%22M49 34 L36 47 L31 58 L31 63 L33 65 L50 65 L55 56 L60 52 L64 56 L72 70 L59 84 L52 101 L52 120 L57 132 L59 134 L62 134 L107 90 L109 92 L111 102 L111 129 L107 152 L100 177 L101 180 L107 185 L134 184 L139 177 L140 140 L135 106 L129 86 L170 85 L175 76 L179 72 L184 76 L189 85 L206 85 L208 83 L208 77 L204 68 L193 56 L185 51 L173 47 L146 47 L127 55 L121 44 L113 36 L100 29 L93 27 L66 27 Z%22/%3E%3C/svg%3E">
    <link rel="stylesheet" href="{{ resource('Fonts/FontAwesome/css/all.css') }}">
    <style>
        @font-face {
            font-family: 'Gilroy';
            src: local('Gilroy Heavy'), local('Gilroy-Heavy'),
                url('{{ resource('Fonts/Gilroy/Gilroy-Heavy.woff2') }}') format('woff2'),
                url('{{ resource('Fonts/Gilroy/Gilroy-Heavy.woff') }}') format('woff');
            font-weight: 900;
            font-display: swap;
        }
    </style>
    <style>
@verbatim
    :root {
        --accent: rgb(244 38 255);
        --accent-muted: rgba(244, 38, 255, .2);
        --accent-soft: rgba(244, 38, 255, .08);
        --text: rgb(234 234 232);
        --text-half: rgba(234, 234, 232, .2);
        --text-muted: rgba(234, 234, 232, .82);
        --text-dim: rgba(234, 234, 232, .55);
        --contrast: rgb(13 10 12);
        --contrast-muted: rgb(30 30 30);
        --panel: #171717;
        --font-accent: 'Gilroy', sans-serif;
        --font-default: ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
        --font-mono: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        --cut: 9px;
        --bar: 58px;
        --tl-bg: #171717 !important;
        --tl-border: rgba(244, 38, 255, .2) !important;
        color-scheme: dark;
    }
    * { box-sizing: border-box; }
    html { scroll-behavior: smooth; scroll-padding-top: calc(var(--bar) + 16px); }
    body { margin: 0; background: var(--contrast); color: var(--text); font-family: var(--font-default); font-size: 16px; line-height: 1.6; -webkit-font-smoothing: antialiased; }
    a { color: var(--accent); text-decoration: none; }
    a:hover { text-decoration: underline; }
    ::selection { background: var(--accent); color: var(--contrast); }
    ::-webkit-scrollbar { width: 8px; height: 8px; }
    ::-webkit-scrollbar-thumb { background: var(--accent-muted); }
    ::-webkit-scrollbar-thumb:hover { background: var(--accent); }

    /* Верхняя панель */
    .dt { position: fixed; inset: 0 0 auto 0; height: var(--bar); z-index: 40; display: flex; align-items: stretch; background: var(--contrast); border-bottom: 1px solid var(--text-half); }
    .dt > a, .dt > button { display: flex; align-items: center; gap: 10px; padding: 0 18px; color: var(--text); background: none; border: 0; border-right: 1px solid var(--text-half); font: inherit; cursor: pointer; text-decoration: none; }
    .dt > a:hover, .dt > button:hover { background: var(--text); color: var(--contrast); text-decoration: none; }
    .dt .brand { font-family: var(--font-accent); font-weight: 900; font-size: 20px; letter-spacing: .02em; color: var(--accent); }
    .dt .brand:hover { color: var(--contrast); background: var(--accent); }
    .dt .burger { display: none; }
    .dt .grow { flex: 1; min-width: 0; }
    .dt .ml-auto { margin-left: auto; border-right: 0; border-left: 1px solid var(--text-half); }

    /* Поиск */
    .ds { position: relative; display: flex; align-items: center; padding: 0 14px; flex: 0 1 380px; min-width: 0; }
    .ds i { position: absolute; left: 26px; color: var(--text-dim); pointer-events: none; }
    .ds input { width: 100%; height: 36px; padding: 0 46px 0 36px; background: var(--panel); color: var(--text); border: 1px solid var(--text-half); outline: 0; font: inherit; font-size: 14px; }
    .ds input:focus { border-color: var(--accent); }
    .ds kbd { position: absolute; right: 24px; padding: 0 6px; font: 12px/20px var(--font-mono); color: var(--text-dim); border: 1px solid var(--text-half); }
    .ds-results { position: absolute; top: calc(100% - 4px); left: 14px; right: 14px; max-height: 70vh; overflow: auto; background: var(--panel); border: 1px solid var(--accent-muted); box-shadow: 0 18px 40px rgba(0, 0, 0, .6); display: none; }
    .ds-results.open { display: block; }
    .ds-results a { display: block; padding: 10px 14px; color: var(--text); border-bottom: 1px solid var(--text-half); text-decoration: none; }
    .ds-results a:last-child { border-bottom: 0; }
    .ds-results a:hover, .ds-results a.sel { background: var(--accent-soft); }
    .ds-results b { display: block; color: var(--accent); font-weight: 600; }
    .ds-results small { display: block; color: var(--text-dim); font-size: 12px; }
    .ds-results p { margin: 4px 0 0; color: var(--text-muted); font-size: 13px; line-height: 1.45; }
    .ds-results mark { background: var(--accent-muted); color: var(--text); padding: 0 1px; }
    .ds-note { padding: 14px; color: var(--text-dim); font-size: 14px; }

    /* Каркас */
    .dl { display: grid; grid-template-columns: 300px minmax(0, 1fr) 230px; gap: 0; max-width: 1480px; margin: 0 auto; padding-top: var(--bar); min-height: 100vh; }
    .dside { position: sticky; top: var(--bar); height: calc(100vh - var(--bar)); overflow: auto; padding: 20px 14px 40px 18px; border-right: 1px solid var(--text-half); }
    .dmain { min-width: 0; padding: 34px 48px 60px; }
    .dtoc { position: sticky; top: var(--bar); height: calc(100vh - var(--bar)); overflow: auto; padding: 34px 18px 40px 0; font-size: 13.5px; }
    .dtoc h4 { margin: 0 0 10px; font-family: var(--font-accent); font-weight: 900; font-size: 13px; letter-spacing: .08em; text-transform: uppercase; color: var(--text-dim); }
    .dtoc a { display: block; padding: 4px 0 4px 12px; color: var(--text-dim); border-left: 1px solid var(--text-half); text-decoration: none; }
    .dtoc a.l3 { padding-left: 26px; }
    .dtoc a:hover { color: var(--text); }
    .dtoc a.on { font-weight: 700; color: var(--accent); border-left-color: var(--accent); }

    /* Плавность: наведение на пункты, кнопки, ссылки и раскрытие папок */
    a, .dt > button, .dm-link, .dm-folder > summary, .pager a, .ds-results a, .dtoc a, .ds input, .ds kbd, .md .anchor, .dm-icon {
        transition: color .2s ease, background-color .2s ease, border-color .2s ease, box-shadow .2s ease, opacity .2s ease;
    }
    .dm-folder[open] > .dm-children { animation: dm-open .2s ease; }
    @keyframes dm-open { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }

    /* Меню */
    .dm-link, .dm-folder > summary { display: flex; align-items: center; gap: 8px; padding: 7px 12px; color: var(--text-muted); font-size: 14.5px; line-height: 1.35; text-decoration: none; cursor: pointer; list-style: none; }
    .dm-folder > summary::-webkit-details-marker { display: none; }
    .dm-folder > summary { color: var(--text); font-weight: 600; }
    .dm-link:hover, .dm-folder > summary:hover { color: var(--accent); text-decoration: none; background: var(--accent-soft); }
    .dm-link.is-active { font-weight: 700; color: var(--accent); background: var(--accent-muted); clip-path: polygon(0 0, calc(100% - var(--cut)) 0, 100% var(--cut), 100% 100%, 0 100%); box-shadow: inset 2px 0 0 var(--accent); }
    .dm-chev { width: 7px; height: 7px; flex: none; border-right: 2px solid currentColor; border-bottom: 2px solid currentColor; transform: rotate(-45deg); transition: transform .2s ease; margin: 0 4px 0 2px; }
    .dm-folder[open] > summary .dm-chev { transform: rotate(45deg); }
    .dm-children { margin: 2px 0 6px 14px; padding-left: 8px; border-left: 1px solid var(--text-half); }
    .dm-icon { width: 1.2em; text-align: center; color: var(--accent); }

    /* Содержимое */
    .crumbs { margin: 0 0 14px; color: var(--text-dim); font-size: 13px; }
    .crumbs span + span::before { content: '/'; margin: 0 8px; color: var(--text-half); }
    .md { max-width: 860px; color: var(--text-muted); font-size: 16.5px; line-height: 1.75; overflow-wrap: anywhere; }
    .md h1, .md h2, .md h3, .md h4 { color: var(--text); font-family: var(--font-accent); font-weight: 900; line-height: 1.15; position: relative; }
    .md h1 { font-size: 42px; margin: 0 0 26px; }
    .md h2 { font-size: 28px; margin: 48px 0 16px; padding-bottom: 10px; border-bottom: 1px solid var(--text-half); }
    .md h3 { font-size: 21px; margin: 34px 0 12px; }
    .md h4 { font-size: 17px; margin: 26px 0 8px; }
    .md .anchor { position: absolute; left: -1.1em; width: 1em; color: var(--accent); opacity: 0; text-decoration: none; font-weight: 400; }
    .md h2:hover .anchor, .md h3:hover .anchor, .md h4:hover .anchor { opacity: 1; }
    .md p { margin: 0 0 18px; }
    .md strong { color: var(--text); }
    .md ul, .md ol { margin: 0 0 18px; padding-left: 26px; }
    .md li { margin: 4px 0; }
    .md li > p { margin: 0 0 8px; }
    .md li::marker { color: var(--accent); }
    .md li:has(> .task-list-item-checkbox), .md li:has(> p > .task-list-item-checkbox) { list-style: none; margin-left: -22px; }
    .md .task-list-item-checkbox { accent-color: var(--accent); margin: 0 8px 0 0; vertical-align: -1px; }
    .md hr { border: 0; height: 1px; background: var(--text-half); margin: 36px 0; }
    .md img, .md video { max-width: 100%; height: auto; border: 1px solid var(--text-half); }
    .md :not(pre) > code { padding: 2px 6px; background: var(--panel); border: 1px solid var(--accent-muted); font: .88em var(--font-mono); color: var(--text); }
    .md pre { margin: 0 0 22px; padding: 16px 18px; overflow: auto; background: var(--panel); border: 1px solid var(--accent-muted); font: 14px/1.6 var(--font-mono); color: var(--text); clip-path: polygon(0 0, calc(100% - var(--cut)) 0, 100% var(--cut), 100% 100%, 0 100%); }
    .md pre code { font: inherit; background: none; border: 0; padding: 0; }
    .md pre .tl-line, .md .tl-nums .tl-line { padding: 0 !important; }
    .md blockquote { margin: 0 0 20px; padding: 4px 18px; border-left: 3px solid var(--accent); background: var(--accent-soft); }
    .md blockquote p:last-child { margin-bottom: 0; }
    .md table { display: block; width: max-content; max-width: 100%; overflow-x: auto; border-collapse: collapse; margin: 0 0 22px; font-size: 15px; }
    .md th, .md td { padding: 9px 14px; border: 1px solid var(--text-half); text-align: left; vertical-align: top; }
    .md th { background: var(--panel); color: var(--text); }
    .md details { margin: 0 0 18px; padding: 10px 16px; border: 1px solid var(--text-half); }
    .md summary { cursor: pointer; color: var(--text); }
    .md kbd { padding: 1px 6px; border: 1px solid var(--text-half); border-bottom-width: 2px; font: .85em var(--font-mono); }
    .markdown-alert { margin: 0 0 20px; padding: 12px 18px; border-left: 3px solid var(--accent); background: var(--accent-soft); }
    .markdown-alert > :last-child { margin-bottom: 0; }
    .markdown-alert-title { margin: 0 0 6px !important; font-weight: 700; color: var(--accent); }
    .markdown-alert-tip { border-color: #3ddc97; background: rgba(61, 220, 151, .07); } .markdown-alert-tip .markdown-alert-title { color: #3ddc97; }
    .markdown-alert-important { border-color: #a78bfa; background: rgba(167, 139, 250, .08); } .markdown-alert-important .markdown-alert-title { color: #a78bfa; }
    .markdown-alert-warning { border-color: #f5b83d; background: rgba(245, 184, 61, .07); } .markdown-alert-warning .markdown-alert-title { color: #f5b83d; }
    .markdown-alert-caution { border-color: #ff5d6c; background: rgba(255, 93, 108, .07); } .markdown-alert-caution .markdown-alert-title { color: #ff5d6c; }

    .pager { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; max-width: 860px; margin-top: 56px; }
    .pager a { display: flex; align-items: center; gap: 14px; padding: 14px 18px; border: 1px solid var(--text-half); color: var(--text); text-decoration: none; }
    .pager a:hover { border-color: var(--accent); background: var(--accent-soft); }
    .pager small { display: block; color: var(--text-dim); font-size: 12px; text-transform: uppercase; letter-spacing: .06em; }
    .pager .next { grid-column: 2; justify-content: flex-end; text-align: right; }
    .pager svg { width: 22px; height: 22px; flex: none; fill: none; stroke: var(--accent); stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; transition: transform .2s ease; }
    .pager .prev:hover svg { transform: translateX(-4px); }
    .pager .next:hover svg { transform: translateX(4px); }
    .pager .prev:only-child { grid-column: 1; }
    .empty { max-width: 640px; padding: 40px 0; }
    .empty h1 { font-family: var(--font-accent); font-weight: 900; font-size: 42px; margin: 0 0 14px; }

    @media (max-width: 1180px) { .dl { grid-template-columns: 280px minmax(0, 1fr); } .dtoc { display: none; } }
    @media (max-width: 860px) {
        .dt .burger { display: flex; }
            .ds { flex: 1; }
        .ds kbd { display: none; }
        .dl { grid-template-columns: minmax(0, 1fr); }
        .dside { position: fixed; z-index: 30; top: var(--bar); left: 0; bottom: 0; width: min(86vw, 330px); height: auto; background: var(--contrast); transform: translateX(-100%); transition: transform .2s ease; }
        body.nav-open .dside { transform: none; }
        .dmain { padding: 24px 18px 48px; }
        .md h1 { font-size: 32px; }
        .md .anchor { display: none; }
        .pager { grid-template-columns: 1fr; }
        .pager .next { grid-column: 1; }
    }
@endverbatim
    </style>
</head>
<body data-search="{{ $base }}/_search">
    <nav class="dt">
        <button type="button" class="burger" aria-label="Меню"><span class="fa fa-bars"></span></button>
        <a href="{{ $base }}" class="brand">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 232 219" width="30" height="30" aria-hidden="true"><path fill="currentColor" d="M49 34 L36 47 L31 58 L31 63 L33 65 L50 65 L55 56 L60 52 L64 56 L72 70 L59 84 L52 101 L52 120 L57 132 L59 134 L62 134 L107 90 L109 92 L111 102 L111 129 L107 152 L100 177 L101 180 L107 185 L134 184 L139 177 L140 140 L135 106 L129 86 L170 85 L175 76 L179 72 L184 76 L189 85 L206 85 L208 83 L208 77 L204 68 L193 56 L185 51 L173 47 L146 47 L127 55 L121 44 L113 36 L100 29 L93 27 L66 27 Z"/></svg>
            <span>{{ $brand }}{{ $suffix }}</span>
        </a>
        @if($searchEnabled)
            <div class="ds">
                <i class="fa fa-magnifying-glass"></i>
                <input id="ds-input" type="search" placeholder="Поиск по документации" autocomplete="off" aria-label="Поиск">
                <kbd>/</kbd>
                <div id="ds-results" class="ds-results"></div>
            </div>
        @endif
        <span class="grow"></span>
    </nav>

    <div class="dl">
        <aside class="dside">
            @include('docs::menu', ['nodes' => $tree, 'docs' => $docs, 'trail' => $trail, 'node' => $node])
        </aside>

        <main class="dmain">
            @if($page)
                @if(count($trail) > 1)
                    <div class="crumbs">
                        @foreach($trail as $crumb)
                            <span>{{ $crumb->title }}</span>
                        @endforeach
                    </div>
                @endif

                <article class="md">
                    @if(!$page->hasHeading)
                        <h1>
                            @if($page->icon)
                                <span class="{{ $page->icon }}" aria-hidden="true"></span>
                            @endif
                            {{ $page->title }}
                        </h1>
                    @endif
                    {!! $page->html !!}
                </article>

                @if($prev || $next)
                    <div class="pager">
                        @if($prev)
                            <a class="prev" href="{{ $docs->url($prev) }}">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>
                                <span><small>Назад</small>{{ $prev->title }}</span>
                            </a>
                        @endif
                        @if($next)
                            <a class="next" href="{{ $docs->url($next) }}">
                                <span><small>Дальше</small>{{ $next->title }}</span>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                            </a>
                        @endif
                    </div>
                @endif
            @else
                <div class="empty">
                    <h1>Страница не найдена</h1>
                    <p>Такой страницы в документации нет. Выберите раздел в меню слева.</p>
                </div>
            @endif
        </main>

        <aside class="dtoc">
            @if($page && count($page->toc) > 0)
                <h4>На странице</h4>
                @foreach($page->toc as $entry)
                    <a class="l{{ $entry['level'] }}" href="#{{ $entry['id'] }}">{{ $entry['text'] }}</a>
                @endforeach
            @endif
        </aside>
    </div>

    <script src="{{ resource('JS/wex-code.min.js') }}"></script>
    <script>
@verbatim
(function () {
    var body = document.body;
    var $ = function (s, r) { return (r || document).querySelector(s); };

    // Меню на телефоне
    var burger = $('.burger');
    if (burger) burger.addEventListener('click', function () { body.classList.toggle('nav-open'); });
    document.addEventListener('click', function (e) {
        if (body.classList.contains('nav-open') && !e.target.closest('.dside') && !e.target.closest('.burger')) body.classList.remove('nav-open');
    });

    // Активный пункт виден в боковом меню
    var active = $('.dm-link.is-active');
    if (active) active.scrollIntoView({ block: 'center' });

    // Подсветка кода
    if (window.WexCode) { try { window.WexCode.highlightAll(); } catch (e) {} }

    // Оглавление справа: подсветка текущего раздела
    var links = [].slice.call(document.querySelectorAll('.dtoc a'));
    if (links.length && 'IntersectionObserver' in window) {
        var map = {};
        links.forEach(function (a) { map[a.getAttribute('href').slice(1)] = a; });
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (en.isIntersecting) {
                    links.forEach(function (a) { a.classList.remove('on'); });
                    var a = map[en.target.id];
                    if (a) a.classList.add('on');
                }
            });
        }, { rootMargin: '-70px 0px -70% 0px' });
        links.forEach(function (a) { var h = document.getElementById(a.getAttribute('href').slice(1)); if (h) io.observe(h); });
    }

    // Поиск
    var input = $('#ds-input'), box = $('#ds-results');
    if (!input || !box) return;
    var url = body.getAttribute('data-search'), timer = null, seq = 0, items = [], index = -1;

    function close() { box.classList.remove('open'); index = -1; }
    function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function mark(i) {
        items.forEach(function (a, n) { a.classList.toggle('sel', n === i); });
        index = i;
        if (items[i]) items[i].scrollIntoView({ block: 'nearest' });
    }
    function show(data) {
        if (!data.available) { box.innerHTML = '<div class="ds-note">Поиск пока недоступен.</div>'; }
        else if (!data.results.length) { box.innerHTML = '<div class="ds-note">Ничего не найдено.</div>'; }
        else {
            box.innerHTML = data.results.map(function (r) {
                // snippet приходит с сервера уже экранированным, с <mark> вокруг совпадений
                return '<a href="' + esc(r.url) + '"><b>' + esc(r.title) + '</b>' + (r.section ? '<small>' + esc(r.section) + '</small>' : '') + '<p>' + r.snippet + '</p></a>';
            }).join('');
        }
        items = [].slice.call(box.querySelectorAll('a'));
        index = -1;
        box.classList.add('open');
    }
    function run() {
        var q = input.value.trim();
        if (q.length < 2) { close(); return; }
        var my = ++seq;
        fetch(url + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (my === seq) show(d); })
            .catch(function () { if (my === seq) show({ available: false, results: [] }); });
    }
    input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, 180); });
    input.addEventListener('focus', function () { if (input.value.trim().length >= 2) run(); });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown') { e.preventDefault(); if (items.length) mark((index + 1) % items.length); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); if (items.length) mark((index - 1 + items.length) % items.length); }
        else if (e.key === 'Enter') { var t = items[index] || items[0]; if (t) { e.preventDefault(); location.href = t.href; } }
        else if (e.key === 'Escape') { close(); input.blur(); }
    });
    document.addEventListener('keydown', function (e) {
        var typing = /^(INPUT|TEXTAREA|SELECT)$/.test((document.activeElement || {}).tagName || '');
        if ((e.key === '/' && !typing) || ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k')) { e.preventDefault(); input.focus(); input.select(); }
    });
    document.addEventListener('click', function (e) { if (!e.target.closest('.ds')) close(); });
})();
@endverbatim
    </script>
</body>
</html>
