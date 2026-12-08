<!doctype html>
<html lang="{{ $admin->locale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $title ?? 'Admin') — {{ $admin->title() }}</title>
    <script>window.Quas = { AutoDarkMode: false };</script>
    <script src="{{ $admin->asset('JS/Quas.js') }}"></script>
    <script src="{{ $admin->asset('JS/wex.min.js') }}"></script>
    <script>window.jQuery = window.jQuery || window.$; /* плагины Wex берут jQuery из global.jQuery; встроенного $ Wex достаточно */</script>
    @yield('assets')
    <link rel="stylesheet" href="{{ resource('Fonts/FontAwesome/css/all.css') }}">
    <style>
        [w-cloak] { display: none }
        .admin-card { background: #fff; border: 1px solid #e5e9f0; border-radius: .6rem; box-shadow: 0 1px 2px rgba(16, 24, 40, .04) }

        /* Курсор-рука на всём кликабельном: сброс стилей кнопок в движке стилей иначе возвращает стрелку. */
        body :is(a[href], button, summary, select, label[for], [role="button"], input[type="submit"], input[type="button"], input[type="checkbox"], input[type="radio"]) { cursor: pointer }
        body :is(button, input, select, textarea):disabled, body [aria-disabled="true"] { cursor: not-allowed }

        /* DataTable внутри карточки: своя рамка и тень Wex дублируют рамку admin-card, поэтому убираем их и смягчаем линии. */
        .admin-card .dt-card { border: 0; border-radius: 0; box-shadow: none; background: transparent }
        .admin-card [class*="border-slate-"] { border-color: #eaeef4 }
        .admin-card .dt-panel { border-color: #e1e6ee; box-shadow: 0 6px 18px rgba(16, 24, 40, .08) }

        /* Отсеки меню: заголовок и отступ вниз до следующего отсека. */
        .admin-nav-section { margin-bottom: .85rem }
        .admin-nav-section:last-child { margin-bottom: 0 }

        /* Галка и переключатель (поле Boolean). Нативный чекбокс скрыт, рисуем свой; фокус и disabled сохраняются. */
        .admin-check { position: relative; display: inline-flex; align-items: center; gap: .6rem; cursor: pointer; user-select: none }
        .admin-check > input[type="checkbox"] { position: absolute; opacity: 0; width: 1.25rem; height: 1.25rem; margin: 0; cursor: pointer }
        .admin-check-box { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 1.25rem; height: 1.25rem; border: 1.5px solid #c3ccd9; border-radius: .35rem; background: #fff; color: transparent; transition: background-color .15s, border-color .15s, box-shadow .15s, color .15s }
        .admin-check-box svg { width: .75rem; height: .75rem; stroke-dasharray: 18; stroke-dashoffset: 18; transition: stroke-dashoffset .2s ease .05s }
        .admin-check:hover > input:not(:disabled) ~ .admin-check-box { border-color: #2d7ff9 }
        .admin-check > input:focus-visible ~ .admin-check-box { box-shadow: 0 0 0 3px rgba(45, 127, 249, .25) }
        .admin-check > input:checked ~ .admin-check-box { background: #2d7ff9; border-color: #2d7ff9; color: #fff }
        .admin-check > input:checked ~ .admin-check-box svg { stroke-dashoffset: 0 }
        .admin-check > input:disabled ~ .admin-check-box { background: #eef1f6; border-color: #d5dbe5 }
        .admin-check > input:disabled:checked ~ .admin-check-box { background: #9ec1fb; border-color: #9ec1fb }
        .admin-check > input:disabled, .admin-check > input:disabled ~ * { cursor: not-allowed }
        .admin-check.is-switch .admin-check-box { width: 2.5rem; height: 1.4rem; border-radius: 999px; border-width: 0; background: #cbd3df; position: relative; justify-content: flex-start }
        .admin-check.is-switch .admin-check-box::after { content: ""; position: absolute; left: .2rem; top: .2rem; width: 1rem; height: 1rem; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(16, 24, 40, .25); transition: transform .18s ease }
        .admin-check.is-switch .admin-check-box svg { display: none }
        .admin-check.is-switch > input:checked ~ .admin-check-box { background: #2d7ff9 }
        .admin-check.is-switch > input:checked ~ .admin-check-box::after { transform: translateX(1.1rem) }

        /* Анимации: появление страницы, выпадающих панелей и обновлённых данных. */
        @keyframes admin-fade { from { opacity: 0 } to { opacity: 1 } }
        @keyframes admin-fade-up { from { opacity: 0; transform: translateY(6px) } to { opacity: 1; transform: none } }
        @keyframes admin-drop { from { opacity: 0; transform: translateY(-8px) scale(.985) } to { opacity: 1; transform: none } }
        .admin-page { animation: admin-fade-up .28s ease both }
        .admin-flash { animation: admin-drop .25s ease both }
        .admin-pop { animation: admin-drop .2s cubic-bezier(.2, .8, .2, 1) both; transform-origin: top left }
        [data-admin-widget] > * { animation: admin-fade .3s ease both }
        .dt-card .dt-panel { animation: admin-drop .16s ease both }
        .dt-card .table-row-group > .table-row { animation: admin-fade .22s ease both }
        body :where(a, button, summary, input, select) { transition: background-color .15s, color .15s, border-color .15s, box-shadow .15s, opacity .15s }
        @media (prefers-reduced-motion: reduce) { *, ::before, ::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important; transition-duration: .01ms !important } }

        /* Верхняя панель: ссылки и кнопки с наведением. Цвета и отступы правятся здесь или в partials/toolbar. */
        .admin-tb-link { display: inline-flex; align-items: center; gap: .4rem; border-radius: .375rem; padding: .3rem .6rem; color: #a7b4c6; white-space: nowrap; transition: background-color .15s, color .15s }
        .admin-tb-link:hover, .admin-tb-link:focus-visible { background: rgba(255, 255, 255, .1); color: #fff; outline: none }
        .admin-tb-link:active { background: rgba(255, 255, 255, .16) }
        .admin-tb-logo { transition: opacity .15s }
        .admin-tb-logo:hover { opacity: .85 }

        /* Выпадающие группы бокового меню (details/summary: работает без JS). */
        .admin-nav-group > summary { list-style: none }
        .admin-nav-group > summary::-webkit-details-marker { display: none }
        .admin-nav-group > summary:focus-visible, .admin-nav-link:focus-visible { outline: 2px solid rgba(45, 127, 249, .5); outline-offset: -2px }
        .admin-nav-chevron { transition: transform .2s ease }
        .admin-nav-group[open] > summary .admin-nav-chevron { transform: rotate(90deg) }
        .admin-nav-group[open] > summary .admin-nav-dot { display: none }
        .admin-nav-sub { margin: 2px 0 4px 1.15rem; padding-left: .5rem; border-left: 1px solid #d5dbe5 }
        @supports selector(::details-content) {
            :root { interpolate-size: allow-keywords }
            .admin-nav-group::details-content { block-size: 0; overflow: hidden; transition: block-size .2s ease, content-visibility .2s allow-discrete }
            .admin-nav-group[open]::details-content { block-size: auto }
        }
        /* Колонка действий (последняя) закреплена справа: при горизонтальной прокрутке широкой таблицы значки не уезжают за край.
           Фон непрозрачный (под ней едет содержимое), оттенки совпадают с зеброй и наведением строк DataTable. */
        .admin-card .table-row > .table-cell:last-child { position: sticky; right: 0; z-index: 2; background: #fff; box-shadow: -1px 0 0 #eaeef4, -10px 0 12px -10px rgba(16, 24, 40, .22) }
        .admin-card .table-header-group .table-row > .table-cell:last-child { background: #f1f5f9; z-index: 3 }
        .admin-card .table-row-group > .table-row:nth-child(even) > .table-cell:last-child { background: #f8fafc }
        .admin-card .table-row-group > .table-row:hover > .table-cell:last-child { background: #f3f7fe }

        /* Повторитель: карточка строки с ручкой слева (перетаскивание мышью). */
        .admin-rep-row { display: flex; align-items: stretch; gap: .25rem; background: #fff; border: 1px solid #e1e6ee; border-radius: .6rem; box-shadow: 0 1px 2px rgba(16, 24, 40, .04); transition: box-shadow .15s, border-color .15s }
        .admin-rep-row:hover { border-color: #cdd6e3; box-shadow: 0 3px 10px rgba(16, 24, 40, .08) }
        .admin-rep-grip { flex: none; width: 2.25rem; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .35rem; color: #9aa7b8; background: #f5f7fa; border-right: 1px solid #e8ecf2; border-radius: .6rem 0 0 .6rem; cursor: grab; user-select: none; touch-action: none }
        .admin-rep-grip:hover { color: #2d7ff9; background: #eef4fe }
        .admin-rep-grip:active { cursor: grabbing }
        .admin-rep-n { font-size: .7rem; font-weight: 600; color: #8795a8 }
        .admin-rep-body { padding: .9rem .9rem .1rem }
        .admin-rep-del { flex: none; align-self: flex-start; margin: .6rem .6rem 0 0; padding: .35rem .5rem; border-radius: .4rem; color: #9aa7b8; transition: background-color .15s, color .15s }
        .admin-rep-del:hover { background: #fef2f2; color: #dc2626 }
        .admin-rep-add { margin-top: .75rem; display: inline-flex; align-items: center; gap: .4rem; padding: .45rem .9rem; font-size: .875rem; color: #52606d; border: 1px dashed #c3cddb; border-radius: .5rem; transition: border-color .15s, color .15s, background-color .15s }
        .admin-rep-add:hover { border-color: #2d7ff9; color: #2d7ff9; background: #f4f8ff }
        .admin-rep [data-dd-source] { opacity: .35 }
        .admin-rep [data-dd-placeholder] { border: 2px dashed #2d7ff9; border-radius: .6rem; background: #f4f8ff }

        /* Поле с ошибкой проверки: красная рамка (картинки, повторитель). */
        .admin-invalid { outline: 2px solid #f87171; outline-offset: 4px; border-radius: .6rem; background: rgba(254, 242, 242, .5) }
    </style>
    @include($admin->view('Style'))
</head>
<body data-admin-theme="{{ $admin->theme() }}" class="min-h-screen bg-[#f5f7fa] text-[#1f2933] antialiased">

@include($admin->view('Menu.Toolbar'))

@include($admin->view('Menu.Menu'))

<main class="admin-page admin-main px-4 pb-16 pt-20 md:ml-60 md:px-8">
    @if($flash)
        <div class="admin-flash mb-5 flex items-center gap-3 rounded-lg border px-4 py-3 text-sm
            {{ $flash['type'] === 'success' ? 'border-green-200 bg-green-50 text-green-800' : ($flash['type'] === 'error' ? 'border-red-200 bg-red-50 text-red-800' : 'border-blue-200 bg-blue-50 text-blue-800') }}">
            <i class="fa-solid {{ $flash['type'] === 'success' ? 'fa-circle-check' : ($flash['type'] === 'error' ? 'fa-circle-exclamation' : 'fa-circle-info') }}"></i>
            <span>{{ $flash['text'] }}</span>
        </div>
    @endif

    @yield('content')
</main>

@yield('scripts')
</body>
</html>
