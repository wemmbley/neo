@extends('admin::Layout')

@section('assets')
    @foreach($assets as $asset)
        <script src="{{ $admin->asset('JS/' . $asset . '.min.js') }}"></script>
    @endforeach
@endsection

@section('content')
    <div class="mb-5 flex items-center gap-2 text-sm text-[#52606d]">
        <a href="{{ $admin->url($slug) }}" class="hover:text-[#2d7ff9]">{{ $resource::pluralLabel() }}</a>
        <i class="fa-solid fa-chevron-right text-[10px]"></i>
        <span>{{ $creating ? __('admin::ui.form.creating') : __('admin::ui.form.editing') }}</span>
    </div>

    <template id="app">
        <form method="POST" action="{{ $action }}" enctype="multipart/form-data" w-on="submit:submitForm" class="max-w-4xl">
            @csrf
            @if(!$creating)
                @method('PUT')
            @endif

            <div class="mb-5 flex items-center justify-between">
                <h1 class="text-2xl font-semibold">{{ $title }}</h1>
                <div class="flex items-center gap-2 text-sm">
                    <a href="{{ $cancel }}" class="rounded-md border border-[#d5dbe5] bg-white px-4 py-1.5 text-[#52606d] transition hover:bg-[#f5f7fa]">{{ __('admin::ui.common.cancel') }}</a>
                    <button type="submit" class="rounded-md bg-[#2d7ff9] px-5 py-1.5 font-medium text-white transition hover:bg-[#1f6ee6]">{{ __('admin::ui.common.save') }}</button>
                </div>
            </div>

            {!! $body !!}
        </form>
    </template>
@endsection

@section('scripts')
    <script type="application/json" id="admin-state">{!! $state !!}</script>
    <script src="{{ $admin->asset('JS/admin.js') }}"></script>
    <script>AdminUI.form({ docFields: {!! $docFields !!} })</script>
@endsection
