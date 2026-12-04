@extends('admin::Layout')

@section('content')
    @include('admin::Plugins.Shell')
@endsection

@section('scripts')
    <script src="{{ $admin->asset('JS/wex-draggable.min.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-workspace.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-monitor.js') }}"></script>
    <script src="{{ $admin->asset('JS/admin-monitor-queues.js') }}"></script>
    <script type="application/json" id="queues-config">{!! $config !!}</script>
    <script>AdminQueues.boot(document.querySelector('[data-ws]'), JSON.parse(document.getElementById('queues-config').textContent))</script>
@endsection
