{{-- Тема Minimalism: хедер. Открывает документ и шапку сайта; закрывает их Layout/Footer.blade.php. Данные: $seo, $siteName, $lang, $langs, $homeUrl, $preview (их собирает CMS). --}}
<!DOCTYPE html>
<html lang="{{ $lang ?? config('cms.default_locale', 'ru') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('cms::Partials.Head')
    <script src="{{ resource('JS/Quas.js') }}"></script>
    {!! \Modules\CMS\Services\Tracking::snippet(!empty($preview)) !!}
</head>
<body class="min-h-screen bg-white text-slate-900 antialiased">
@if(!empty($preview))
    <div class="border-b border-amber-200 bg-amber-50 px-4 py-2 text-center text-sm text-amber-900">{{ __('cms::cms.preview.notice') }}</div>
@endif
<div class="flex min-h-screen flex-col">
    <header class="border-b border-slate-200">
        <div class="mx-auto flex w-full max-w-5xl flex-wrap items-center justify-between gap-4 px-4 py-4">
            <a href="{{ $homeUrl ?? '/' }}" class="text-lg font-semibold tracking-tight text-slate-900">{{ $siteName }}</a>
            <div class="flex flex-wrap items-center gap-6">
                <nav class="flex items-center gap-5 text-sm text-slate-600">
                    @if(cms_menu('main') !== [])
                        @include('cms::Partials.Menu', ['items' => cms_menu('main')])
                    @else
                        <a href="{{ $homeUrl ?? '/' }}" class="hover:text-slate-900">{{ __('cms::cms.theme.home') }}</a>
                    @endif
                </nav>
                @if(!empty($langs))
                    <details class="relative" id="lang-switch">
                        <summary class="flex cursor-pointer list-none items-center gap-2 rounded-md border border-slate-200 px-2.5 py-1.5 text-xs text-slate-700 hover:bg-slate-50" aria-label="{{ __('cms::cms.theme.language') }}">
                            @foreach($langs as $item)
                                @if($item['active'])
                                    {!! $item['flag'] !!}<span>{{ strtoupper($item['code']) }}</span>
                                @endif
                            @endforeach
                            <svg class="h-3.5 w-3.5 text-slate-400" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><path d="m5 8 5 5 5-5"/></svg>
                        </summary>
                        <ul class="absolute right-0 z-20 mt-1 min-w-[10rem] overflow-hidden rounded-md border border-slate-200 bg-white py-1 text-sm shadow-lg">
                            @foreach($langs as $item)
                                <li>
                                    <a href="{{ $item['url'] }}" hreflang="{{ $item['code'] }}" class="flex items-center gap-2.5 px-3 py-1.5 {{ $item['active'] ? 'bg-slate-50 font-semibold text-slate-900' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">{!! $item['flag'] !!}<span>{{ $item['name'] }}</span></a>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                    <script>document.addEventListener('click',function(e){var d=document.getElementById('lang-switch');if(d&&d.open&&!d.contains(e.target))d.open=false})</script>
                @endif
            </div>
        </div>
    </header>
    <div class="flex-1">
