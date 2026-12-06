@extends('admin::Layout')

@section('content')
    @include('admin::Plugins.Shell')
@endsection

@section('scripts')
    <script src="{{ $admin->asset('JS/wex-draggable.min.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-workspace.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-monitor.js') }}"></script>
    <script src="{{ $admin->asset('JS/neo-profile-export.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-monitor-logs.js') }}"></script>
    <script type="application/json" id="logs-config">{!! $config !!}</script>
    <script>AdminLogs.boot(document.querySelector('[data-ws]'), JSON.parse(document.getElementById('logs-config').textContent))</script>
@endsection
