@extends('admin::layout')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">{{ $title }}</h1>

        {{-- Переключатель периода: partials/range-switch (замена: app/Admin/UI/Partials/range-switch.blade.php). Нет периодов — нет и блока. --}}
        <div data-admin-range>{!! $switch !!}</div>
    </div>

    <div id="widgets">{!! $widgets !!}</div>
@endsection

@section('scripts')
    <script type="application/json" id="admin-state">{!! $state !!}</script>
    <script src="{{ $admin->asset('JS/admin.js') }}"></script>
    <script>AdminUI.dashboard()</script>
@endsection
