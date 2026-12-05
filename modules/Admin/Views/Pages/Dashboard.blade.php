@extends('admin::Layout')

@section('content')
    <style>
        .dash-tools { display: flex; align-items: center; gap: .5rem }
        .dash-tools[hidden] { display: none }
        .dash-btn { display: inline-flex; align-items: center; gap: .4rem; border: 1px solid #d5dbe5; background: #fff; color: #52606d; border-radius: .5rem; padding: .3rem .7rem; font-size: .8125rem; cursor: pointer; transition: border-color .15s, color .15s, background-color .15s }
        .dash-btn:hover { border-color: #2d7ff9; color: #2d7ff9 }
        .dash-btn.is-on { background: #2d7ff9; border-color: #2d7ff9; color: #fff }
        .dash-edit-only { display: none }
        .dash-tools.is-editing .dash-edit-only { display: inline-flex }
        .dash-status { font-size: .75rem; color: #8795a8 }
        .dash-status[data-kind=ok] { color: #15803d }
        .dash-status[data-kind=error] { color: #dc2626 }
        /* Режим настройки: тащится вся карточка, её содержимое не кликается. */
        #widgets.is-editing [data-widget-key] { outline: 1px dashed #cbd3df; outline-offset: 3px; border-radius: .6rem; cursor: grab; user-select: none }
        #widgets.is-editing [data-widget-key] > * { pointer-events: none }
        #widgets [data-dd-placeholder] { border: 2px dashed #2d7ff9 !important; border-radius: .6rem; background: #f4f8ff }
    </style>

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">{{ $title }}</h1>

        <div class="flex flex-wrap items-center gap-3">
            <div class="dash-tools" data-dash-tools>
                <span class="dash-status" data-dash-status></span>
                <button type="button" class="dash-btn dash-edit-only" data-dash-reset><i class="fa-solid fa-rotate-left"></i>{{ __('admin::ui.dash.reset') }}</button>
                <button type="button" class="dash-btn" data-dash-edit title="{{ __('admin::ui.dash.customize_hint') }}"><i class="fa-solid fa-sliders"></i><span>{{ __('admin::ui.dash.customize') }}</span></button>
            </div>

            {{-- Переключатель периода: Partials/RangeSwitch (замена: app/Admin/UI/Partials/RangeSwitch.blade.php). Нет периодов — нет и блока. --}}
            <div data-admin-range>{!! $switch !!}</div>
        </div>
    </div>

    <div id="widgets">{!! $widgets !!}</div>
@endsection

@section('scripts')
    <script type="application/json" id="admin-state">{!! $state !!}</script>
    <script src="{{ $admin->asset('JS/wex-draggable.min.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin.js') }}"></script>
    <script>AdminUI.dashboard()</script>
@endsection
