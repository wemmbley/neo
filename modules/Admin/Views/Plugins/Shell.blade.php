{{--
    Общая оболочка страницы плагина: заголовок, вкладки, сетка виджетов, настройка раскладки.
    Данные: $plugin, $layout, $layoutJson, $layoutUrl, $wsI18n, $tr (см. Plugins\Http\Pages::render).
    Необязательно: $actions (html справа от заголовка), $notice (html над вкладками: ошибки, подсказки).
    Содержимое виджетов рисует JS плагина в [data-body="<вкладка>.<виджет>"].
--}}
<style>
    .ws-bar { display: flex; flex-wrap: wrap; align-items: flex-end; gap: .25rem; border-bottom: 1px solid #e5e9f0; margin-bottom: 1rem }
    .ws-tab { position: relative; display: inline-flex; align-items: center; gap: .5rem; padding: .55rem 1rem; margin-bottom: -1px; border-bottom: 2px solid transparent; font-size: .875rem; color: #52606d; cursor: pointer; user-select: none; transition: color .15s, border-color .15s; outline: none }
    .ws-tab[hidden], .ws-w[hidden], .ws-pane[hidden] { display: none !important }
    .ws-tab:hover, .ws-tab:focus-visible { color: #1d2733 }
    .ws-tab.is-active { border-bottom-color: #2d7ff9; color: #1d2733; font-weight: 500 }
    .ws-tab i { color: #8795a8 }
    .ws-tab.is-active i { color: #2d7ff9 }
    .ws-grip, .ws-x { display: none; color: #8795a8; font-size: .75rem; line-height: 1; padding: .2rem; border-radius: .25rem; background: none; border: 0; cursor: pointer }
    .ws-grip { cursor: grab }
    .ws-x:hover { color: #dc2626; background: #fef2f2 }
    .ws-grip:hover { color: #2d7ff9 }
    .is-editing .ws-grip, .is-editing .ws-x { display: inline-block }
    .is-editing .ws-tab { border-bottom-style: dashed; border-bottom-color: #cbd3df }
    .is-editing .ws-tab.is-active { border-bottom-color: #2d7ff9 }
    .is-editing .ws-w { outline: 1px dashed #cbd3df; outline-offset: 3px; border-radius: .6rem }
    .ws-tools { margin-left: auto; display: flex; align-items: center; gap: .5rem; padding-bottom: .4rem }
    .ws-btn { display: inline-flex; align-items: center; gap: .4rem; border: 1px solid #d5dbe5; background: #fff; color: #52606d; border-radius: .5rem; padding: .3rem .7rem; font-size: .8125rem; cursor: pointer; transition: border-color .15s, color .15s, background-color .15s; position: relative }
    .ws-btn:hover { border-color: #2d7ff9; color: #2d7ff9 }
    .ws-btn.is-on { background: #2d7ff9; border-color: #2d7ff9; color: #fff }
    .ws-btn [data-ws-count] { min-width: 1.1rem; border-radius: 999px; background: #2d7ff9; color: #fff; font-size: .6875rem; line-height: 1.1rem; text-align: center; padding: 0 .3rem }
    .ws-btn [data-ws-count][hidden] { display: none }
    .ws-edit-only { display: none }
    .is-editing .ws-edit-only { display: inline-flex }
    .ws-add { position: relative }
    .ws-menu { display: none; position: absolute; right: 0; top: calc(100% + .35rem); z-index: 30; min-width: 14rem; max-height: 20rem; overflow: auto; background: #fff; border: 1px solid #e1e6ee; border-radius: .6rem; box-shadow: 0 6px 18px rgba(16, 24, 40, .08); padding: .35rem }
    .ws-add.is-open .ws-menu { display: block }
    .ws-menu-title { padding: .35rem .6rem; font-size: .6875rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: #8795a8 }
    .ws-menu-item { display: flex; width: 100%; align-items: center; gap: .5rem; padding: .4rem .6rem; border: 0; background: none; border-radius: .4rem; font-size: .8125rem; color: #1d2733; text-align: left; cursor: pointer }
    .ws-menu-item:hover { background: #f4f8ff; color: #2d7ff9 }
    .ws-menu-empty { padding: .6rem; font-size: .8125rem; color: #8795a8 }
    .ws-status { font-size: .75rem; color: #8795a8 }
    .ws-status[data-kind=ok] { color: #15803d }
    .ws-status[data-kind=error] { color: #dc2626 }
    .ws-grid { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 1rem; align-items: start }
    .ws-w { grid-column: span var(--span, 12) }
    @media (max-width: 1023px) { .ws-w { grid-column: span 12 } }
    .ws-w-card { height: 100% }
    .ws-w-head { display: flex; align-items: center; gap: .5rem; padding: .85rem 1.25rem; border-bottom: 1px solid #eef1f6 }
    .ws-w-title { flex: 1; font-size: .8125rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: #52606d }
    .ws-w-body { padding: 1.25rem }
    .ws-w-body.is-flush { padding: 0 }
    [data-dd-placeholder] { border: 2px dashed #2d7ff9 !important; border-radius: .6rem; background: #f4f8ff }
    [data-dd-ghost] { border-radius: .6rem }

    .ws-alert { display: flex; gap: .75rem; align-items: flex-start; border: 1px solid; border-radius: .6rem; padding: 1rem 1.25rem; font-size: .875rem; margin-bottom: .75rem }
    .ws-alert.is-error { border-color: #fecaca; background: #fef2f2; color: #991b1b }
    .ws-alert.is-warn { border-color: #fde68a; background: #fffbeb; color: #92400e }
    .ws-alert.is-info { border-color: #bfdbfe; background: #eff6ff; color: #1e40af }
    .ws-alert[hidden] { display: none }
    .ws-alert code { background: rgba(0, 0, 0, .06); border-radius: .3rem; padding: .1rem .4rem; font-size: .8125rem }
    .ws-alert-title { font-weight: 600 }

    .am-empty { padding: 1.5rem 0; text-align: center; font-size: .8125rem; color: #8795a8 }
    .am-kpis { display: grid; grid-template-columns: repeat(auto-fill, minmax(9.5rem, 1fr)); gap: .75rem }
    .am-kpi { border: 1px solid #eef1f6; border-radius: .5rem; padding: .7rem .85rem; background: #fafbfd }
    .am-kpi-l { font-size: .6875rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: #8795a8 }
    .am-kpi-v { margin-top: .15rem; font-size: 1.35rem; font-weight: 600; color: #1d2733; line-height: 1.25 }
    .am-kpi-s { margin-top: .1rem; font-size: .75rem; color: #8795a8 }
    .am-kpi.is-ok .am-kpi-v { color: #15803d }
    .am-kpi.is-warn .am-kpi-v { color: #b45309 }
    .am-kpi.is-bad .am-kpi-v { color: #dc2626 }
    .am-chart-wrap { position: relative; padding-left: 3rem }
    .am-chart { display: block; width: 100%; height: 9.5rem }
    .am-scale { position: absolute; left: 0; top: 0; bottom: 0; width: 2.75rem; display: flex; flex-direction: column; justify-content: space-between; font-size: .6875rem; color: #8795a8; text-align: right }
    .am-legend { display: flex; flex-wrap: wrap; gap: .9rem; margin-top: .6rem; font-size: .75rem; color: #52606d }
    .am-legend i, .am-tip i { display: inline-block; width: .6rem; height: .6rem; border-radius: 2px; margin-right: .35rem }
    .am-tip { position: absolute; top: 0; z-index: 5; pointer-events: none; background: #1d2733; color: #fff; border-radius: .4rem; padding: .4rem .6rem; font-size: .75rem; line-height: 1.5; white-space: nowrap }
    .am-tip[hidden] { display: none }
    .am-tip-t { color: #9fb0c6; margin-bottom: .1rem }
    .am-bars { display: grid; gap: .5rem }
    .am-bar { display: grid; grid-template-columns: minmax(5rem, 30%) 1fr auto; gap: .6rem; align-items: center; font-size: .8125rem }
    .am-bar-l { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #52606d }
    .am-bar-t { height: .5rem; border-radius: 999px; background: #eef1f6; overflow: hidden }
    .am-bar-t b { display: block; height: 100%; border-radius: 999px }
    .am-bar-v { color: #1d2733; font-variant-numeric: tabular-nums; min-width: 3rem; text-align: right }
    .am-table-wrap { overflow-x: auto }
    .am-table { width: 100%; border-collapse: collapse; font-size: .8125rem }
    .am-table th { padding: .6rem 1rem; text-align: left; font-size: .6875rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: #8795a8; background: #fafbfd; border-bottom: 1px solid #eef1f6; white-space: nowrap }
    .am-table td { padding: .55rem 1rem; border-bottom: 1px solid #f1f4f8; color: #1d2733; vertical-align: top }
    .am-table tr:last-child td { border-bottom: 0 }
    .am-table tbody tr:hover td { background: #f8fafd }
    .am-table .r { text-align: right; font-variant-numeric: tabular-nums }
    .am-table .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .75rem; word-break: break-all }
    .am-table .muted { color: #8795a8 }
    .am-badge { display: inline-block; border-radius: 999px; padding: .1rem .55rem; font-size: .6875rem; font-weight: 600; line-height: 1.2rem; white-space: nowrap }
    .am-badge.is-grey { background: #eef1f6; color: #52606d }
    .am-badge.is-ok { background: #dcfce7; color: #15803d }
    .am-badge.is-warn { background: #fef3c7; color: #b45309 }
    .am-badge.is-bad { background: #fee2e2; color: #b91c1c }
    .am-badge.is-blue { background: #dbeafe; color: #1d4ed8 }
    .am-cores { display: grid; grid-template-columns: repeat(auto-fill, minmax(4.2rem, 1fr)); gap: .5rem }
    .am-core { font-size: .6875rem; color: #52606d; text-align: center }
    .am-core div { height: 2.4rem; margin-top: .25rem; border-radius: .25rem; background: #eef1f6; display: flex; align-items: flex-end; overflow: hidden }
    .am-core b { display: block; width: 100%; background: #2d7ff9 }
    .am-toolbar { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-bottom: 1rem }
    .am-input { border: 1px solid #d5dbe5; border-radius: .5rem; padding: .35rem .7rem; font-size: .8125rem; background: #fff; color: #1d2733; min-width: 0 }
    .am-code { margin: 0; padding: .9rem 1rem; border-radius: .5rem; background: #1d2733; color: #e6edf5; font-size: .8125rem; overflow-x: auto; white-space: pre-wrap; word-break: break-all }
    /* Вьюер Compilers внутри Admin: без своей шапки и вкладок, в цветах каркаса. */
    .am-embed .wexv-top, .am-embed .wexv-tabs { display: none }
    .am-embed.wexv, .am-embed .wexv { --bg: transparent; --panel: #fff; --text: #1d2733; --muted: #8795a8; --line: #e5e9f0; --accent: #2d7ff9; --accent-s: #eaf2ff }
    .am-embed { background: transparent }
    .am-log { table-layout: auto }
    .am-log-row { cursor: pointer }
    .am-log-row.is-open td { background: #f4f8ff }
    .am-log-msg { max-width: 38rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
    .am-log-detail td { background: #fafbfd; white-space: normal !important }
    .am-ctx-title { margin: .6rem 0 .3rem; font-size: .6875rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: #8795a8 }

    /* Исключение в журнале (как «Complete Stack Traces» у Sentry): шапка, кадры с кодом, запрос, raw в Darcula. */
    .lg-d { padding: .25rem 0 .5rem; font-size: .8125rem; color: #1d2733 }
    .lg-bar { display: flex; align-items: center; gap: .5rem; margin-bottom: .75rem }
    .lg-grow { flex: 1 }
    .lg-seg { display: inline-flex; border: 1px solid #cfd6e0; border-radius: .5rem; overflow: hidden; background: #fff }
    .lg-seg button { padding: .3rem .85rem; font-size: .8125rem; color: #52606d }
    .lg-seg button.is-on { background: #1d2733; color: #fff; font-weight: 600 }
    .lg-head { padding: .2rem 0 .4rem }
    .lg-exc { font: 600 1.05rem/1.3 ui-monospace, Menlo, Consolas, monospace; overflow-wrap: anywhere }
    .lg-exc b, .lg-ns + b { font-weight: 800 }
    .lg-ns { color: #8795a8; font-weight: 500 }
    .lg-msg { margin-top: .35rem; font-size: .9375rem; line-height: 1.5; overflow-wrap: anywhere; white-space: pre-wrap }
    .lg-where { margin-top: .35rem; font: .75rem ui-monospace, Menlo, Consolas, monospace; color: #52606d }
    .lg-sec { margin: 1.1rem 0 .45rem; font-size: .8125rem; font-weight: 700; color: #1d2733 }
    .lg-sec small { font-weight: 400; color: #8795a8; margin-left: .4rem }
    .lg-frames { border: 1px solid #dfe4ec; border-radius: .6rem; overflow: hidden; background: #fff }
    .lg-fr + .lg-fr, .lg-fr + .lg-fold, .lg-fold + .lg-fr { border-top: 1px solid #eaeef4 }
    .lg-fr-h { display: flex; align-items: flex-start; gap: .65rem; padding: .55rem .8rem; cursor: pointer }
    .lg-fr-h:hover { background: #f5f7fb }
    .lg-no { flex: none; width: 1.6rem; text-align: right; font: 600 .75rem/1.6 ui-monospace, Menlo, Consolas, monospace; color: #8795a8 }
    .lg-fr-b { flex: 1; min-width: 0; display: grid; gap: .1rem }
    .lg-fr-p { font: .78rem/1.5 ui-monospace, Menlo, Consolas, monospace; color: #52606d; overflow-wrap: anywhere }
    .lg-fr-p b { color: #1d2733 }
    .lg-fr-c { font: .75rem/1.5 ui-monospace, Menlo, Consolas, monospace; color: #52606d; overflow-wrap: anywhere }
    .lg-fr-c b { color: #1d2733; font-weight: 700 }
    .lg-args { color: #8795a8 }
    .lg-chev { flex: none; margin-top: .4rem; font-size: .65rem; color: #8795a8 }
    .lg-badge { flex: none; align-self: flex-start; margin-top: .15rem; padding: .05rem .5rem; border-radius: 999px; background: #1d2733; color: #fff; font-size: .6875rem; font-weight: 600 }
    .lg-fr.is-app { background: #f3f0ff }
    .lg-fr.is-app .lg-no { color: #6d28d9; font-weight: 800 }
    .lg-fr.is-app .lg-fr-p b, .lg-fr.is-app .lg-fr-c b { color: #000 }
    .lg-fr.is-app .lg-badge { background: #6d28d9 }
    .lg-fr.is-framework:not(.is-open) .lg-fr-c, .lg-fr.is-vendor:not(.is-open) .lg-fr-c { color: #6b7684 }
    .lg-fold { display: flex; align-items: center; gap: .5rem; width: 100%; padding: .5rem .8rem; background: #f7f8fa; color: #52606d; font-size: .78rem; text-align: left }
    .lg-fold:hover { background: #eef1f6; color: #1d2733 }
    .lg-code, .lg-raw { --k: #cc7832; --s: #6a8759; --v: #9876aa; --d: #6897bb; --c: #808080; --f: #ffc66d; --a: #bbb529 }
    .lg-code { background: #2b2b2b; color: #a9b7c6; font: .78rem/1.65 ui-monospace, Menlo, Consolas, monospace; overflow-x: auto; padding: .35rem 0 }
    .lg-code.is-loading, .lg-code.is-error { padding: .9rem 1rem; color: #9a9a9a }
    .lg-code.is-error { color: #ff9b9b }
    .lg-ln { display: flex; min-width: max-content }
    .lg-ln u { flex: none; width: 3.6rem; padding-right: .8rem; text-align: right; text-decoration: none; background: #313335; color: #7a7d80; user-select: none }
    .lg-ln code { padding: 0 1rem .0 .8rem; white-space: pre; font: inherit }
    .lg-ln.is-hit { background: rgba(255, 92, 92, .16) }
    .lg-ln.is-hit u { color: #ff7b7b; font-weight: 700; background: rgba(255, 92, 92, .12) }
    .lg-raw { margin: 0; padding: .9rem 1rem; border-radius: .6rem; background: #2b2b2b; color: #a9b7c6; font: .78rem/1.65 ui-monospace, Menlo, Consolas, monospace; overflow-x: auto; white-space: pre-wrap; word-break: break-word; max-height: 28rem }
    .lg-code i, .lg-raw i { font-style: normal }
    .lg-k { color: var(--k) } .lg-s { color: var(--s) } .lg-v { color: var(--v) } .lg-d { color: var(--d) } .lg-f { color: var(--f) } .lg-a { color: var(--a) }
    i.lg-c { color: var(--c); font-style: italic }
    .lg-raw .lg-dim { color: #7a7d80 }
    .lg-raw .lg-path { color: #d4d4d4 }
    .lg-kv { display: grid; grid-template-columns: 9rem minmax(0, 1fr); margin: 0; border-top: 1px solid #eaeef4 }
    .lg-kv dt, .lg-kv dd { margin: 0; padding: .4rem 0; border-bottom: 1px solid #eaeef4 }
    .lg-kv dt { color: #52606d }
    .lg-kv dd { font: .78rem/1.5 ui-monospace, Menlo, Consolas, monospace; overflow-wrap: anywhere }
    .am-input:focus { outline: 2px solid rgba(45, 127, 249, .25); border-color: #2d7ff9 }
</style>

<div class="ws" data-ws data-plugin="{{ $plugin->id() }}" data-url="{{ $layoutUrl }}" data-i18n="{{ $wsI18n }}">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">{{ $title }}</h1>
        <div class="flex items-center gap-2" data-ws-actions>{!! $actions ?? '' !!}</div>
    </div>

    @if(!empty($notice))
        {!! $notice !!}
    @endif

    <div data-ws-main @if(!empty($hideMain)) hidden @endif>
        <div class="ws-bar" data-ws-tabs role="tablist">
            @foreach($layout['tabs'] as $tab)
                <div class="ws-tab {{ $tab['id'] === $layout['active'] ? 'is-active' : '' }}" role="tab" tabindex="0"
                     data-ws-tab="{{ $tab['id'] }}" @if(!$tab['visible']) hidden @endif>
                    <span class="ws-grip" data-ws-grip title="{{ $tr('drag') }}"><i class="fa-solid fa-grip-vertical"></i></span>
                    <i class="{{ $tab['icon'] }}"></i>
                    <span>{{ $tab['title'] }}</span>
                    <button type="button" class="ws-x" data-ws-hide-tab title="{{ $tr('hide') }}"><i class="fa-solid fa-xmark"></i></button>
                </div>
            @endforeach

            <div class="ws-tools" data-ws-tools>
                <span class="ws-status" data-ws-status></span>
                <button type="button" class="ws-btn ws-edit-only" data-ws-reset><i class="fa-solid fa-rotate-left"></i>{{ $tr('reset') }}</button>
                <div class="ws-add ws-edit-only">
                    <button type="button" class="ws-btn" data-ws-add><i class="fa-solid fa-plus"></i>{{ $tr('add') }}<span data-ws-count hidden>0</span></button>
                    <div class="ws-menu" data-ws-add-menu></div>
                </div>
                <button type="button" class="ws-btn" data-ws-edit title="{{ $tr('customize_hint') }}"><i class="fa-solid fa-sliders"></i>{{ $tr('customize') }}</button>
            </div>
        </div>

        @foreach($layout['tabs'] as $tab)
            <section class="ws-pane" data-ws-pane="{{ $tab['id'] }}" @if($tab['id'] !== $layout['active']) hidden @endif>
                <div class="ws-grid" data-ws-grid>
                    @foreach($tab['widgets'] as $widget)
                        <div class="ws-w" style="--span: {{ $widget['span'] }}" data-ws-widget="{{ $widget['id'] }}" @if(!$widget['visible']) hidden @endif>
                            <div class="admin-card ws-w-card">
                                <div class="ws-w-head">
                                    <span class="ws-grip" data-ws-grip title="{{ $tr('drag') }}"><i class="fa-solid fa-grip"></i></span>
                                    <span class="ws-w-title">{{ $widget['title'] }}</span>
                                    <span class="flex items-center gap-2" data-head="{{ $tab['id'] }}.{{ $widget['id'] }}"></span>
                                    <button type="button" class="ws-x" data-ws-hide-widget title="{{ $tr('hide') }}"><i class="fa-solid fa-eye-slash"></i></button>
                                </div>
                                <div class="ws-w-body" data-body="{{ $tab['id'] }}.{{ $widget['id'] }}"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>

    <script type="application/json" data-ws-state>{!! $layoutJson !!}</script>
</div>
