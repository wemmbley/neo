{{-- Тема Minimalism: хедер. Открывает документ и шапку сайта; закрывает их Layout/Footer.blade.php. --}}
<!DOCTYPE html>
<html lang="{{ config('cms.default_locale', 'ru') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('cms::Partials.Head')
    <script src="{{ resource('JS/Quas.js') }}"></script>
</head>
<body class="min-h-screen bg-white text-slate-900 antialiased">
@if(!empty($preview))
    <div class="border-b border-amber-200 bg-amber-50 px-4 py-2 text-center text-sm text-amber-900">{{ __('cms::cms.preview.notice') }}</div>
@endif
<div class="flex min-h-screen flex-col">
    <header class="border-b border-slate-200">
        <div class="mx-auto flex w-full max-w-5xl items-center justify-between px-4 py-4">
            <a href="/" class="text-lg font-semibold tracking-tight text-slate-900">{{ $siteName }}</a>
            <nav>
                @if(cms_menu('main') !== [])
                    @include('cms::Partials.Menu', ['items' => cms_menu('main')])
                @else
                    <a href="/" class="text-sm text-slate-600 hover:text-slate-900">{{ __('cms::cms.theme.home') }}</a>
                @endif
            </nav>
        </div>
    </header>
    <div class="flex-1">
