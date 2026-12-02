{{-- Уведомления: колокольчик со счётчиком и выпадающий список. Заменить: app/Admin/UI/Menu/Notifications.blade.php. Источник: config admin.notifications.provider. --}}
@php
    $notes = $admin->notifications();
@endphp
<details class="admin-dd relative mr-1">
    <summary class="admin-tb-link relative flex cursor-pointer list-none items-center" title="{{ __('admin::ui.notifications.title') }}">
        <i class="fa-regular fa-bell"></i>
        @if($notes['unread'] > 0)
            <span class="absolute -right-1 -top-1 min-w-4 rounded-full bg-[#2d7ff9] px-1 text-center text-[10px] font-semibold leading-4 text-white">{{ $notes['unread'] }}</span>
        @endif
    </summary>
    <div class="absolute right-0 top-full z-50 mt-2 w-80 rounded-md border border-[#e5e9f0] bg-white text-[#1d2733] shadow-lg">
        <div class="flex items-center justify-between border-b border-[#e5e9f0] px-3 py-2">
            <span class="text-sm font-semibold">{{ __('admin::ui.notifications.title') }}</span>
            @if($notes['unread'] > 0)
                <form method="POST" action="{{ $admin->url('notifications/read') }}">
                    @csrf
                    <button type="submit" class="text-xs text-[#2d7ff9] hover:underline">{{ __('admin::ui.notifications.read_all') }}</button>
                </form>
            @endif
        </div>
        @if($notes['items'] === [])
            <div class="px-3 py-6 text-center text-sm text-[#8795a8]">{{ __('admin::ui.notifications.empty') }}</div>
        @else
            <ul class="max-h-80 divide-y divide-[#e5e9f0] overflow-y-auto">
                @foreach($notes['items'] as $note)
                    <li>
                        <a href="{{ $note['url'] !== '' ? $note['url'] : '#' }}" class="block px-3 py-2 text-sm hover:bg-[#eef1f6] {{ $note['read'] ? 'text-[#8795a8]' : '' }}">
                            <div class="font-medium">{{ $note['title'] }}</div>
                            @if($note['text'] !== '')<div class="text-xs">{{ $note['text'] }}</div>@endif
                            @if($note['time'] !== '')<div class="text-[11px] text-[#8795a8]">{{ $note['time'] }}</div>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</details>
