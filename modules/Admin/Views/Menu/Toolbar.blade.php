@php
    $bar = $admin->toolbar();
@endphp
{{-- Верхняя панель. Заменить целиком: app/Admin/UI/Menu/Toolbar.blade.php. Ссылки: config admin.toolbar. --}}
<header class="fixed inset-x-0 top-0 z-40 flex h-12 items-center justify-between bg-[#1d2733] px-4 text-sm text-white shadow">
    <div class="flex items-center gap-2">
        <a href="{{ $admin->url() }}" class="admin-tb-logo flex items-center gap-2 font-semibold tracking-wide">
            <span class="flex h-7 w-7 items-center justify-center rounded bg-[#2d7ff9] text-xs font-bold">N</span>
            {{ $admin->title() }}
        </a>

        @if($bar['site'] || $bar['links'] || $bar['add'])
            <span class="mx-1 h-5 w-px bg-white/15"></span>
        @endif

        @if($bar['site'])
            <a href="{{ $bar['site']['url'] }}" @if($bar['site']['target']) target="{{ $bar['site']['target'] }}" rel="noopener" @endif class="admin-tb-link">
                @if($bar['site']['icon'])<i class="{{ $bar['site']['icon'] }} text-xs"></i>@endif
                {{ $bar['site']['label'] }}
            </a>
        @endif

        @if($bar['add'])
            <details class="admin-tb-add relative">
                <summary class="admin-tb-link cursor-pointer list-none">
                    <i class="fa-solid fa-plus text-xs"></i>{{ __('admin::ui.toolbar.add') }}<i class="fa-solid fa-chevron-down text-[9px]"></i>
                </summary>
                <div class="absolute left-0 top-full z-50 mt-1 min-w-[10rem] overflow-hidden rounded-md bg-white py-1 text-[#1d2733] shadow-lg">
                    @foreach($bar['add'] as $item)
                        <a href="{{ $item['url'] }}" class="flex items-center gap-2 px-3 py-1.5 hover:bg-[#f5f7fa]">
                            @if($item['icon'])<i class="{{ $item['icon'] }} w-4 text-center text-xs text-[#52606d]"></i>@endif
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                </div>
            </details>
        @endif

        @foreach($bar['links'] as $link)
            <a href="{{ $link['url'] }}" @if($link['target']) target="{{ $link['target'] }}" rel="noopener" @endif class="admin-tb-link">
                @if($link['icon'])<i class="{{ $link['icon'] }} text-xs"></i>@endif
                {{ $link['label'] }}
            </a>
        @endforeach
    </div>

    <div class="flex items-center gap-1">
        @foreach($bar['right'] as $link)
            <a href="{{ $link['url'] }}" @if($link['target']) target="{{ $link['target'] }}" rel="noopener" @endif class="admin-tb-link">
                @if($link['icon'])<i class="{{ $link['icon'] }} text-xs"></i>@endif
                {{ $link['label'] }}
            </a>
        @endforeach

        @include($admin->view('Menu.Notifications'))
        @include($admin->view('Menu.Theme'))
        @include($admin->view('Menu.Language'))

        <span class="mr-2 hidden text-[#a7b4c6] md:inline"><i class="fa-regular fa-user mr-1"></i>{{ $admin->user()->email ?? '' }}</span>

        <form method="POST" action="{{ $admin->url('logout') }}">
            @csrf
            <button type="submit" class="admin-tb-link">
                <i class="fa-solid fa-arrow-right-from-bracket text-xs"></i>{{ __('admin::ui.toolbar.logout') }}
            </button>
        </form>
    </div>
</header>
