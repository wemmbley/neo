@extends('admin::Layout')

@section('content')
    @include('admin::Plugins.Shell')
@endsection

@section('scripts')
    <script src="{{ $admin->asset('JS/wex-draggable.min.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-workspace.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-monitor.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-monitor-performance.js') }}"></script>
    <script type="application/json" id="perf-config">{!! $config !!}</script>
    <script>AdminPerformance.boot(document.querySelector('[data-ws]'), JSON.parse(document.getElementById('perf-config').textContent))</script>
@endsection
