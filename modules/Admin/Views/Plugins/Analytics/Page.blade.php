@extends('admin::Layout')

@section('content')
    @include('admin::Plugins.Shell')
@endsection

@section('scripts')
    <script src="{{ $admin->asset('JS/wex-draggable.min.js') }}"></script>
    <script src="{{ $admin->asset('JS/wex-monitoring-viewer.min.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-workspace.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-monitor.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-monitor-analytics.js') }}"></script>
    @if ($profiler)
        <script src="{{ $admin->asset('JS/neo-profile-view.js') }}"></script>
        <script src="{{ $admin->asset('JS/admin-monitor-profiler.js') }}"></script>
    @endif
    <script type="application/json" id="an-config">{!! $config !!}</script>
    <script>AdminAnalytics.boot(document.querySelector('[data-ws]'), JSON.parse(document.getElementById('an-config').textContent))</script>
@endsection
