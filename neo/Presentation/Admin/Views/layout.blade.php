<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $title ?? 'Админка') — {{ $admin->title() }}</title>
    <script>window.Quas = { AutoDarkMode: false };</script>
    <script src="{{ resource('JS/Quas.js') }}"></script>
    <script src="{{ resource('JS/wex.min.js') }}"></script>
    <script>window.jQuery = window.jQuery || window.$; /* плагины Wex берут jQuery из global.jQuery; встроенного $ Wex достаточно */</script>
    @yield('assets')
    <link rel="stylesheet" href="{{ resource('Fonts/FontAwesome/css/all.css') }}">
    <style>
        [w-cloak] { display: none }
        .admin-card { background: #fff; border: 1px solid #e5e9f0; border-radius: .6rem; box-shadow: 0 1px 2px rgba(16, 24, 40, .04) }
    </style>
</head>
<body class="min-h-screen bg-[#f5f7fa] text-[#1f2933] antialiased">

<header class="fixed inset-x-0 top-0 z-40 flex h-12 items-center justify-between bg-[#1d2733] px-4 text-sm text-white shadow">
    <a href="{{ $admin->url() }}" class="flex items-center gap-2 font-semibold tracking-wide">
        <span class="flex h-7 w-7 items-center justify-center rounded bg-[#2d7ff9] text-xs font-bold">N</span>
        {{ $admin->title() }}
    </a>
    <div class="flex items-center gap-4">
        <span class="hidden text-[#a7b4c6] md:inline"><i class="fa-regular fa-user mr-1"></i>{{ $admin->user()->email ?? '' }}</span>
        <form method="POST" action="{{ $admin->url('logout') }}">
            @csrf
            <button type="submit" class="rounded px-2 py-1 text-[#a7b4c6] transition hover:bg-white/10 hover:text-white">
                <i class="fa-solid fa-arrow-right-from-bracket mr-1"></i>Выйти
            </button>
        </form>
    </div>
</header>

<aside class="fixed bottom-0 left-0 top-12 z-30 hidden w-60 overflow-y-auto border-r border-[#e5e9f0] bg-[#eef1f6] px-3 py-4 md:block">
    @foreach($menu as $group)
        <div class="mb-5">
            @if($group['title'])
                <div class="mb-1 px-3 text-[11px] font-semibold uppercase tracking-wider text-[#8795a8]">{{ $group['title'] }}</div>
            @endif
            <ul class="space-y-0.5">
                @foreach($group['items'] as $item)
                    <li>
                        <a href="{{ $item['url'] }}"
                           class="flex items-center gap-3 rounded-md px-3 py-2 text-sm transition {{ $item['active'] ? 'bg-white font-medium text-[#1d2733] shadow-sm' : 'text-[#52606d] hover:bg-white/70 hover:text-[#1d2733]' }}">
                            <i class="{{ $item['icon'] }} w-4 text-center {{ $item['active'] ? 'text-[#2d7ff9]' : 'text-[#8795a8]' }}"></i>
                            {{ $item['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</aside>

<main class="px-4 pb-16 pt-20 md:ml-60 md:px-8">
    @if($flash)
        <div class="mb-5 flex items-center gap-3 rounded-lg border px-4 py-3 text-sm
            {{ $flash['type'] === 'success' ? 'border-green-200 bg-green-50 text-green-800' : ($flash['type'] === 'error' ? 'border-red-200 bg-red-50 text-red-800' : 'border-blue-200 bg-blue-50 text-blue-800') }}">
            <i class="fa-solid {{ $flash['type'] === 'success' ? 'fa-circle-check' : ($flash['type'] === 'error' ? 'fa-circle-exclamation' : 'fa-circle-info') }}"></i>
            <span>{{ $flash['text'] }}</span>
        </div>
    @endif

    @yield('content')
</main>

@yield('scripts')
</body>
</html>
