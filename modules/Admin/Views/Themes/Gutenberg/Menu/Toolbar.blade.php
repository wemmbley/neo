@php
    $bar = $admin->toolbar();
    $me = $admin->user();
    $name = (string) ($me->name ?? $me->email ?? '');
@endphp
{{-- Верхняя панель темы Gutenberg (как в WordPress). Заменить: app/Admin/UI/Themes/Gutenberg/Menu/Toolbar.blade.php --}}
<header class="gb-bar">
    <div class="gb-bar-side">
        <a href="{{ $admin->url() }}" class="gb-logo" title="{{ $admin->title() }}"><b>N</b></a>

        @if($bar['site'])
            <a href="{{ $bar['site']['url'] }}" @if($bar['site']['target']) target="{{ $bar['site']['target'] }}" rel="noopener" @endif>
                <i class="fa-solid fa-house"></i><span class="hidden md:inline">{{ $admin->title() }}</span>
            </a>
        @endif

        <a href="{{ $admin->url('updates') }}" title="{{ __('admin::ui.toolbar.updates') }}"><i class="fa-solid fa-rotate"></i></a>

        @foreach($bar['links'] as $link)
            <a href="{{ $link['url'] }}" @if($link['target']) target="{{ $link['target'] }}" rel="noopener" @endif title="{{ $link['label'] }}">
                @if($link['icon'])<i class="{{ $link['icon'] }}"></i>@endif
                <span class="hidden lg:inline">{{ $link['label'] }}</span>
            </a>
        @endforeach

        @if($bar['add'])
            <details class="relative">
                <summary><i class="fa-solid fa-plus"></i>{{ __('admin::ui.toolbar.add') }}</summary>
                <div class="gb-drop">
                    @foreach($bar['add'] as $item)
                        <a href="{{ $item['url'] }}">@if($item['icon'])<i class="{{ $item['icon'] }}"></i>@endif{{ $item['label'] }}</a>
                    @endforeach
                </div>
            </details>
        @endif
    </div>

    <div class="gb-bar-side">
        @foreach($bar['right'] as $link)
            <a href="{{ $link['url'] }}" @if($link['target']) target="{{ $link['target'] }}" rel="noopener" @endif>
                @if($link['icon'])<i class="{{ $link['icon'] }}"></i>@endif{{ $link['label'] }}
            </a>
        @endforeach

        @include($admin->view('Menu.Notifications'))
        @include($admin->view('Menu.Theme'))
        @include($admin->view('Menu.Language'))

        <details class="relative admin-dd">
            <summary>{{ __('admin::ui.toolbar.greeting') }}, <b class="font-semibold">{{ $name }}</b><i class="fa-regular fa-circle-user" style="font-size:18px"></i></summary>
            <div class="gb-drop gb-right">
                <div style="padding:.45rem .9rem;color:#8c8f94;font-size:12px">{{ $me->email ?? '' }}</div>
                <form method="POST" action="{{ $admin->url('logout') }}">
                    @csrf
                    <button type="submit"><i class="fa-solid fa-arrow-right-from-bracket"></i>{{ __('admin::ui.toolbar.logout') }}</button>
                </form>
            </div>
        </details>
    </div>
</header>
