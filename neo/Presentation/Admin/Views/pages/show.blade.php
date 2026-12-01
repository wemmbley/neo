@extends('admin::layout')

@if($hasDocs)
    @section('assets')
        <script src="{{ resource('JS/wex-doc.min.js') }}"></script>
    @endsection
@endif

@section('content')
    <div class="mb-5 flex items-center gap-2 text-sm text-[#52606d]">
        <a href="{{ $admin->url($slug) }}" class="hover:text-[#2d7ff9]">{{ $resource::pluralLabel() }}</a>
        <i class="fa-solid fa-chevron-right text-[10px]"></i>
        <span>{{ $recordTitle }}</span>
    </div>

    <div class="mb-5 flex items-center justify-between">
        <h1 class="text-2xl font-semibold">{{ $title }}
            @if($trashed)<span class="ml-2 rounded-full bg-red-100 px-2 py-0.5 align-middle text-xs font-medium text-red-700">{{ __('admin::ui.common.in_trash') }}</span>@endif
        </h1>
        <div class="flex items-center gap-2 text-sm">
            @if($canUpdate)
                <a href="{{ $admin->url($slug . '/' . $record->getKey() . '/edit') }}" class="rounded-md bg-[#2d7ff9] px-4 py-1.5 font-medium text-white transition hover:bg-[#1f6ee6]"><i class="fa-solid fa-pen mr-1"></i>{{ __('admin::ui.common.edit') }}</a>
            @endif
            @if($canDelete)
                <a href="{{ $admin->url($slug . '/' . $record->getKey() . '/delete') }}" class="rounded-md border border-red-200 bg-white px-4 py-1.5 text-red-600 transition hover:bg-red-50"><i class="fa-solid fa-trash mr-1"></i>{{ __('admin::ui.common.delete') }}</a>
            @endif
        </div>
    </div>

    <dl class="admin-card max-w-4xl divide-y divide-[#eef1f6]">
        @foreach($rows as $row)
            <div class="grid gap-1 px-5 py-3 md:grid-cols-[14rem_1fr] md:gap-4">
                <dt class="text-sm font-medium text-[#52606d]">{{ $row['label'] }}</dt>
                <dd class="min-w-0 break-words text-sm">
                    @if($row['kind'] === 'boolean')
                        <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $row['value'] ? 'bg-green-100 text-green-800' : 'bg-[#eef1f6] text-[#52606d]' }}">{{ $row['value'] ? __('admin::ui.common.yes') : __('admin::ui.common.no') }}</span>
                    @elseif($row['kind'] === 'color' && $row['value'])
                        <span class="inline-flex items-center gap-2"><i class="inline-block h-4 w-4 rounded border border-[#d5dbe5]" style="background-color: {{ $row['value'] }}"></i>{{ $row['value'] }}</span>
                    @elseif($row['kind'] === 'media')
                        @if($row['items'] === [])
                            —
                        @endif
                        @foreach($row['items'] as $item)
                            @if($row['image'])
                                <a href="{{ $item['url'] }}" target="_blank" rel="noopener"><img src="{{ $item['thumb'] }}" alt="" class="mr-2 mb-2 inline-block max-h-48 rounded border border-[#e5e9f0]"></a>
                            @else
                                <div><a href="{{ $item['url'] }}" target="_blank" rel="noopener" class="text-[#2d7ff9] hover:underline">{{ $item['name'] }}</a></div>
                            @endif
                        @endforeach
                    @elseif($row['kind'] === 'image' && $row['value'])
                        <img src="{{ $row['value'] }}" alt="" class="max-h-48 rounded border border-[#e5e9f0]">
                    @elseif($row['kind'] === 'link' && $row['value'])
                        <a href="{{ $row['value'] }}" target="_blank" rel="noopener" class="text-[#2d7ff9] hover:underline">{{ basename((string) $row['value']) }}</a>
                    @elseif($row['kind'] === 'doc')
                        <div data-doc="{{ $row['name'] }}"></div>
                    @else
                        {{ $row['value'] === null || $row['value'] === '' ? '—' : $row['value'] }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
@endsection

@section('scripts')
    <script type="application/json" id="admin-state">{!! $docs !!}</script>
    <script src="{{ $admin->asset('JS/admin.js') }}"></script>
    <script>AdminUI.show()</script>
@endsection
