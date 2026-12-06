@extends('admin::Layout')

@section('assets')
    @foreach($assets as $asset)
        <script src="{{ $admin->asset('JS/' . $asset . '.min.js') }}"></script>
    @endforeach
@endsection

@section('content')
    <style>
        /* Боковая колонка формы: чуть теснее тела формы, но поля остаются удобными для клика (около 36px). */
        aside .wsel-control { min-height: 36px !important; padding-top: 3px !important; padding-bottom: 3px !important }
        aside .wsel-input { font-size: 13px !important; padding-top: 2px !important; padding-bottom: 2px !important }
        aside .dp-input { min-height: 36px !important; height: 36px !important; font-size: 13px !important }
        aside input[type=text]:not(.wsel-input):not(.dp-input), aside input[type=search], aside input[type=number], aside input[type=email], aside input[type=url], aside input[type=password] { min-height: 36px !important; padding-top: .4rem !important; padding-bottom: .4rem !important; font-size: 13px !important }
        aside textarea { padding-top: .45rem !important; padding-bottom: .45rem !important; font-size: 13px !important }
        aside label.mb-1 { font-size: 12px !important; margin-bottom: .2rem !important }
        aside .mb-5 { margin-bottom: .75rem !important }
    </style>

    <div class="mb-5 flex items-center gap-2 text-sm text-[#52606d]">
        <a href="{{ $admin->url($slug) }}" class="hover:text-[#2d7ff9]">{{ $resource::pluralLabel() }}</a>
        <i class="fa-solid fa-chevron-right text-[10px]"></i>
        <span>{{ $creating ? __('admin::ui.form.creating') : __('admin::ui.form.editing') }}</span>
    </div>

    <template id="app">
        <form method="POST" action="{{ $action }}" enctype="multipart/form-data" w-on="submit:submitForm" class="{{ $sidebar === null ? 'max-w-4xl' : 'max-w-7xl' }}">
            @csrf
            @if(!$creating)
                @method('PUT')
            @endif

            <div class="mb-5 flex items-center justify-between">
                <h1 class="text-2xl font-semibold">{{ $title }}</h1>
                <div class="flex items-center gap-2 text-sm">
                    <a href="{{ $cancel }}" class="inline-flex items-center gap-1.5 rounded-md border border-[#d5dbe5] bg-white px-4 py-1.5 text-[#52606d] transition hover:bg-[#f5f7fa]"><i class="fa-solid fa-arrow-left text-xs"></i>{{ __('admin::ui.common.back') }}</a>
                    @if($actionsInSidebar)
                    @elseif($actions === [])
                        <button type="submit" class="rounded-md bg-[#2d7ff9] px-5 py-1.5 font-medium text-white transition hover:bg-[#1f6ee6]">{{ __('admin::ui.common.save') }}</button>
                    @else
                        @foreach($actions as $button)
                            <button type="submit" name="_action" value="{{ $button['value'] }}" class="rounded-md px-5 py-1.5 font-medium transition {{ !empty($button['primary']) ? 'bg-[#2d7ff9] text-white hover:bg-[#1f6ee6]' : 'border border-[#d5dbe5] bg-white text-[#1d2733] hover:bg-[#f5f7fa]' }} {{ $button['class'] ?? '' }}">{{ \Modules\Admin\UI::text((string) $button['label']) }}</button>
                        @endforeach
                    @endif
                </div>
            </div>

            @if($sidebar === null)
                {!! $body !!}
            @else
                <div class="grid items-start gap-5" w-class="{ 'lg:grid-cols-[minmax(0,1fr)_20rem]': !({{ $sidebarHide }}), 'lg:grid-cols-1': {{ $sidebarHide }} }">
                    <div class="min-w-0">{!! $body !!}</div>
                    <aside class="space-y-4" w-class="{ 'hidden': {{ $sidebarHide }} }">{!! $sidebar !!}</aside>
                </div>
            @endif
        </form>
    </template>
@endsection

@section('scripts')
    <script type="application/json" id="admin-state">{!! $state !!}</script>
    <script src="{{ $admin->asset('JS/admin.js') }}"></script>
    <script>AdminUI.form({ docFields: {!! $docFields !!} })</script>
@endsection
