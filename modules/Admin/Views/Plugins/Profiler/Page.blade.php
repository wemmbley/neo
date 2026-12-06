@extends('admin::Layout')

@section('content')
    @include('admin::Plugins.Shell')
@endsection

@section('scripts')
    <script src="{{ $admin->asset('JS/wex-draggable.min.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-workspace.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-monitor.js') }}"></script>
    <script src="{{ $admin->asset('JS/neo-profile-export.js') }}"></script>
    <script src="{{ $admin->asset('JS/neo-profile-view.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-monitor-profiler.js') }}"></script>
    <script type="application/json" id="pf-config">{!! $config !!}</script>
    <script>
        (function () {
            const root = document.querySelector('[data-ws]')
            const ws = AdminWorkspace.init(root)
            AdminMon.hover(root)
            AdminProfiler.boot(root, ws, JSON.parse(document.getElementById('pf-config').textContent))
        })()
    </script>
@endsection
