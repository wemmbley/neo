<!doctype html>
<html lang="{{ $admin->locale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>body :is(a[href], button, input[type="submit"]) { cursor: pointer }</style>
    <title>{{ __('admin::ui.login.title') }} — {{ $admin->title() }}</title>
    <script>window.Quas = { AutoDarkMode: false };</script>
    <script src="{{ resource('JS/Quas.js') }}"></script>
    <link rel="stylesheet" href="{{ resource('Fonts/FontAwesome/css/all.css') }}">
</head>
<body class="flex min-h-screen items-center justify-center bg-[#1d2733] bg-[radial-gradient(1200px_600px_at_50%_-10%,#2d3f57_0%,#1d2733_60%)] px-4 antialiased">
<div class="w-full max-w-sm">
    <div class="mb-6 flex flex-col items-center text-white">
        <span class="mb-3 flex h-12 w-12 items-center justify-center rounded-xl bg-[#2d7ff9] text-xl font-bold shadow-lg">N</span>
        <h1 class="text-lg font-semibold tracking-wide">{{ $admin->title() }}</h1>
    </div>

    <form method="POST" action="{{ $admin->url('login') }}" class="rounded-xl bg-white p-6 shadow-2xl">
        @csrf
        <h2 class="mb-5 text-base font-semibold text-[#1f2933]">{{ __('admin::ui.login.heading') }}</h2>

        @if($error)
            <div class="mb-4 flex items-center gap-2 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
                <i class="fa-solid fa-circle-exclamation"></i><span>{{ $error }}</span>
            </div>
        @endif

        <label class="mb-1 block text-sm font-medium text-[#52606d]" for="login">{{ $field === 'email' ? __('admin::ui.login.email') : __('admin::ui.login.login') }}</label>
        <input id="login" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : 'text' }}" value="{{ $old }}" required autofocus autocomplete="username"
               class="mb-4 w-full rounded-md border border-[#d5dbe5] bg-white px-3 py-2 text-sm outline-none transition focus:border-[#2d7ff9] focus:ring-2 focus:ring-[#2d7ff9]/20">

        <label class="mb-1 block text-sm font-medium text-[#52606d]" for="password">{{ __('admin::ui.login.password') }}</label>
        <input id="password" name="password" type="password" required autocomplete="current-password"
               class="mb-5 w-full rounded-md border border-[#d5dbe5] bg-white px-3 py-2 text-sm outline-none transition focus:border-[#2d7ff9] focus:ring-2 focus:ring-[#2d7ff9]/20">

        <button type="submit" class="w-full rounded-md bg-[#2d7ff9] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f6ee6]">{{ __('admin::ui.login.submit') }}</button>
    </form>
</div>
</body>
</html>
