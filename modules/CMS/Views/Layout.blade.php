<!DOCTYPE html>
<html lang="{{ $lang ?? config('cms.default_locale', 'ru') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('cms::Partials.Head')
    <style>
        body { margin: 0; font: 17px/1.65 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #1d2733; background: #fff; }
        main { max-width: 760px; margin: 0 auto; padding: 32px 20px 64px; }
        h1 { font-size: 2.1rem; line-height: 1.2; margin: 0 0 8px; }
        time, .meta { color: #6b7685; font-size: .9rem; }
        article img { max-width: 100%; height: auto; border-radius: 8px; }
        .terms a, .terms span { display: inline-block; margin: 0 6px 6px 0; padding: 2px 10px; border-radius: 999px; background: #eef1f6; color: #3b4756; font-size: .85rem; text-decoration: none; }
        .notice { background: #fff7e0; border-bottom: 1px solid #f0d98a; padding: 8px 20px; text-align: center; font-size: .9rem; }
    </style>
</head>
<body>
    @if($preview)
        <div class="notice">{{ __('cms::cms.preview.notice') }}</div>
    @endif
    <main>
        @yield('content')
    </main>
</body>
</html>
