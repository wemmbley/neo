{{-- Переключатель языка: флаг текущего языка, по клику список. Заменить: app/Admin/UI/Menu/Language.blade.php. Языки: config admin.locales. --}}
@php
    $flags = [
        'ua' => '<svg viewBox="0 0 24 16" class="h-3.5 w-5 rounded-sm"><rect width="24" height="8" fill="#0057b7"/><rect y="8" width="24" height="8" fill="#ffd700"/></svg>',
        'ru' => '<svg viewBox="0 0 24 16" class="h-3.5 w-5 rounded-sm"><rect width="24" height="16" fill="#fff"/><rect y="5.33" width="24" height="5.34" fill="#0039a6"/><rect y="10.67" width="24" height="5.33" fill="#d52b1e"/></svg>',
        'en' => '<svg viewBox="0 0 24 16" class="h-3.5 w-5 rounded-sm"><rect width="24" height="16" fill="#012169"/><path d="M0 0l24 16M24 0L0 16" stroke="#fff" stroke-width="3"/><path d="M0 0l24 16M24 0L0 16" stroke="#c8102e" stroke-width="1.2"/><path d="M12 0v16M0 8h24" stroke="#fff" stroke-width="5"/><path d="M12 0v16M0 8h24" stroke="#c8102e" stroke-width="3"/></svg>',
    ];
    $current = $admin->currentLocale();
@endphp
<details class="admin-dd relative mr-1" title="{{ __('admin::ui.language') }}">
    <summary class="admin-tb-link flex cursor-pointer list-none items-center gap-1">
        {!! $flags[$current['flag']] ?? strtoupper($current['code']) !!}
    </summary>
    <ul class="absolute right-0 top-full z-50 mt-2 w-44 rounded-md border border-[#e5e9f0] bg-white py-1 text-[#1d2733] shadow-lg">
        @foreach($admin->locales() as $locale)
            <li>
                <form method="POST" action="{{ $admin->url('locale/' . $locale['code']) }}">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-[#eef1f6] {{ $locale['active'] ? 'font-semibold' : '' }}">
                        {!! $flags[$locale['flag']] ?? '' !!}
                        <span>{{ $locale['label'] }}</span>
                    </button>
                </form>
            </li>
        @endforeach
    </ul>
</details>
<script>document.addEventListener('click', function (e) { document.querySelectorAll('details.admin-dd[open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; }); });</script>
