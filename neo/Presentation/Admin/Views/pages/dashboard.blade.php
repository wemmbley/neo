@extends('admin::layout')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">{{ $title }}</h1>

        <div class="inline-flex overflow-hidden rounded-md border border-[#d5dbe5] bg-white text-sm shadow-sm" id="range-switch">
            @foreach($ranges as $key => $label)
                <button type="button" data-range="{{ $key }}"
                        class="border-r border-[#e5e9f0] px-3 py-1.5 transition last:border-r-0 {{ $key === $range ? 'bg-[#2d7ff9] text-white' : 'text-[#52606d] hover:bg-[#f5f7fa]' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    <div id="widgets">{!! $widgets !!}</div>
@endsection

@section('scripts')
    <script type="application/json" id="admin-state">{!! $state !!}</script>
    <script src="{{ resource('JS/admin.js') }}"></script>
    <script>AdminUI.dashboard()</script>
@endsection
