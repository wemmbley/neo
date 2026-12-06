@extends('admin::Layout')

@section('assets')
    <script src="{{ $admin->asset('JS/wex-datatable.min.js') }}"></script>
    <script src="{{ $admin->asset('JS/wex-carousel.min.js') }}"></script>
@endsection

@section('content')
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">{{ $title }}</h1>
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ $admin->url($slug . '/export') }}{{ $trashed ? '?trashed=1' : '' }}" class="rounded-md border border-[#d5dbe5] bg-white px-3 py-1.5 text-[#52606d] transition hover:bg-[#f5f7fa]" title="{{ __('admin::ui.import.export_hint') }}"><i class="fa-solid fa-file-export mr-1"></i>{{ __('admin::ui.import.export') }}</a>
            @if($canCreate && !$trashed)
                <form method="post" action="{{ $admin->url($slug . '/import') }}" enctype="multipart/form-data" class="m-0">
                    @csrf
                    <input type="file" name="csv" accept=".csv,text/csv" hidden onchange="this.form.submit()">
                    <button type="button" onclick="this.previousElementSibling.click()" class="rounded-md border border-[#d5dbe5] bg-white px-3 py-1.5 text-[#52606d] transition hover:bg-[#f5f7fa]" title="{{ __('admin::ui.import.import_hint') }}"><i class="fa-solid fa-file-import mr-1"></i>{{ __('admin::ui.import.import') }}</button>
                </form>
            @endif
            @if($canCreate && !$trashed)
                <a href="{{ $admin->url($slug . '/create') }}" class="rounded-md bg-[#2d7ff9] px-4 py-1.5 font-medium text-white transition hover:bg-[#1f6ee6]"><i class="fa-solid fa-plus mr-1"></i>{{ __('admin::ui.common.create') }}</a>
            @endif
        </div>
    </div>

    @if($toolbar)
        <div class="mb-5">{!! $toolbar !!}</div>
    @endif

    @if($soft)
        <div class="mb-4 flex gap-1 border-b border-[#e5e9f0] text-sm">
            <a href="{{ $admin->url($slug) }}" class="-mb-px border-b-2 px-4 py-2 {{ $trashed ? 'border-transparent text-[#52606d] hover:text-[#1d2733]' : 'border-[#2d7ff9] font-medium text-[#1d2733]' }}">{{ __('admin::ui.common.all') }}</a>
            <a href="{{ $admin->url($slug) }}?trashed=1" class="-mb-px border-b-2 px-4 py-2 {{ $trashed ? 'border-[#2d7ff9] font-medium text-[#1d2733]' : 'border-transparent text-[#52606d] hover:text-[#1d2733]' }}">
                <i class="fa-regular fa-trash-can mr-1"></i>{{ __('admin::ui.common.trashed') }}
                @if($trashCount > 0)<span class="ml-1 rounded-full bg-[#e5e9f0] px-2 py-0.5 text-xs">{{ $trashCount }}</span>@endif
            </a>
        </div>
    @endif

    <template id="app">
        <div w-if="selected.length" class="admin-pop mb-3 flex flex-wrap items-center gap-3 rounded-lg border border-[#cfe0fd] bg-[#eef4ff] px-4 py-2 text-sm">
            <span class="font-medium">@{{ t.selected }}: @{{ selected.length }}</span>
            <button type="button" w-for="a in actions" w-key="a.name" w-on="click:runAction(a.name)"
                    w-class="{ 'text-red-600 border-red-200 hover:bg-red-50': a.danger, 'text-[#1d2733] border-[#d5dbe5] hover:bg-white': !a.danger }"
                    class="rounded-md border bg-white/60 px-3 py-1 transition">
                <i w-if="a.icon" class="mr-1 @{{ a.icon }}"></i>@{{ a.label }}
            </button>
            <span w-if="message" class="text-[#52606d]">@{{ message }}</span>
        </div>

        <div class="admin-card overflow-hidden">
            <DataTable :url="url" :columns="columns" @select="onSelect"></DataTable>
        </div>
    </template>
@endsection

@section('scripts')
    <script type="application/json" id="admin-state">{!! $state !!}</script>
    <script src="{{ $admin->asset('JS/admin.js') }}"></script>
    <script>AdminUI.index()</script>
@endsection
