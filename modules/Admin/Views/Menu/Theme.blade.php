{{-- Переключатель темы админки: список тем, выбор запоминается за пользователем. Заменить: app/Admin/UI/Menu/Theme.blade.php --}}
<details class="admin-dd relative mr-1" title="{{ __('admin::ui.theme.title') }}">
    <summary class="admin-tb-link flex cursor-pointer list-none items-center gap-1"><i class="fa-solid fa-palette text-xs"></i></summary>
    <ul class="absolute right-0 top-full z-50 mt-2 w-44 rounded-md border border-[#e5e9f0] bg-white py-1 text-[#1d2733] shadow-lg">
        @foreach($admin->themes() as $t)
            <li>
                <form method="POST" action="{{ $admin->url('theme/' . $t['code']) }}">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-[#eef1f6] {{ $t['active'] ? 'font-semibold' : '' }}">
                        <i class="{{ $t['icon'] }} w-4 text-center text-xs"></i>
                        <span>{{ $t['label'] }}</span>
                        @if($t['active'])<i class="fa-solid fa-check ml-auto text-xs text-[#2d7ff9]"></i>@endif
                    </button>
                </form>
            </li>
        @endforeach
    </ul>
</details>
