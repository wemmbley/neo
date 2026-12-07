{{-- Тема Minimalism: страница 404 (статус 404 и noindex ставит CMS). --}}
@include('theme::Layout.Header')

<main class="mx-auto w-full max-w-3xl px-4 py-24 text-center">
    <p class="text-6xl font-semibold text-slate-300">404</p>
    <h1 class="mt-4 text-3xl font-semibold tracking-tight">{{ __('cms::cms.theme.not_found') }}</h1>
    <p class="mt-3 text-slate-600">{{ __('cms::cms.theme.not_found_text') }}</p>
    <a href="{{ $homeUrl ?? '/' }}" class="mt-8 inline-block rounded-md bg-slate-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-slate-700">{{ __('cms::cms.theme.to_home') }}</a>
</main>

@include('theme::Layout.Footer')
