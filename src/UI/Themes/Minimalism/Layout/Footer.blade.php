{{-- Тема Minimalism: футер. Закрывает то, что открыл Layout/Header.blade.php. --}}
    </div>
    <footer class="border-t border-slate-200">
        <div class="mx-auto flex w-full max-w-5xl flex-wrap items-center justify-between gap-2 px-4 py-6 text-sm text-slate-500">
            <span>&copy; {{ date('Y') }} {{ $siteName }}. {{ __('cms::cms.theme.all_rights') }}</span>
            @if(!empty($footerText))<span>{{ $footerText }}</span>@endif
        </div>
    </footer>
</div>
</body>
</html>
