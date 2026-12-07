@extends('admin::Layout')

{{-- Проводник: универсальный файловый менеджер. Данные даёт провайдер (Modules\Admin\Explorer\Provider), клиент это AdminExplorer. --}}

@section('assets')
    @if(is_file(base_path('public/Resources/JS/wex-image-editor.min.js')))
        <script src="{{ $admin->asset('JS/wex-image-editor.min.js') }}"></script>
    @endif
@endsection

@section('content')
    <div class="mb-4 flex items-center justify-between">
        <h1 class="text-2xl font-semibold">{{ $title }}</h1>
    </div>
    <div id="explorer" class="admin-card overflow-hidden" style="height: calc(100vh - 11rem); min-height: 480px"></div>
@endsection

@section('scripts')
    <script src="{{ $admin->asset('JS/admin-explorer.min.js') }}"></script>
    <script>
        AdminExplorer.mount(document.getElementById('explorer'), {
            api: {!! json_encode($api, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
            abilities: {!! json_encode($abilities, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
            strings: {!! json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
            storageKey: 'explorer:{{ $key }}'
        });
    </script>
@endsection
