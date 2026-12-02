@extends('admin::Layout')

@section('content')
    <div class="mx-auto mt-6 max-w-lg">
        <div class="admin-card p-6">
            <div class="mb-4 flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-red-100 text-red-600"><i class="fa-solid fa-trash"></i></span>
                <h1 class="text-lg font-semibold">{{ $forever ? __('admin::ui.delete.title_forever') : __('admin::ui.delete.title_trash') }}</h1>
            </div>

            <p class="mb-1 text-sm text-[#52606d]">{{ $resource::label() }}:</p>
            <p class="mb-4 break-words font-medium">{{ $recordTitle }}</p>

            <p class="mb-6 text-sm text-[#52606d]">
                @if($forever)
                    {{ __('admin::ui.delete.text_forever') }}
                @else
                    {{ __('admin::ui.delete.text_trash', ['days' => config('admin.trash_days', 7)]) }}
                @endif
            </p>

            <form method="POST" action="{{ $admin->url($slug . '/' . $record->getKey() . '/delete') }}" class="flex items-center justify-end gap-2 text-sm">
                @csrf
                <a href="{{ $admin->url($slug . '/' . $record->getKey()) }}" class="rounded-md border border-[#d5dbe5] bg-white px-4 py-1.5 text-[#52606d] transition hover:bg-[#f5f7fa]">{{ __('admin::ui.common.cancel') }}</a>
                <button type="submit" class="rounded-md bg-red-600 px-4 py-1.5 font-medium text-white transition hover:bg-red-700">{{ $forever ? __('admin::ui.delete.btn_forever') : __('admin::ui.delete.btn_trash') }}</button>
            </form>
        </div>
    </div>
@endsection
